<?php
namespace SubjectsPlus\Core;

/**
 * Read-only data for homepage layouts and mega menus: guide types with their guides (and the
 * parent → child guide groups kept in subject_subject), collections, newest guides, popular guides,
 * new resources and subject experts. Every query is parameterised and its result cached for the
 * request; output is plain arrays (escaping happens in the templates).
 */
final class HomeData {
	/** @var array<string,mixed> */
	private static $cache = array();

	public static function reset(): void {
		self::$cache = array();
	}

	private static function pdo(): ?\PDO {
		return Db::pdo();
	}

	private static function rows( string $sql, array $params = array() ): array {
		$pdo = self::pdo();
		if ( ! $pdo ) {
			return array();
		}
		try {
			$st = $pdo->prepare( $sql );
			foreach ( $params as $k => $v ) {
				$st->bindValue( $k, $v, is_int( $v ) ? \PDO::PARAM_INT : \PDO::PARAM_STR );
			}
			$st->execute();

			return $st->fetchAll( \PDO::FETCH_ASSOC );
		} catch ( \Throwable $e ) {
			Log::warning( 'home.query_failed', array( 'error' => get_class( $e ) ) );

			return array();
		}
	}

	/** Link to a guide, honouring $mod_rewrite (pretty URLs). */
	public static function guideUrl( string $shortform ): string {
		$base = function_exists( 'getSubjectsURL' ) ? (string) getSubjectsURL() : '';

		return ! empty( $GLOBALS['mod_rewrite'] ) ? $base . rawurlencode( $shortform ) : $base . 'guide.php?subject=' . rawurlencode( $shortform );
	}

	/** Configured guide types ($guide_types in config.php) without the internal "Placeholder". */
	public static function typeNames(): array {
		$types = is_array( $GLOBALS['guide_types'] ?? null ) ? $GLOBALS['guide_types'] : array( 'Subject', 'Course', 'Topic' );

		return array_values( array_filter( array_map( 'strval', $types ), fn( $t ) => $t !== '' && $t !== 'Placeholder' ) );
	}

