<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Settings;

/**
 * Database link-status alerts (4.8.8): after each run of the link checker, one message lists the A–Z databases
 * whose link has just been found broken (failed twice in a row) and those that work again. Sent once per link
 * (link_check.alerted_at), by email to alerts.links_to (or the audit alert recipients) and to the alert webhook.
 * Set up under Admin → Alerts. Called by ScheduledLinkCheck::run().
 */
final class LinkAlerts {

	public static function ready(): bool {
		return ScheduledLinkCheck::ready() && Schema::hasColumn( 'link_check', 'alerted_at' );
	}

	public static function recipients(): array {
		$to = AuditAlerts::recipients( 'alerts.links_to' );

		return $to ?: AuditAlerts::recipients();
	}

	/**
	 * Find new broken and fixed database links and send one alert. Returns [broken, fixed] counts.
	 * @return array{0: int, 1: int}
	 */
	public static function run(): array {
		if ( ! self::ready() || ! Settings::get( 'alerts.links', true ) ) {
			return array( 0, 0 );
		}
		$c      = Schema::conn();
		$sel    = "SELECT DISTINCT lc.url_hash, lc.url, lc.status, lc.message, t.title FROM link_check lc
			JOIN link_check_source s ON s.url_hash = lc.url_hash AND s.source_type = 'record' JOIN title t ON t.title_id = s.source_id WHERE lc.ignored = 0 AND ";
		$broken = $c->query( $sel . 'lc.fail_count >= 2 AND lc.alerted_at IS NULL ORDER BY t.title' )->fetchAll( \PDO::FETCH_ASSOC );
		$fixed  = $c->query( $sel . "lc.fail_count = 0 AND lc.result IN ('ok', 'redirect') AND lc.alerted_at IS NOT NULL ORDER BY t.title" )->fetchAll( \PDO::FETCH_ASSOC );
		if ( ! $broken && ! $fixed ) {
			return array( 0, 0 );
		}
		$txt   = fn( $s ) => html_entity_decode( strip_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$lines = array();
		foreach ( $broken as $b ) {
			$lines[] = 'Broken: ' . $txt( $b['title'] ) . ' — ' . $b['url'] . ' (' . ( (int) $b['status'] ? 'HTTP ' . (int) $b['status'] : $b['message'] ) . ')';
		}
		foreach ( $fixed as $f ) {
			$lines[] = 'Working again: ' . $txt( $f['title'] ) . ' — ' . $f['url'];
		}
		$sent = AuditAlerts::send( 'Database links: ' . count( $broken ) . ' broken, ' . count( $fixed ) . ' working again',
			'The link checker found changes in the links of A–Z databases. Fix them in the records, or mark a link as ignored under Guides → Guide Health → Broken links.', $lines, self::recipients() );
		if ( $sent || ( ! self::recipients() && AuditAlerts::webhook() === '' ) ) {
			$mark = $c->prepare( 'UPDATE link_check SET alerted_at = ? WHERE url_hash = ?' );
			foreach ( $broken as $b ) {
				$mark->execute( array( date( 'Y-m-d H:i:s' ), $b['url_hash'] ) );
			}
			foreach ( $fixed as $f ) {
				$mark->execute( array( null, $f['url_hash'] ) );
			}
		}

		return array( count( $broken ), count( $fixed ) );
	}

	/** Database links that are broken now (for Admin → Alerts and Site Health). */
	public static function current(): array {
		return array_values( array_filter( ScheduledLinkCheck::problems( 'record' ), fn( $p ) => in_array( $p['result'], array( 'broken', 'error' ), true ) ) );
	}
}
