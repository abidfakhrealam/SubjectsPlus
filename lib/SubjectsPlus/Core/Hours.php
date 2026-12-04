<?php
namespace SubjectsPlus\Core;

/**
 * Opening hours (4.8.7): one line per weekday and a list of exceptions (holidays, short days), set under
 * Institution Settings → Opening hours. Works out "Open now · until 22:00" / "Closed · opens Monday 8:00" in the
 * site's time zone (Institution Settings → Time zone).
 *
 * A day: "08:00-22:00", "8-12, 13:00-17:00", "closed", or empty (not shown). Times past midnight: "20:00-02:00".
 * An exception: "2026-12-25 closed Christmas" or "2026-12-24 09:00-13:00 Christmas Eve".
 */
final class Hours {
	public const DAYS = array( 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday' );

	/**
	 * Parse a day. Returns null when invalid, array() for closed, or a list of [from, to] in minutes after midnight
	 * (to may be over 1440 for times past midnight).
	 */
	public static function parseDay( string $s ): ?array {
		$s = strtolower( trim( str_replace( array( '–', '—', ' to ' ), '-', $s ) ) );
		if ( $s === '' ) {
			return null;
		}
		if ( in_array( $s, array( 'closed', 'close', '-' ), true ) ) {
			return array();
		}
		$out = array();
		foreach ( preg_split( '/\s*[,;]\s*/', $s ) ?: array() as $part ) {
			if ( ! preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?\s*-\s*(\d{1,2})(?:[:.](\d{2}))?$/', $part, $m ) ) {
				return null;
			}
			$a = (int) $m[1] * 60 + (int) ( $m[2] ?? 0 );
			$b = (int) $m[3] * 60 + (int) ( $m[4] ?? 0 );
			if ( (int) $m[1] > 24 || (int) $m[3] > 24 || (int) ( $m[2] ?? 0 ) > 59 || (int) ( $m[4] ?? 0 ) > 59 || $a === $b ) {
				return null;
			}
			if ( $b < $a ) {
				$b += 1440; // past midnight
			}
			$out[] = array( $a, $b );
		}

		return $out;
	}

	/** The normal form of a day ("08:00–22:00, …", "closed" or ""), or null when invalid. */
	public static function normaliseDay( string $s ): ?string {
		if ( trim( $s ) === '' ) {
			return '';
		}
		$p = self::parseDay( $s );
		if ( $p === null ) {
			return null;
		}

		return $p === array() ? 'closed' : implode( ', ', array_map( fn( $r ) => self::hm( $r[0] ) . '-' . self::hm( $r[1] ), $p ) );
	}

	/** Exceptions: date => [ranges, note]. Invalid lines are listed in $bad. */
	public static function parseExceptions( string $text, array &$bad = array() ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
			$line = trim( $line );
			if ( $line === '' ) {
				continue;
			}
			if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})\s+(closed|[\d:.,;\s\-–]+?)(?:\s+(.*))?$/iu', $line, $m ) || ! strtotime( $m[1] ) ) {
				$bad[] = $line;
				continue;
			}
			$r = self::parseDay( $m[2] );
			if ( $r === null ) {
				$bad[] = $line;
				continue;
			}
			$out[ $m[1] ] = array( $r, trim( (string) ( $m[3] ?? '' ) ) );
		}

		return $out;
	}

	public static function hm( int $min ): string {
		if ( $min === 1440 ) {
			return '24:00'; // midnight at the end of the day
		}
		$min %= 1440;

		return sprintf( '%02d:%02d', intdiv( $min, 60 ), $min % 60 );
	}

	/** Is any weekday set? */
	public static function configured( ?array $s = null ): bool {
		$s = $s ?? Settings::all();
		foreach ( array_keys( self::DAYS ) as $d ) {
			if ( trim( (string) ( $s[ 'hours.' . $d ] ?? '' ) ) !== '' ) {
				return true;
			}
		}

		return false;
	}

	/** Ranges of one date (exceptions first), null when the day is not set. Also returns the exception's note. */
	public static function forDate( \DateTimeImmutable $date, ?array $s = null, ?string &$note = null ): ?array {
		$s   = $s ?? Settings::all();
		$exc = self::parseExceptions( (string) ( $s['hours.exceptions'] ?? '' ) );
		$key = $date->format( 'Y-m-d' );
		if ( isset( $exc[ $key ] ) ) {
			$note = $exc[ $key ][1];

			return $exc[ $key ][0];
		}
		$note = '';

		return self::parseDay( (string) ( $s[ 'hours.' . strtolower( $date->format( 'D' ) ) ] ?? '' ) );
	}

	/**
	 * Where things stand at $now: [open (bool), sentence, today's hours as text, note].
	 * null when no hours are set.
	 */
	public static function status( ?\DateTimeImmutable $now = null, ?array $s = null ): ?array {
		$s = $s ?? Settings::all();
		if ( ! self::configured( $s ) ) {
			return null;
		}
		$now   = $now ?? new \DateTimeImmutable( 'now', self::zone( $s ) );
		$today = $now->setTime( 0, 0 );
		$min   = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$note  = '';
		// still open from yesterday's late hours?
		$y = self::forDate( $today->modify( '-1 day' ), $s ) ?? array();
		foreach ( $y as $r ) {
			if ( $r[1] > 1440 && $min < $r[1] - 1440 ) {
				return array( true, sprintf( self::t( 'Open now · until %s' ), self::hm( $r[1] ) ), self::text( self::forDate( $today, $s, $note ) ), $note );
			}
		}
		$t = self::forDate( $today, $s, $note );
		foreach ( $t ?? array() as $r ) {
			if ( $min >= $r[0] && $min < $r[1] ) {
				return array( true, sprintf( self::t( 'Open now · until %s' ), self::hm( $r[1] ) ), self::text( $t ), $note );
			}
		}
		// next opening, today or within a week
		foreach ( $t ?? array() as $r ) {
			if ( $r[0] > $min ) {
				return array( false, sprintf( self::t( 'Closed now · opens at %s' ), self::hm( $r[0] ) ), self::text( $t ), $note );
			}
		}
		for ( $i = 1; $i <= 7; $i++ ) {
			$d = $today->modify( "+$i day" );
			$r = self::forDate( $d, $s );
			if ( $r ) {
				$when = $i === 1 ? self::t( 'tomorrow' ) : self::t( self::DAYS[ strtolower( $d->format( 'D' ) ) ] );

				return array( false, sprintf( self::t( 'Closed now · opens %1$s at %2$s' ), $when, self::hm( $r[0][0] ) ), self::text( $t ), $note );
			}
		}

		return array( false, self::t( 'Closed' ), self::text( $t ), $note );
	}

	/** The week from today: [label, text, note] for seven days. */
	public static function week( ?\DateTimeImmutable $now = null, ?array $s = null ): array {
		$s     = $s ?? Settings::all();
		$today = ( $now ?? new \DateTimeImmutable( 'now', self::zone( $s ) ) )->setTime( 0, 0 );
		$out   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d     = $today->modify( "+$i day" );
			$note  = '';
			$r     = self::forDate( $d, $s, $note );
			$out[] = array( $i === 0 ? self::t( 'Today' ) : self::t( self::DAYS[ strtolower( $d->format( 'D' ) ) ] ), self::text( $r ), $note, $d->format( 'Y-m-d' ) );
		}

		return $out;
	}

	public static function text( ?array $ranges ): string {
		if ( $ranges === null ) {
			return '—';
		}
		if ( $ranges === array() ) {
			return self::t( 'Closed' );
		}

		return implode( ', ', array_map( fn( $r ) => self::hm( $r[0] ) . '–' . self::hm( $r[1] ), $ranges ) );
	}

	private static function zone( array $s ): \DateTimeZone {
		$z = (string) ( $s['institution.timezone'] ?? '' );
		try {
			return new \DateTimeZone( $z !== '' ? $z : date_default_timezone_get() );
		} catch ( \Exception $e ) {
			return new \DateTimeZone( 'UTC' );
		}
	}

	/** Translate if the site's translation function is loaded. */
	private static function t( string $s ): string {
		return function_exists( 'sp__' ) ? sp__( $s ) : $s;
	}
}