	/** Stable, id-safe key for a guide type ("Research Tool" → "research-tool"). */
	public static function typeKey( string $type ): string {
		$k = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $type ) ), '-' );

		return $k !== '' ? $k : 'type';
	}

	/** Parent guide id → list of child guides (public children only). */
	private static function children(): array {
		if ( isset( self::$cache['children'] ) ) {
			return self::$cache['children'];
		}
		$out   = array();
		$under = array(); // type => [child id => true]: guides shown inside a parent of the same type
		if ( Db::hasTable( 'subject_subject' ) ) {
			foreach ( self::rows( 'SELECT ss.subject_parent AS parent, p.type AS parent_type, s.subject_id AS id, s.subject AS title, s.shortform, s.type
				FROM subject_subject ss JOIN subject s ON s.subject_id = ss.subject_child JOIN subject p ON p.subject_id = ss.subject_parent
				WHERE s.active = 1 AND p.active = 1 AND ss.subject_parent <> ss.subject_child ORDER BY s.subject' ) as $r ) {
				$out[ (int) $r['parent'] ][] = array(
					'id'    => (int) $r['id'],
					'title' => html_entity_decode( (string) $r['title'], ENT_QUOTES, 'UTF-8' ),
					'url'   => self::guideUrl( (string) $r['shortform'] ),
					'type'  => (string) $r['type'],
				);
				if ( (string) $r['parent_type'] === (string) $r['type'] ) {
					$under[ (string) $r['type'] ][ (int) $r['id'] ] = true;
				}
			}
		}
		self::$cache['under'] = $under;

		return self::$cache['children'] = $out;
	}

	/**
	 * The parents of a guide (public ones), for "Part of" on the guide page and "in …" in search results (4.8.6).
	 * @return list<array{id:int,title:string,url:string}>
	 */
	public static function parentsOf( int $id ): array {
		$out = array();
		if ( Db::hasTable( 'subject_subject' ) ) {
			foreach ( self::rows( 'SELECT p.subject_id, p.subject, p.shortform FROM subject_subject ss JOIN subject p ON p.subject_id = ss.subject_parent
				WHERE ss.subject_child = :id AND p.active = 1 AND p.subject_id <> :id2 ORDER BY p.subject', array( ':id' => $id, ':id2' => $id ) ) as $r ) {
				$out[] = array( 'id' => (int) $r['subject_id'], 'title' => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ), 'url' => self::guideUrl( (string) $r['shortform'] ) );
			}
		}

		return $out;
	}

	/** The public child guides of a guide (4.8.6: listed on the guide page). */
	public static function childrenOf( int $id ): array {
		return self::children()[ $id ] ?? array();
	}

	/**
	 * Public guides of one type. A guide that has child guides carries them in "children"; such
	 * a guide is shown as a group. 4.8.6: a guide whose parent has the same type is listed only inside
	 * that parent ($withChildren = true lists every guide).
	 */
	public static function guides( string $type, bool $withChildren = false ): array {
		$key = 'guides:' . $type . ':' . ( $withChildren ? 1 : 0 );
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$children = self::children();
		$under    = $withChildren ? array() : ( self::$cache['under'][ $type ] ?? array() );
		$out      = array();
		foreach ( self::rows( 'SELECT subject_id, subject, shortform, description, keywords, last_modified FROM subject
			WHERE active = 1 AND type = :type ORDER BY subject', array( ':type' => $type ) ) as $r ) {
			if ( isset( $under[ (int) $r['subject_id'] ] ) ) {
				continue;
			}
			$out[] = array(
				'id'          => (int) $r['subject_id'],
				'title'       => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ),
				'url'         => self::guideUrl( (string) $r['shortform'] ),
				'description' => (string) $r['description'],
				'keywords'    => (string) $r['keywords'],
				'updated'     => (string) $r['last_modified'],
				'children'    => $children[ (int) $r['subject_id'] ] ?? array(),
			);
		}

		return self::$cache[ $key ] = $out;
	}

	/** Guide types with their public guide count, in config order; empty types are left out. */
	public static function guideTypes(): array {
		if ( isset( self::$cache['types'] ) ) {
			return self::$cache['types'];
		}
		$out = array();
		foreach ( self::typeNames() as $t ) {
			$n = count( self::guides( $t, true ) ); // every guide of the type, children included
			if ( $n > 0 ) {
				// count: the guides listed for the type (4.8.6: child guides are inside their parent); all: every guide
				$out[] = array( 'type' => $t, 'key' => self::typeKey( $t ), 'count' => count( self::guides( $t ) ), 'all' => $n );
			}
		}

		return self::$cache['types'] = $out;
	}

	public static function newestGuides( int $limit = 5 ): array {
		$out = array();
		foreach ( self::rows( "SELECT subject, shortform, last_modified FROM subject WHERE active = 1 AND type <> 'Placeholder' ORDER BY subject_id DESC LIMIT :n", array( ':n' => max( 1, min( 50, $limit ) ) ) ) as $r ) {
			$out[] = array( 'title' => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ), 'url' => self::guideUrl( (string) $r['shortform'] ), 'updated' => (string) $r['last_modified'] );
		}

		return $out;
	}

	public static function recentlyUpdated( int $limit = 5 ): array {
		$out = array();
		foreach ( self::rows( "SELECT subject, shortform, last_modified FROM subject WHERE active = 1 AND type <> 'Placeholder' ORDER BY last_modified DESC LIMIT :n", array( ':n' => max( 1, min( 50, $limit ) ) ) ) as $r ) {
			$out[] = array( 'title' => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ), 'url' => self::guideUrl( (string) $r['shortform'] ), 'updated' => (string) $r['last_modified'] );
		}

		return $out;
	}

	/** Most viewed guides (stats table), when guide statistics are collected; otherwise empty. */
	public static function popularGuides( int $limit = 5 ): array {
		if ( ! Db::hasTable( 'stats' ) ) {
			return array();
		}
		$out = array();
		foreach ( self::rows( "SELECT s.subject, s.shortform, COUNT(*) AS views FROM stats st JOIN subject s ON s.shortform = st.subject_short_form
			WHERE s.active = 1 AND s.type <> 'Placeholder' GROUP BY s.subject_id, s.subject, s.shortform ORDER BY views DESC LIMIT :n", array( ':n' => max( 1, min( 50, $limit ) ) ) ) as $r ) {
			$out[] = array( 'title' => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ), 'url' => self::guideUrl( (string) $r['shortform'] ), 'views' => (int) $r['views'] );
		}

		return $out;
	}

	/**
	 * New resources: records tagged New_Databases (Admin → Records → tags) if there are any,
	 * otherwise the most recently added records shown in the A–Z list.
	 */
	public static function newResources( int $limit = 5 ): array {
		$key = 'new:' . $limit;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$n    = max( 1, min( 50, $limit ) );
		$base = "SELECT t.title_id, t.title, t.description, l.location, l.access_restrictions FROM title t
			JOIN location_title lt ON lt.title_id = t.title_id JOIN location l ON l.location_id = lt.location_id
			WHERE l.eres_display = 'Y'";
		// a record has a row per location: read more rows, keep one per record (4.8.6)
		$rows = self::rows( $base . " AND l.ctags LIKE '%New_Databases%' ORDER BY t.title_id DESC LIMIT :n", array( ':n' => $n * 4 ) );
		if ( ! $rows ) {
			$rows = self::rows( $base . ' ORDER BY t.title_id DESC LIMIT :n', array( ':n' => $n * 4 ) );
		}
		$out  = array();
		$seen = array();
		$subj = function_exists( 'getSubjectsURL' ) ? (string) getSubjectsURL() : '';
		foreach ( $rows as $r ) {
			if ( isset( $seen[ $r['title_id'] ] ) || count( $out ) >= $n ) {
				continue;
			}
			$seen[ $r['title_id'] ] = true;
			$out[] = array(
				'title'       => html_entity_decode( (string) $r['title'], ENT_QUOTES, 'UTF-8' ),
				'url'         => $subj . 'record.php?id=' . (int) $r['title_id'],
				'access'      => function_exists( 'sp_access_url' ) ? (string) sp_access_url( (string) $r['location'], $r['access_restrictions'] ) : (string) $r['location'],
				'restricted'  => (int) $r['access_restrictions'] > 1,
				'description' => trim( strip_tags( (string) $r['description'] ) ),
			);
		}

		return self::$cache[ $key ] = $out;
	}

	/** Guide collections (Admin → Guides → Guide Collections). */
	public static function collections(): array {
		if ( ! Db::hasTable( 'collection' ) ) {
			return array();
		}
		$subj = function_exists( 'getSubjectsURL' ) ? (string) getSubjectsURL() : '';
		$out  = array();
		// published collections only (4.8.5), in their own order, with their number of public guides
		foreach ( \SubjectsPlus\Control\Collections::all( true, 0 ) as $c ) {
			$out[] = array( 'title' => $c['title'], 'description' => $c['description'], 'url' => $subj . $c['url'], 'count' => $c['count'] );
		}

		return $out;
	}

	/** Librarians linked to subject guides ("ptags" contains librarian), for expert grids. */
	public static function experts( int $limit = 6 ): array {
		$out  = array();
		$subj = function_exists( 'getSubjectsURL' ) ? (string) getSubjectsURL() : '';
		foreach ( self::rows( "SELECT s.staff_id, s.fname, s.lname, s.email, s.title, MIN(sub.subject) AS subject, COUNT(DISTINCT sub.subject_id) AS n
			FROM staff s JOIN staff_subject ss ON s.staff_id = ss.staff_id JOIN subject sub ON ss.subject_id = sub.subject_id
			WHERE s.active = 1 AND sub.active = 1 AND s.ptags LIKE '%librarian%'
			GROUP BY s.staff_id, s.fname, s.lname, s.email, s.title ORDER BY s.lname, s.fname LIMIT :n", array( ':n' => max( 1, min( 24, $limit ) ) ) ) as $r ) {
			$name  = explode( '@', (string) $r['email'] )[0];
			$out[] = array(
				'name'     => trim( $r['fname'] . ' ' . $r['lname'] ),
				'title'    => (string) $r['title'],
				'email'    => (string) $r['email'],
				'subject'  => html_entity_decode( (string) $r['subject'], ENT_QUOTES, 'UTF-8' ),
				'subjects' => (int) $r['n'],
				'url'      => $subj . 'staff_details.php?name=' . rawurlencode( $name ),
			);
		}

		return $out;
	}
}
