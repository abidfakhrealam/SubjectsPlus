<?php
/**
 * Admin → Alerts (4.8.8): emails (and a webhook message) for audit-log events that need attention, and for A–Z
 * database links that break or work again. See SubjectsPlus\Control\AuditAlerts and LinkAlerts.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditAlerts;
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\LinkAlerts;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Alerts";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors = array();
$notice = '';
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save these settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$input = sp_admin_posted_settings( sp_admin_keys( array( 'alerts' ) ) );
	foreach ( array( 'alerts.audit_to', 'alerts.links_to' ) as $k ) {
		foreach ( preg_split( '/[\s,;]+/', trim( (string) ( $input[ $k ] ?? '' ) ) ) ?: array() as $a ) {
			if ( $a !== '' && ! filter_var( $a, FILTER_VALIDATE_EMAIL ) ) {
				$errors[ $k ] = 'Not an email address: ' . $a;
			}
		}
	}
	$hook = trim( (string) ( $input['alerts.webhook'] ?? '' ) );
	if ( $hook !== '' && ! preg_match( '#^https://[^\s"\'<>]+$#i', $hook ) && empty( $sp_alerts_allow_http_webhook ) ) {
		$errors['alerts.webhook'] = 'A webhook address starting with https://.';
	}
	if ( ! $errors ) {
		$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
	}
	if ( $errors ) {
		$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
	} else {
		AuditLog::add( 'alerts.update', 'settings', 'alerts', 'Updated alerts', array( 'values' => $input ) );
		$notice = sp_admin_notice( 'Alerts saved.' );
		if ( ! empty( $_POST['test'] ) ) {
			$ok     = AuditAlerts::send( 'Test alert', 'This is a test of the SubjectsPlus alerts, sent by ' . ( $_SESSION['email'] ?? 'an administrator' ) . '.' );
			$notice .= sp_admin_notice( $ok ? 'A test alert was sent.' : 'No test alert went out: add an email address or a webhook (and check the mail settings).', $ok ? 'success' : 'error' );
		}
	}
}
$values = Settings::all();
if ( $errors && isset( $input ) ) {
	$values = array_merge( $values, $input );
}
$e   = fn( $s ) => Html::e( (string) $s );
$out = sp_admin_page_start( 'Alerts', 'Be told when something needs attention, without watching the audit log: by email and, if you like, in a Slack, Teams or Google Chat channel through its incoming webhook.' ) . $notice
	. '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . $e( sp_csrf_token() ) . '">'
	. '<section class="sp-admin-section" aria-labelledby="h-al-to"><h2 id="h-al-to">Where alerts go</h2><div class="sp-form-grid">'
	. sp_admin_field( 'alerts.audit_to', $values['alerts.audit_to'], $errors )
	. sp_admin_field( 'alerts.webhook', $values['alerts.webhook'], $errors, 'The message is sent as {"text": "…"}, which Slack, Microsoft Teams (incoming webhook / workflow) and Google Chat accept.' )
	. '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-al-what"><h2 id="h-al-what">What raises an alert</h2><p class="sp-help">At most 30 alerts are sent per hour.</p><div class="sp-form-grid">'
	. sp_admin_field( 'alerts.permissions', $values['alerts.permissions'], $errors )
	. sp_admin_field( 'alerts.signin', $values['alerts.signin'], $errors )
	. sp_admin_field( 'alerts.failed_threshold', $values['alerts.failed_threshold'], $errors, 'One alert per hour at most.' )
	. sp_admin_field( 'alerts.settings', $values['alerts.settings'], $errors )
	. sp_admin_field( 'alerts.deletions', $values['alerts.deletions'], $errors )
	. '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-al-links"><h2 id="h-al-links">Database links</h2><p class="sp-help">After each run of the link checker (the daily task, or php tools/link-check.php), one alert lists the A–Z databases whose link has just broken (failed twice in a row) or works again. Each link is reported once.</p><div class="sp-form-grid">'
	. sp_admin_field( 'alerts.links', $values['alerts.links'], $errors )
	. sp_admin_field( 'alerts.links_to', $values['alerts.links_to'], $errors )
	. '</div>';
if ( LinkAlerts::ready() ) {
	$now  = LinkAlerts::current();
	$out .= '<h3>Broken database links now (' . count( $now ) . ')</h3>';
	if ( $now ) {
		$out .= '<table class="sp-table"><thead><tr><th scope="col">Database</th><th scope="col">Link</th><th scope="col">Problem</th><th scope="col">Since</th></tr></thead><tbody>';
		foreach ( array_slice( $now, 0, 100 ) as $p ) {
			$out .= '<tr><th scope="row"><a href="../records/record.php?record_id=' . (int) $p['source_id'] . '">' . $e( html_entity_decode( (string) $p['name'], ENT_QUOTES ) ) . '</a></th><td>' . $e( $p['url'] ) . '</td>'
				. '<td>' . $e( (int) $p['status'] ? 'HTTP ' . (int) $p['status'] : $p['message'] ) . '</td><td>' . $e( substr( (string) $p['first_failed_at'], 0, 10 ) ) . '</td></tr>';
		}
		$out .= '</tbody></table>';
	} else {
		$out .= '<p>None.</p>';
	}
} else {
	$out .= sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) for database link alerts.', 'warning' );
}
$out .= '</section><div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save</button><button type="submit" class="sp-btn sp-btn--secondary" name="test" value="1">Save and send a test alert</button></div></form></div>'
	. '<script src="' . $e( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
