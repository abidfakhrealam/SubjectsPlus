<?php
/**
 * Recycle bin for content that the legacy code deletes for good (guides, records, FAQs, videos,
 * TalkBack): just before the delete, every row the delete will remove is copied into
 * sp_recycle_item as a snapshot; restoring writes those rows back with their original IDs.
 *
 * Which rows: the "root" rows each content type's delete removes itself (defined below), plus
 * every row the database removes with them through ON DELETE CASCADE foreign keys, found from the
 * live schema. So the snapshot always matches what the delete actually removes on this database.
 *
 * Restore is one transaction: rows go back parents first. A root row that cannot go back (its ID
 * or a unique value such as a guide's short form is taken now) cancels the restore and nothing
 * changes. A linking row whose other side no longer exists (e.g. a guide editor's staff account
 * was removed) is skipped and reported.
 * @since 4.8.0
 */

namespace SubjectsPlus\Core;

final class RecycleSnapshot {
	public const TABLE = 'sp_recycle_item';

	/**
	 * type => [label, permission tag, root definitions [table, WHERE with ? = the object id],
	 * optional folder of the item's files (sprintf pattern, relative to the SubjectsPlus root)].
	 * The roots mirror the DELETE statements of the class named in the comment.
	 */
	public static function types(): array {
		$t = array(
			// lib/SubjectsPlus/Control/Guide.php deleteRecord()
			'guide'    => array( 'Guide', 'admin', array(
				array( 'subject', 'subject_id = ?' ),
				array( 'pluslet', "type <> 'Special' AND pluslet_id IN (SELECT ps.pluslet_id FROM pluslet_section ps JOIN section sec ON sec.section_id = ps.section_id JOIN tab t ON t.tab_id = sec.tab_id WHERE t.subject_id = ?)" ),
				array( 'pluslet_section', 'section_id IN (SELECT sec.section_id FROM section sec JOIN tab t ON t.tab_id = sec.tab_id WHERE t.subject_id = ?)' ),
				array( 'staff_subject', 'subject_id = ?' ),
				array( 'subject_subject', 'subject_child = ?' ),
			) ),
			// lib/SubjectsPlus/Control/Record.php deleteRecord()
			'record'   => array( 'Record', 'eresource_mgr', array(
				array( 'title', 'title_id = ?' ),
				array( 'location', 'location_id IN (SELECT location_id FROM location_title WHERE title_id = ?)' ),
				array( 'location_title', 'title_id = ?' ),
				array( 'rank', 'title_id = ?' ),
			), 'assets/records/%d' ), // files of custom record fields (control/records/record.php)
			'faq'      => array( 'FAQ', 'faq', array( array( 'faq', 'faq_id = ?' ) ) ),
			'video'    => array( 'Video', 'videos', array( array( 'video', 'video_id = ?' ) ) ),
			'talkback' => array( 'TalkBack comment', 'talkback', array( array( 'talkback', 'talkback_id = ?' ) ) ),
			// a box removed in the guide editor (lib/SubjectsPlus/Control/Guide/SaveGuide.php);
			// its place in the guide is kept in 'extra' and restored by attachBox()
			'box'      => array( 'Guide box', 'admin', array( array( 'pluslet', "pluslet_id = ? AND type <> 'Special'" ) ) ),
			// a staff upload deleted in Guides → Manage Files (no database row: the file itself is kept,
			// see captureUpload() / restoreUpload())
			'upload'   => array( 'Uploaded file', 'admin', array() ),
		);

		return $t;
	}

	/** Column of the first root table that names the item. */
	private const TITLE = array( 'guide' => 'subject', 'record' => 'title', 'faq' => 'question', 'video' => 'title', 'talkback' => 'question', 'box' => 'title' );

	/** Values that must stay unique although the database does not enforce it: table => columns. */
	private const UNIQUE = array( 'subject' => array( 'shortform' ) );

	/** Human labels for the summary ("2 tabs, 7 boxes"). */
	private const COUNTED = array( 'tab' => array( 'tab', 'tabs' ), 'pluslet' => array( 'box', 'boxes' ), 'location' => array( 'location', 'locations' ),
		'rank' => array( 'database listing', 'database listings' ), 'faq_subject' => array( 'guide link', 'guide links' ) );

