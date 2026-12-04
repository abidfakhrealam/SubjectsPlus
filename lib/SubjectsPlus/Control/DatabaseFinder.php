<?php
namespace SubjectsPlus\Control;

use PDO;

/**
 * Databases A–Z with filters (4.8.4): the records shown on the public A–Z list, filtered by subject, type
 * of content, access, features, publisher, first letter, trial and a text search, with the number of
 * matches beside every filter value (each count leaves out that filter's own choice, so choosing one
 * value never hides the others).
 *
 * Sites keep a few hundred to a few thousand records, so the displayable records are read once per
 * request and filtered in PHP; nothing here writes to the database.
 */
final class DatabaseFinder {
	public const PER_PAGE = 25;

	/** @var array<int, array>|null */
	private static $records = null;

	/** Clean filters from a request (GET); unknown or malformed values are dropped. */
	public static function filters( array $in ): array {
		$ints = function ( $v ) {
			$out = array();
			foreach ( (array) $v as $x ) {
				if ( is_scalar( $x ) && ctype_digit( (string) $x ) && (int) $x > 0 ) {
					$out[] = (int) $x;
				}
			}

			return array_values( array_unique( $out ) );
		};
		$str  = fn( $v, $max ) => is_string( $v ) ? mb_substr( trim( $v ), 0, $max ) : '';
		$tags = array();
		foreach ( (array) ( $in['feature'] ?? array() ) as $t ) {
			if ( is_string( $t ) && isset( self::features()[ $t ] ) ) {
				$tags[] = $t;
			}
		}
		$az   = strtoupper( $str( $in['az'] ?? '', 3 ) );
		$sort = $str( $in['sort'] ?? '', 10 );

		return array(
			'q'       => $str( $in['q'] ?? '', 100 ),
			'subject' => $ints( $in['subject'] ?? array() ),
			'type'    => $ints( $in['type'] ?? array() ),
			'access'  => $ints( $in['access'] ?? array() ),
			'feature' => array_values( array_unique( $tags ) ),
			'vendor'  => $str( $in['vendor'] ?? '', 255 ),
			'az'      => preg_match( '/^([A-Z]|0-9)$/', $az ) ? $az : '',
			'trial'   => ! empty( $in['trial'] ),
			'sort'    => in_array( $sort, array( 'title', 'new' ), true ) ? $sort : 'title',
			'page'    => max( 1, (int) ( is_scalar( $in['page'] ?? null ) ? $in['page'] : 1 ) ),
		);
	}

	/** Record tags that are offered as features (config.php $all_ctags), with readable names. */
	public static function features(): array {
		$names = array( 'full_text' => 'Full text', 'openurl' => 'Find-it link (OpenURL)', 'images' => 'Images', 'video' => 'Video',
			'audio' => 'Audio', 'Mobile_Enabled' => 'Mobile friendly', 'New_Databases' => 'New' );
		$out   = array();
		foreach ( (array) ( $GLOBALS['all_ctags'] ?? array_keys( $names ) ) as $t ) {
			if ( is_string( $t ) && $t !== '' ) {
				$out[ $t ] = $names[ $t ] ?? ucfirst( str_replace( '_', ' ', $t ) );
			}
		}

		return $out;
	}

