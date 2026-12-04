<?php
namespace SubjectsPlus\Control;

/**
 * What visitors search for (4.8.7): "Did you mean …?" on the search page, and Admin → Search Insights, which lists
 * the searches that found nothing (the guides, FAQs or database names to add).
 *
 * Only the words are kept, counted per day (sp_search_log): no address, no cookie, no time of day. Searches that
 * look personal (an email address, a long number) are not kept at all.
 */
final class SearchInsights {
	public const KEEP_DAYS = 365;
	private static ?array $vocab = null;

	public static function ready(): bool {
		return Schema::hasTable( 'sp_search_log' );
	}

	/** The form a search is counted under: lower case, single spaces, at most 100 characters; '' = not kept. */
	public static function normalise( string $q ): string {
		$q = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', $q ) ?? '' ) );
		if ( $q === '' || mb_strlen( $q ) > 100 || strpos( $q, '@' ) !== false || preg_match( '/\d{6,}/', $q ) ) {
			return '';
		}

		return $q;
	}

	public static function log( string $q, int $results ): void {
		$term = self::normalise( $q );
		if ( $term === '' || ! self::ready() ) {
			return;
		}
		$ip = function_exists( 'sp_client_ip' ) ? (string) sp_client_ip() : '';
		if ( RateLimiter::ready() ) {
			list( $ok ) = RateLimiter::hit( 'searchlog:ip:' . $ip, 60, 3600 ); // a script cannot fill the report
			if ( ! $ok ) {
				return;
			}
		}
		try {
			$db = Schema::conn();
			$db->prepare( 'INSERT INTO sp_search_log (term, day, searches, results) VALUES (?, CURDATE(), 1, ?)
				ON DUPLICATE KEY UPDATE searches = searches + 1, results = VALUES(results)' )->execute( array( $term, max( 0, $results ) ) );
			if ( random_int( 1, 200 ) === 1 ) {
				$db->exec( 'DELETE FROM sp_search_log WHERE day < CURDATE() - INTERVAL ' . self::KEEP_DAYS . ' DAY' );
			}
		} catch ( \Throwable $e ) {
			// counting must never stop a search
		}
	}

	/**
	 * Searches of the last $days days: [term, searches, results (latest count)], most searched first.
	 * $zero: only those that found nothing.
	 */
	public static function top( int $days = 30, bool $zero = false, int $limit = 50 ): array {
		if ( ! self::ready() ) {
			return array();
		}
		$st = Schema::conn()->prepare( 'SELECT term, SUM(searches) AS n,
				CAST(SUBSTRING_INDEX(GROUP_CONCAT(results ORDER BY day DESC), \',\', 1) AS UNSIGNED) AS latest
			FROM sp_search_log WHERE day > CURDATE() - INTERVAL ? DAY GROUP BY term'
			. ( $zero ? ' HAVING latest = 0' : '' ) . ' ORDER BY n DESC, term LIMIT ' . max( 1, min( 500, $limit ) ) );
		$st->execute( array( $days ) );

		return array_map( fn( $r ) => array( 'term' => (string) $r['term'], 'searches' => (int) $r['n'], 'results' => (int) $r['latest'] ), $st->fetchAll( \PDO::FETCH_ASSOC ) );
	}

	/** Totals of the last $days days: searches, distinct terms, searches that found nothing. */
	public static function totals( int $days = 30 ): array {
		if ( ! self::ready() ) {
			return array( 'searches' => 0, 'terms' => 0, 'zero' => 0 );
		}
		$st = Schema::conn()->prepare( 'SELECT COALESCE(SUM(searches), 0), COUNT(DISTINCT term), COALESCE(SUM(CASE WHEN results = 0 THEN searches ELSE 0 END), 0)
			FROM sp_search_log WHERE day > CURDATE() - INTERVAL ? DAY' );
		$st->execute( array( $days ) );
		$r = $st->fetch( \PDO::FETCH_NUM );

		return array( 'searches' => (int) $r[0], 'terms' => (int) $r[1], 'zero' => (int) $r[2] );
	}

	// ------------------------------------------------------------------ "Did you mean …?"

	/**
	 * A corrected search, or '' when every word is known or nothing close is found. Each unknown word of four or more
	 * letters is replaced by the most frequent known word at most one edit away (two for words of seven letters or
	 * more), from the titles of public guides, databases and FAQs.
	 */
	public static function suggest( string $q ): string {
		$words = preg_split( '/(\s+)/u', trim( $q ), -1, PREG_SPLIT_DELIM_CAPTURE ) ?: array();
		$vocab = self::vocabulary();
		if ( ! $vocab ) {
			return '';
		}
		$changed = false;
		foreach ( $words as $i => $w ) {
			$lw = mb_strtolower( $w );
			if ( trim( $w ) === '' || mb_strlen( $lw ) < 4 || isset( $vocab[ $lw ] ) || ! preg_match( '/^\p{L}+$/u', $lw ) ) {
				continue;
			}
			$max  = mb_strlen( $lw ) >= 7 ? 2 : 1;
			$best = '';
			$bd   = $max + 1;
			$bf   = 0;
			foreach ( $vocab as $v => $f ) {
				if ( abs( strlen( (string) $v ) - strlen( $lw ) ) > $max ) {
					continue;
				}
				$d = levenshtein( $lw, (string) $v );
				if ( $d < $bd || ( $d === $bd && $f > $bf ) ) {
					$best = (string) $v;
					$bd   = $d;
					$bf   = $f;
				}
			}
			if ( $best !== '' && $bd <= $max ) {
				$words[ $i ] = $best;
				$changed     = true;
			}
		}

		return $changed ? implode( '', $words ) : '';
	}

	/** Known words and how often they occur (cached for ten minutes). */
	private static function vocabulary(): array {
		if ( self::$vocab !== null ) {
			return self::$vocab;
		}
		$file = dirname( __DIR__, 3 ) . '/assets/cache/sp-vocab-' . substr( hash( 'sha256', (string) ( $GLOBALS['salt'] ?? '' ) . '|' . __DIR__ ), 0, 16 ) . '.json';
		if ( is_file( $file ) && filemtime( $file ) > time() - 600 ) {
			$v = json_decode( (string) file_get_contents( $file ), true );
			if ( is_array( $v ) ) {
				return self::$vocab = $v;
			}
		}
		$text = array();
		try {
			$db = Schema::conn();
			foreach ( array(
				'SELECT subject, keywords FROM subject WHERE active = 1',
				'SELECT title, alternate_title FROM title',
				'SELECT question, keywords FROM faq',
			) as $sql ) {
				foreach ( $db->query( $sql )->fetchAll( \PDO::FETCH_NUM ) as $r ) {
					$text[] = implode( ' ', array_map( 'strval', $r ) );
				}
			}
		} catch ( \Throwable $e ) {
			return self::$vocab = array();
		}
		$vocab = array();
		$all   = mb_strtolower( html_entity_decode( strip_tags( implode( ' ', $text ) ), ENT_QUOTES, 'UTF-8' ) );
		foreach ( preg_split( '/[^\p{L}]+/u', $all, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $w ) {
			if ( mb_strlen( $w ) >= 3 ) {
				$vocab[ $w ] = ( $vocab[ $w ] ?? 0 ) + 1;
			}
		}
		@file_put_contents( $file, json_encode( $vocab ), LOCK_EX );

		return self::$vocab = $vocab;
	}
}
