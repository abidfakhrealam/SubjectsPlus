<?php
namespace SubjectsPlus\Control;

use PDO;

/**
 * Guide collections (4.8.5): named, ordered sets of guides ("First-year students", "Nursing program") with a
 * description, an optional cover image and librarian, a published/draft state, a "featured" flag for the
 * homepage and an order of their own. Used by the public collections page (subjects/collection.php), the
 * homepage, search and Admin → Guide Collections.
 *
 * Text is stored as typed and escaped where it is printed (the pages before 4.8.5 printed it as HTML).
 * Covers live in assets/images/collections/<id>.<jpg|png|webp>; guide thumbnails, as before, in
 * assets/images/guide_thumbs/<shortform>.jpg. Both are checked on disk, never fetched over HTTP.
 */
final class Collections {
	public const COVER_TYPES = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' );
	public const COVER_MAX   = 2097152; // 2 MB

	private static function db(): PDO {
		return Schema::conn();
	}

	/** The 4.8.5 columns exist (database update 2027_01_06_collections). */
	public static function ready(): bool {
		return Schema::hasTable( 'collection' ) && Schema::hasColumn( 'collection', 'published' );
	}

	public static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/** A shortform made from a title: lower case, a–z 0–9 and dashes. */
	public static function slug( string $s ): string {
		$s = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $s ) ?: $s ) );

		return substr( trim( $s, '-' ), 0, 60 );
	}

	public static function url( string $shortform ): string {
		return 'collection.php?d=' . rawurlencode( $shortform );
	}

	/** Plain text of a description (older ones may hold HTML). */
	public static function text( string $s ): string {
		return trim( (string) preg_replace( '/[ \t]+/', ' ', html_entity_decode( strip_tags( str_replace( array( '<br>', '<br />', '</p>' ), "\n", $s ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** A title as plain text: the admin page before 4.8.5 printed titles as HTML, so some hold tags or entities. */
	public static function plain( string $s ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $s ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	public static function coverUrl( int $id, string $cover ): string {
		if ( $cover === '' || ! preg_match( '/^[0-9]+\.(jpg|png|webp)$/', $cover ) || ! is_file( self::root() . '/assets/images/collections/' . $cover ) ) {
			return '';
		}

		return (string) ( $GLOBALS['AssetPath'] ?? '' ) . 'images/collections/' . $cover . '?v=' . (int) @filemtime( self::root() . '/assets/images/collections/' . $cover );
	}

	public static function thumbUrl( string $shortform ): string {
		if ( $shortform === '' || ! preg_match( '/^[A-Za-z0-9_.-]+$/', $shortform ) || ! is_file( self::root() . '/assets/images/guide_thumbs/' . $shortform . '.jpg' ) ) {
			return '';
		}

		return (string) ( $GLOBALS['AssetPath'] ?? '' ) . 'images/guide_thumbs/' . rawurlencode( $shortform ) . '.jpg';
	}

	private static function guideUrl( string $shortform ): string {
		return ! empty( $GLOBALS['mod_rewrite'] ) ? rawurlencode( $shortform ) : 'guide.php?subject=' . rawurlencode( $shortform );
	}

	/** @return array<int, array{name: string, email: string, title: string, url: string}> */
	private static function staff( array $ids ): array {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$st = self::db()->prepare( 'SELECT staff_id, fname, lname, email, title FROM staff WHERE active = 1 AND staff_id IN (' . implode( ',', array_fill( 0, count( $ids ), '?' ) ) . ')' );
		$st->execute( $ids );
		$out = array();
		foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $r ) {
			$out[ (int) $r['staff_id'] ] = array( 'name' => trim( $r['fname'] . ' ' . $r['lname'] ), 'email' => (string) $r['email'], 'title' => (string) $r['title'],
				'url' => 'staff_details.php?name=' . rawurlencode( (string) strstr( (string) $r['email'], '@', true ) ) );
		}

		return $out;
	}

	/**
	 * Collections in their order, each with its number of public guides and the first few of them.
	 * $public: only published collections (and, for counts and previews, only public guides).
	 */
	public static function all( bool $public = true, int $preview = 3 ): array {
		if ( ! Schema::hasTable( 'collection' ) ) {
			return array();
		}
		$ready = self::ready();
		$cols  = $ready ? 'c.collection_id, c.title, c.description, c.shortform, c.cover, c.featured, c.published, c.sort, c.staff_id'
			: "c.collection_id, c.title, c.description, c.shortform, '' AS cover, 0 AS featured, 1 AS published, 0 AS sort, NULL AS staff_id";
		$where = $public && $ready ? 'WHERE c.published = 1' : '';
		$rows  = self::db()->query( "SELECT $cols FROM collection c $where ORDER BY " . ( $ready ? 'c.sort, ' : '' ) . 'c.title' )->fetchAll( PDO::FETCH_ASSOC );
		if ( ! $rows ) {
			return array();
		}
		$ids    = array_map( fn( $r ) => (int) $r['collection_id'], $rows );
		$guides = array();
		$st     = self::db()->query( 'SELECT cs.collection_id, s.subject, s.shortform, s.active FROM collection_subject cs JOIN subject s ON s.subject_id = cs.subject_id
			WHERE cs.collection_id IN (' . implode( ',', $ids ) . ') ORDER BY cs.collection_id, cs.sort, cs.collection_subject_id' );
		foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $g ) {
			$guides[ (int) $g['collection_id'] ][] = $g;
		}
		$people = self::staff( array_map( fn( $r ) => (int) $r['staff_id'], $rows ) );
		$out    = array();
		foreach ( $rows as $r ) {
			$id     = (int) $r['collection_id'];
			$list   = $guides[ $id ] ?? array();
			$shown  = array_values( array_filter( $list, fn( $g ) => (int) $g['active'] === 1 ) );
			$out[]  = array(
				'id'          => $id,
				'title'       => self::plain( (string) $r['title'] ),
				'description' => self::text( (string) $r['description'] ),
				'shortform'   => (string) $r['shortform'],
				'url'         => self::url( (string) $r['shortform'] ),
				'cover'       => (string) $r['cover'],
				'cover_url'   => self::coverUrl( $id, (string) $r['cover'] ),
				'featured'    => (int) $r['featured'] === 1,
				'published'   => (int) $r['published'] === 1,
				'sort'        => (int) $r['sort'],
				'staff_id'    => (int) $r['staff_id'],
				'librarian'   => $people[ (int) $r['staff_id'] ] ?? null,
				'count'       => count( $shown ),
				'inactive'    => count( $list ) - count( $shown ),
				'preview'     => array_map( fn( $g ) => array( 'title' => html_entity_decode( (string) $g['subject'], ENT_QUOTES, 'UTF-8' ), 'url' => self::guideUrl( (string) $g['shortform'] ) ),
					array_slice( $shown, 0, $preview ) ),
			);
		}

		return $out;
	}

	/** Featured published collections; when none is featured, the first ones in order. */
	public static function featured( int $limit = 6 ): array {
		$all = array_values( array_filter( self::all( true ), fn( $c ) => $c['count'] > 0 ) );
		$f   = array_values( array_filter( $all, fn( $c ) => $c['featured'] ) );

		return array_slice( $f ?: $all, 0, $limit );
	}

	/**
	 * One collection with its public guides in order, their types, and the other collections that share a guide.
	 * $type filters the guides by guide type (the types are counted before filtering).
	 */
	public static function find( string $shortform, bool $public = true, string $type = '' ): ?array {
		$c = null;
		foreach ( self::all( $public, 0 ) as $x ) {
			if ( $x['shortform'] === $shortform ) {
				$c = $x;
				break;
			}
		}
		if ( ! $c ) {
			return null;
		}
		$st = self::db()->prepare( 'SELECT s.subject_id, s.subject, s.shortform, s.description, s.type, s.last_modified, s.redirect_url FROM collection_subject cs
			JOIN subject s ON s.subject_id = cs.subject_id WHERE cs.collection_id = ? AND s.active = 1 ORDER BY cs.sort, cs.collection_subject_id' );
		$st->execute( array( $c['id'] ) );
		$guides = array();
		$types  = array();
		foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $g ) {
			$t            = (string) $g['type'];
			$types[ $t ]  = ( $types[ $t ] ?? 0 ) + 1;
			if ( $type !== '' && $t !== $type ) {
				continue;
			}
			$guides[] = array(
				'id'          => (int) $g['subject_id'],
				'title'       => html_entity_decode( (string) $g['subject'], ENT_QUOTES, 'UTF-8' ),
				'url'         => trim( (string) $g['redirect_url'] ) !== '' && preg_match( '#^https?://#i', (string) $g['redirect_url'] ) ? (string) $g['redirect_url'] : self::guideUrl( (string) $g['shortform'] ),
				'description' => self::text( (string) $g['description'] ),
				'type'        => $t,
				'updated'     => (string) $g['last_modified'],
				'thumb'       => self::thumbUrl( (string) $g['shortform'] ),
			);
		}
		$c['guides'] = $guides;
		$c['types']  = $types;
		$c['type']   = $type;
		// other published collections that share at least one public guide
		$rel = self::db()->prepare( 'SELECT DISTINCT c2.title, c2.shortform FROM collection_subject a JOIN collection_subject b ON a.subject_id = b.subject_id AND b.collection_id <> a.collection_id
			JOIN collection c2 ON c2.collection_id = b.collection_id JOIN subject s ON s.subject_id = a.subject_id AND s.active = 1
			WHERE a.collection_id = ?' . ( self::ready() ? ' AND c2.published = 1' : '' ) . ' ORDER BY c2.title LIMIT 6' );
		$rel->execute( array( $c['id'] ) );
		$c['related'] = array_map( fn( $r ) => array( 'title' => self::plain( (string) $r['title'] ), 'url' => self::url( (string) $r['shortform'] ) ),
			$rel->fetchAll( PDO::FETCH_ASSOC ) );

		return $c;
	}

	/** Published collections whose title or description contains every word of $q (site search). */
	public static function search( string $q, int $limit = 20 ): array {
		$words = array_values( array_filter( preg_split( '/\s+/', mb_strtolower( trim( $q ) ) ) ?: array(), fn( $w ) => mb_strlen( $w ) > 1 ) );
		if ( ! $words ) {
			return array();
		}
		$out = array();
		foreach ( self::all( true, 0 ) as $c ) {
			$hay = mb_strtolower( $c['title'] . ' ' . $c['description'] . ' ' . $c['shortform'] );
			if ( count( array_filter( $words, fn( $w ) => mb_strpos( $hay, $w ) !== false ) ) === count( $words ) ) {
				$out[] = $c;
			}
		}

		return array_slice( $out, 0, $limit );
	}

	// ---------------------------------------------------------------- administration

	/**
	 * Create ($id = 0) or update a collection. $in: title, shortform, description, staff_id, featured, published.
	 * @return array{0: int, 1: list<string>} id (0 on failure) and error messages
	 */
	public static function save( array $in, int $id = 0 ): array {
		$title = trim( (string) ( $in['title'] ?? '' ) );
		$short = self::slug( trim( (string) ( $in['shortform'] ?? '' ) ) !== '' ? (string) $in['shortform'] : $title );
		$desc  = trim( (string) ( $in['description'] ?? '' ) );
		$err   = array();
		if ( $title === '' ) {
			$err[] = sp__( 'Give the collection a name.' );
		}
		if ( $short === '' ) {
			$err[] = sp__( 'The short name may use letters, digits and dashes.' );
		}
		$st = self::db()->prepare( 'SELECT collection_id FROM collection WHERE shortform = ? AND collection_id <> ?' );
		$st->execute( array( $short, $id ) );
		if ( $short !== '' && $st->fetchColumn() ) {
			$err[] = sprintf( sp__( 'Another collection already uses the short name "%s".' ), $short );
		}
		if ( mb_strlen( $title ) > 200 || mb_strlen( $desc ) > 2000 ) {
			$err[] = sp__( 'The name may have 200 characters and the description 2000.' );
		}
		if ( $err ) {
			return array( 0, $err );
		}
		$staff = (int) ( $in['staff_id'] ?? 0 ) ?: null;
		$vals  = array( $title, $desc, $short, ! empty( $in['featured'] ) ? 1 : 0, ! empty( $in['published'] ) ? 1 : 0, $staff );
		if ( $id ) {
			self::db()->prepare( 'UPDATE collection SET title = ?, description = ?, shortform = ?, featured = ?, published = ?, staff_id = ?, updated_at = NOW() WHERE collection_id = ?' )
				->execute( array_merge( $vals, array( $id ) ) );
		} else {
			$next = (int) self::db()->query( 'SELECT COALESCE(MAX(sort), 0) + 1 FROM collection' )->fetchColumn();
			self::db()->prepare( 'INSERT INTO collection (title, description, shortform, featured, published, staff_id, sort, cover, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, \'\', NOW())' )
				->execute( array_merge( $vals, array( $next ) ) );
			$id = (int) self::db()->lastInsertId();
		}
		AuditLog::add( 'collections.save', 'collection', (string) $id, 'Guide collection saved', array( 'title' => $title ) );

		return array( $id, array() );
	}

	public static function delete( int $id ): void {
		foreach ( self::all( false, 0 ) as $c ) {
			if ( $c['id'] === $id ) {
				self::removeCover( $id );
			}
		}
		self::db()->prepare( 'DELETE FROM collection_subject WHERE collection_id = ?' )->execute( array( $id ) );
		self::db()->prepare( 'DELETE FROM collection WHERE collection_id = ?' )->execute( array( $id ) );
		AuditLog::add( 'collections.delete', 'collection', (string) $id, 'Guide collection deleted' );
	}

	/** Put the collections in this order (ids); ids not listed keep their relative order after them. */
	public static function order( array $ids ): void {
		$ids  = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$rest = array_values( array_diff( array_map( fn( $c ) => $c['id'], self::all( false, 0 ) ), $ids ) );
		$st   = self::db()->prepare( 'UPDATE collection SET sort = ? WHERE collection_id = ?' );
		foreach ( array_merge( $ids, $rest ) as $i => $id ) {
			$st->execute( array( $i + 1, $id ) );
		}
	}

	/** Move a collection one place up ($dir = -1) or down (+1). */
	public static function move( int $id, int $dir ): void {
		$ids = array_map( fn( $c ) => $c['id'], self::all( false, 0 ) );
		$i   = array_search( $id, $ids, true );
		$j   = $i === false ? false : $i + ( $dir < 0 ? -1 : 1 );
		if ( $i !== false && isset( $ids[ $j ] ) ) {
			list( $ids[ $i ], $ids[ $j ] ) = array( $ids[ $j ], $ids[ $i ] );
			self::order( $ids );
		}
	}

	/** Guides of a collection for administrators: every linked guide in order, public or not. */
	public static function guidesOf( int $id ): array {
		$st = self::db()->prepare( 'SELECT s.subject_id, s.subject, s.shortform, s.type, s.active FROM collection_subject cs JOIN subject s ON s.subject_id = cs.subject_id
			WHERE cs.collection_id = ? ORDER BY cs.sort, cs.collection_subject_id' );
		$st->execute( array( $id ) );

		return $st->fetchAll( PDO::FETCH_ASSOC );
	}

	/** Replace the guides of a collection with these subject ids, in this order. */
	public static function setGuides( int $id, array $subjectIds ): void {
		$subjectIds = array_values( array_unique( array_filter( array_map( 'intval', $subjectIds ) ) ) );
		$db         = self::db();
		$db->beginTransaction();
		$db->prepare( 'DELETE FROM collection_subject WHERE collection_id = ?' )->execute( array( $id ) );
		$st = $db->prepare( 'INSERT INTO collection_subject (collection_id, subject_id, sort) SELECT ?, subject_id, ? FROM subject WHERE subject_id = ?' );
		foreach ( $subjectIds as $i => $sid ) {
			$st->execute( array( $id, $i + 1, $sid ) );
		}
		$db->commit();
		if ( self::ready() ) {
			$db->prepare( 'UPDATE collection SET updated_at = NOW() WHERE collection_id = ?' )->execute( array( $id ) );
		}
	}

	/**
	 * Store an uploaded cover (JPEG, PNG or WebP up to 2 MB). The type is read from the file, never from its
	 * name; the file is saved as <id>.<ext>. @return string an error message, '' when saved
	 */
	public static function setCover( int $id, array $file ): string {
		if ( (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! is_uploaded_file( (string) ( $file['tmp_name'] ?? '' ) ) ) {
			return sp__( 'The image did not arrive. Try again.' );
		}
		if ( (int) $file['size'] > self::COVER_MAX ) {
			return sp__( 'The image may be up to 2 MB.' );
		}
		$info = @getimagesize( (string) $file['tmp_name'] );
		$ext  = $info ? ( self::COVER_TYPES[ $info[2] ] ?? '' ) : '';
		if ( $ext === '' || $info[0] < 200 || $info[1] < 100 || $info[0] > 6000 || $info[1] > 6000 ) {
			return sp__( 'Use a JPEG, PNG or WebP image at least 200 × 100 pixels.' );
		}
		$dir = self::root() . '/assets/images/collections';
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
			return sp__( 'The folder assets/images/collections cannot be created; check its permissions.' );
		}
		self::removeCover( $id );
		$name = $id . '.' . $ext;
		if ( ! move_uploaded_file( (string) $file['tmp_name'], $dir . '/' . $name ) ) {
			return sp__( 'The image could not be saved; check the permissions of assets/images/collections.' );
		}
		@chmod( $dir . '/' . $name, 0644 );
		self::db()->prepare( 'UPDATE collection SET cover = ?, updated_at = NOW() WHERE collection_id = ?' )->execute( array( $name, $id ) );

		return '';
	}

	public static function removeCover( int $id ): void {
		foreach ( self::COVER_TYPES as $ext ) {
			$f = self::root() . '/assets/images/collections/' . $id . '.' . $ext;
			if ( is_file( $f ) ) {
				@unlink( $f );
			}
		}
		if ( self::ready() ) {
			self::db()->prepare( "UPDATE collection SET cover = '' WHERE collection_id = ?" )->execute( array( $id ) );
		}
	}
}