	/** Every record the public A–Z list shows, with its subjects, types, access and tags. */
	/**
	 * Every record shown on the A–Z list, with its subjects, types and best bets. Kept for
	 * $sp_finder_cache_seconds (default 60; 0 = off) in assets/cache/, and cleared when a record is saved,
	 * so the Databases page does not read the whole catalogue on every visit (4.8.5).
	 */
	public static function records(): array {
		if ( self::$records !== null ) {
			return self::$records;
		}
		$ttl  = (int) ( $GLOBALS['sp_finder_cache_seconds'] ?? 60 );
		$file = self::cacheFile();
		$fp   = $ttl > 0 ? self::fingerprint() : '';
		if ( $ttl > 0 && is_file( $file ) && time() - (int) @filemtime( $file ) < $ttl ) {
			$c = json_decode( (string) @file_get_contents( $file ), true );
			if ( is_array( $c ) && ( $c['day'] ?? '' ) === date( 'Y-m-d' ) && ( $c['fp'] ?? '' ) === $fp && is_array( $c['records'] ?? null ) ) {
				$out = array();
				foreach ( $c['records'] as $r ) { // JSON turns integer keys of subjects/types into strings; that is fine for lookups
					$out[ (int) $r['id'] ] = $r;
				}

				return self::$records = $out;
			}
		}
		$out = self::load();
		if ( $ttl > 0 ) {
			$dir = dirname( $file );
			if ( ( is_dir( $dir ) || @mkdir( $dir, 0755, true ) ) && is_writable( $dir ) ) {
				$tmp = $file . '.' . bin2hex( random_bytes( 4 ) );
				if ( @file_put_contents( $tmp, (string) json_encode( array( 'day' => date( 'Y-m-d' ), 'fp' => $fp, 'records' => array_values( $out ) ) ) ) !== false ) {
					@rename( $tmp, $file );
				}
			}
		}

		return self::$records = $out;
	}

	public static function cacheFile(): string {
		return dirname( __DIR__, 3 ) . '/assets/cache/sp-finder-' . substr( hash( 'sha256', (string) ( $GLOBALS['salt'] ?? '' ) . '|' . __DIR__ ), 0, 16 ) . '.json';
	}

