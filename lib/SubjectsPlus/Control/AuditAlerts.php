<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Settings;

/**
 * Alerts (4.8.8): an email (and, if set, a Slack / Teams / chat webhook message) when something in the audit log
 * needs a person's attention: permission changes, a burst of failed sign-ins, settings and plugin changes,
 * deletions. Called by AuditLog::add() for every entry; set up under Admin → Alerts. At most 30 alerts an hour
 * are sent, and one "failed sign-ins" alert per hour.
 */
final class AuditAlerts {
	/** Categories: setting key => [label, action patterns]. */
	public const CATEGORIES = array(
		'permissions' => array( 'Permissions and accounts', array( 'user.permissions', 'user.create', 'user.delete', 'auth.two_factor_off', 'auth.two_factor_reset', 'sso.provision', 'sso.roles', 'api.client.create', 'api.client.delete' ) ),
		'signin'      => array( 'Many failed sign-ins', array( 'auth.login_failed', 'auth.login_blocked' ) ),
		'settings'    => array( 'Settings, themes, plugins and upgrades', array( 'settings.*', 'alerts.update', 'sso.map', 'plugin.*', 'theme.activate', 'theme.import', 'system.upgrade', 'api.client.update', 'api.client.toggle' ) ),
		'deletions'   => array( 'Deletions', array( 'recycle.purge', 'file.delete', 'readinglist.delete', 'event.delete', 'collections.delete', 'guide.delete', 'record.delete' ) ),
	);

	private static bool $busy = false;

	public static function recipients( string $key = 'alerts.audit_to' ): array {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) Settings::get( $key, '' ) ) ?: array() as $a ) {
			if ( filter_var( $a, FILTER_VALIDATE_EMAIL ) ) {
				$out[] = strtolower( $a );
			}
		}

		return array_values( array_unique( $out ) );
	}

	/** Which category an action belongs to, or ''. */
	public static function category( string $action ): string {
		foreach ( self::CATEGORIES as $cat => $def ) {
			foreach ( $def[1] as $p ) {
				if ( $p === $action || ( substr( $p, -1 ) === '*' && strpos( $action, substr( $p, 0, -1 ) ) === 0 ) ) {
					return $cat;
				}
			}
		}

		return '';
	}

	/** Called for every audit entry; never throws. */
	public static function onAudit( string $action, string $summary, string $who, string $ip ): void {
		if ( self::$busy ) {
			return;
		}
		self::$busy = true;
		try {
			$cat = self::category( $action );
			if ( $cat === '' || ! Settings::get( 'alerts.' . $cat, in_array( $cat, array( 'permissions', 'signin' ), true ) ) ) {
				return;
			}
			if ( ! self::recipients() && self::webhook() === '' ) {
				return;
			}
			if ( $cat === 'signin' ) {
				$n = self::recentFailures();
				$t = (int) Settings::get( 'alerts.failed_threshold', 10 );
				if ( $n < $t || ! RateLimiter::ready() || ! RateLimiter::hit( 'alerts:signin', 1, 3600 )[0] ) {
					return;
				}
				$summary = sprintf( '%d failed or blocked sign-ins in the last 15 minutes (latest from %s).', $n, $ip );
				$who     = '';
			}
			self::send( self::CATEGORIES[ $cat ][0], $summary . ( $who !== '' && $who !== 'cli' ? ' — by ' . $who : '' ) . ( $ip !== '' && $cat !== 'signin' ? ' (' . $ip . ')' : '' ) );
		} catch ( \Throwable $e ) {
			error_log( 'SubjectsPlus alert not sent: ' . $e->getMessage() );
		} finally {
			self::$busy = false;
		}
	}

	public static function recentFailures(): int {
		$r = Schema::conn()->query( "SELECT COUNT(*) FROM audit_log WHERE action IN ('auth.login_failed', 'auth.login_blocked') AND created_at > NOW() - INTERVAL 15 MINUTE" );

		return $r ? (int) $r->fetchColumn() : 0;
	}

	public static function webhook(): string {
		$u = trim( (string) Settings::get( 'alerts.webhook', '' ) );

		return preg_match( '#^https://[^\s"\'<>]+$#i', $u ) || ( ! empty( $GLOBALS['sp_alerts_allow_http_webhook'] ) && preg_match( '#^http://[^\s"\'<>]+$#i', $u ) ) ? $u : '';
	}

	/**
	 * Send one alert by email and webhook. $lines: extra lines (shown as a list). Returns true when anything went out.
	 * @param string[] $lines
	 */
	public static function send( string $title, string $text, array $lines = array(), ?array $to = null ): bool {
		if ( RateLimiter::ready() && ! RateLimiter::hit( 'alerts:any', 30, 3600 )[0] ) {
			return false;
		}
		$site = trim( (string) ( $GLOBALS['resource_name'] ?? 'SubjectsPlus' ) );
		$base = rtrim( (string) ( $GLOBALS['BaseURL'] ?? '' ), '/' );
		$sent = false;
		$to   = $to ?? self::recipients();
		if ( $to && function_exists( 'sp_send_mail' ) ) {
			$h    = fn( $s ) => htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
			$html = '<p><strong>' . $h( $title ) . '</strong></p><p>' . $h( $text ) . '</p>'
				. ( $lines ? '<ul><li>' . implode( '</li><li>', array_map( $h, array_slice( $lines, 0, 100 ) ) ) . '</li></ul>' . ( count( $lines ) > 100 ? '<p>…and ' . ( count( $lines ) - 100 ) . ' more.</p>' : '' ) : '' )
				. '<p><a href="' . $h( $base . '/control/admin/audit_log.php' ) . '">Audit log</a> · <a href="' . $h( $base . '/control/admin/alerts.php' ) . '">Alert settings</a></p>';
			$sent = sp_send_mail( (string) ( $GLOBALS['administrator_email'] ?? '' ), implode( ',', $to ), '[' . $site . '] ' . $title, $html ) || $sent;
		}
		$hook = self::webhook();
		if ( $hook !== '' ) {
			$msg = '*' . $title . '* — ' . $text . ( $lines ? "\n• " . implode( "\n• ", array_slice( $lines, 0, 20 ) ) : '' ) . "\n" . $base . '/control/admin/audit_log.php';
			$ctx = stream_context_create( array( 'http' => array( 'method' => 'POST', 'timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0,
				'header' => "Content-Type: application/json\r\n", 'content' => (string) json_encode( array( 'text' => '[' . $site . '] ' . $msg ) ) ) ) );
			$ok   = @file_get_contents( $hook, false, $ctx, 0, 4096 ) !== false;
			$sent = $ok || $sent;
		}

		return $sent;
	}
}
