<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Control\Install\Environment;
use SubjectsPlus\Control\Install\Requirements;

/**
 * Admin → System Health: everything an administrator should check after installing or upgrading, in one list.
 * Each check: [group, name, state ok|warn|fail|info, detail, how to fix].
 */
class SystemHealth {

	/** PHP branches that still get security fixes (https://www.php.net/supported-versions.php) */
	const PHP_SECURITY_UNTIL = array( '8.1' => '2025-12-31', '8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31' );

	public static function run() {
		$c    = array();
		$root = Environment::root();
		$conn = Schema::conn();

		// ---------------------------------------------------------------- versions
		$c[] = array( 'Versions', 'SubjectsPlus', 'info', (string) ( $GLOBALS['sp_version'] ?? '?' ), '' );
		$br  = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$eol = self::PHP_SECURITY_UNTIL[ $br ] ?? null;
		$c[] = array( 'Versions', 'PHP', $eol === null ? 'warn' : ( strtotime( $eol ) < time() ? 'warn' : 'ok' ), PHP_VERSION . ( $eol ? ' (security fixes until ' . $eol . ')' : '' ),
			$eol !== null && strtotime( $eol ) >= time() ? '' : 'This PHP version no longer gets security fixes: move to PHP 8.3 or 8.4.' );
		$db  = (string) $conn->query( 'SELECT VERSION()' )->fetchColumn();
		$c[] = array( 'Versions', 'Database server', 'info', $db, '' );
		$mode = (string) $conn->query( 'SELECT @@SESSION.sql_mode' )->fetchColumn();
		$c[]  = array( 'Versions', 'SQL mode (this connection)', 'info', $mode !== '' ? $mode : '(none)', '' );

		// ---------------------------------------------------------------- database
		require_once $root . '/tools/migrations.php';
		$pending = 0;
		try {
			$pending = sp_migrate_pending_count( $conn );
		} catch ( \Throwable $e ) {
		}
		$c[] = array( 'Database', 'Database updates', $pending ? 'fail' : 'ok', $pending ? $pending . ' not applied' : 'all applied',
			$pending ? 'Admin → Upgrade (or php tools/migrate.php).' : '' );
		$size = $conn->query( "SELECT ROUND(SUM(data_length + index_length) / 1048576, 1) FROM information_schema.tables WHERE table_schema = DATABASE()" )->fetchColumn();
		$c[]  = array( 'Database', 'Size', 'info', $size . ' MB', '' );
		foreach ( array( 'stats' => 'usage statistics rows', 'audit_log' => 'audit log entries', 'login_attempt' => 'sign-in attempts' ) as $t => $l ) {
			if ( Schema::hasTable( $t ) ) {
				$n   = (int) $conn->query( "SELECT COUNT(*) FROM `$t`" )->fetchColumn();
				$c[] = array( 'Database', ucfirst( $l ), 'info', number_format( $n ), '' );
			}
		}
		$tz = $conn->query( "SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW())" )->fetchColumn();
		$pz = (int) round( ( new \DateTime() )->getOffset() / 60 );
		$c[] = array( 'Database', 'Time zone matches PHP', abs( (int) $tz - $pz ) <= 1 ? 'ok' : 'warn', 'database UTC' . sprintf( '%+d', (int) $tz / 60 ) . ', PHP ' . date_default_timezone_get(),
			abs( (int) $tz - $pz ) <= 1 ? '' : 'Set date.timezone in php.ini to the database server\'s time zone (or the other way round): dates in reports and reminders shift otherwise.' );

		// ---------------------------------------------------------------- PHP / folders / web server (same checks as the installer)
		foreach ( Requirements::run( (string) ( $GLOBALS['BaseURL'] ?? '' ) ) as $r ) {
			if ( $r[1] === 'control/includes writable' ) {
				$r = array( 'Folders', 'control/includes read-only', $r[2] === 'warn' ? 'warn' : 'ok',
					$r[2] === 'warn' ? 'The web server can change config.php.' : 'yes', $r[2] === 'warn' ? 'chown -R root:root control/includes; chown root:www-data control/includes/config.php; chmod 640 control/includes/config.php' : '' );
			}
			if ( $r[1] === 'HTTPS' ) {
				$https = stripos( (string) ( $GLOBALS['BaseURL'] ?? '' ), 'https://' ) === 0;
				$r     = array( 'Web server', 'Site address uses HTTPS', $https ? 'ok' : 'warn', (string) ( $GLOBALS['BaseURL'] ?? '' ),
					$https ? ( empty( $GLOBALS['sp_force_https'] ) ? 'Optional: set $sp_force_https = TRUE so plain-HTTP visits are redirected.' : '' ) : 'Use HTTPS on a live site and update the site address in Admin → Config Site.' );
			}
			$c[] = $r;
		}
		$free = @disk_free_space( $root );
		if ( $free !== false ) {
			$c[] = array( 'Folders', 'Free disk space', $free < 500 * 1048576 ? 'warn' : 'ok', round( $free / 1073741824, 1 ) . ' GB', $free < 500 * 1048576 ? 'Less than 500 MB free.' : '' );
		}

		// ---------------------------------------------------------------- installation
		$left = array();
		foreach ( array( 'control/setup-config.php', 'control/install.php', 'control/includes/install-code.php' ) as $f ) {
			if ( file_exists( $root . '/' . $f ) ) {
				$left[] = $f;
			}
		}
		$c[] = array( 'Installation', 'Installer', Environment::isInstalled() ? 'ok' : 'fail', Environment::isInstalled() ? 'switched off (installation complete)' : 'not locked', '' );
		$c[] = array( 'Installation', 'Leftover files', $left ? 'warn' : 'ok', $left ? implode( ', ', $left ) : 'none', $left ? 'rm ' . implode( ' ', $left ) : '' );
		$c[] = array( 'Installation', 'Debug output', ! empty( $GLOBALS['sp_debug'] ) ? 'warn' : 'ok', ! empty( $GLOBALS['sp_debug'] ) ? '$sp_debug is on' : 'off',
			! empty( $GLOBALS['sp_debug'] ) ? 'Set $sp_debug = FALSE in config.php on a live site.' : '' );
		$secret = (string) ( $GLOBALS['salt'] ?? '' );
		$shipped = $secret === 'a5h&vv5$#45'; // the value in config-default.php
		$c[] = array( 'Installation', 'Secret salt', $shipped ? 'fail' : ( strlen( $secret ) >= 16 ? 'ok' : 'warn' ), $shipped ? 'still the published default' : ( strlen( $secret ) >= 16 ? 'set' : 'short or missing' ),
			strlen( $secret ) >= 16 && ! $shipped ? '' : 'Set a long random $salt in config.php (or the SP_SALT environment variable); staff sign in again afterwards.' );

		// ---------------------------------------------------------------- themes (moved to subjects/themes/ in 4.8.3)
		$theme = \SubjectsPlus\Core\ThemeManager::active();
		$old   = array_keys( \SubjectsPlus\Core\ThemeManager::inOldFolder() );
		$c[]   = array( 'Themes', 'Active theme', 'info', $theme . ' (' . rtrim( \SubjectsPlus\Core\ThemeManager::urlPath( $theme ), '/' ) . ')', '' );
		$c[]   = array( 'Themes', 'Themes in the old assets/themes/ folder', $old ? 'warn' : 'ok', $old ? implode( ', ', $old ) : 'none',
			$old ? 'They still work. Move them: php tools/theme-pages.php move-old' : '' );
		// 4.8.5 kept five built-in themes; folders of the retired ones may be left over, and a theme of your own may extend one
		$retired = array();
		foreach ( \SubjectsPlus\Core\ThemeManager::RETIRED as $r ) {
			if ( is_file( $root . '/subjects/themes/' . $r . '/theme.json' ) ) {
				$retired[] = $r;
			}
		}
		$c[] = array( 'Themes', 'Folders of themes removed in 4.8.5', $retired ? 'warn' : 'ok', $retired ? implode( ', ', $retired ) : 'none',
			$retired ? 'Not used any more. Delete them: php tools/theme-pages.php retired (it keeps any you changed)' : '' );
		$orphans = array();
		foreach ( \SubjectsPlus\Core\ThemeManager::all() as $slug => $m ) {
			if ( in_array( (string) ( $m['extends'] ?? '' ), \SubjectsPlus\Core\ThemeManager::RETIRED, true ) ) {
				$orphans[] = $slug . ' → ' . $m['extends'];
			}
		}
		if ( $orphans ) {
			$c[] = array( 'Themes', 'Themes that extend a removed theme', 'warn', implode( ', ', $orphans ),
				'They now build on base only. Set "extends" in their theme.json to mosaic, atlas, ledger, commons, verdigris, jgu or base.' );
		}
		$saved = (string) \SubjectsPlus\Core\Settings::get( 'theme.active', '' );
		if ( in_array( $saved, \SubjectsPlus\Core\ThemeManager::RETIRED, true ) ) {
			$c[] = array( 'Themes', 'Saved theme was removed in 4.8.5', 'warn', $saved . ' → ' . $theme, 'Choose a theme in Admin → Themes.' );
		}
		$left  = array();
		foreach ( glob( $root . '/subjects/themes/*', GLOB_ONLYDIR ) ?: array() as $d ) {
			if ( glob( $d . '/*.php' ) ) {
				$left[] = basename( $d );
			}
		}
		if ( $left ) {
			$c[] = array( 'Themes', 'Old 4.7 page copies in subjects/themes/', 'warn', implode( ', ', $left ), 'Not used since 4.8.3. php tools/theme-pages.php move-old lists them; delete them.' );
		}
		$legacy = (string) ( $GLOBALS['subjects_theme'] ?? '' );
		if ( $legacy !== '' && $legacy !== 'med' ) { // "med" is the LTI layout ($lti_layout since 4.8.4)
			$c[] = array( 'Themes', '$subjects_theme in config.php', 'warn', $legacy,
				'Page overrides in subjects/themes/' . $legacy . '/ are not used since 4.8.3.' . ( $legacy === 'splux' ? ' Choose the Splux theme in Admin → Themes.' : ' Make a theme instead (php tools/theme-pages.php new).' ) . ' Then set $subjects_theme = "".' );
		}

		// ---------------------------------------------------------------- scheduled tasks
		$last = SystemState::updatedAt( 'cron.daily' );
		$age  = $last ? ( time() - strtotime( $last ) ) / 3600 : null;
		$c[]  = array( 'Scheduled tasks', 'Daily task (tools/workflow-daily.php)', $age === null ? 'warn' : ( $age > 36 ? 'warn' : 'ok' ),
			$last ? 'last run ' . $last : 'has not run since 4.7.1',
			$age === null || $age > 36 ? 'Add to cron: 15 6 * * * www-data php ' . $root . '/tools/workflow-daily.php' : '' );
		$lc = SystemState::get( 'linkcheck.last_run' );
		$c[] = array( 'Scheduled tasks', 'Link checker', $lc ? 'ok' : 'info', $lc ? 'last run ' . substr( (string) $lc['at'], 0, 16 ) . ', ' . (int) $lc['checked'] . ' links checked' : 'not run yet', '' );

		// ---------------------------------------------------------------- backups, certificate, newer release (4.8.8)
		foreach ( self::extra( $root ) as $row ) {
			$c[] = $row;
		}

		// ---------------------------------------------------------------- email / API / security
		$mail = (string) ( $GLOBALS['email_host'] ?? '' );
		$c[]  = array( 'Email', 'Mail server', $mail !== '' ? 'ok' : 'warn', $mail !== '' ? $mail . ':' . ( $GLOBALS['email_port'] ?? '' ) : 'not set',
			$mail !== '' ? '' : 'Set it in Admin → Config Site: TalkBack, workflow and review reminders cannot send email.' );
		$adm = (string) ( $GLOBALS['administrator_email'] ?? '' );
		$c[] = array( 'Email', 'Administrator email', filter_var( $adm, FILTER_VALIDATE_EMAIL ) ? 'ok' : 'warn', $adm !== '' ? $adm : 'not set', filter_var( $adm, FILTER_VALIDATE_EMAIL ) ? '' : 'Set $administrator_email in Admin → Config Site.' );
		$api = ! empty( $GLOBALS['api_enabled'] );
		$c[] = array( 'API', 'REST API', 'info', $api ? 'on' : 'off', '' );
		if ( $api ) {
			$legacy = (string) ( $GLOBALS['api_key'] ?? '' ) !== '';
			$c[]    = array( 'API', 'Keys', 'info', count( \SubjectsPlus\API\ApiClients::all() ) . ' client key(s)' . ( $legacy ? ' + site key' : '' ), $legacy ? 'Prefer one key per application (Admin → API Clients) so a leaked key can be revoked alone.' : '' );
		}
		$csp = (string) ( $GLOBALS['sp_csp'] ?? 'baseline' );
		$c[] = array( 'Security', 'Content-Security-Policy', in_array( $csp, array( 'strict', 'strict-styles', 'report-only' ), true ) ? 'ok' : 'info', $csp,
			$csp === 'baseline' ? 'Try $sp_csp = "report-only", check the browser console on public and staff pages, then "strict".' : '' );
		$c[] = array( 'Security', 'Session cookie', ini_get( 'session.cookie_httponly' ) ? 'ok' : 'warn', 'HttpOnly ' . ( ini_get( 'session.cookie_httponly' ) ? 'on' : 'off' ) . ', Secure ' . ( ini_get( 'session.cookie_secure' ) ? 'on' : 'off' ) . ', SameSite ' . ( ini_get( 'session.cookie_samesite' ) ?: '-' ), '' );
		$admins = (int) $conn->query( "SELECT COUNT(*) FROM staff WHERE active = 1 AND ptags LIKE '%admin%'" )->fetchColumn();
		if ( \SubjectsPlus\Control\TwoFactor::ready() ) {
			$no2fa = \SubjectsPlus\Control\TwoFactor::adminsWithout();
			$c[]   = array( 'Security', 'Administrators without two-factor sign-in', $no2fa ? 'warn' : 'ok', (string) $no2fa,
				$no2fa ? 'Each administrator: your name menu → Two-factor sign-in (control/two-factor.php).' : '' );
		}
		$c[]    = array( 'Security', 'Active administrators', $admins > 5 ? 'warn' : 'ok', (string) $admins, $admins > 5 ? 'Give the admin permission to as few people as possible.' : '' );

		return $c;
	}

