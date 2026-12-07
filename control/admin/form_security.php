<?php
/**
 * Admin → Form Security (4.8.6): spam protection of the public forms (TalkBack, e-resource requests, search problem
 * reports). See SubjectsPlus\Control\FormGuard for what each check does.
 * @since 4.8.6
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\FormGuard;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Form Security";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors = array();
$notice = '';
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save these settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} else {
		$keys  = array_values( array_diff( sp_admin_keys( array( 'forms', 'signin' ) ), array( 'forms.captcha_secret' ) ) );
		$input = sp_admin_posted_settings( $keys );
		// the secret: an empty box keeps the saved one; it is stored encrypted
		$secret = trim( (string) ( $_POST['captcha_secret'] ?? '' ) );
		if ( ! empty( $_POST['captcha_secret_remove'] ) ) {
			$input['forms.captcha_secret'] = '';
		} elseif ( $secret !== '' ) {
			if ( strlen( $secret ) > 300 || ! preg_match( '/^[\x21-\x7e]+$/', $secret ) ) {
				$errors['forms.captcha_secret'] = 'The secret key is a single word of letters, digits and signs.';
			} else {
				$input['forms.captcha_secret'] = FormGuard::encryptSecret( $secret );
			}
		}
		if ( ! $errors ) {
			$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
		}
		if ( $errors ) {
			$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
		} else {
			$log = $input;
			if ( isset( $log['forms.captcha_secret'] ) ) {
				$log['forms.captcha_secret'] = $log['forms.captcha_secret'] === '' ? '(removed)' : '(changed)';
			}
			AuditLog::add( 'settings.update', 'settings', 'forms', 'Updated form security', array( 'values' => $log ) );
			$notice = sp_admin_notice( 'Form security saved.' );
		}
	}
}

$values = Settings::all();
if ( $errors && isset( $input ) ) {
	foreach ( $input as $k => $v ) {
		if ( $k !== 'forms.captcha_secret' ) {
			$values[ $k ] = $v;
		}
	}
}
$counts = FormGuard::counts( 7 );
$pages  = array(
	'talkback' => 'talkback.php',
	'request'  => 'request.php',
	'problem'  => 'usearch-problem-report.php',
);

$out = sp_admin_page_start( 'Form Security', 'Keeps automated spam out of the public forms. Every form is checked for a valid form token (from this site, used once, at most two hours old), an empty hidden trap field, a minimum time to fill it in, a limit per address per hour and a limit of links. A challenge can be added on top.' ) . $notice;

if ( ! \SubjectsPlus\Control\RateLimiter::ready() ) {
	$out .= sp_admin_notice( 'The rate_limit table is missing: apply the pending database updates so that the hourly limits and the "used once" check work.', 'error' );
}

// last 7 days
$out .= '<section class="sp-admin-section" aria-labelledby="h-fs-week"><h2 id="h-fs-week">Last 7 days</h2><table class="sp-table"><thead><tr><th scope="col">Form</th><th scope="col">State</th><th scope="col">Check</th><th scope="col">Refused</th><th scope="col">Held for review</th></tr></thead><tbody>';
foreach ( FormGuard::FORMS as $f => $label ) {
	$c    = FormGuard::config( $f );
	$out .= '<tr><th scope="row"><a href="' . sp_h( $PublicPath . $pages[ $f ] ) . '" target="_blank" rel="noopener">' . sp_h( $label ) . '</a></th>'
		. '<td>' . ( $c['open'] ? 'Open' : 'Closed' ) . '</td><td>' . sp_h( Settings::CHALLENGE_LABELS[ $c['challenge'] ] ) . '</td>'
		. '<td>' . (int) $counts[ $f ]['refuse'] . '</td><td>' . ( $f === 'talkback' ? '<a href="../talkback/?filter=spam">' . (int) $counts[ $f ]['hold'] . '</a>' : '—' ) . '</td></tr>';
}
$out .= '</tbody></table><p class="sp-help">The check shown is the one in use: a service chosen without its keys falls back to the built-in check.</p></section>';

$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . sp_h( sp_csrf_token() ) . '">';
$help = array(
	'talkback' => 'Questions that look doubtful (many links, or sent with JavaScript switched off) are held: staff see them in TalkBack under “Possible spam” and no email or Slack message is sent.',
	'request'  => 'Requests that fail a check are refused with a message; the visitor can send again.',
	'problem'  => 'Also opened by $problem_report_use = TRUE in config.php (older sites).',
);
foreach ( FormGuard::FORMS as $f => $label ) {
	$out .= '<section class="sp-admin-section" aria-labelledby="h-fs-' . $f . '"><h2 id="h-fs-' . $f . '">' . sp_h( $label ) . '</h2><p class="sp-help">' . sp_h( $help[ $f ] ) . '</p><div class="sp-form-grid">';
	foreach ( array( 'open', 'challenge', 'per_hour', 'min_seconds', 'max_links' ) as $k ) {
		$out .= sp_admin_field( 'forms.' . $f . '.' . $k, $values[ 'forms.' . $f . '.' . $k ], $errors );
	}
	$out .= '</div></section>';
}
// 4.8.8: the staff sign-in page
$sp_lg = \SubjectsPlus\Control\LoginGuard::counts();
$out  .= '<section class="sp-admin-section" aria-labelledby="h-fs-signin"><h2 id="h-fs-signin">Sign-in page</h2><p class="sp-help">Protects control/login.php (and library-card sign-in) from robots, on top of the limit of failed attempts per account. '
	. 'People only see the check after repeated failures from their address. Refused in the last 7 days: ' . (int) array_sum( $sp_lg ) . ( $sp_lg ? ' (' . sp_h( implode( ', ', array_map( fn( $k, $v ) => "$k: $v", array_keys( $sp_lg ), $sp_lg ) ) ) . ')' : '' ) . '.</p><div class="sp-form-grid">'
	. sp_admin_field( 'signin.trap', $values['signin.trap'], $errors )
	. sp_admin_field( 'signin.challenge', $values['signin.challenge'], $errors, 'An outside service works only when it is set up below.' )
	. sp_admin_field( 'signin.challenge_after', $values['signin.challenge_after'], $errors )
	. sp_admin_field( 'signin.per_hour', $values['signin.per_hour'], $errors, 'Counts every attempt, right or wrong, from one network address.' )
	. '</div></section>';
$out .= '<section class="sp-admin-section" aria-labelledby="h-fs-doubt"><h2 id="h-fs-doubt">Doubtful questions</h2><div class="sp-form-grid">'
	. sp_admin_field( 'forms.doubtful', $values['forms.doubtful'], $errors, 'Only TalkBack can hold a message; the other forms always refuse.' ) . '</div></section>';

$has    = FormGuard::secret() !== '';
$secErr = $errors['forms.captcha_secret'] ?? '';
$out .= '<section class="sp-admin-section" aria-labelledby="h-fs-svc"><h2 id="h-fs-svc">Outside check service</h2>'
	. '<p class="sp-help">Only needed for a form set to Turnstile, hCaptcha or reCAPTCHA. Create the keys in the service\'s dashboard for this site\'s address. The service\'s script is then loaded on that form and allowed by the Content-Security-Policy; the built-in check needs neither. If the service cannot be reached, the form refuses messages rather than letting them through.</p><div class="sp-form-grid">'
	. sp_admin_field( 'forms.captcha_service', $values['forms.captcha_service'], $errors )
	. sp_admin_field( 'forms.captcha_site_key', $values['forms.captcha_site_key'], $errors )
	. '<div class="sp-field' . ( $secErr ? ' sp-field--error' : '' ) . '"><label for="f-captcha-secret">Secret key</label>'
	. '<input type="password" id="f-captcha-secret" name="captcha_secret" value="" autocomplete="off" aria-describedby="f-captcha-secret-help' . ( $secErr ? ' f-captcha-secret-err' : '' ) . '"' . ( $secErr ? ' aria-invalid="true"' : '' ) . '>'
	. '<span class="sp-help" id="f-captcha-secret-help">' . ( $has ? 'A secret key is saved (stored encrypted). Leave empty to keep it.' : 'No secret key saved.' ) . '</span>'
	. ( $secErr ? '<span class="sp-field-error" id="f-captcha-secret-err">' . sp_h( $secErr ) . '</span>' : '' ) . '</div>'
	. ( $has ? '<div class="sp-field"><span><input type="checkbox" id="f-captcha-secret-remove" name="captcha_secret_remove" value="1"> <label for="f-captcha-secret-remove">Remove the saved secret key</label></span></div>' : '' )
	. '</div></section>';
$out .= '<div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save form security</button></div></form></div>';
$out .= '<script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
