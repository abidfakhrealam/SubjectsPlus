<?php
/**
 * Self-service password reset for staff who sign in with an email address and password.
 *
 *   1. password-reset.php              form: email address
 *   2. email with a link               password-reset.php?token=<64 hex characters>, valid 30 minutes, once
 *   3. password-reset.php?token=…      form: new password (twice)
 *
 * Only a SHA-256 hash of each link is stored (table sp_password_reset), so the database does not hold
 * usable links. The answer to step 1 is the same whether or not the address belongs to an account.
 * Requests are rate-limited per address and per email. Every request and every reset goes to the audit
 * log. Switched off with $sp_password_reset = FALSE in config.php, and unavailable when local sign-in
 * is disabled ($sp_auth_local) or no mail server is set up ($email_host).
 * Replaces the old control/forgotpassword.php (removed in 4.8.1).
 */

include __DIR__ . '/includes/functions.php';
include __DIR__ . '/includes/autoloader.php';
if ( ! is_readable( __DIR__ . '/includes/config.php' ) ) {
	http_response_code( 404 );
	exit;
}
include_once __DIR__ . '/includes/config.php'; // functions.php only finds it when run from control/includes/

use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\RateLimiter;
use SubjectsPlus\Control\Staff;

const SP_RESET_MINUTES  = 30;
const SP_RESET_MIN_PASS = 12;

header( 'Referrer-Policy: no-referrer' ); // the link carries the token
header( 'Cache-Control: no-store' );
header( 'X-Frame-Options: DENY' );

if ( session_status() !== PHP_SESSION_ACTIVE ) {
	session_start();
}
if ( empty( $_SESSION['sp_reset_csrf'] ) ) {
	$_SESSION['sp_reset_csrf'] = bin2hex( random_bytes( 32 ) );
}

/** Is self-service reset available on this site? */
function sp_reset_available() {
	global $sp_password_reset, $email_host;

	return ( ! isset( $sp_password_reset ) || $sp_password_reset )
	       && sp_auth_local_enabled()
	       && trim( (string) ( $email_host ?? '' ) ) !== ''
	       && \SubjectsPlus\Control\Schema::hasTable( 'sp_password_reset' );
}

function sp_reset_post_ok() {
	return ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' && sp_is_same_origin_request()
	       && isset( $_POST['csrf'] ) && is_string( $_POST['csrf'] ) && hash_equals( $_SESSION['sp_reset_csrf'], $_POST['csrf'] );
}

/** The unexpired reset row for this link, or null. */
function sp_reset_find( $token ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
		return null;
	}
	$st = ( new Querier() )->getConnection()->prepare(
		'SELECT r.reset_id, r.staff_id, s.email FROM sp_password_reset r JOIN staff s ON s.staff_id = r.staff_id
		 WHERE r.token_hash = ? AND r.expires_at > NOW() AND s.active = 1' );
	$st->execute( array( hash( 'sha256', $token ) ) );
	$row = $st->fetch( PDO::FETCH_ASSOC );

	return $row ?: null;
}

/** Problem with a new password, or '' when it is acceptable. */
function sp_reset_password_problem( $pass, $confirm, $email ) {
	if ( $pass !== $confirm ) {
		return _( 'The two passwords are not the same.' );
	}
	if ( mb_strlen( $pass ) < SP_RESET_MIN_PASS ) {
		return sprintf( _( 'Use at least %d characters. A few unrelated words make a long password that is easy to remember.' ), SP_RESET_MIN_PASS );
	}
	$local = strtolower( strstr( (string) $email, '@', true ) ?: (string) $email );
	if ( $local !== '' && strlen( $local ) >= 4 && strpos( strtolower( $pass ), $local ) !== false ) {
		return _( 'The password must not contain your email address.' );
	}
	if ( preg_match( '/^(.)\1+$/', $pass ) || in_array( strtolower( $pass ), array( 'password1234', '123456789012', 'qwertyuiop12', 'subjectsplus1' ), true ) ) {
		return _( 'That password is too easy to guess.' );
	}

	return '';
}