	/** Backups (tools/backup.sh), the HTTPS certificate and whether a newer release exists (4.8.8). */
	public static function extra( string $root ): array {
		$c = array();
		$f = $root . '/assets/cache/backup-status.json';
		$b = is_file( $f ) ? json_decode( (string) @file_get_contents( $f ), true ) : null;
		if ( ! is_array( $b ) ) {
			$c[] = array( 'Backups', 'Scheduled backups', 'warn', 'none recorded',
				'Back up every night with tools/backup.sh: add to /etc/cron.d/subjectsplus-backup:  30 2 * * * root bash ' . $root . '/tools/backup.sh --site ' . $root );
		} else {
			$age = ( time() - (int) strtotime( (string) ( $b['at'] ?? '' ) ) ) / 3600;
			$st  = ( $b['result'] ?? '' ) !== 'ok' ? 'fail' : ( $age > 36 ? 'warn' : 'ok' );
			$c[] = array( 'Backups', 'Last backup', $st, substr( (string) ( $b['at'] ?? '' ), 0, 16 ) . ' — ' . (string) ( $b['message'] ?? '' )
				. ( ! empty( $b['size'] ) ? ' (' . round( (int) $b['size'] / 1048576, 1 ) . ' MB)' : '' ),
				$st === 'ok' ? '' : ( $st === 'fail' ? 'The last backup failed: read /var/log/subjectsplus-backup.log.' : 'No backup for more than a day and a half: is the cron line still there?' ) );
		}
		$url  = (string) ( $GLOBALS['BaseURL'] ?? '' );
		$host = (string) parse_url( $url, PHP_URL_HOST );
		if ( stripos( $url, 'https://' ) === 0 && $host !== '' && ! in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			$days = self::certDaysLeft( $host, (int) ( parse_url( $url, PHP_URL_PORT ) ?: 443 ) );
			$c[]  = $days === null
				? array( 'Web server', 'HTTPS certificate', 'info', 'could not be read from this server', '' )
				: array( 'Web server', 'HTTPS certificate', $days < 0 ? 'fail' : ( $days < 14 ? 'warn' : 'ok' ), $days < 0 ? 'expired' : $days . ' days left',
					$days < 14 ? 'Renew the certificate (certbot renew, or ask your IT team).' : '' );
		}
		$latest = self::latestRelease();
		$mine   = (string) ( $GLOBALS['sp_version'] ?? '' );
		if ( $latest !== '' && $mine !== '' ) {
			$newer = version_compare( $latest, $mine, '>' );
			$c[]   = array( 'Versions', 'Newest release', $newer ? 'warn' : 'ok', $newer ? $latest . ' (this site: ' . $mine . ')' : $latest . ' — up to date',
				$newer ? 'Upgrade: sudo bash ' . $root . '/tools/upgrade.sh upgrade ' . $latest . ' --site ' . $root : '' );
		}

		return $c;
	}

