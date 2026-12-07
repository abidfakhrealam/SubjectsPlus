<?php
/**
 * Admin → Reading lists (4.8.8): switch course reading lists on and connect them to Koha and/or Alma.
 * The Koha secret and the Alma API key are stored encrypted (like the form check secret).
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\FormGuard;
use SubjectsPlus\Control\ReadingList\Alma;
use SubjectsPlus\Control\ReadingList\Koha;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Reading lists";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$secrets = array( 'readinglists.koha_secret' => 'koha_secret', 'readinglists.alma_key' => 'alma_key' );
$errors  = array();
$notice  = '';
$tests   = array();
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save these settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$keys  = array_values( array_diff( sp_admin_keys( array( 'readinglists' ) ), array_keys( $secrets ) ) );
	$input = sp_admin_posted_settings( $keys );
	foreach ( array( 'readinglists.koha_url', 'readinglists.koha_opac_url' ) as $k ) {
		if ( isset( $input[ $k ] ) && trim( (string) $input[ $k ] ) !== '' && ! preg_match( '#^https?://[^/\s]+#i', trim( (string) $input[ $k ] ) ) ) {
			$errors[ $k ] = 'Use the full address, starting with https://.';
		}
	}
	$tpl = trim( (string) ( $input['readinglists.alma_link'] ?? '' ) );
	if ( $tpl !== '' && ( ! preg_match( '#^https://[^\s"\'<>]+$#i', $tpl ) || strpos( $tpl, '{mms_id}' ) === false ) ) {
		$errors['readinglists.alma_link'] = 'An https:// address containing {mms_id}.';
	}
	foreach ( $secrets as $key => $field ) {
		$v = trim( (string) ( $_POST[ $field ] ?? '' ) );
		if ( ! empty( $_POST[ $field . '_remove' ] ) ) {
			$input[ $key ] = '';
		} elseif ( $v !== '' ) {
			if ( strlen( $v ) > 300 || ! preg_match( '/^[\x20-\x7e]+$/', $v ) ) {
				$errors[ $key ] = 'Letters, digits and signs only (at most 300).';
			} else {
				$input[ $key ] = FormGuard::encryptSecret( $v );
			}
		}
	}
	if ( ! $errors ) {
		$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
	}
	if ( $errors ) {
		$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
	} else {
		$log = $input;
		foreach ( $secrets as $key => $f ) {
			if ( isset( $log[ $key ] ) ) {
				$log[ $key ] = $log[ $key ] === '' ? '(removed)' : '(changed)';
			}
		}
		AuditLog::add( 'settings.update', 'settings', 'readinglists', 'Updated reading lists', array( 'values' => $log ) );
		\SubjectsPlus\Control\SystemState::set( 'readinglists.koha_token', null ); // a new address or client: new token
		$notice = sp_admin_notice( 'Reading list settings saved.' );
		if ( ! empty( $_POST['test'] ) ) {
			$s = Settings::all();
			if ( trim( (string) $s['readinglists.koha_url'] ) !== '' ) {
				$tests['Koha'] = ( new Koha( $s ) )->test( preg_replace( '/\D/', '', (string) ( $_POST['koha_test_id'] ?? '' ) ) ?? '' );
			}
			if ( FormGuard::decryptSecret( (string) $s['readinglists.alma_key'] ) !== '' ) {
				$tests['Alma'] = ( new Alma( $s ) )->test();
			}
			if ( ! $tests ) {
				$tests['Connection'] = array( false, 'Neither Koha nor Alma is set up.' );
			}
		}
	}
}

$values = Settings::all();
if ( $errors && isset( $input ) ) {
	foreach ( $input as $k => $v ) {
		if ( ! isset( $secrets[ $k ] ) ) {
			$values[ $k ] = $v;
		}
	}
}

$out = sp_admin_page_start( 'Reading lists', 'Course reading lists show each title with its availability in the library: “2 of 3 available”, “On loan”, “Available online”. Staff make the lists under Guides → Reading Lists and show them with the “Reading List” box; students also find them on the public page.' ) . $notice;
foreach ( $tests as $name => $t ) {
	$out .= sp_admin_notice( $name . ': ' . $t[1], $t[0] ? 'success' : 'error' );
}
$secret = function ( string $key, string $field, string $label, string $help ) use ( $errors ): string {
	$has = FormGuard::decryptSecret( (string) Settings::get( $key, '' ) ) !== '';
	$err = $errors[ $key ] ?? '';
	$id  = 'f-' . str_replace( '_', '-', $field );

	return '<div class="sp-field' . ( $err ? ' sp-field--error' : '' ) . '"><label for="' . $id . '">' . Html::e( $label ) . '</label>'
		. '<input type="password" id="' . $id . '" name="' . $field . '" value="" autocomplete="off" aria-describedby="' . $id . '-help' . ( $err ? ' ' . $id . '-err' : '' ) . '"' . ( $err ? ' aria-invalid="true"' : '' ) . '>'
		. '<span class="sp-help" id="' . $id . '-help">' . Html::e( ( $has ? 'Saved (stored encrypted). Leave empty to keep it. ' : 'Nothing saved. ' ) . $help ) . '</span>'
		. ( $err ? '<span class="sp-field-error" id="' . $id . '-err">' . Html::e( $err ) . '</span>' : '' ) . '</div>'
		. ( $has ? '<div class="sp-field"><span><input type="checkbox" id="' . $id . '-remove" name="' . $field . '_remove" value="1"> <label for="' . $id . '-remove">Remove the saved value</label></span></div>' : '' );
};

$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . Html::e( sp_csrf_token() ) . '">';
$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-gen"><h2 id="h-rl-gen">General</h2><div class="sp-form-grid">'
	. sp_admin_field( 'readinglists.enabled', $values['readinglists.enabled'], $errors )
	. sp_admin_field( 'readinglists.csv_catalogue', $values['readinglists.csv_catalogue'], $errors, 'For lists uploaded as CSV or typed in. Lists imported from Alma always ask Alma.' )
	. sp_admin_field( 'readinglists.cache_minutes', $values['readinglists.cache_minutes'], $errors, 'A visitor\'s page asks the catalogue again for titles checked longer ago. For all lists at once, run php tools/reading-lists.php refresh from cron.' )
	. '</div></section>';

$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-koha"><h2 id="h-rl-koha">Koha</h2>'
	. '<p class="sp-help">SubjectsPlus reads titles and copies through Koha\'s REST API. Most Koha sites switch the public API off, so create an API client: in Koha, set the system preference RESTOAuth2ClientCredentials to Enable; make (or choose) a staff user with only the “catalogue” permission; on that user\'s page choose More → Manage API keys → Generate a new client ID/secret, and paste both here. Alternatively switch on RESTBasicAuth and enter that user\'s name and password.</p><div class="sp-form-grid">'
	. sp_admin_field( 'readinglists.koha_url', $values['readinglists.koha_url'], $errors, 'For example https://books.example.edu (the address that answers /api/v1/).' )
	. sp_admin_field( 'readinglists.koha_opac_url', $values['readinglists.koha_opac_url'], $errors, 'Where students are sent for a title (opac-detail.pl).' )
	. sp_admin_field( 'readinglists.koha_auth', $values['readinglists.koha_auth'], $errors )
	. sp_admin_field( 'readinglists.koha_user', $values['readinglists.koha_user'], $errors )
	. $secret( 'readinglists.koha_secret', 'koha_secret', 'Koha client secret (or password)', '' )
	. '<div class="sp-field"><label for="f-koha-test-id">Record number to test with (optional)</label><input type="text" id="f-koha-test-id" name="koha_test_id" inputmode="numeric" maxlength="12"></div>'
	. '</div></section>';

$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-alma"><h2 id="h-rl-alma">Alma / Leganto</h2>'
	. '<p class="sp-help">In the Ex Libris Developer Network, create an API key for production with read access to Courses and Bibs, for your region. Staff then import a course by its code; its reading lists (and Leganto sections) become one list here.</p><div class="sp-form-grid">'
	. sp_admin_field( 'readinglists.alma_region', $values['readinglists.alma_region'], $errors )
	. $secret( 'readinglists.alma_key', 'alma_key', 'Alma API key', '' )
	. sp_admin_field( 'readinglists.alma_link', $values['readinglists.alma_link'], $errors, 'For example https://xyz.primo.exlibrisgroup.com/discovery/fulldisplay?docid=alma{mms_id}&vid=INST:VIEW' )
	. '</div></section>';

$out .= '<div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save</button><button type="submit" class="sp-btn sp-btn--secondary" name="test" value="1">Save and test the connections</button>'
	. '<a class="sp-btn sp-btn--secondary" href="../guides/reading_lists.php">Go to the reading lists</a></div></form></div>';
$out .= '<script src="' . Html::e( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
