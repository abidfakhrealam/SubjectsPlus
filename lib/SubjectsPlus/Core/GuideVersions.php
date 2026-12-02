<?php
/**
 * Version history of guide content: tabs, sections, box placement and the boxes themselves
 * (title, text, settings). Guide metadata (title, short form, owners …) is not versioned.
 *
 * A version is taken after every save in the guide builder (and once before the first change of a
 * guide that has no history yet, so the original is kept). Identical states are not stored twice.
 * Restoring first keeps the current state as a version, so a restore can itself be undone.
 * @since 4.8.0
 */

namespace SubjectsPlus\Core;

final class GuideVersions {
	public const TABLE = 'sp_guide_version';

	public static function available(): bool {
		return Db::pdo() !== null && Db::hasTable( self::TABLE );
	}

	/** How many versions to keep per guide ($sp_guide_versions_keep, default 50, minimum 5). */
	public static function keep(): int {
		$k = $GLOBALS['sp_guide_versions_keep'] ?? 50;

		return max( 5, (int) $k );
	}

	/** The guide's content as stored now. */
	public static function snapshot( int $subjectId ): array {
		$pdo  = Db::pdo();
		$tabs = $pdo->prepare( 'SELECT * FROM tab WHERE subject_id = ? ORDER BY tab_index, tab_id' );
		$tabs->execute( array( $subjectId ) );
		$out  = array( 'v' => 1, 'subject_id' => $subjectId, 'tabs' => array(), 'pluslets' => array() );
		$secQ = $pdo->prepare( 'SELECT * FROM section WHERE tab_id = ? ORDER BY section_index, section_id' );
		$boxQ = $pdo->prepare( 'SELECT ps.pluslet_id, ps.pcolumn, ps.prow, p.* FROM pluslet_section ps LEFT JOIN pluslet p ON p.pluslet_id = ps.pluslet_id
			WHERE ps.section_id = ? ORDER BY ps.pcolumn, ps.prow, ps.pluslet_section_id' );
		foreach ( $tabs->fetchAll( \PDO::FETCH_ASSOC ) as $tab ) {
			$secQ->execute( array( $tab['tab_id'] ) );
			$tab['sections'] = array();
			foreach ( $secQ->fetchAll( \PDO::FETCH_ASSOC ) as $sec ) {
				$boxQ->execute( array( $sec['section_id'] ) );
				$sec['boxes'] = array();
				foreach ( $boxQ->fetchAll( \PDO::FETCH_ASSOC ) as $b ) {
					$id = (int) $b['pluslet_id'];
					$sec['boxes'][] = array( 'pluslet_id' => $id, 'pcolumn' => (int) $b['pcolumn'], 'prow' => (int) $b['prow'] );
					if ( $b['type'] !== null && ! isset( $out['pluslets'][ $id ] ) ) {
						$row = $b;
						unset( $row['pcolumn'], $row['prow'] );
						$out['pluslets'][ $id ] = $row;
					}
				}
				$tab['sections'][] = $sec;
			}
			$out['tabs'][] = $tab;
		}

		return $out;
	}

	/** Store the current state (unless it equals the latest version). Returns the version id or null. */
	public static function capture( int $subjectId, string $note = '' ): ?int {
		if ( $subjectId <= 0 || ! self::available() ) {
			return null;
		}
		try {
			$snap = self::snapshot( $subjectId );
			if ( ! $snap['tabs'] ) {
				return null;
			}
			$json = json_encode( $snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
			$hash = hash( 'sha256', (string) json_encode( self::comparable( $snap ) ) );
			$pdo  = Db::pdo();
			$last = $pdo->prepare( 'SELECT content_hash FROM ' . self::TABLE . ' WHERE subject_id = ? ORDER BY version_id DESC LIMIT 1' );
			$last->execute( array( $subjectId ) );
			if ( $last->fetchColumn() === $hash ) {
				return null;
			}
			$st = $pdo->prepare( 'INSERT INTO ' . self::TABLE . ' (subject_id, created_at, staff_id, note, summary, content_hash, snapshot) VALUES (?, NOW(), ?, ?, ?, ?, ?)' );
			$st->execute( array( $subjectId, isset( $_SESSION['staff_id'] ) ? (int) $_SESSION['staff_id'] : null, mb_substr( $note, 0, 255 ),
				self::summary( $snap ), $hash, $json ) );
			$id = (int) $pdo->lastInsertId();
			self::prune( $subjectId );

			return $id;
		} catch ( \Throwable $e ) {
			// never let history break saving a guide
			Log::error( 'guide_versions.capture_failed', array( 'subject' => $subjectId, 'error' => $e->getMessage() ) );

			return null;
		}
	}

	/** Keep the original before the first change of a guide that has no history yet. */
	public static function baseline( int $subjectId ): void {
		if ( $subjectId > 0 && self::available() && ! self::count( $subjectId ) ) {
			self::capture( $subjectId, 'Before the first change recorded in the history' );
		}
	}

	public static function count( int $subjectId ): int {
		$st = Db::pdo()->prepare( 'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE subject_id = ?' );
		$st->execute( array( $subjectId ) );

		return (int) $st->fetchColumn();
	}

	/** Versions of a guide, newest first (without snapshots). */
	public static function versions( int $subjectId ): array {
		if ( ! self::available() ) {
			return array();
		}
		$st = Db::pdo()->prepare( 'SELECT v.version_id, v.created_at, v.note, v.summary, CONCAT(s.fname, \' \', s.lname) AS by_name
			FROM ' . self::TABLE . ' v LEFT JOIN staff s ON s.staff_id = v.staff_id WHERE v.subject_id = ? ORDER BY v.version_id DESC' );
		$st->execute( array( $subjectId ) );

		return $st->fetchAll( \PDO::FETCH_ASSOC );
	}

	public static function get( int $versionId ): ?array {
		if ( ! self::available() ) {
			return null;
		}
		$st = Db::pdo()->prepare( 'SELECT * FROM ' . self::TABLE . ' WHERE version_id = ?' );
		$st->execute( array( $versionId ) );
		$r = $st->fetch( \PDO::FETCH_ASSOC );
		if ( ! $r ) {
			return null;
		}
		$r['snapshot'] = json_decode( (string) $r['snapshot'], true );

		return is_array( $r['snapshot'] ) ? $r : null;
	}

	/**
	 * Put a version back. The current state is kept as a version first. Boxes that are in the
	 * guide now but not in the version go to the recycle bin. Returns ['ok', 'message'].
	 */
	public static function restore( int $versionId ): array {
		$v = self::get( $versionId );
		if ( ! $v ) {
			return array( 'ok' => false, 'message' => 'This version no longer exists.' );
		}
		$subject = (int) $v['subject_id'];
		$snap    = $v['snapshot'];
		$pdo     = Db::pdo();
		$exists  = $pdo->prepare( 'SELECT COUNT(*) FROM subject WHERE subject_id = ?' );
		$exists->execute( array( $subject ) );
		if ( ! (int) $exists->fetchColumn() ) {
			return array( 'ok' => false, 'message' => 'The guide no longer exists.' );
		}
		self::capture( $subject, 'Before restoring the version of ' . $v['created_at'] );
		$current   = self::snapshot( $subject );
		$keepIds   = array_map( 'intval', array_keys( (array) $snap['pluslets'] ) );
		$plusletCols = self::columns( 'pluslet' );
		$pdo->beginTransaction();
		try {
			// tabs (and with them sections and box placements) are replaced, as the guide builder does on save
			$pdo->prepare( 'DELETE ps FROM pluslet_section ps JOIN section sec ON sec.section_id = ps.section_id JOIN tab t ON t.tab_id = sec.tab_id WHERE t.subject_id = ?' )->execute( array( $subject ) );
			$pdo->prepare( 'DELETE sec FROM section sec JOIN tab t ON t.tab_id = sec.tab_id WHERE t.subject_id = ?' )->execute( array( $subject ) );
			$pdo->prepare( 'DELETE FROM tab WHERE subject_id = ?' )->execute( array( $subject ) );

			// boxes: put back the version's text and settings, or recreate boxes deleted since
			$has = $pdo->prepare( 'SELECT COUNT(*) FROM pluslet WHERE pluslet_id = ?' );
			foreach ( (array) $snap['pluslets'] as $id => $row ) {
				$row  = array_intersect_key( (array) $row, $plusletCols );
				$has->execute( array( (int) $id ) );
				if ( (int) $has->fetchColumn() ) {
					unset( $row['pluslet_id'] );
					$set = implode( ', ', array_map( fn( $c ) => "`$c` = ?", array_keys( $row ) ) );
					$pdo->prepare( "UPDATE pluslet SET $set WHERE pluslet_id = ?" )->execute( array_merge( array_values( $row ), array( (int) $id ) ) );
				} else {
					$row['pluslet_id'] = (int) $id;
					$pdo->prepare( 'INSERT INTO pluslet (`' . implode( '`, `', array_keys( $row ) ) . '`) VALUES (' . implode( ', ', array_fill( 0, count( $row ), '?' ) ) . ')' )
						->execute( array_values( $row ) );
					if ( RecycleSnapshot::available() ) { // the box is back: its copy in the recycle bin is no longer needed
						$pdo->prepare( "DELETE FROM " . RecycleSnapshot::TABLE . " WHERE type = 'box' AND object_id = ?" )->execute( array( (int) $id ) );
					}
				}
			}

			$tabCols = self::columns( 'tab' );
			$secCols = self::columns( 'section' );
			$map     = array();
			$newTabs = array();
			$placeQ  = $pdo->prepare( 'INSERT INTO pluslet_section (pluslet_id, section_id, pcolumn, prow) VALUES (?, ?, ?, ?)' );
			foreach ( (array) $snap['tabs'] as $tab ) {
				$old = (int) $tab['tab_id'];
				$row = array_intersect_key( $tab, $tabCols );
				unset( $row['tab_id'] );
				$row['subject_id'] = $subject;
				$pdo->prepare( 'INSERT INTO tab (`' . implode( '`, `', array_keys( $row ) ) . '`) VALUES (' . implode( ', ', array_fill( 0, count( $row ), '?' ) ) . ')' )->execute( array_values( $row ) );
				$map[ $old ] = (int) $pdo->lastInsertId();
				$newTabs[]   = array( $map[ $old ], $tab );
				foreach ( (array) $tab['sections'] as $sec ) {
					$srow = array_intersect_key( $sec, $secCols );
					unset( $srow['section_id'] );
					$srow['tab_id'] = $map[ $old ];
					$pdo->prepare( 'INSERT INTO section (`' . implode( '`, `', array_keys( $srow ) ) . '`) VALUES (' . implode( ', ', array_fill( 0, count( $srow ), '?' ) ) . ')' )->execute( array_values( $srow ) );
					$secId = (int) $pdo->lastInsertId();
					foreach ( (array) $sec['boxes'] as $b ) {
						$has->execute( array( (int) $b['pluslet_id'] ) );
						if ( (int) $has->fetchColumn() ) { // a shared box deleted since cannot come back here
							$placeQ->execute( array( (int) $b['pluslet_id'], $secId, (int) $b['pcolumn'], (int) $b['prow'] ) );
						}
					}
				}
			}
			// parent / child tab links point at the new tab ids
			foreach ( $newTabs as list( $newId, $tab ) ) {
				$children = json_decode( (string) ( $tab['children'] ?? '' ), true );
				$changed  = array();
				if ( is_array( $children ) ) {
					foreach ( $children as $i => $c ) {
						if ( is_array( $c ) && isset( $c['child'], $map[ (int) $c['child'] ] ) ) {
							$children[ $i ]['child'] = $map[ (int) $c['child'] ];
						}
					}
					$changed['children'] = json_encode( $children );
				}
				if ( isset( $tab['parent'] ) && ctype_digit( (string) $tab['parent'] ) && isset( $map[ (int) $tab['parent'] ] ) ) {
					$changed['parent'] = (string) $map[ (int) $tab['parent'] ];
				}
				foreach ( $changed as $col => $val ) {
					if ( isset( $tabCols[ $col ] ) ) {
						$pdo->prepare( "UPDATE tab SET `$col` = ? WHERE tab_id = ?" )->execute( array( $val, $newId ) );
					}
				}
			}
			$pdo->commit();
		} catch ( \Throwable $e ) {
			$pdo->rollBack();
			Log::error( 'guide_versions.restore_failed', array( 'version' => $versionId, 'error' => $e->getMessage() ) );

			return array( 'ok' => false, 'message' => 'The version could not be restored; the guide is unchanged. (' . $e->getMessage() . ')' );
		}

		// boxes that were in the guide but are not in this version: to the recycle bin (as the builder does)
		$dropped = 0;
		foreach ( array_diff( array_map( 'intval', array_keys( $current['pluslets'] ) ), $keepIds ) as $pid ) {
			$row = $current['pluslets'][ $pid ];
			if ( ( $row['type'] ?? '' ) === 'Special' || self::placedElsewhere( $pid ) ) {
				continue;
			}
			$place = self::placeOf( $current, $pid );
			$item  = RecycleSnapshot::capture( 'box', $pid, trim( strip_tags( html_entity_decode( (string) $row['title'], ENT_QUOTES, 'UTF-8' ) ) ), $place + array( 'subject_id' => $subject, 'guide' => self::guideName( $subject ) ) );
			$pdo->prepare( "DELETE FROM pluslet WHERE pluslet_id = ? AND type <> 'Special'" )->execute( array( $pid ) );
			RecycleSnapshot::confirm( $item );
			$dropped++;
		}
		self::capture( $subject, 'Restored the version of ' . $v['created_at'] );

		return array( 'ok' => true, 'message' => 'Restored.' . ( $dropped ? " $dropped box(es) added since then went to the Recycle Bin." : '' ) );
	}

	/**
	 * What changed from version A to version B (B = null: the current state). Returns
	 * ['tabs' => [[label, status]], 'boxes' => [[title, status, tab, diff html]]].
	 */
	public static function compare( array $a, ?array $b ): array {
		$b    = $b ?? array();
		$out  = array( 'tabs' => array(), 'boxes' => array() );
		$la   = array_map( fn( $t ) => (string) $t['label'], $a['tabs'] ?? array() );
		$lb   = array_map( fn( $t ) => (string) $t['label'], $b['tabs'] ?? array() );
		foreach ( array_diff( $lb, $la ) as $l ) {
			$out['tabs'][] = array( $l, 'added' );
		}
		foreach ( array_diff( $la, $lb ) as $l ) {
			$out['tabs'][] = array( $l, 'removed' );
		}
		if ( ! array_diff( $la, $lb ) && ! array_diff( $lb, $la ) && $la !== $lb ) {
			$out['tabs'][] = array( implode( ' · ', $lb ), 'reordered' );
		}
		$pa = $a['pluslets'] ?? array();
		$pb = $b['pluslets'] ?? array();
		foreach ( $pb + $pa as $id => $row ) {
			$tab = self::tabOf( isset( $pb[ $id ] ) ? $b : $a, (int) $id );
			if ( ! isset( $pa[ $id ] ) ) {
				$out['boxes'][] = array( self::boxTitle( $row ), 'added', $tab, '' );
			} elseif ( ! isset( $pb[ $id ] ) ) {
				$out['boxes'][] = array( self::boxTitle( $row ), 'removed', $tab, '' );
			} else {
				$ta = self::text( $pa[ $id ] );
				$tb = self::text( $pb[ $id ] );
				$moved = self::tabOf( $a, (int) $id ) !== $tab;
				if ( $ta !== $tb || (string) $pa[ $id ]['title'] !== (string) $pb[ $id ]['title'] ) {
					$out['boxes'][] = array( self::boxTitle( $row ), 'changed', $tab, self::diff( $ta, $tb ) );
				} elseif ( (string) $pa[ $id ]['body'] !== (string) $pb[ $id ]['body'] ) {
					$out['boxes'][] = array( self::boxTitle( $row ), 'formatting', $tab, '' );
				} elseif ( $moved ) {
					$out['boxes'][] = array( self::boxTitle( $row ), 'moved', $tab, '' );
				} elseif ( self::settings( $pa[ $id ] ) !== self::settings( $pb[ $id ] ) ) {
					$out['boxes'][] = array( self::boxTitle( $row ), 'settings', $tab, '' );
				}
			}
		}

		return $out;
	}

	/**
	 * Difference as HTML (<del>/<ins>), word by word; for long texts line by line; plain text in,
	 * escaped text out.
	 */
	public static function diff( string $a, string $b ): string {
		$words = fn( $t ) => preg_split( '/(\s+)/u', $t, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: array();
		$x = $words( $a );
		$y = $words( $b );
		if ( count( $x ) * count( $y ) > 250000 ) {
			$x = preg_split( '/(\n)/u', $a, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: array();
			$y = preg_split( '/(\n)/u', $b, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: array();
			if ( count( $x ) * count( $y ) > 250000 ) {
				return '<del>' . Html::e( $a ) . '</del> <ins>' . Html::e( $b ) . '</ins>';
			}
		}

		return self::lcsHtml( $x, $y );
	}

	private static function lcsHtml( array $x, array $y ): string {
		$n = count( $x );
		$m = count( $y );
		$l = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			for ( $j = $m - 1; $j >= 0; $j-- ) {
				$l[ $i ][ $j ] = $x[ $i ] === $y[ $j ] ? $l[ $i + 1 ][ $j + 1 ] + 1 : max( $l[ $i + 1 ][ $j ], $l[ $i ][ $j + 1 ] );
			}
		}
		$out = '';
		/** @var array<string, string> $buf */
		$buf = array( 'del' => '', 'ins' => '' );
		$flush = function () use ( &$out, &$buf ) {
			foreach ( array( 'del', 'ins' ) as $t ) {
				if ( strlen( $buf[ $t ] ) > 0 ) {
					$out .= "<$t>" . Html::e( $buf[ $t ] ) . "</$t>";
					$buf[ $t ] = '';
				}
			}
		};
		$i = 0;
		$j = 0;
		while ( $i < $n || $j < $m ) {
			if ( $i < $n && $j < $m && $x[ $i ] === $y[ $j ] ) {
				$flush();
				$out .= Html::e( $x[ $i ] );
				$i++;
				$j++;
			} elseif ( $j < $m && ( $i >= $n || $l[ $i ][ $j + 1 ] >= $l[ $i + 1 ][ $j ] ) ) {
				$buf['ins'] .= $y[ $j++ ];
			} else {
				$buf['del'] .= $x[ $i++ ];
			}
		}
		$flush();

		return $out;
	}

	/* ------------------------------------------------------------------ helpers */

	private static function prune( int $subjectId ): void {
		$keep = self::keep();
		$st   = Db::pdo()->prepare( 'SELECT version_id FROM ' . self::TABLE . ' WHERE subject_id = ? ORDER BY version_id DESC LIMIT 1000 OFFSET ' . $keep );
		$st->execute( array( $subjectId ) );
		$old = array_map( 'intval', $st->fetchAll( \PDO::FETCH_COLUMN ) );
		if ( $old ) {
			Db::pdo()->exec( 'DELETE FROM ' . self::TABLE . ' WHERE version_id IN (' . implode( ',', $old ) . ')' );
		}
	}

	/** The parts that matter for "did anything change" (no database ids, which change on every save). */
	private static function comparable( array $snap ): array {
		$tabs = array();
		foreach ( $snap['tabs'] as $t ) {
			$secs = array();
			foreach ( $t['sections'] as $s ) {
				$secs[] = array( $s['layout'] ?? '', array_map( fn( $b ) => array( $b['pluslet_id'], $b['pcolumn'], $b['prow'] ), $s['boxes'] ) );
			}
			$tabs[] = array( $t['label'], $t['external_url'] ?? '', $t['visibility'] ?? '', $secs );
		}
		$boxes = $snap['pluslets'];
		ksort( $boxes );

		return array( $tabs, $boxes );
	}

	private static function summary( array $snap ): string {
		$tabs = count( $snap['tabs'] );
		$boxes = count( $snap['pluslets'] );

		return $tabs . ' ' . ( $tabs === 1 ? 'tab' : 'tabs' ) . ', ' . $boxes . ' ' . ( $boxes === 1 ? 'box' : 'boxes' );
	}

	private static function columns( string $table ): array {
		$st = Db::pdo()->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?' );
		$st->execute( array( $table ) );

		return array_flip( $st->fetchAll( \PDO::FETCH_COLUMN ) );
	}

	private static function placedElsewhere( int $plusletId ): bool {
		$st = Db::pdo()->prepare( 'SELECT COUNT(*) FROM pluslet_section WHERE pluslet_id = ?' );
		$st->execute( array( $plusletId ) );

		return (int) $st->fetchColumn() > 0;
	}

	private static function placeOf( array $snap, int $plusletId ): array {
		foreach ( $snap['tabs'] as $t ) {
			foreach ( $t['sections'] as $s ) {
				foreach ( $s['boxes'] as $b ) {
					if ( $b['pluslet_id'] === $plusletId ) {
						return array( 'tab' => (string) $t['label'], 'tab_index' => (int) $t['tab_index'], 'section_index' => (int) $s['section_index'], 'pcolumn' => $b['pcolumn'] );
					}
				}
			}
		}

		return array();
	}

	private static function tabOf( array $snap, int $plusletId ): string {
		return (string) ( self::placeOf( $snap, $plusletId )['tab'] ?? '' );
	}

	private static function guideName( int $subjectId ): string {
		$st = Db::pdo()->prepare( 'SELECT subject FROM subject WHERE subject_id = ?' );
		$st->execute( array( $subjectId ) );

		return (string) $st->fetchColumn();
	}

	private static function boxTitle( array $row ): string {
		$t = trim( html_entity_decode( strip_tags( (string) ( $row['title'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		return $t !== '' ? $t : ( (string) ( $row['type'] ?? 'Box' ) . ' box' );
	}

	/** Readable text of a box: its title and body without markup. */
	private static function text( array $row ): string {
		$body = preg_replace( '#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", (string) ( $row['body'] ?? '' ) );
		$text = html_entity_decode( strip_tags( (string) $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( "/[ \t\x{00a0}]+/u", ' ', (string) preg_replace( "/\n\s*/", "\n", $text ) ) );
	}

	private static function settings( array $row ): array {
		unset( $row['title'], $row['body'] );

		return $row;
	}
}
