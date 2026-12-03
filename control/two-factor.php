<?php
/**
 * @file two-factor.php
 * @brief Two-factor sign-in for the signed-in staff member: set it up with an authenticator app, get new
 *        recovery codes, or switch it off. (Administrators can switch it off for someone in Admin → Users.)
 * @since 4.8.4
 */

use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\TwoFactor;
use SubjectsPlus\Core\Html;

$page_title = "Two-factor sign-in";
include( "includes/header.php" ); // signed-in staff only; checks the origin and CSRF token of POSTs

$e     = fn( $s ) => Html::e( (string) $s );
$sid   = (int) $_SESSION['staff_id'];
$msg   = '';
$err   = '';
$codes = array();

print '<div class="sp-page sp-section-page">' . sp_section_head( sp__( 'Your account' ), sp__( 'Two-factor sign-in' ),
	sp__( 'After your password, SubjectsPlus asks for a 6-digit code from an app on your phone (Google Authenticator, Microsoft Authenticator, 1Password, FreeOTP …). Someone who learns your password still cannot sign in.' ) );

if ( ! TwoFactor::ready() ) {
	print '<p class="sp-alert sp-alert--warning">' . $e( sp__( 'Apply the database updates first (Admin → Database Updates).' ) ) . '</p></div>';
	include( "includes/footer.php" );
	return;
}

$on     = TwoFactor::enabled( $sid );
$action = is_string( $_POST['action'] ?? null ) ? $_POST['action'] : '';
$code   = is_string( $_POST['code'] ?? null ) ? $_POST['code'] : '';

if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	if ( ! $on && $action === 'confirm' ) {
		$secret = (string) ( $_SESSION['sp_2fa_setup'] ?? '' );
		$step   = $secret !== '' ? TwoFactor::match( $secret, $code ) : null;
		if ( $step === null ) {
			$err = sp__( 'That code did not match. Check that the time on your phone is set automatically, then enter the code shown now.' );
		} else {
			$codes = TwoFactor::enable( $sid, $secret, $step );
			unset( $_SESSION['sp_2fa_setup'] );
			$on = true;
			AuditLog::add( 'auth.two_factor_on', 'staff', (string) $sid, 'Two-factor sign-in switched on' );
			$msg = sp__( 'Two-factor sign-in is on. Keep the recovery codes below somewhere safe: each works once if you lose your phone.' );
		}
	} elseif ( $on && in_array( $action, array( 'off', 'recovery' ), true ) ) {
		if ( ! TwoFactor::verify( $sid, $code ) ) {
			$err = sp__( 'That code did not work. Enter the current code from your app (or a recovery code).' );
		} elseif ( $action === 'off' ) {
			TwoFactor::disable( $sid );
			$on = false;
			AuditLog::add( 'auth.two_factor_off', 'staff', (string) $sid, 'Two-factor sign-in switched off by the staff member' );
			$msg = sp__( 'Two-factor sign-in is off.' );
		} else {
			$codes = TwoFactor::newRecoveryCodes( $sid );
			AuditLog::add( 'auth.two_factor_codes', 'staff', (string) $sid, 'New recovery codes' );
			$msg = sp__( 'New recovery codes made. The old ones no longer work.' );
		}
	}
}
?>
<?php if ( $msg ) : ?><p class="sp-alert sp-alert--success" role="status"><?php echo $e( $msg ); ?></p><?php endif; ?>
<?php if ( $err ) : ?><p class="sp-alert sp-alert--danger" role="alert"><?php echo $e( $err ); ?></p><?php endif; ?>

<?php if ( $codes ) : ?>
<section class="sp-card sp-recovery" aria-labelledby="rc-h">
	<h2 id="rc-h"><?php echo $e( sp__( 'Your recovery codes' ) ); ?></h2>
	<p><?php echo $e( sp__( 'Print them or store them in a password manager now; they are not shown again.' ) ); ?></p>
	<ol class="sp-recovery__codes"><?php foreach ( $codes as $c ) : ?><li><code><?php echo $e( $c ); ?></code></li><?php endforeach; ?></ol>
</section>
<?php endif; ?>

<?php if ( $on ) : ?>
<section class="sp-card" aria-labelledby="st-h">
	<h2 id="st-h"><?php echo $e( sp__( 'Two-factor sign-in is on' ) ); ?></h2>
	<p><?php echo $e( sprintf( sp__( 'Recovery codes left: %d' ), TwoFactor::recoveryLeft( $sid ) ) ); ?></p>
	<form method="post" action="two-factor.php" class="pure-form pure-form-stacked">
		<label for="tf-code"><?php echo $e( sp__( 'Current code from your app (or a recovery code)' ) ); ?></label>
		<input id="tf-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required>
		<p>
			<button type="submit" name="action" value="recovery" class="pure-button"><?php echo $e( sp__( 'Make new recovery codes' ) ); ?></button>
			<button type="submit" name="action" value="off" class="pure-button" data-sp-confirm="<?php echo $e( sp__( 'Switch two-factor sign-in off?' ) ); ?>"><?php echo $e( sp__( 'Switch off' ) ); ?></button>
		</p>
	</form>
</section>
<?php else :
	if ( empty( $_SESSION['sp_2fa_setup'] ) || isset( $_GET['restart'] ) ) {
		$_SESSION['sp_2fa_setup'] = TwoFactor::newSecret();
	}
	$secret = (string) $_SESSION['sp_2fa_setup'];
	$issuer = function_exists( 'sp_site_name' ) ? sp_site_name() : 'SubjectsPlus';
	$uri    = TwoFactor::uri( $secret, (string) $_SESSION['email'], $issuer );
	?>
<section class="sp-card" aria-labelledby="su-h">
	<h2 id="su-h"><?php echo $e( sp__( 'Set it up' ) ); ?></h2>
	<ol>
		<li><?php echo $e( sp__( 'Open your authenticator app and add an account.' ) ); ?></li>
		<li><?php echo $e( sp__( 'Scan this code, or type the key below.' ) ); ?>
			<div class="sp-totp-qr" data-otpauth="<?php echo $e( $uri ); ?>" aria-hidden="true"></div>
			<p><?php echo $e( sp__( 'Key' ) ); ?>: <code class="sp-totp-key"><?php echo $e( trim( chunk_split( $secret, 4, ' ' ) ) ); ?></code></p>
		</li>
		<li><?php echo $e( sp__( 'Enter the 6-digit code the app shows.' ) ); ?></li>
	</ol>
	<form method="post" action="two-factor.php" class="pure-form pure-form-stacked">
		<input type="hidden" name="action" value="confirm">
		<label for="tf-confirm"><?php echo $e( sp__( 'Code' ) ); ?></label>
		<input id="tf-confirm" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required>
		<button type="submit" class="pure-button pure-button-primary"><?php echo $e( sp__( 'Switch on' ) ); ?></button>
	</form>
	<p><a href="two-factor.php?restart=1"><?php echo $e( sp__( 'Start again with a new key' ) ); ?></a></p>
</section>
<script src="<?php echo $e( $GLOBALS['AssetPath'] ); ?>js/vendor/qrcode-generator/qrcode.js"></script>
<script src="<?php echo $e( $GLOBALS['AssetPath'] ); ?>js/admin/sp-two-factor.js"></script>
<?php endif; ?>
</div>
<?php
include( "includes/footer.php" );
