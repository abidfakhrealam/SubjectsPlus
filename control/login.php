<?php
/**
 * @file login.php
 * @brief Where you login--or not.
 *
 * @author adarby, dgonzalez
 * @date last update, fall 2012.  Forgot password functionality added.
 */

//expected postvars
$postvar_thecount = "";
$postvar_username = "";
$postvar_password = "";

if ( isset( $_POST['thecount'] ) && isset( $_POST['username'] ) && isset( $_POST['password'] ) ) {
	$postvar_thecount = (int) $_POST['thecount'];
	$postvar_username = $_POST['username'];
	$postvar_password = $_POST['password'];
}
// keep the password exactly as typed for verification; $postvar_password is HTML-escaped below.
$raw_password = isset( $_POST['password'] ) ? (string) $_POST['password'] : '';
$debugger = "no";

include( "includes/functions.php" );
include( "includes/autoloader.php" );


//added in order to redirect to proper page if config file doesn't exist
if ( ! file_exists( "includes/config.php" ) || filesize( "includes/config.php" ) < 10 ) {
	$lstrURL = getControlURL();

	if ( ! file_exists( "includes/config-default.php" ) ) {
		header( "location:{$lstrURL}includes/configErrorPage.php?error=nobasefile" );
		exit;
	}

	header( "location:{$lstrURL}installer/" ); // no config.php yet: start the installer wizard
	exit;
}

require_once( "includes/config.php" );

// Let's start by making sure they aren't using Shibboleth; if someone is in Shibboleth, but not in SP, they could land on this page

if ( isset( $use_shibboleth ) && $use_shibboleth == true ) {

	header("Location: index.php");

	$message = "<h2>" . _( "Shibboleth Authentication Error" ) . "</h2>
    <p>" . _( "If you are seeing this page, please contact the" ) . " <a href=\"mailto:$administrator_email\">" . ( "SubjectsPlus Admin" ) . "</a>.</p>
    <p>" . _( "Perhaps you have not yet been entered as a user into SubjectsPlus, or your email address has changed since you were entered." ) . "</p>";

	$logo = "<img src=\"$AssetPath" . "images/admin/logo_v3_full.png\" alt=\"SubjectsPlus\" border=\"0\" />\n
<br />";

	?>

    <!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"
            "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
    <html lang="en" xmlns="http://www.w3.org/1999/xhtml">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <link rel="stylesheet" href="<?php echo getControlURL(); ?>includes/css.php<?php echo sp_asset_v(); ?>" type="text/css" media="all"/>
        <title>Shibboleth Failure</title>
    </head>

    <body id="controlpage">

    <div style="margin: 4em auto; width: 500px;">
		<?php

		makePluslet( $logo, $message, "" );
		?>

    </div>

    </body>
    </html>

	<?php


	exit;
}

//added in order to redirect to proper page if we cannot connect to mySQL database
if ( ! isset( $tryDB ) || $tryDB != 'no' ) {
	/*
	global $uname;
	global $pword;
	global $dbName_SPlus;
	global $hname;

		$lstrURL = getControlURL();

		if ( strstr( $e->getMessage() , 'Could not choose database.' ) )
		{
			header("location:{$lstrURL}includes/configErrorPage.php?error=database");
		}else
		{
			header("location:{$lstrURL}includes/configErrorPage.php?error=connection");
		}
		exit();
*/
}


//added in order to redirect to proper page if SubjectsPlus is not installed. Only check if $installCheck variable doesn't exists and says no
if ( ! isset( $installCheck ) || $installCheck != 'no' ) {
	$isInstalled = isInstalled();

	if ( ! $isInstalled ) {
		$lstrURL = getControlURL();

		header( "location:{$lstrURL}installer/" );
		exit;
	}
}

//added in order to redirect to proper page if SubjectsPlus is not updated to 2.0. Only check if $updateCheck variable doesn't exists and says no
if ( ! isset( $updateCheck ) || $updateCheck != 'no' ) {
	$isUpdated = isUpdated();

	if ( ! $isUpdated ) {
		$lstrURL = getControlURL();

		header( "location:{$lstrURL}update.php" );
		exit;
	}
}

//added in order to redirect to control home if already logged in. Only check if $sessionCheck variable doesn't exists and says no
$sessionCheck = checkSession();

if ( $sessionCheck != "failure" ) {
	global $CpanelPath;

	header( "location:$CpanelPath" );
	exit;
}

// If they have tried too many times, send them away
// Could add some sort of log of this failed attempt . . .

if ( $postvar_thecount > 3 ) {
	header( "location:$PublicPath" );
	exit;
}

$postvar_username = scrubData( $postvar_username );
$postvar_password = scrubData( $postvar_password );

