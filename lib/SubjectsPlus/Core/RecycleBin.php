<?php
namespace SubjectsPlus\Core;

/**
 * Recoverable deletion. Content types register a provider (a table with deleted_at / deleted_by);
 * deleting sets deleted_at, the recycle bin lists those rows, restores them (deleted_at = NULL) or
 * purges them for good. Items older than the retention period ($sp_recycle_retention_days,
 * default 30; 0 = keep until purged by hand) are purged by `php tools/recycle-bin.php --purge-expired`
 * (run it from the daily task). Plugins add content types with the "recycle_bin.providers" filter.
 * Guides, records, FAQs, videos and TalkBack are deleted by legacy code; they are kept as snapshots
 * instead (RecycleSnapshot), so their tables need no deleted_at column.
 */
final class RecycleBin {
	/** type => [label, table, id column, title column, permission tag] */
	public static function providers(): array {
		$p = array( 'event' => array( 'Event', 'sp_event', 'event_id', 'title', 'events' ) );
		$p = (array) Hooks::applyFilters( 'recycle_bin.providers', $p );

		return array_filter( $p, fn( $d ) => is_array( $d ) && count( $d ) === 5 && preg_match( '/^[a-z_][a-z0-9_]*$/', $d[1] . $d[2] . $d[3] ) );
	}

	public static function retentionDays(): int {
		return max( 0, (int) ( $GLOBALS['sp_recycle_retention_days'] ?? 30 ) );
	}

	/**
	 * May the current user restore this item? Soft-deleted types: the type's permission. Snapshot
	 * types (guides, records, …): the type's permission, or the person who deleted the item.
	 */
	public static function canManage( string $type, int $id, callable $can ): bool {
		if ( isset( self::providers()[ $type ] ) ) {
			return (bool) $can( self::providers()[ $type ][4] );
		}
		$def  = RecycleSnapshot::types()[ $type ] ?? null;
		$item = $def ? RecycleSnapshot::item( $id ) : null;
		if ( ! $item || $item['type'] !== $type ) {
			return false;
		}

		return $can( $def[1] ) || ( ! empty( $_SESSION['staff_id'] ) && (int) $item['deleted_by'] === (int) $_SESSION['staff_id'] );
	}

	/** Restore and say what happened: ['ok' => bool, 'message' => string, 'skipped' => int]. */
	public static function restoreItem( string $type, int $id ): array {
		if ( isset( self::providers()[ $type ] ) ) {
			$ok = self::restore( $type, $id );

			return array( 'ok' => $ok, 'message' => $ok ? 'Restored.' : 'The item is no longer in the recycle bin.', 'skipped' => 0 );
		}
		$item = RecycleSnapshot::item( $id );
		if ( ! $item || $item['type'] !== $type ) {
			return array( 'ok' => false, 'message' => 'The item is no longer in the recycle bin.', 'skipped' => 0 );
		}

		return RecycleSnapshot::restore( $id );
	}

	/** Deleted items the current user may see: list of [type, id, title, deleted_at, deleted_by_name, purge_on]. */
	public static function items( callable $can ): array {
		$out  = array();
		$days = self::retentionDays();
		$me   = (int) ( $_SESSION['staff_id'] ?? 0 );
		$types = RecycleSnapshot::types();
		foreach ( RecycleSnapshot::items() as $r ) {
			$def = $types[ $r['type'] ] ?? null;
			if ( ! $def || ! ( $can( $def[1] ) || ( $me && (int) $r['deleted_by'] === $me ) ) ) {
				continue;
			}
			$out[] = array( 'type' => $r['type'], 'label' => $def[0], 'id' => (int) $r['item_id'], 'title' => (string) $r['title'], 'summary' => (string) $r['summary'],
				'deleted_at' => $r['deleted_at'], 'deleted_by' => trim( (string) $r['by_name'] ),
				'purge_on' => $days ? date( 'Y-m-d', strtotime( $r['deleted_at'] . " +$days days" ) ) : '' );
		}
		foreach ( self::providers() as $type => list( $label, $table, $idc, $titlec, $perm ) ) {
			if ( ! $can( $perm ) || ! Db::hasTable( $table ) ) {
				continue;
			}
			$st = Db::pdo()->query( "SELECT t.`$idc` AS id, t.`$titlec` AS title, t.deleted_at, CONCAT(s.fname, ' ', s.lname) AS by_name
				FROM `$table` t LEFT JOIN staff s ON s.staff_id = t.deleted_by WHERE t.deleted_at IS NOT NULL ORDER BY t.deleted_at DESC" );
			foreach ( $st->fetchAll() as $r ) {
				$out[] = array( 'type' => $type, 'label' => $label, 'id' => (int) $r['id'], 'title' => (string) $r['title'], 'summary' => '', 'deleted_at' => $r['deleted_at'],
					'deleted_by' => trim( (string) $r['by_name'] ), 'purge_on' => $days ? date( 'Y-m-d', strtotime( $r['deleted_at'] . " +$days days" ) ) : '' );
			}
		}
		usort( $out, fn( $a, $b ) => strcmp( $b['deleted_at'], $a['deleted_at'] ) );

		return $out;
	}

	public static function restore( string $type, int $id ): bool {
		$p = self::providers()[ $type ] ?? null;
		if ( ! $p ) {
			return false;
		}
		$st = Db::pdo()->prepare( "UPDATE `{$p[1]}` SET deleted_at = NULL, deleted_by = NULL WHERE `{$p[2]}` = ? AND deleted_at IS NOT NULL" );
		$st->execute( array( $id ) );

		return $st->rowCount() > 0;
	}

	/** Delete for good — only items already in the recycle bin. */
	public static function purge( string $type, int $id ): bool {
		$p = self::providers()[ $type ] ?? null;
		if ( ! $p ) {
			$item = RecycleSnapshot::item( $id );

			return $item && $item['type'] === $type && RecycleSnapshot::purge( $id );
		}
		$st = Db::pdo()->prepare( "DELETE FROM `{$p[1]}` WHERE `{$p[2]}` = ? AND deleted_at IS NOT NULL" );
		$st->execute( array( $id ) );

		return $st->rowCount() > 0;
	}

	/** Purge items past the retention period. Returns the number purged per type. */
	public static function purgeExpired(): array {
		$days = self::retentionDays();
		$out  = array();
		if ( ! $days ) {
			return $out;
		}
		foreach ( self::providers() as $type => list( , $table ) ) {
			if ( Db::hasTable( $table ) ) {
				$st            = Db::pdo()->prepare( "DELETE FROM `$table` WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL ? DAY)" );
				$st->execute( array( $days ) );
				$out[ $type ] = $st->rowCount();
			}
		}
		$out['guides, records, FAQs, videos, TalkBack'] = RecycleSnapshot::purgeOlderThan( $days );

		return $out;
	}
}