	private static function certDaysLeft( string $host, int $port ): ?int {
		$ctx = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host ) ) );
		$s   = @stream_socket_client( 'ssl://' . $host . ':' . $port, $errno, $errstr, 4, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $s ) {
			return null;
		}
		$p = stream_context_get_params( $s );
		fclose( $s );
		$cert = isset( $p['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $p['options']['ssl']['peer_certificate'] ) : false;

		return is_array( $cert ) && isset( $cert['validTo_time_t'] ) ? (int) floor( ( $cert['validTo_time_t'] - time() ) / 86400 ) : null;
	}

	/** The newest published release on GitHub, asked at most twice a day ('' when unknown or switched off). */
	public static function latestRelease(): string {
		if ( ! empty( $GLOBALS['sp_no_update_check'] ) || ! SystemState::ready() ) {
			return '';
		}
		$cached = SystemState::get( 'release.latest' );
		if ( is_array( $cached ) && ( time() - (int) ( $cached['checked'] ?? 0 ) ) < 43200 ) {
			return (string) ( $cached['version'] ?? '' );
		}
		$repo = (string) ( $GLOBALS['sp_release_repo'] ?? 'abidfakhrealam/SubjectsPlus' );
		$ctx  = stream_context_create( array( 'http' => array( 'timeout' => 4, 'ignore_errors' => true, 'header' => "User-Agent: SubjectsPlus-health\r\nAccept: application/vnd.github+json\r\n" ) ) );
		$body = @file_get_contents( 'https://api.github.com/repos/' . $repo . '/releases/latest', false, $ctx, 0, 200000 );
		$j    = is_string( $body ) ? json_decode( $body, true ) : null;
		$v    = is_array( $j ) && preg_match( '/^v?(\d+\.\d+\.\d+)$/', (string) ( $j['tag_name'] ?? '' ), $m ) ? $m[1] : '';
		SystemState::set( 'release.latest', array( 'version' => $v, 'checked' => time() ) );

		return $v;
	}

	public static function summary( array $checks ) {
		$s = array( 'ok' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0 );
		foreach ( $checks as $c ) {
			$s[ $c[2] ]++;
		}

		return $s;
	}
}
