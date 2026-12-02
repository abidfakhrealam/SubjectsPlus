<?php
namespace SubjectsPlus\Core;

/**
 * Events: library workshops, talks, exhibitions, classes. Stored in sp_event; recurring events
 * keep one row with a rule (weekly / monthly until a date) that is expanded into occurrences when
 * read. Deleting moves an event to the recycle bin (deleted_at); restore or purge from there.
 *
 * Visibility rule for the public site: status "published", not deleted, and publish_at empty or
 * in the past. Status "cancelled" stays visible with the cancellation note (people need to know).
 */
final class Events {
	public const STATUSES       = array( 'draft' => 'Draft', 'published' => 'Published', 'cancelled' => 'Cancelled' );
	public const LOCATION_TYPES = array( 'physical' => 'In person', 'online' => 'Online', 'hybrid' => 'In person and online' );
	public const RECURRENCE     = array( 'none' => 'Does not repeat', 'weekly' => 'Every week', 'monthly' => 'Every month (same day)' );
	private const MAX_OCCURRENCES = 104;

	private static function pdo(): \PDO {
		$p = Db::pdo();
		if ( ! $p ) {
			throw new \RuntimeException( 'No database connection' );
		}

		return $p;
	}

	public static function ready(): bool {
		return Db::hasTable( 'sp_event' );
	}

	/** Validate form input. Returns [clean row, errors by field]. */
	public static function validate( array $in ): array {
		$e   = array();
		$txt = function ( $k, $max, $required = false ) use ( $in, &$e ) {
			$v = trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', strip_tags( (string) ( $in[ $k ] ?? '' ) ) ) );
			if ( $required && $v === '' ) {
				$e[ $k ] = 'Required.';
			} elseif ( mb_strlen( $v ) > $max ) {
				$e[ $k ] = "At most $max characters.";
			}

			return $v;
		};
		$url = function ( $k ) use ( $in, &$e ) {
			$v = trim( (string) ( $in[ $k ] ?? '' ) );
			if ( $v !== '' && ( ! preg_match( '#^https?://#i', $v ) || ! Settings::validUrl( $v ) || strlen( $v ) > 1000 ) ) {
				$e[ $k ] = 'Use a full https:// address.';
			}

			return $v;
		};
		$dt = function ( $k, $required ) use ( $in, &$e ) {
			$v = trim( (string) ( $in[ $k ] ?? '' ) );
			if ( $v === '' ) {
				if ( $required ) {
					$e[ $k ] = 'Required.';
				}
				return null;
			}
			$d = \DateTime::createFromFormat( 'Y-m-d\TH:i', $v ) ?: \DateTime::createFromFormat( 'Y-m-d H:i:s', $v ) ?: \DateTime::createFromFormat( 'Y-m-d', $v );
			if ( ! $d ) {
				$e[ $k ] = 'Enter a date and time.';
				return null;
			}
			if ( strlen( $v ) === 10 ) {
				$d->setTime( 0, 0 );
			}

			return $d->format( 'Y-m-d H:i:s' );
		};
		$r = array(
			'title'             => $txt( 'title', 200, true ),
			'summary'           => $txt( 'summary', 500 ),
			'description'       => Html::sanitizeLimited( (string) ( $in['description'] ?? '' ) ),
			'starts_at'         => $dt( 'starts_at', true ),
			'ends_at'           => $dt( 'ends_at', false ),
			'all_day'           => ! empty( $in['all_day'] ) ? 1 : 0,
			'location_type'     => array_key_exists( $in['location_type'] ?? '', self::LOCATION_TYPES ) ? $in['location_type'] : 'physical',
			'location_name'     => $txt( 'location_name', 200 ),
			'location_address'  => $txt( 'location_address', 500 ),
			'online_url'        => $url( 'online_url' ),
			'registration_url'  => $url( 'registration_url' ),
			'speakers'          => $txt( 'speakers', 1000 ),
			'capacity'          => ( isset( $in['capacity'] ) && $in['capacity'] !== '' ) ? max( 0, (int) $in['capacity'] ) : null,
			'status'            => array_key_exists( $in['status'] ?? '', self::STATUSES ) ? $in['status'] : 'draft',
			'publish_at'        => $dt( 'publish_at', false ),
			'recurrence'        => array_key_exists( $in['recurrence'] ?? '', self::RECURRENCE ) ? $in['recurrence'] : 'none',
			'recurrence_until'  => null,
			'cancellation_note' => $txt( 'cancellation_note', 500 ),
			'category_id'       => ( isset( $in['category_id'] ) && (int) $in['category_id'] > 0 ) ? (int) $in['category_id'] : null,
		);
		if ( mb_strlen( (string) ( $in['description'] ?? '' ) ) > 20000 ) {
			$e['description'] = 'At most 20,000 characters.';
		}
		if ( $r['starts_at'] && $r['ends_at'] && $r['ends_at'] < $r['starts_at'] ) {
			$e['ends_at'] = 'The end must be after the start.';
		}
		if ( $r['recurrence'] !== 'none' ) {
			$until = $dt( 'recurrence_until', true );
			if ( $until && $r['starts_at'] && $until < $r['starts_at'] ) {
				$e['recurrence_until'] = 'The last date must be after the first event.';
			}
			$r['recurrence_until'] = $until ? substr( $until, 0, 10 ) : null;
		}
		if ( in_array( $r['location_type'], array( 'online', 'hybrid' ), true ) && $r['online_url'] === '' && $r['registration_url'] === '' ) {
			$e['online_url'] = 'Give the online meeting address or a registration link.';
		}
		if ( $r['status'] === 'cancelled' && $r['cancellation_note'] === '' ) {
			$r['cancellation_note'] = 'This event has been cancelled.';
		}

		return array( $r, $e );
	}