	public static function available(): bool {
		return Db::pdo() !== null && Db::hasTable( self::TABLE );
	}

	/**
	 * Copy what deleting ($type, $id) will remove. Returns the recycle-bin item id, or null when the
	 * recycle bin is not available (database update not applied) — the caller then deletes as before.
	 */
	public static function capture( string $type, int $id, string $title, array $extra = array() ): ?int {
		$def = self::types()[ $type ] ?? null;
		if ( ! $def || $id <= 0 || ! self::available() ) {
			if ( $def && $id > 0 ) {
				Log::warning( 'recycle_bin.unavailable', array( 'type' => $type, 'id' => $id ) );
			}

			return null;
		}
		$pdo  = Db::pdo();
		$meta = self::schema();
		$rows = array(); // table => [key => row]
		$roots = array();
		foreach ( $def[2] as list( $table, $where ) ) {
			if ( ! isset( $meta['columns'][ $table ] ) ) {
				continue; // optional table not present on this database
			}
			$roots[] = $table;
			$st      = $pdo->prepare( "SELECT * FROM `$table` WHERE $where" );
			$st->execute( array_fill( 0, substr_count( $where, '?' ), $id ) );
			foreach ( $st->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
				self::add( $rows, $table, $r, $meta );
			}
		}
		if ( empty( $rows[ $roots[0] ?? '' ] ) ) {
			return null; // nothing to delete
		}
		self::closure( $rows, $meta );
		$first = reset( $rows[ $roots[0] ] );
		$named = trim( html_entity_decode( strip_tags( (string) ( $first[ self::TITLE[ $type ] ?? '' ] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( $named !== '' ) {
			$title = $named;
		}

		$snapshot = array( 'v' => 1, 'type' => $type, 'id' => $id, 'roots' => $roots, 'tables' => array(), 'extra' => $extra );
		foreach ( self::order( array_keys( $rows ), $meta, $roots ) as $table ) {
			$cols = array_keys( reset( $rows[ $table ] ) );
			$data = array();
			foreach ( $rows[ $table ] as $r ) {
				$data[] = array_map( array( self::class, 'encode' ), array_values( $r ) );
			}
			$snapshot['tables'][ $table ] = array( 'cols' => $cols, 'rows' => $data );
		}
		$json = json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( $json === false ) {
			Log::error( 'recycle_bin.encode_failed', array( 'type' => $type, 'id' => $id ) );

			return null;
		}
		$st = $pdo->prepare( 'INSERT INTO ' . self::TABLE . ' (type, object_id, title, summary, snapshot, deleted_at, deleted_by) VALUES (?, ?, ?, ?, ?, NOW(), ?)' );
		$summary = $type === 'box' && ! empty( $extra['guide'] )
			? 'in the guide “' . $extra['guide'] . '”' . ( ! empty( $extra['tab'] ) ? ', tab “' . $extra['tab'] . '”' : '' )
			: self::summary( $rows, $type );
		$st->execute( array( $type, $id, mb_substr( $title !== '' ? $title : $def[0] . ' ' . $id, 0, 255 ), mb_substr( $summary, 0, 255 ), $json,
			isset( $_SESSION['staff_id'] ) ? (int) $_SESSION['staff_id'] : null ) );

		return (int) $pdo->lastInsertId();
	}

	/**
	 * Move a staff upload (assets/users/<folder>/<name>) into the recycle bin instead of deleting it.
	 * Returns the item id, or null when the bin is unavailable or the file could not be moved (then the
	 * caller must not delete the file either).
	 */
	public static function captureUpload( string $absPath, string $folder, string $name ): ?int {
		if ( ! self::available() || ! is_file( $absPath ) || is_link( $absPath ) ) {
			return null;
		}
		$size = (int) @filesize( $absPath );
		$snap = array( 'v' => 1, 'type' => 'upload', 'folder' => $folder, 'file' => $name, 'size' => $size, 'tables' => array() );
		$pdo  = Db::pdo();
		$pdo->prepare( 'INSERT INTO ' . self::TABLE . ' (type, object_id, title, summary, snapshot, deleted_at, deleted_by) VALUES (?, 0, ?, ?, ?, NOW(), ?)' )
			->execute( array( 'upload', mb_substr( $name, 0, 255 ), mb_substr( 'in ' . $folder . ' · ' . self::bytes( $size ), 0, 255 ),
				(string) json_encode( $snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), isset( $_SESSION['staff_id'] ) ? (int) $_SESSION['staff_id'] : null ) );
		$id    = (int) $pdo->lastInsertId();
		$stash = self::stashDir( $id );
		if ( ! @mkdir( $stash, 0755, true ) && ! is_dir( $stash ) || ! @rename( $absPath, $stash . '/' . $name ) ) {
			Log::warning( 'recycle_bin.upload_not_kept', array( 'file' => $folder . '/' . $name ) );
			self::discard( $id );
			@rmdir( $stash );

			return null;
		}

		return $id;
	}

	private static function bytes( int $n ): string {
		return $n >= 1048576 ? round( $n / 1048576, 1 ) . ' MB' : max( 1, (int) round( $n / 1024 ) ) . ' KB';
	}

	/** Put a deleted upload back where it was; refuses to overwrite a file uploaded since. */
	private static function restoreUpload( array $item, array $snap ): array {
		$folder = (string) ( $snap['folder'] ?? '' );
		$name   = (string) ( $snap['file'] ?? '' );
		if ( ! preg_match( '/^_[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $folder ) || strpos( $folder, '..' ) !== false
			|| $name === '' || $name !== basename( $name ) || $name[0] === '.' ) {
			return array( 'ok' => false, 'message' => 'This item cannot be read.', 'skipped' => 0 );
		}
		$from = self::stashDir( (int) $item['item_id'] ) . '/' . $name;
		$dir  = dirname( __DIR__, 3 ) . '/assets/users/' . $folder;
		$to   = $dir . '/' . $name;
		if ( ! is_file( $from ) ) {
			return array( 'ok' => false, 'message' => 'The kept copy of the file is missing.', 'skipped' => 0 );
		}
		if ( file_exists( $to ) ) {
			return array( 'ok' => false, 'message' => 'A file named “' . $name . '” is in ' . $folder . ' again. Rename or delete that file first.', 'skipped' => 0 );
		}
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
			return array( 'ok' => false, 'message' => 'The folder ' . $folder . ' cannot be created.', 'skipped' => 0 );
		}
		if ( ! @rename( $from, $to ) ) {
			return array( 'ok' => false, 'message' => 'The file could not be moved back (folder permissions).', 'skipped' => 0 );
		}
		Db::pdo()->prepare( 'DELETE FROM ' . self::TABLE . ' WHERE item_id = ?' )->execute( array( (int) $item['item_id'] ) );
		self::dropStash( (int) $item['item_id'] );

		return array( 'ok' => true, 'message' => 'Restored to ' . $folder . '/' . $name . '.', 'skipped' => 0 );
	}

	/**
	 * Call after the delete: keeps the snapshot only if the item is really gone (some legacy deletes
	 * silently remove nothing, e.g. a record without a location).
	 */
	public static function confirm( ?int $itemId ): void {
		$item = $itemId ? self::item( $itemId ) : null;
		if ( ! $item ) {
			return;
		}
		$root = self::types()[ $item['type'] ][2][0] ?? null;
		if ( ! $root ) {
			return;
		}
		$st = Db::pdo()->prepare( "SELECT COUNT(*) FROM `{$root[0]}` WHERE {$root[1]}" );
		$st->execute( array_fill( 0, substr_count( $root[1], '?' ), (int) $item['object_id'] ) );
		if ( (int) $st->fetchColumn() > 0 ) {
			self::discard( $itemId );

			return;
		}
		// the item is gone: keep its files with the snapshot
		$dir = self::filesDir( $item['type'], (int) $item['object_id'] );
		if ( $dir && is_dir( $dir ) && ! is_link( $dir ) ) {
			$stash = self::stashDir( (int) $itemId );
			@mkdir( dirname( $stash ), 0755, true );
			if ( ! @rename( $dir, $stash ) ) {
				Log::warning( 'recycle_bin.files_not_kept', array( 'item' => $itemId, 'dir' => $dir ) );
			}
		}
	}

	/** Absolute folder of an item's files, or null when the type has none. */
	public static function filesDir( string $type, int $objectId ): ?string {
		$pattern = self::types()[ $type ][3] ?? null;

		return $pattern ? dirname( __DIR__, 3 ) . '/' . sprintf( $pattern, $objectId ) : null;
	}

	/** Where the files of a deleted item are kept (inside assets/records, which is never served). */
	public static function stashDir( int $itemId ): string {
		return dirname( __DIR__, 3 ) . '/assets/records/_recycle/item-' . $itemId;
	}

	private static function dropStash( int $itemId ): void {
		$dir = self::stashDir( $itemId );
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $f ) {
			$path = $dir . '/' . $f;
			if ( $f !== '.' && $f !== '..' && ( is_file( $path ) || is_link( $path ) ) ) {
				@unlink( $path );
			}
		}
		@rmdir( $dir );
	}

	/** The delete did not happen after all: drop the snapshot. */
	public static function discard( ?int $itemId ): void {
		if ( $itemId && self::available() ) {
			Db::pdo()->prepare( 'DELETE FROM ' . self::TABLE . ' WHERE item_id = ?' )->execute( array( $itemId ) );
		}
	}

	/** Was this item kept in the recycle bin (still there after confirm())? */
	public static function kept( ?int $itemId ): bool {
		return $itemId !== null && self::item( $itemId ) !== null;
	}

	/** One recycle-bin item's row (without the snapshot), or null. */
	public static function item( int $itemId ): ?array {
		if ( ! self::available() ) {
			return null;
		}
		$st = Db::pdo()->prepare( 'SELECT item_id, type, object_id, title, summary, deleted_at, deleted_by FROM ' . self::TABLE . ' WHERE item_id = ?' );
		$st->execute( array( $itemId ) );
		$r = $st->fetch( \PDO::FETCH_ASSOC );

		return $r ?: null;
	}

	/** All items, newest first (without snapshots). */
	public static function items(): array {
		if ( ! self::available() ) {
			return array();
		}

		return Db::pdo()->query( 'SELECT r.item_id, r.type, r.object_id, r.title, r.summary, r.deleted_at, r.deleted_by, CONCAT(s.fname, \' \', s.lname) AS by_name
			FROM ' . self::TABLE . ' r LEFT JOIN staff s ON s.staff_id = r.deleted_by ORDER BY r.deleted_at DESC, r.item_id DESC' )->fetchAll( \PDO::FETCH_ASSOC );
	}

	/**
	 * Put the item back. Returns ['ok' => bool, 'message' => string, 'skipped' => int].
	 */
	public static function restore( int $itemId ): array {
		$pdo = Db::pdo();
		if ( ! $pdo || ! self::available() ) {
			return array( 'ok' => false, 'message' => 'The recycle bin is not available.', 'skipped' => 0 );
		}
		$st = $pdo->prepare( 'SELECT * FROM ' . self::TABLE . ' WHERE item_id = ?' );
		$st->execute( array( $itemId ) );
		$item = $st->fetch( \PDO::FETCH_ASSOC );
		$snap = $item ? json_decode( (string) $item['snapshot'], true ) : null;
		if ( $item && $item['type'] === 'upload' && is_array( $snap ) ) {
			return self::restoreUpload( $item, $snap );
		}
		if ( ! is_array( $snap ) || ( $snap['v'] ?? 0 ) !== 1 || ! isset( $snap['tables'] ) ) {
			return array( 'ok' => false, 'message' => 'This item cannot be read.', 'skipped' => 0 );
		}
		$meta    = self::schema();
		$roots   = (array) ( $snap['roots'] ?? array() );
		$skipped = 0;
		$pdo->beginTransaction();
		try {
			foreach ( $snap['tables'] as $table => $t ) {
				$isRoot = in_array( $table, $roots, true );
				if ( ! isset( $meta['columns'][ $table ] ) ) {
					if ( $isRoot ) {
						throw new \RuntimeException( "The table $table no longer exists." );
					}
					$skipped += count( $t['rows'] );
					continue;
				}
				$have = $meta['columns'][ $table ];
				$keep = array();
				foreach ( $t['cols'] as $i => $c ) {
					if ( isset( $have[ $c ] ) ) {
						$keep[ $i ] = $c;
					}
				}
				foreach ( $have as $c => $info ) {
					if ( ! in_array( $c, $keep, true ) && $info['required'] ) {
						throw new \RuntimeException( "The table $table has a new required column ($c); the item cannot be restored automatically." );
					}
				}
				foreach ( self::UNIQUE[ $table ] ?? array() as $ucol ) {
					$i = array_search( $ucol, $t['cols'], true );
					foreach ( $i === false ? array() : $t['rows'] as $row ) {
						$chk = $pdo->prepare( "SELECT COUNT(*) FROM `$table` WHERE `$ucol` = ?" );
						$chk->execute( array( self::decode( $row[ $i ] ) ) );
						if ( (int) $chk->fetchColumn() > 0 ) {
							throw new \RuntimeException( self::conflict( $table ) );
						}
					}
				}
				$sql = 'INSERT INTO `' . $table . '` (`' . implode( '`, `', $keep ) . '`) VALUES (' . implode( ', ', array_fill( 0, count( $keep ), '?' ) ) . ')';
				$ins = $pdo->prepare( $sql );
				foreach ( $t['rows'] as $row ) {
					$values = array();
					foreach ( array_keys( $keep ) as $i ) {
						$values[] = self::decode( $row[ $i ] ?? null );
					}
					try {
						$ins->execute( $values );
					} catch ( \PDOException $e ) {
						$code = (int) ( $e->errorInfo[1] ?? 0 );
						if ( $code === 1062 ) {
							throw new \RuntimeException( $isRoot
								? self::conflict( $table )
								: "Something with the same key already exists in $table." );
						}
						if ( in_array( $code, array( 1452, 1216 ), true ) && ! $isRoot ) {
							$skipped++; // a link to something that no longer exists
							continue;
						}
						throw $e;
					}
				}
			}
			if ( $item['type'] === 'box' ) {
				self::attachBox( $pdo, (int) $item['object_id'], (array) ( $snap['extra'] ?? array() ) );
			}
			$pdo->prepare( 'DELETE FROM ' . self::TABLE . ' WHERE item_id = ?' )->execute( array( $itemId ) );
			$pdo->commit();
			$stash = self::stashDir( $itemId );
			$dir   = self::filesDir( (string) $item['type'], (int) $item['object_id'] );
			if ( $dir && is_dir( $stash ) && ! file_exists( $dir ) && ! @rename( $stash, $dir ) ) {
				Log::warning( 'recycle_bin.files_not_restored', array( 'item' => $itemId, 'dir' => $dir ) );
			}
		} catch ( \Throwable $e ) {
			$pdo->rollBack();
			Log::warning( 'recycle_bin.restore_failed', array( 'item' => $itemId, 'type' => $item['type'], 'error' => $e->getMessage() ) );

			return array( 'ok' => false, 'message' => $e instanceof \RuntimeException ? $e->getMessage() : 'The item could not be restored (database error, see the log).', 'skipped' => 0 );
		}

		return array( 'ok' => true, 'message' => 'Restored.', 'skipped' => $skipped );
	}

	/**
	 * Put a restored box back into its guide: the same tab (by position, else by name) and section
	 * and column, at the end of the column; else the first section of the first tab.
	 */
	private static function attachBox( \PDO $pdo, int $plusletId, array $extra ): void {
		$subject = (int) ( $extra['subject_id'] ?? 0 );
		$st      = $pdo->prepare( 'SELECT COUNT(*) FROM subject WHERE subject_id = ?' );
		$st->execute( array( $subject ) );
		if ( ! $subject || ! (int) $st->fetchColumn() ) {
			throw new \RuntimeException( 'The guide this box belonged to no longer exists. Restore the guide first.' );
		}
		$find = $pdo->prepare( 'SELECT sec.section_id FROM section sec JOIN tab t ON t.tab_id = sec.tab_id
			WHERE t.subject_id = ? AND (t.tab_index = ? OR t.label = ?) ORDER BY (t.tab_index = ?) DESC, (sec.section_index = ?) DESC, sec.section_index LIMIT 1' );
		$find->execute( array( $subject, (int) ( $extra['tab_index'] ?? 0 ), (string) ( $extra['tab'] ?? '' ), (int) ( $extra['tab_index'] ?? 0 ), (int) ( $extra['section_index'] ?? 0 ) ) );
		$section = $find->fetchColumn();
		if ( ! $section ) {
			$first = $pdo->prepare( 'SELECT sec.section_id FROM section sec JOIN tab t ON t.tab_id = sec.tab_id WHERE t.subject_id = ? ORDER BY t.tab_index, sec.section_index LIMIT 1' );
			$first->execute( array( $subject ) );
			$section = $first->fetchColumn();
		}
		if ( ! $section ) {
			throw new \RuntimeException( 'The guide has no tab to put the box in. Add a tab in the guide editor, then restore again.' );
		}
		$col = max( 0, min( 2, (int) ( $extra['pcolumn'] ?? 0 ) ) );
		$row = $pdo->prepare( 'SELECT COALESCE(MAX(prow), 0) + 1 FROM pluslet_section WHERE section_id = ? AND pcolumn = ?' );
		$row->execute( array( $section, $col ) );
		$pdo->prepare( 'INSERT INTO pluslet_section (pluslet_id, section_id, pcolumn, prow) VALUES (?, ?, ?, ?)' )
			->execute( array( $plusletId, $section, $col, (int) $row->fetchColumn() ) );
	}

	/** Delete the snapshot for good. */
	public static function purge( int $itemId ): bool {
		if ( ! self::available() ) {
			return false;
		}
		$st = Db::pdo()->prepare( 'DELETE FROM ' . self::TABLE . ' WHERE item_id = ?' );
		$st->execute( array( $itemId ) );
		self::dropStash( $itemId );

		return $st->rowCount() > 0;
	}

	public static function purgeOlderThan( int $days ): int {
		if ( $days < 1 || ! self::available() ) {
			return 0;
		}
		$st = Db::pdo()->prepare( 'SELECT item_id FROM ' . self::TABLE . ' WHERE deleted_at < (NOW() - INTERVAL ? DAY)' );
		$st->execute( array( $days ) );
		$n = 0;
		foreach ( $st->fetchAll( \PDO::FETCH_COLUMN ) as $id ) {
			$n += self::purge( (int) $id ) ? 1 : 0;
		}

		return $n;
	}

	/* ------------------------------------------------------------------ internals */

	private static function conflict( string $table ): string {
		$what = array( 'subject' => 'A guide with the same ID or short form exists now. Change the short form of the newer guide, then restore again.',
			'title' => 'A record with the same ID exists now.' );

		return $what[ $table ] ?? "An item with the same ID already exists ($table).";
	}

	/** Columns, primary keys and cascading foreign keys of the current database. */
	public static function schema(): array {
		static $cache = null;
		if ( $cache !== null ) {
			return $cache;
		}
		$pdo  = Db::pdo();
		$cols = array();
		$st   = $pdo->query( "SELECT TABLE_NAME, COLUMN_NAME, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION" );
		foreach ( $st->fetchAll( \PDO::FETCH_NUM ) as list( $t, $c, $null, $def, $extra ) ) {
			$cols[ $t ][ $c ] = array( 'required' => $null === 'NO' && $def === null && stripos( (string) $extra, 'auto_increment' ) === false );
		}
		$pk = array();
		$st = $pdo->query( "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY TABLE_NAME, ORDINAL_POSITION" );
		foreach ( $st->fetchAll( \PDO::FETCH_NUM ) as list( $t, $c ) ) {
			$pk[ $t ][] = $c;
		}
		$fks = array(); // constraint => [child, parent, childCols, parentCols, rule]
		$st  = $pdo->query( "SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE
			FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
			  ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
			WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION" );
		foreach ( $st->fetchAll( \PDO::FETCH_NUM ) as list( $name, $child, $ccol, $parent, $pcol, $rule ) ) {
			$key = $child . '.' . $name;
			$fks[ $key ] = $fks[ $key ] ?? array( 'child' => $child, 'parent' => $parent, 'ccols' => array(), 'pcols' => array(), 'rule' => $rule );
			$fks[ $key ]['ccols'][] = $ccol;
			$fks[ $key ]['pcols'][] = $pcol;
		}
		$cache = array( 'columns' => $cols, 'pk' => $pk, 'fks' => array_values( $fks ) );

		return $cache;
	}

	private static function add( array &$rows, string $table, array $row, array $meta ): bool {
		$key = isset( $meta['pk'][ $table ] )
			? implode( "\x1f", array_map( fn( $c ) => (string) $row[ $c ], $meta['pk'][ $table ] ) )
			: md5( serialize( $row ) );
		if ( isset( $rows[ $table ][ $key ] ) ) {
			return false;
		}
		$rows[ $table ][ $key ] = $row;

		return true;
	}

	/** Add every row the database deletes with these rows (ON DELETE CASCADE), recursively. */
	private static function closure( array &$rows, array $meta ): void {
		$queue = array();
		foreach ( $rows as $t => $rs ) {
			foreach ( $rs as $r ) {
				$queue[] = array( $t, $r );
			}
		}
		$pdo = Db::pdo();
		while ( $queue ) {
			list( $table, $row ) = array_shift( $queue );
			foreach ( $meta['fks'] as $fk ) {
				if ( $fk['parent'] !== $table || $fk['rule'] !== 'CASCADE' ) {
					continue;
				}
				$vals = array();
				foreach ( $fk['pcols'] as $c ) {
					if ( ! array_key_exists( $c, $row ) || $row[ $c ] === null ) {
						continue 2;
					}
					$vals[] = $row[ $c ];
				}
				$where = implode( ' AND ', array_map( fn( $c ) => "`$c` = ?", $fk['ccols'] ) );
				$st    = $pdo->prepare( "SELECT * FROM `{$fk['child']}` WHERE $where" );
				$st->execute( $vals );
				foreach ( $st->fetchAll( \PDO::FETCH_ASSOC ) as $child ) {
					if ( self::add( $rows, $fk['child'], $child, $meta ) ) {
						$queue[] = array( $fk['child'], $child );
					}
				}
			}
		}
	}

	/** Tables ordered parents first (by foreign keys); roots keep their order among equals. */
	private static function order( array $tables, array $meta, array $roots ): array {
		$deps = array_fill_keys( $tables, array() );
		foreach ( $meta['fks'] as $fk ) {
			if ( isset( $deps[ $fk['child'] ] ) && isset( $deps[ $fk['parent'] ] ) && $fk['child'] !== $fk['parent'] ) {
				$deps[ $fk['child'] ][ $fk['parent'] ] = true;
			}
		}
		$rank = array_flip( array_merge( $roots, array_diff( $tables, $roots ) ) );
		$out  = array();
		while ( $deps ) {
			$ready = array_keys( array_filter( $deps, fn( $d ) => ! array_diff_key( $d, array_flip( $out ) ) ) );
			if ( ! $ready ) {
				$ready = array_keys( $deps ); // cycle: fall back to the given order
			}
			usort( $ready, fn( $a, $b ) => $rank[ $a ] <=> $rank[ $b ] );
			$out[] = $ready[0];
			unset( $deps[ $ready[0] ] );
		}

		return $out;
	}

	private static function summary( array $rows, string $type ): string {
		$parts = array();
		foreach ( self::COUNTED as $t => list( $one, $many ) ) {
			if ( $type === 'record' && $t === 'rank' ) {
				list( $one, $many ) = array( 'guide listing', 'guide listings' );
			}
			$n = isset( $rows[ $t ] ) ? count( $rows[ $t ] ) : 0;
			if ( $n ) {
				$parts[] = $n . ' ' . ( $n === 1 ? $one : $many );
			}
		}

		return implode( ', ', $parts );
	}

	/** @param mixed $v */
	private static function encode( $v ) {
		if ( is_string( $v ) && ! mb_check_encoding( $v, 'UTF-8' ) ) {
			return array( 'b64' => base64_encode( $v ) );
		}

		return $v;
	}

	/** @param mixed $v */
	private static function decode( $v ) {
		return is_array( $v ) && isset( $v['b64'] ) ? base64_decode( (string) $v['b64'] ) : $v;
	}
}
