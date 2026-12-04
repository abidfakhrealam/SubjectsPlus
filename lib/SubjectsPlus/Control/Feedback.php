<?php
namespace SubjectsPlus\Control;

/**
 * "Was this helpful?" (4.8.7): visitors' yes/no votes on FAQs, with an optional short note after "No".
 * Stored in sp_feedback without any personal data (no address, no cookie); one vote per visitor address per item
 * per day is enforced with the rate limiter. Staff read the counts under FAQs → Feedback.
 */
final class Feedback {
	public const TYPES     = array( 'faq' );
	public const MAX_NOTE  = 500;
	public const KEEP_DAYS = 730;

	public static function ready(): bool {
		return Schema::hasTable( 'sp_feedback' );
	}

	/**
	 * Record a vote. Returns a reason code: "ok", "again" (already voted today), "busy" (too many votes from this
	 * address), "invalid" or "off".
	 */
	public static function record( string $type, int $id, bool $helpful, string $note = '', string $ip = '' ): string {
		if ( ! self::ready() ) {
			return 'off';
		}
		if ( ! in_array( $type, self::TYPES, true ) || $id <= 0 || ! self::exists( $type, $id ) ) {
			return 'invalid';
		}
		if ( RateLimiter::ready() ) {
			list( $ok ) = RateLimiter::hit( 'feedback:ip:' . $ip, 30, 3600 );
			if ( ! $ok ) {
				return 'busy';
			}
			list( $first ) = RateLimiter::hit( 'feedback:' . $type . ':' . $id . ':' . $ip, 1, 86400 );
			if ( ! $first ) {
				return 'again';
			}
		}
		$db = Schema::conn();
		$db->prepare( 'INSERT INTO sp_feedback (item_type, item_id, helpful, note, created_at) VALUES (?, ?, ?, ?, NOW())' )
			->execute( array( $type, $id, $helpful ? 1 : 0, self::cleanNote( $note ) ) );
		if ( random_int( 1, 100 ) === 1 ) {
			$db->exec( 'DELETE FROM sp_feedback WHERE created_at < NOW() - INTERVAL ' . self::KEEP_DAYS . ' DAY' );
		}

		return 'ok';
	}

	/**
	 * Add the note to the visitor's own "No" vote (sent after the vote, when they write it). The newest "No" of this
	 * item without a note gets it; the same rate limit applies.
	 */
	public static function addNote( string $type, int $id, string $note, string $ip = '' ): string {
		$note = self::cleanNote( $note );
		if ( ! self::ready() || $note === '' || ! in_array( $type, self::TYPES, true ) ) {
			return 'invalid';
		}
		if ( RateLimiter::ready() ) {
			list( $ok ) = RateLimiter::hit( 'feedback:note:' . $type . ':' . $id . ':' . $ip, 1, 86400 );
			if ( ! $ok ) {
				return 'again';
			}
		}
		$db = Schema::conn();
		$st = $db->prepare( "UPDATE sp_feedback SET note = ? WHERE item_type = ? AND item_id = ? AND helpful = 0 AND note = ''
			AND created_at > NOW() - INTERVAL 1 HOUR ORDER BY feedback_id DESC LIMIT 1" );
		$st->execute( array( $note, $type, $id ) );

		return $st->rowCount() > 0 ? 'ok' : 'invalid';
	}

	/** Plain text, one paragraph, no links (a note with a link is spam more often than not: dropped). */
	public static function cleanNote( string $note ): string {
		$note = trim( preg_replace( '/\s+/u', ' ', strip_tags( html_entity_decode( $note, ENT_QUOTES, 'UTF-8' ) ) ) ?? '' );
		if ( FormGuard::links( $note ) > 0 ) {
			return '';
		}

		return mb_substr( $note, 0, self::MAX_NOTE );
	}

	private static function exists( string $type, int $id ): bool {
		$st = Schema::conn()->prepare( 'SELECT COUNT(*) FROM faq WHERE faq_id = ?' );
		$st->execute( array( $id ) );

		return (int) $st->fetchColumn() > 0;
	}

	/**
	 * Counts per FAQ for the last $days days, least helpful first:
	 * list of [id, question, yes, no, notes (newest first, at most 5)].
	 */
	public static function faqReport( int $days = 90 ): array {
		if ( ! self::ready() ) {
			return array();
		}
		$db = Schema::conn();
		$st = $db->prepare( "SELECT f.faq_id, f.question, SUM(b.helpful = 1) AS yes, SUM(b.helpful = 0) AS no
			FROM sp_feedback b JOIN faq f ON f.faq_id = b.item_id
			WHERE b.item_type = 'faq' AND b.created_at > NOW() - INTERVAL ? DAY
			GROUP BY f.faq_id, f.question" );
		$st->execute( array( $days ) );
		$rows = array();
		foreach ( $st->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
			$rows[ (int) $r['faq_id'] ] = array(
				'id'       => (int) $r['faq_id'],
				'question' => trim( html_entity_decode( strip_tags( (string) $r['question'] ), ENT_QUOTES, 'UTF-8' ) ),
				'yes'      => (int) $r['yes'],
				'no'       => (int) $r['no'],
				'notes'    => array(),
			);
		}
		if ( $rows ) {
			$st = $db->prepare( "SELECT item_id, note, created_at FROM sp_feedback WHERE item_type = 'faq' AND note <> ''
				AND created_at > NOW() - INTERVAL ? DAY ORDER BY feedback_id DESC LIMIT 500" );
			$st->execute( array( $days ) );
			foreach ( $st->fetchAll( \PDO::FETCH_ASSOC ) as $n ) {
				$id = (int) $n['item_id'];
				if ( isset( $rows[ $id ] ) && count( $rows[ $id ]['notes'] ) < 5 ) {
					$rows[ $id ]['notes'][] = array( 'text' => (string) $n['note'], 'date' => substr( (string) $n['created_at'], 0, 10 ) );
				}
			}
		}
		$rows = array_values( $rows );
		// least helpful first: share of "yes", then the most votes
		usort( $rows, function ( $a, $b ) {
			$sa = $a['yes'] / max( 1, $a['yes'] + $a['no'] );
			$sb = $b['yes'] / max( 1, $b['yes'] + $b['no'] );

			return ( $sa <=> $sb ) ?: ( ( $b['yes'] + $b['no'] ) <=> ( $a['yes'] + $a['no'] ) );
		} );

		return $rows;
	}
}