	/**
	 * A cheap summary of the records and their locations (4.8.6): the cache is used only while it matches, so a
	 * record, location or main link added outside the record editor (an import, a script) shows at once.
	 */
	private static function fingerprint(): string {
		try {
			$primary = Schema::hasColumn( 'title', 'primary_location_id' ) ? 'COALESCE(SUM(primary_location_id), 0)' : '0';
			$r       = ( new Querier() )->getConnection()->query( "SELECT (SELECT COUNT(*) FROM location_title), (SELECT COALESCE(MAX(location_id), 0) FROM location_title),
				(SELECT COUNT(*) FROM title), (SELECT COALESCE(MAX(title_id), 0) FROM title), (SELECT $primary FROM title)" )->fetch( PDO::FETCH_NUM );

			return implode( '.', array_map( 'strval', (array) $r ) );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/** Forget the cached records (a record, its location or its subjects changed). */
	public static function clearCache(): void {
		self::$records = null;
		@unlink( self::cacheFile() );
	}

	private static function load(): array {
		$db      = ( new Querier() )->getConnection();
		$out     = array();
		$primary = Schema::hasColumn( 'title', 'primary_location_id' ) ? 't.primary_location_id' : 'NULL';
		$st      = $db->query( "SELECT t.title_id, t.title, t.alternate_title, t.pre, t.description, t.vendor, $primary AS primary_location,
				l.location, l.format, f.format AS format_name, l.call_number, l.access_restrictions, r.restrictions, l.ctags, l.display_note, l.helpguide,
				l.trial_start, l.trial_end, l.location_id
			FROM title t
			JOIN location_title lt ON lt.title_id = t.title_id
			JOIN location l ON l.location_id = lt.location_id
			LEFT JOIN restrictions r ON r.restrictions_id = l.access_restrictions
			LEFT JOIN format f ON f.format_id = l.format
			WHERE t.title <> '' AND l.eres_display = 'Y'
			ORDER BY t.title_id, l.location_id" );
		$today = date( 'Y-m-d' );
		// 4.8.6: every location of a record that is on the A–Z list; the main one (title.primary_location_id, else the first)
		// gives the record's link, access, tags and note, the others are listed as "Also available"
		$locs = array();
		$meta = array();
		foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $r ) {
			$id            = (int) $r['title_id'];
			$meta[ $id ]   = $meta[ $id ] ?? $r;
			$locs[ $id ][] = array(
				'id'          => (int) $r['location_id'],
				'url'         => (string) $r['location'],
				'format'      => (int) $r['format'],
				'format_name' => (string) $r['format_name'],
				'call_number' => trim( (string) $r['call_number'] ),
				'access'      => (int) $r['access_restrictions'],
				'access_name' => (string) $r['restrictions'],
				'tags'        => array_values( array_filter( array_map( 'trim', explode( '|', (string) $r['ctags'] ) ) ) ),
				'note'        => (string) $r['display_note'],
				'help'        => (string) $r['helpguide'],
				'trial'       => $r['trial_start'] && $r['trial_end'] && $r['trial_start'] <= $today && $today <= $r['trial_end'],
			);
		}
		foreach ( $meta as $id => $r ) {
			$all  = $locs[ $id ];
			$main = 0;
			foreach ( $all as $i => $l ) {
				if ( $l['id'] === (int) $r['primary_location'] ) {
					$main = $i;
				}
			}
			$m          = $all[ $main ];
			$others     = array_values( array_filter( $all, fn( $l ) => $l['id'] !== $m['id'] ) );
			$title      = trim( (string) $r['title'] );
			$out[ $id ] = array(
				'id'          => $id,
				'title'       => $title,
				'alt'         => (string) $r['alternate_title'],
				'pre'         => (string) $r['pre'],
				'description' => (string) $r['description'],
				'vendor'      => trim( (string) $r['vendor'] ),
				'url'         => $m['url'],
				'access'      => $m['access'],
				'access_name' => $m['access_name'],
				'tags'        => array_values( array_unique( array_merge( ...array_map( fn( $l ) => $l['tags'], $all ) ) ) ),
				'note'        => $m['note'],
				'help'        => $m['help'],
				'trial'       => (bool) array_filter( $all, fn( $l ) => $l['trial'] ),
				'letter'      => self::letter( $title ),
				'locations'   => $others,
				'subjects'    => array(),
				'types'       => array(),
				'best'        => array(),
			);
		}
		if ( $out ) {
			$best = Schema::hasColumn( 'rank', 'best_bet' ) ? 'rk.best_bet' : '0';
			$st   = $db->query( "SELECT rk.title_id, rk.subject_id, s.subject, rk.source_id, so.source, $best AS best
				FROM `rank` rk
				JOIN subject s ON s.subject_id = rk.subject_id AND s.active = 1
				LEFT JOIN source so ON so.source_id = rk.source_id
				WHERE rk.dbbysub_active = 1" );
			foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $r ) {
				$id = (int) $r['title_id'];
				if ( ! isset( $out[ $id ] ) ) {
					continue;
				}
				$out[ $id ]['subjects'][ (int) $r['subject_id'] ] = (string) $r['subject'];
				if ( $r['source_id'] !== null && $r['source'] !== null ) {
					$out[ $id ]['types'][ (int) $r['source_id'] ] = (string) $r['source'];
				}
				if ( (int) $r['best'] === 1 ) {
					$out[ $id ]['best'][] = (int) $r['subject_id'];
				}
			}
		}
		uasort( $out, fn( $a, $b ) => strcasecmp( $a['title'], $b['title'] ) );

		return $out;
	}

	/** Access restriction ids of a record: its main location and the others. */
	private static function accessIds( array $r ): array {
		return array_merge( array( (int) $r['access'] ), array_map( fn( $l ) => (int) $l['access'], $r['locations'] ?? array() ) );
	}

	/**
	 * A short label for a location of a record with several (4.8.6): "Print · Call number QA76 · Sign in". The
	 * display note is shown beside it by the page.
	 */
	public static function locationLabel( array $l ): string {
		$parts = array();
		if ( $l['format_name'] !== '' ) {
			$parts[] = $l['format_name'];
		}
		// a print location keeps its call number in the location field ("Location (Enter Call Number)")
		$call = $l['call_number'] !== '' ? $l['call_number'] : ( $l['url'] !== '' && ! preg_match( '#^https?://#i', html_entity_decode( $l['url'], ENT_QUOTES, 'UTF-8' ) ) ? $l['url'] : '' );
		if ( $call !== '' ) {
			$parts[] = sprintf( sp__( 'Call number %s' ), html_entity_decode( $call, ENT_QUOTES, 'UTF-8' ) );
		}
		if ( $l['access_name'] !== '' ) {
			$parts[] = sp__( self::accessLabel( $l['access'], $l['access_name'] ) );
		}

		return implode( ' · ', $parts );
	}

	/** One record with all its displayed locations, for the details page (record.php?id=…&view=details). */
	public static function record( int $id ): ?array {
		return self::records()[ $id ] ?? null;
	}

	public static function letter( string $title ): string {
		$c = strtoupper( (string) mb_substr( ltrim( $title ), 0, 1 ) );
		if ( $c !== '' && ctype_digit( $c ) ) {
			return '0-9';
		}
		$c = strtoupper( (string) iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $c ) );

		return preg_match( '/^[A-Z]$/', $c ) ? $c : '0-9';
	}

	/** Does a record pass the filters, leaving out the filter named $skip? */
	private static function passes( array $r, array $f, string $skip = '' ): bool {
		if ( $skip !== 'subject' && $f['subject'] && ! array_intersect( $f['subject'], array_keys( $r['subjects'] ) ) ) {
			return false;
		}
		if ( $skip !== 'type' && $f['type'] && ! array_intersect( $f['type'], array_keys( $r['types'] ) ) ) {
			return false;
		}
		if ( $skip !== 'access' && $f['access'] && ! array_intersect( self::accessIds( $r ), $f['access'] ) ) {
			return false; // 4.8.6: any of the record's locations
		}
		if ( $skip !== 'feature' && $f['feature'] && array_diff( $f['feature'], $r['tags'] ) ) {
			return false; // features: all of the chosen ones
		}
		if ( $skip !== 'vendor' && $f['vendor'] !== '' && strcasecmp( $r['vendor'], $f['vendor'] ) !== 0 ) {
			return false;
		}
		if ( $skip !== 'az' && $f['az'] !== '' && $r['letter'] !== $f['az'] ) {
			return false;
		}
		if ( $skip !== 'trial' && $f['trial'] && ! $r['trial'] ) {
			return false;
		}
		if ( $f['q'] !== '' ) {
			$hay = $r['title'] . ' ' . $r['alt'] . ' ' . strip_tags( $r['description'] ) . ' ' . $r['vendor'] . ' ' . implode( ' ', $r['subjects'] );
			foreach ( preg_split( '/\s+/', $f['q'] ) as $word ) {
				if ( $word !== '' && mb_stripos( $hay, $word ) === false ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Run the filters. Returns total, the page of items, facet values with counts, best bets for a single
	 * chosen subject, the letters that have matches, and the number of pages.
	 */
	public static function find( array $f ): array {
		$all  = self::records();
		$hits = array_values( array_filter( $all, fn( $r ) => self::passes( $r, $f ) ) );
		if ( $f['sort'] === 'new' ) {
			usort( $hits, fn( $a, $b ) => ( (int) in_array( 'New_Databases', $b['tags'], true ) <=> (int) in_array( 'New_Databases', $a['tags'], true ) ) ?: $b['id'] <=> $a['id'] );
		}
		$facets = array( 'subject' => array(), 'type' => array(), 'access' => array(), 'feature' => array(), 'vendor' => array(), 'az' => array(), 'trial' => 0 );
		foreach ( $all as $r ) {
			if ( self::passes( $r, $f, 'subject' ) ) {
				foreach ( $r['subjects'] as $id => $name ) {
					$facets['subject'][ $id ] = array( $name, ( $facets['subject'][ $id ][1] ?? 0 ) + 1 );
				}
			}
			if ( self::passes( $r, $f, 'type' ) ) {
				foreach ( $r['types'] as $id => $name ) {
					$facets['type'][ $id ] = array( $name, ( $facets['type'][ $id ][1] ?? 0 ) + 1 );
				}
			}
			if ( self::passes( $r, $f, 'access' ) ) {
				$names = array( $r['access'] => $r['access_name'] );
				foreach ( $r['locations'] ?? array() as $l ) {
					$names[ $l['access'] ] = $l['access_name'];
				}
				foreach ( $names as $aid => $aname ) {
					if ( $aname !== '' ) {
						$facets['access'][ $aid ] = array( self::accessLabel( (int) $aid, $aname ), ( $facets['access'][ $aid ][1] ?? 0 ) + 1 );
					}
				}
			}
			if ( self::passes( $r, $f, 'feature' ) ) {
				foreach ( $r['tags'] as $t ) {
					if ( isset( self::features()[ $t ] ) ) {
						$facets['feature'][ $t ] = array( self::features()[ $t ], ( $facets['feature'][ $t ][1] ?? 0 ) + 1 );
					}
				}
			}
			if ( self::passes( $r, $f, 'vendor' ) && $r['vendor'] !== '' ) {
				$facets['vendor'][ $r['vendor'] ] = array( $r['vendor'], ( $facets['vendor'][ $r['vendor'] ][1] ?? 0 ) + 1 );
			}
			if ( self::passes( $r, $f, 'az' ) ) {
				$facets['az'][ $r['letter'] ] = ( $facets['az'][ $r['letter'] ] ?? 0 ) + 1;
			}
			if ( self::passes( $r, $f, 'trial' ) && $r['trial'] ) {
				$facets['trial']++;
			}
		}
		foreach ( array( 'subject', 'type', 'vendor' ) as $k ) {
			uasort( $facets[ $k ], fn( $a, $b ) => $b[1] <=> $a[1] ?: strcasecmp( $a[0], $b[0] ) );
		}
		$best = array();
		if ( count( $f['subject'] ) === 1 ) {
			foreach ( $all as $r ) {
				if ( in_array( $f['subject'][0], $r['best'], true ) ) {
					$best[] = $r;
				}
			}
		}
		$pages = max( 1, (int) ceil( count( $hits ) / self::PER_PAGE ) );
		$page  = min( $f['page'], $pages );

		return array(
			'total'  => count( $hits ),
			'items'  => array_slice( $hits, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'page'   => $page,
			'pages'  => $pages,
			'facets' => $facets,
			'best'   => array_slice( $best, 0, 6 ),
			'all'    => count( $all ),
		);
	}

	/** "None" (no sign-in) reads as "Open to everyone"; other restriction names are shown as they are. */
	public static function accessLabel( int $id, string $name ): string {
		return $id === 1 || strcasecmp( $name, 'None' ) === 0 ? 'Open to everyone' : ( strcasecmp( $name, 'Restricted' ) === 0 ? 'Sign in' : $name );
	}

	/** Query string for the current filters with one change: $set = [key => value|null]. */
	public static function url( array $f, array $set = array() ): string {
		$p = array( 'q' => $f['q'], 'subject' => $f['subject'], 'type' => $f['type'], 'access' => $f['access'], 'feature' => $f['feature'],
			'vendor' => $f['vendor'], 'az' => $f['az'], 'trial' => $f['trial'] ? 1 : '', 'sort' => $f['sort'] !== 'title' ? $f['sort'] : '' );
		foreach ( $set as $k => $v ) {
			$p[ $k ] = $v;
		}
		$p = array_filter( $p, fn( $v ) => $v !== '' && $v !== array() && $v !== null && $v !== false );

		return 'databases.php' . ( $p ? '?' . http_build_query( $p ) : '' );
	}

	/** Toggle one value of a multi-value filter. */
	public static function toggle( array $f, string $key, $value ): string {
		$vals = $f[ $key ];
		$vals = in_array( $value, $vals, true ) ? array_values( array_diff( $vals, array( $value ) ) ) : array_merge( $vals, array( $value ) );

		return self::url( $f, array( $key => $vals ) );
	}
}