// Start the counting after the first $_POST submission

if ( $postvar_username == "" ) {
	$postvar_thecount = 1;
} else {
	$postvar_thecount ++;
}

$success = "no";

$introtext = "
<br />" . _( "Please enter your <strong>credentials</strong> to proceed." ) . "</p>";

$login_form = "<div align=\"center\">\n

<form action=\"login.php\" method=\"post\" style=\"font-size: 1em;\">\n
<input type=\"hidden\" name=\"thecount\" value=\"" . $postvar_thecount . "\" />
<table cellpadding=\"7\" cellspacing=\"0\" border=\"0\" class=\"striped_data\">\n
<tr>\n
<td valign=\"top\" class=\"odd\"><strong>" . _( "Login" ) . "</strong></td>\n
<td valign=\"top\" class=\"odd\" align=\"left\"><input name=\"username\" type=\"text\" value=\"$postvar_username\" size=\"20\" /></td>\n
</tr>\n
<tr>\n
<td valign=\"top\" class=\"even\"><strong>" . _( "Password" ) . "</strong></td>\n
<td valign=\"top\" class=\"even\" align=\"left\"><input name=\"password\" type=\"password\" value=\"\" size=\"20\" /></td>\n
</tr>\n
<tr>\n
<td valign=\"top\" class=\"odd\" colspan=\"2\"><div align=\"center\"><input class=\"button\"  type=\"submit\" value=\"login\" /></div></td>\n
</tr>\n
<tr>\n".
//<td valign=\"top\" class=\"even\" colspan=\"2\"><div align=\"right\"><a href=\"forgotpassword.php\">" . _( "Forgot Password" ) . "</a></div></td>\n
"
</tr>\n
</table>\n
</form>\n
</div>\n";


// external sign-in providers and SIP2
if ( session_status() !== PHP_SESSION_ACTIVE ) {
	session_start();
}
if ( empty( $_SESSION['sp_login_csrf'] ) ) {
	$_SESSION['sp_login_csrf'] = bin2hex( random_bytes( 32 ) );
}
$sp_auth_error = '';
if ( ! empty( $_SESSION['sp_auth_error'] ) ) {
	$sp_auth_error = $_SESSION['sp_auth_error'];
	unset( $_SESSION['sp_auth_error'] );
}
if ( ! sp_auth_local_enabled() ) {
	$postvar_username = ""; // email/password sign-in switched off in config.php
}

// login CSRF: the email/password form must carry this session's token
$sp_login_token_ok = isset( $_POST['sp_login_csrf'] ) && is_string( $_POST['sp_login_csrf'] ) && hash_equals( $_SESSION['sp_login_csrf'], $_POST['sp_login_csrf'] );
if ( $postvar_username != "" && ! $sp_login_token_ok ) {
	$introtext        = "<p align=\"center\"><strong>" . _( "Your session expired. Please try again." ) . "</strong></p><br />";
	$postvar_username = "";
}