$ip      = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
$csrf    = sp_h( $_SESSION['sp_reset_csrf'] );
$message = '';
$form    = '';
$token   = isset( $_REQUEST['token'] ) && is_string( $_REQUEST['token'] ) ? strtolower( trim( $_REQUEST['token'] ) ) : '';

if ( ! sp_reset_available() ) {
	http_response_code( 404 );
	$message = '<p>' . sp_h( _( 'Password reset by email is not available on this site. Please ask your SubjectsPlus administrator to set a new password for you (Admin → Users).' ) ) . '</p>';

} elseif ( $token === '' ) {
	// ------------------------------------------------------------ step 1: ask for the email address
	$sent = false;
	if ( isset( $_POST['email'] ) ) {
		if ( ! sp_reset_post_ok() ) {
			$message = '<p class="sp-auth-error" role="alert">' . sp_h( _( 'Your session expired. Please try again.' ) ) . '</p>';
		} else {
			$email = strtolower( trim( (string) $_POST['email'] ) );
			list( $ipOk )    = RateLimiter::hit( 'pwreset:ip:' . $ip, 5, 900 );
			list( $emailOk ) = RateLimiter::hit( 'pwreset:email:' . sha1( $email ), 3, 3600 );
			$sent = true; // same answer in every case below
			if ( $ipOk && $emailOk && filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
				$db = ( new Querier() )->getConnection();
				$st = $db->prepare( "SELECT staff_id, email, fname FROM staff WHERE LOWER(email) = ? AND active = 1 AND password IS NOT NULL AND password <> '' LIMIT 1" );
				$st->execute( array( $email ) );
				$staff = $st->fetch( PDO::FETCH_ASSOC );
				if ( $staff ) {
					$raw = bin2hex( random_bytes( 32 ) );
					$db->prepare( 'DELETE FROM sp_password_reset WHERE staff_id = ? OR expires_at < NOW()' )->execute( array( (int) $staff['staff_id'] ) );
					$db->prepare( 'INSERT INTO sp_password_reset (staff_id, token_hash, created_at, expires_at, ip) VALUES (?, ?, NOW(), NOW() + INTERVAL ' . SP_RESET_MINUTES . ' MINUTE, ?)' )
					   ->execute( array( (int) $staff['staff_id'], hash( 'sha256', $raw ), substr( $ip, 0, 45 ) ) );
					$link = rtrim( (string) ( $BaseURL ?? '' ), '/' ) . '/control/password-reset.php?token=' . $raw;
					$html = '<p>' . sp_h( sprintf( _( 'Hello %s,' ), (string) $staff['fname'] ) ) . '</p>'
					        . '<p>' . sp_h( _( 'Someone asked to reset the password of your SubjectsPlus account. To choose a new password, open this link:' ) ) . '</p>'
					        . '<p><a href="' . sp_h( $link ) . '">' . sp_h( $link ) . '</a></p>'
					        . '<p>' . sp_h( sprintf( _( 'The link works once and for %d minutes. If you did not ask for it, ignore this email: your password stays the same.' ), SP_RESET_MINUTES ) ) . '</p>';
					sp_send_mail( (string) ( $administrator_email ?? '' ), (string) $staff['email'], _( 'Reset your SubjectsPlus password' ), $html );
					AuditLog::add( 'password.reset_request', 'staff', (int) $staff['staff_id'], 'Password reset link sent', array( 'ip' => $ip ) );
				} else {
					AuditLog::add( 'password.reset_request', 'staff', '', 'Password reset asked for an unknown or inactive address', array( 'ip' => $ip ) );
				}
			}
		}
	}
	if ( $sent ) {
		$message = '<p role="status">' . sp_h( sprintf( _( 'If that address belongs to an active SubjectsPlus account, an email with a link is on its way. The link works once and for %d minutes.' ), SP_RESET_MINUTES ) ) . '</p>'
		           . '<p><a href="login.php">' . sp_h( _( 'Back to sign in' ) ) . '</a></p>';
	} else {
		$form = '<p>' . sp_h( _( 'Enter the email address you sign in with. We will send you a link to choose a new password.' ) ) . '</p>
<form action="password-reset.php" method="post" class="pure-form pure-form-stacked">
<input type="hidden" name="csrf" value="' . $csrf . '">
<label for="email">' . sp_h( _( 'Email' ) ) . '</label>
<input id="email" type="email" name="email" required autocomplete="username">
<br><button type="submit" class="pure-button pure-button-primary">' . sp_h( _( 'Send link' ) ) . '</button>
</form>
<p><a href="login.php">' . sp_h( _( 'Back to sign in' ) ) . '</a></p>';
	}

} else {
	// ------------------------------------------------------------ steps 3-4: choose a new password
	$row = sp_reset_find( $token );
	if ( ! $row ) {
		$message = '<p class="sp-auth-error" role="alert">' . sp_h( _( 'This link is not valid any more: it was used already, it is older than 30 minutes, or it was mistyped.' ) ) . '</p>'
		           . '<p><a href="password-reset.php">' . sp_h( _( 'Ask for a new link' ) ) . '</a></p>';
	} else {
		$problem = '';
		$done    = false;
		if ( isset( $_POST['password'] ) ) {
			if ( ! sp_reset_post_ok() ) {
				$problem = _( 'Your session expired. Please try again.' );
			} else {
				$problem = sp_reset_password_problem( (string) $_POST['password'], (string) ( $_POST['password_confirm'] ?? '' ), (string) $row['email'] );
				if ( $problem === '' ) {
					$staff = new Staff( (int) $row['staff_id'] );
					$staff->updatePassword( (string) $_POST['password'] );
					$db = ( new Querier() )->getConnection();
					$db->prepare( 'DELETE FROM sp_password_reset WHERE staff_id = ?' )->execute( array( (int) $row['staff_id'] ) );
					// a forgotten password is no reason to stay locked out after too many failed sign-ins
					try {
						$db->prepare( 'DELETE FROM login_attempt WHERE email = ?' )->execute( array( strtolower( (string) $row['email'] ) ) );
					} catch ( \Throwable $e ) {
						// older databases without the table
					}
					AuditLog::add( 'password.reset', 'staff', (int) $row['staff_id'], 'Password changed with a reset link', array( 'ip' => $ip ) );
					$done = true;
				}
			}
		}
		if ( $done ) {
			$message = '<p role="status">' . sp_h( _( 'Your password has been changed. You can sign in with it now.' ) ) . '</p><p><a class="pure-button pure-button-primary" href="login.php">' . sp_h( _( 'Sign in' ) ) . '</a></p>';
		} else {
			$message = $problem !== '' ? '<p class="sp-auth-error" role="alert">' . sp_h( $problem ) . '</p>' : '';
			$form    = '<p>' . sp_h( sprintf( _( 'Choose a new password for %s. Use at least %d characters.' ), (string) $row['email'], SP_RESET_MIN_PASS ) ) . '</p>
<form action="password-reset.php" method="post" class="pure-form pure-form-stacked">
<input type="hidden" name="csrf" value="' . $csrf . '">
<input type="hidden" name="token" value="' . sp_h( $token ) . '">
<label for="password">' . sp_h( _( 'New password' ) ) . '</label>
<input id="password" type="password" name="password" required minlength="' . SP_RESET_MIN_PASS . '" autocomplete="new-password">
<label for="password_confirm">' . sp_h( _( 'New password again' ) ) . '</label>
<input id="password_confirm" type="password" name="password_confirm" required minlength="' . SP_RESET_MIN_PASS . '" autocomplete="new-password">
<br><button type="submit" class="pure-button pure-button-primary">' . sp_h( _( 'Change password' ) ) . '</button>
</form>';
		}
	}
}

/** @var string $AssetPath set in config.php */
$logo = '<img src="' . sp_h( $AssetPath . 'images/admin/logo_v3_full.png' ) . '" alt="SubjectsPlus" border="0" /><br />';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?php echo getControlURL(); ?>includes/css.php<?php echo sp_asset_v(); ?>" type="text/css" media="all"/>
    <title><?php echo sp_h( _( 'Reset password' ) ); ?></title>
</head>
<body id="controlpage">
<main style="margin: 4em auto; max-width: 380px;">
	<h1 style="font-size:1.3em"><?php echo sp_h( _( 'Reset password' ) ); ?></h1>
	<?php makePluslet( $logo, $message . $form, '' ); ?>
</main>
</body>
</html>