	public static function slugify( string $title, int $excludeId = 0 ): string {
		$base = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $title ) ?: $title ) ), '-' );
		$base = substr( $base !== '' ? $base : 'event', 0, 180 );
		$slug = $base;
		$st   = self::pdo()->prepare( 'SELECT COUNT(*) FROM sp_event WHERE slug = ? AND event_id <> ?' );
		for ( $i = 2; $i < 500; $i++ ) {
			$st->execute( array( $slug, $excludeId ) );
			if ( ! (int) $st->fetchColumn() ) {
				return $slug;
			}
			$slug = $base . '-' . $i;
		}

		return $base . '-' . bin2hex( random_bytes( 3 ) );
	}

	/** Insert or update. Returns the event id. */
	public static function save( array $clean, int $id, int $staffId ): int {
		$cols = array_keys( $clean );
		if ( $id > 0 ) {
			$set = implode( ', ', array_map( fn( $c ) => "`$c` = :$c", $cols ) );
			$st  = self::pdo()->prepare( "UPDATE sp_event SET $set, updated_by = :by, updated_at = NOW() WHERE event_id = :id AND deleted_at IS NULL" );
			$st->execute( $clean + array( 'by' => $staffId ?: null, 'id' => $id ) );

			return $id;
		}
		$clean['slug'] = self::slugify( $clean['title'] );
		$cols          = array_keys( $clean );
		$st            = self::pdo()->prepare( 'INSERT INTO sp_event (`' . implode( '`, `', $cols ) . '`, created_by, updated_by, created_at, updated_at) VALUES (:'
			. implode( ', :', $cols ) . ', :by, :by2, NOW(), NOW())' );
		$st->execute( $clean + array( 'by' => $staffId ?: null, 'by2' => $staffId ?: null ) );

		return (int) self::pdo()->lastInsertId();
	}

	public static function get( int $id, bool $includeDeleted = false ): ?array {
		$st = self::pdo()->prepare( 'SELECT e.*, c.name AS category FROM sp_event e LEFT JOIN sp_event_category c ON c.category_id = e.category_id WHERE e.event_id = ?' . ( $includeDeleted ? '' : ' AND e.deleted_at IS NULL' ) );
		$st->execute( array( $id ) );

		return $st->fetch() ?: null;
	}

	/** A published, visible event by its address name (public detail page). */
	public static function publicBySlug( string $slug ): ?array {
		$st = self::pdo()->prepare( 'SELECT e.*, c.name AS category FROM sp_event e LEFT JOIN sp_event_category c ON c.category_id = e.category_id
			WHERE e.slug = ? AND ' . self::publicWhere() );
		$st->execute( array( $slug ) );

		return $st->fetch() ?: null;
	}

	private static function publicWhere(): string {
		return "e.deleted_at IS NULL AND e.status IN ('published','cancelled') AND (e.publish_at IS NULL OR e.publish_at <= NOW())";
	}

	/** Staff list with filters and paging: [rows, total]. */
	public static function adminList( array $f, int $page, int $per = 25 ): array {
		$w = array( 'e.deleted_at IS NULL' );
		$p = array();
		if ( ! empty( $f['q'] ) ) {
			$w[] = '(e.title LIKE ? OR e.summary LIKE ? OR e.speakers LIKE ?)';
			$q   = '%' . str_replace( array( '\\', '%', '_' ), array( '\\\\', '\\%', '\\_' ), (string) $f['q'] ) . '%';
			array_push( $p, $q, $q, $q );
		}
		if ( ! empty( $f['status'] ) && isset( self::STATUSES[ $f['status'] ] ) ) {
			$w[] = 'e.status = ?';
			$p[] = $f['status'];
		}
		if ( ( $f['when'] ?? '' ) === 'past' ) {
			$w[] = 'COALESCE(e.recurrence_until, DATE(COALESCE(e.ends_at, e.starts_at))) < CURDATE()';
		} elseif ( ( $f['when'] ?? '' ) === 'upcoming' ) {
			$w[] = 'COALESCE(e.recurrence_until, DATE(COALESCE(e.ends_at, e.starts_at))) >= CURDATE()';
		}
		$where = implode( ' AND ', $w );
		$st    = self::pdo()->prepare( "SELECT COUNT(*) FROM sp_event e WHERE $where" );
		$st->execute( $p );
		$total = (int) $st->fetchColumn();
		$off   = max( 0, ( $page - 1 ) * $per );
		$st    = self::pdo()->prepare( "SELECT e.*, c.name AS category FROM sp_event e LEFT JOIN sp_event_category c ON c.category_id = e.category_id WHERE $where ORDER BY e.starts_at DESC LIMIT $per OFFSET $off" );
		$st->execute( $p );

		return array( $st->fetchAll(), $total );
	}

	/** Occurrences of one event between two dates (recurring events expanded). */
	public static function occurrences( array $ev, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$start = new \DateTimeImmutable( $ev['starts_at'] );
		$len   = $ev['ends_at'] ? ( new \DateTimeImmutable( $ev['ends_at'] ) )->getTimestamp() - $start->getTimestamp() : 0;
		$until = $ev['recurrence'] !== 'none' && $ev['recurrence_until'] ? new \DateTimeImmutable( $ev['recurrence_until'] . ' 23:59:59' ) : $start;
		$step  = $ev['recurrence'] === 'weekly' ? new \DateInterval( 'P1W' ) : ( $ev['recurrence'] === 'monthly' ? new \DateInterval( 'P1M' ) : null );
		$out   = array();
		$month = 0; // monthly: offset in months from the first occurrence
		for ( $i = 0, $s = $start; $i < self::MAX_OCCURRENCES && $s <= $until && $s <= $to; $i++ ) {
			$end = $s->modify( '+' . $len . ' seconds' );
			if ( $end >= $from ) {
				$out[] = $ev + array( 'occurs_at' => $s->format( 'Y-m-d H:i:s' ), 'occurs_until' => $len ? $end->format( 'Y-m-d H:i:s' ) : null );
			}
			if ( ! $step ) {
				break;
			}
			if ( $ev['recurrence'] === 'monthly' ) {
				// keep the original day of month; skip months without it (e.g. the 31st)
				list( $s, $month ) = self::nextMonthly( $start, $month );
				if ( ! $s ) {
					break;
				}
			} else {
				$s = $s->add( $step );
			}
		}

		return $out;
	}

	/** The next month after offset $after that has the start's day of month: [date or null, its offset]. */
	private static function nextMonthly( \DateTimeImmutable $start, int $after ): array {
		for ( $k = $after + 1; $k <= $after + 12; $k++ ) {
			$y = (int) $start->format( 'Y' ) + intdiv( (int) $start->format( 'n' ) - 1 + $k, 12 );
			$m = ( (int) $start->format( 'n' ) - 1 + $k ) % 12 + 1;
			if ( checkdate( $m, (int) $start->format( 'j' ), $y ) ) {
				return array( $start->setDate( $y, $m, (int) $start->format( 'j' ) ), $k );
			}
		}

		return array( null, $after );
	}

	/**
	 * Public occurrences between two dates, filtered, sorted by time. Filters: q, category (slug),
	 * type (location type). Returns at most $limit items.
	 */
	public static function publicOccurrences( \DateTimeImmutable $from, \DateTimeImmutable $to, array $f = array(), int $limit = 500 ): array {
		$w = array( self::publicWhere(), 'e.starts_at <= ?', 'COALESCE(e.recurrence_until, DATE(COALESCE(e.ends_at, e.starts_at))) >= ?' );
		$p = array( $to->format( 'Y-m-d H:i:s' ), $from->format( 'Y-m-d' ) );
		if ( ! empty( $f['q'] ) ) {
			$w[] = '(e.title LIKE ? OR e.summary LIKE ? OR e.speakers LIKE ? OR e.location_name LIKE ?)';
			$q   = '%' . str_replace( array( '\\', '%', '_' ), array( '\\\\', '\\%', '\\_' ), (string) $f['q'] ) . '%';
			array_push( $p, $q, $q, $q, $q );
		}
		if ( ! empty( $f['category'] ) ) {
			$w[] = 'c.slug = ?';
			$p[] = (string) $f['category'];
		}
		if ( ! empty( $f['type'] ) && isset( self::LOCATION_TYPES[ $f['type'] ] ) ) {
			$w[] = 'e.location_type = ?';
			$p[] = $f['type'];
		}
		$st = self::pdo()->prepare( 'SELECT e.*, c.name AS category, c.slug AS category_slug FROM sp_event e LEFT JOIN sp_event_category c ON c.category_id = e.category_id WHERE '
			. implode( ' AND ', $w ) . ' ORDER BY e.starts_at LIMIT 1000' );
		$st->execute( $p );
		$out = array();
		foreach ( $st->fetchAll() as $ev ) {
			foreach ( self::occurrences( $ev, $from, $to ) as $o ) {
				$out[] = $o;
			}
		}
		usort( $out, fn( $a, $b ) => strcmp( $a['occurs_at'], $b['occurs_at'] ) );

		return array_slice( $out, 0, $limit );
	}

	public static function categories(): array {
		return self::pdo()->query( 'SELECT category_id, name, slug FROM sp_event_category ORDER BY name' )->fetchAll();
	}

	public static function addCategory( string $name ): string {
		$name = trim( strip_tags( $name ) );
		if ( $name === '' || mb_strlen( $name ) > 100 ) {
			return 'Give a category name (max 100 characters).';
		}
		$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $name ) ?: $name ) ), '-' ) ?: 'category';
		try {
			self::pdo()->prepare( 'INSERT INTO sp_event_category (name, slug) VALUES (?, ?)' )->execute( array( $name, $slug ) );
		} catch ( \PDOException $e ) {
			return 'That category already exists.';
		}

		return '';
	}

	/** Move to the recycle bin. */
	public static function softDelete( int $id, int $staffId ): bool {
		$st = self::pdo()->prepare( 'UPDATE sp_event SET deleted_at = NOW(), deleted_by = ? WHERE event_id = ? AND deleted_at IS NULL' );
		$st->execute( array( $staffId ?: null, $id ) );

		return $st->rowCount() > 0;
	}

	// ---------------------------------------------------------------- iCalendar (RFC 5545)
	private static function icsText( string $s ): string {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '' ), $s );
	}

	private static function icsFold( string $line ): string {
		// RFC 5545 3.1: at most 75 octets per line; continuation lines start with a space, so they carry 74
		$out = '';
		$max = 75;
		while ( strlen( $line ) > $max ) {
			$cut = $max;
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				$cut--; // never split a UTF-8 character
			}
			$out .= substr( $line, 0, $cut ) . "\r\n ";
			$line = substr( $line, $cut );
			$max  = 74;
		}

		return $out . $line . "\r\n";
	}

	/** iCalendar document for these events (one VEVENT per event; recurrence as RRULE). */
	public static function ics( array $events, string $baseUrl, string $calName ): string {
		$host = parse_url( $baseUrl, PHP_URL_HOST ) ?: 'subjectsplus.local';
		$tz   = new \DateTimeZone( date_default_timezone_get() );
		$utc  = new \DateTimeZone( 'UTC' );
		$fmt  = fn( $d ) => ( new \DateTimeImmutable( $d, $tz ) )->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		$out  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//SubjectsPlus//Events " . Version::current() . "//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n" . self::icsFold( 'X-WR-CALNAME:' . self::icsText( $calName ) );
		$seen = array();
		foreach ( $events as $e ) {
			if ( isset( $seen[ $e['event_id'] ] ) ) {
				continue;
			}
			$seen[ $e['event_id'] ] = true;
			$lines                  = array( 'BEGIN:VEVENT', 'UID:event-' . (int) $e['event_id'] . '@' . $host, 'DTSTAMP:' . $fmt( $e['updated_at'] ) );
			if ( $e['all_day'] ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . substr( str_replace( '-', '', $e['starts_at'] ), 0, 8 );
				$endDay  = ( new \DateTimeImmutable( $e['ends_at'] ?: $e['starts_at'] ) )->modify( '+1 day' )->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $endDay;
			} else {
				$lines[] = 'DTSTART:' . $fmt( $e['starts_at'] );
				$lines[] = 'DTEND:' . $fmt( $e['ends_at'] ?: ( new \DateTimeImmutable( $e['starts_at'] ) )->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ) );
			}
			if ( $e['recurrence'] !== 'none' && $e['recurrence_until'] ) {
				$lines[] = 'RRULE:FREQ=' . strtoupper( $e['recurrence'] ) . ';UNTIL=' . str_replace( '-', '', $e['recurrence_until'] ) . 'T235959Z';
			}
			$lines[] = 'SUMMARY:' . self::icsText( ( $e['status'] === 'cancelled' ? 'CANCELLED: ' : '' ) . $e['title'] );
			$desc    = trim( $e['summary'] . "\n\n" . html_entity_decode( strip_tags( str_replace( array( '</p>', '<br>', '<br />' ), "\n", (string) $e['description'] ) ), ENT_QUOTES, 'UTF-8' ) );
			if ( $desc !== '' ) {
				$lines[] = 'DESCRIPTION:' . self::icsText( $desc );
			}
			$loc = trim( $e['location_name'] . ( $e['location_address'] !== '' ? ', ' . $e['location_address'] : '' ) );
			if ( $loc === '' && $e['online_url'] !== '' ) {
				$loc = $e['online_url'];
			}
			if ( $loc !== '' ) {
				$lines[] = 'LOCATION:' . self::icsText( $loc );
			}
			$lines[] = 'URL:' . rtrim( $baseUrl, '/' ) . '/subjects/event.php?e=' . rawurlencode( $e['slug'] );
			$lines[] = 'STATUS:' . ( $e['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED' );
			if ( ! empty( $e['category'] ) ) {
				$lines[] = 'CATEGORIES:' . self::icsText( $e['category'] );
			}
			$lines[] = 'END:VEVENT';
			foreach ( $lines as $l ) {
				$out .= self::icsFold( $l );
			}
		}

		return $out . "END:VCALENDAR\r\n";
	}
}