// ---- two-factor sign-in, second step (4.8.4)
$sp_2fa_form = '';
if ( ! empty( $_SESSION['sp_2fa_pending'] ) ) {
	$sp_sid = (int) $_SESSION['sp_2fa_pending'];
	if ( isset( $_GET['cancel2fa'] ) || time() - (int) ( $_SESSION['sp_2fa_since'] ?? 0 ) > 600 ) { // 10 minutes to enter the code
		$_SESSION = array( 'sp_login_csrf' => bin2hex( random_bytes( 16 ) ) );
		$introtext = isset( $_GET['cancel2fa'] ) ? '' : "<p align=\"center\"><strong>" . _( "The sign-in took too long. Please sign in again." ) . "</strong></p><br />";
	} else {
		$sp_2fa_msg = '';
		if ( isset( $_POST['sp_totp'] ) && is_string( $_POST['sp_totp'] ) ) {
			list( $sp_ok ) = \SubjectsPlus\Control\RateLimiter::ready() ? \SubjectsPlus\Control\RateLimiter::hit( '2fa:' . $sp_sid, 5, 900 ) : array( true );
			if ( ! $sp_login_token_ok_2fa = ( isset( $_POST['sp_login_csrf'] ) && is_string( $_POST['sp_login_csrf'] ) && hash_equals( (string) $_SESSION['sp_login_csrf'], $_POST['sp_login_csrf'] ) ) ) {
				$sp_2fa_msg = _( "Your session expired. Please try again." );
			} elseif ( ! $sp_ok ) {
				$sp_2fa_msg = _( "Too many wrong codes. Wait 15 minutes, or ask an administrator to switch two-factor sign-in off for your account." );
			} elseif ( \SubjectsPlus\Control\TwoFactor::verify( $sp_sid, $_POST['sp_totp'] ) ) {
				$sp_hold = (array) $_SESSION['sp_2fa_hold'];
				$sp_dest = $_SESSION['desired_page'] ?? null;
				session_regenerate_id( true );
				$_SESSION = $sp_hold;
				unset( $_SESSION['desired_page'] );
				\SubjectsPlus\Control\AuditLog::add( 'auth.two_factor', 'staff', (string) $sp_sid, 'Signed in with two-factor sign-in' );
				header( 'location:' . ( $sp_dest ? sp_safe_local_redirect( $sp_dest, 'index.php' ) : 'index.php' ) );
				exit();
			} else {
				$sp_2fa_msg = _( "That code did not work. Enter the current 6-digit code from your app, or one of your recovery codes." );
				\SubjectsPlus\Control\AuditLog::add( 'auth.two_factor_failed', 'staff', (string) $sp_sid, 'Wrong two-factor code' );
			}
		}
		$sp_2fa_form = ( $sp_2fa_msg !== '' ? '<p class="sp-auth-error" role="alert" style="background:#fdecea;padding:.6em;border-radius:4px">' . sp_h( $sp_2fa_msg ) . '</p>' : '' ) . '
<form action="login.php" method="post" class="pure-form pure-form-stacked" autocomplete="off">
<input type="hidden" name="sp_login_csrf" value="' . sp_h( $_SESSION['sp_login_csrf'] ) . '" />
<fieldset>
	<legend>' . _( "Two-factor sign-in" ) . '</legend>
	<p>' . _( "Enter the 6-digit code from your authenticator app. Lost your phone? Enter one of your recovery codes instead." ) . '</p>
	<label for="sp_totp">' . _( "Code" ) . '</label>
	<input id="sp_totp" name="sp_totp" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus>
	<button type="submit" class="pure-button pure-button-primary" style="margin-top:.6em">' . _( "Verify" ) . '</button>
	<p><a href="login.php?cancel2fa=1">' . _( "Cancel and sign in as someone else" ) . '</a></p>
</fieldset></form>';
		$postvar_username = ''; // no password step while the code is awaited
	}
}

if ( ( $postvar_username != "" ) AND ( isset( $postvar_password ) ) ) {

	// just to try to be nice, try appending the defined (in config.php) campus ending (@yourcollege.edu)
	// if the login lacks one
	$pos = strpos( $postvar_username, "@" );
	if ( $pos === false ) {
		$postvar_username = $postvar_username . $email_key;
	}

// try this against the db
// Note that passwords are hashed in the database

	$emailAdd = $postvar_username;

	// 4.8.8: hidden field, attempts per address, and a robot check after repeated failures (Admin → Form Protection)
	// (an account that is already locked out keeps the lock-out message)
	$sp_guard_why = '';
	if ( sp_login_is_throttled( $emailAdd ) ) {
		$checker = "throttled";
	} else {
		list( $sp_guard_ok, $sp_guard_why ) = \SubjectsPlus\Control\LoginGuard::check( $_POST );
		if ( ! $sp_guard_ok ) {
			$checker = "guard";
			if ( $sp_guard_why !== 'rate' ) {
				sp_record_login_attempt( $emailAdd, false );
			}
		} else {
			// Plain-text password is checked with password_verify() inside isCool().
			$checker = isCool( $emailAdd, $raw_password );
			sp_record_login_attempt( $emailAdd, $checker == "success" );
		}
	}

	if ( $checker == "guard" ) {
		$introtext = "<p align=\"center\" role=\"alert\"><strong>" . sp_h( \SubjectsPlus\Control\LoginGuard::message( $sp_guard_why ) ) . "</strong></p><br />";
		$success   = "no";
	} elseif ( $checker == "throttled" ) {
		$introtext = "<p align=\"center\"><strong>" . sprintf( _( "Too many failed login attempts. Please wait %d minutes and try again, or contact your SubjectsPlus administrator." ), ! empty( $sp_login_window_minutes ) ? (int) $sp_login_window_minutes : 15 ) . "</strong></p><br />";
		$success   = "no";
	} elseif ( $checker == "success" && sp_2fa_hold() ) {
		// two-factor sign-in (4.8.4): the signed-in session is kept aside until the code from the app is checked
		header( "location:login.php" );
		exit();
	} elseif ( $checker == "success" ) {
		if ( isset( $_SESSION["desired_page"] ) ) {
			$loc = sp_safe_local_redirect( $_SESSION["desired_page"], "index.php" ); // no //evil.example open redirects
			unset( $_SESSION["desired_page"] );
			header( "location:$loc" );
			exit();
		} else {
			header( "location:index.php" );
			exit();
		}
	} else {
		// Bad credentials, try again.  Only 3 tries before you get bumped
		$introtext = "<p align=\"center\"><strong>" . _( "Please check your email and password and try again.  (Note that login attempts are logged.)" ) . "</strong></p><br />";
		$success   = "no";
	}

	//print $checker;
	//print "<pre>";
	//print_r($_SESSION);
} else {

}

// one button per external provider, a SIP2 form for each library-system provider
$sp_auth_html = '';
if ( $sp_auth_error !== '' ) {
	$sp_auth_html .= '<p class="sp-auth-error" role="alert" style="background:#fdecea;padding:.6em;border-radius:4px">' . $sp_auth_error . '</p>';
}
foreach ( sp_auth_providers() as $sp_pid => $sp_p ) {
	$sp_label = htmlspecialchars( $sp_p['label'] ?? $sp_pid, ENT_QUOTES );
	if ( $sp_p['type'] === 'sip2' ) {
		$sp_auth_html .= '<form action="auth.php" method="post" class="pure-form pure-form-stacked sp-auth-sip2" autocomplete="off">
			<fieldset><legend>' . $sp_label . '</legend>
			<input type="hidden" name="provider" value="' . htmlspecialchars( $sp_pid, ENT_QUOTES ) . '">
			<input type="hidden" name="csrf" value="' . htmlspecialchars( $_SESSION['sp_login_csrf'], ENT_QUOTES ) . '">
			' . \SubjectsPlus\Control\LoginGuard::fields() . '
			<label for="sip-' . $sp_pid . '-barcode">' . _( "Library card number" ) . '</label>
			<input id="sip-' . $sp_pid . '-barcode" name="barcode" type="text" class="pure-input-1" required>
			<label for="sip-' . $sp_pid . '-pin">' . _( "PIN / password" ) . '</label>
			<input id="sip-' . $sp_pid . '-pin" name="pin" type="password" class="pure-input-1" required>
			<button type="submit" class="pure-button pure-button-primary" style="margin-top:.5em">' . _( "Sign in" ) . '</button>
			</fieldset></form>';
	} else {
		$sp_auth_html .= '<p><a class="pure-button pure-button-primary sp-auth-button" style="display:block;text-align:center" href="auth.php?start=' . rawurlencode( $sp_pid ) . '">' . $sp_label . '</a></p>';
	}
}
if ( $sp_auth_html !== '' && sp_auth_local_enabled() ) {
	$sp_auth_html .= '<p style="text-align:center;color:#666">' . _( "or sign in with your SubjectsPlus password" ) . '</p>';
}

$login_form = $sp_2fa_form !== '' ? $sp_2fa_form : $introtext . $sp_auth_html . ( sp_auth_local_enabled() ? '
<form action="login.php" method="post" class="pure-form pure-form-stacked">
<input type="hidden" name="thecount" value="' . (int) $postvar_thecount . '" />
<input type="hidden" name="sp_login_csrf" value="' . sp_h( $_SESSION['sp_login_csrf'] ) . '" />
' . \SubjectsPlus\Control\LoginGuard::fields() . '
    <fieldset>
    
        <div class="pure-control-group">
            <label for="email">' . _( "Email" ) . '</label>
            <input id="email" type="email" name="username" value="' . $postvar_username . '" placeholder="' . _( "Email Address" ) . '">
        </div>

        <div class="pure-control-group">
            <label for="password">' . _( "Password" ) . '</label>
            <input id="password" name="password" type="password" placeholder="' . _( "Password" ) . '">
        </div>
        <br />
        <div class="pure-controls">

            <button type="submit" class="pure-button pure-button-primary">' . _( "Submit" ) . '</button>
        </div>
    </fieldset>
    <br />' .
( ( ! isset( $sp_password_reset ) || $sp_password_reset ) && trim( (string) ( $email_host ?? '' ) ) !== ''
	? '<p style="text-align:center"><a href="password-reset.php">' . _( "Forgot your password?" ) . '</a></p>' : '' ) .
'</form>
' : '' );

$logo = "<img src=\"$AssetPath" . "images/admin/logo_v3_full.png\" alt=\"SubjectsPlus\" border=\"0\" />\n
<br />";


?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <link rel="stylesheet" href="<?php echo getControlURL(); ?>includes/css.php<?php echo sp_asset_v(); ?>" type="text/css" media="all"/>
    <title>Login</title>
</head>

<body id="controlpage">

<div style="margin: 4em auto; width: 350px;">
	<?php

	makePluslet( $logo, $login_form, "" );
	?>

</div>

</body>
</html>

