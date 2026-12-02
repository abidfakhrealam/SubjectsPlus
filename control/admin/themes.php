<?php
/**
 * Admin → Themes (Theme Manager): activate, preview, customise colours / typefaces / header layout,
 * export and import theme settings, restore defaults. Every value goes through
 * SubjectsPlus\Core\Settings validation; imports are refused as a whole if anything is invalid.
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;
use SubjectsPlus\Core\ThemeManager;

if ( isset( $_GET['export'] ) ) {
	$header = 'noshow';
}
$subsubcat  = "";
$subcat     = "admin";
$page_title = "Themes";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors = array();
$notice = '';
$ready  = \SubjectsPlus\Core\Db::hasTable( 'sp_setting' );

if ( isset( $_GET['end_preview'] ) ) { // affects only this administrator's session
	ThemeManager::endPreview();
	$notice = sp_admin_notice( 'Preview ended.' );
}
if ( isset( $_GET['export'] ) ) {
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="subjectsplus-theme-settings-' . date( 'Y-m-d' ) . '.json"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo json_encode( ThemeManager::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}
if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$staff = (int) ( $_SESSION['staff_id'] ?? 0 );
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( ! $ready ) {
		$notice = sp_admin_notice( 'Apply the pending database updates first (Admin → Database Updates).', 'error' );
	} elseif ( isset( $_POST['preview'] ) ) {
		$notice = ThemeManager::startPreview( (string) $_POST['preview'] )
			? sp_admin_notice( 'Preview started: you now see this theme on every page; visitors do not. Open the public site to look around.' )
			: sp_admin_notice( 'Unknown theme.', 'error' );
	} elseif ( isset( $_POST['activate'] ) ) {
		$errors = Settings::save( array( 'theme.active' => (string) $_POST['activate'] ), $staff );
		if ( ! $errors ) {
			ThemeManager::endPreview();
			AuditLog::add( 'theme.activate', 'theme', (string) $_POST['activate'], 'Activated a theme' );
			$notice = sp_admin_notice( 'Theme activated for all visitors.' );
		} else {
			$notice = sp_admin_notice( 'That theme cannot be activated.', 'error' );
		}
	} elseif ( isset( $_POST['customise'] ) ) {
		$input  = sp_admin_posted_settings( array_diff( sp_admin_keys( array( 'appearance' ) ), array( 'theme.active' ) ) );
		$errors = Settings::save( $input, $staff );
		$notice = $errors ? sp_admin_notice( 'Nothing was saved: correct the fields marked below.', 'error' ) : sp_admin_notice( 'Appearance saved.' );
		if ( ! $errors ) {
			AuditLog::add( 'theme.customise', 'theme', ThemeManager::active(), 'Changed theme options', array( 'fields' => array_keys( $input ) ) );
		}
	} elseif ( isset( $_POST['restore'] ) ) {
		Settings::restoreDefaults( array_diff( sp_admin_keys( array( 'appearance' ) ), array( 'theme.active' ) ) );
		AuditLog::add( 'theme.restore', 'theme', '', 'Restored default theme options' );
		$notice = sp_admin_notice( 'Colours, typefaces and layout restored to the theme defaults.' );
	} elseif ( isset( $_POST['import'] ) ) {
		$f = $_FILES['file'] ?? null;
		if ( ! $f || ( $f['error'] ?? 1 ) !== UPLOAD_ERR_OK || ( $f['size'] ?? 0 ) > 200000 || ! is_uploaded_file( $f['tmp_name'] ) ) {
			$notice = sp_admin_notice( 'Choose a theme settings file (.json, 200 KB maximum).', 'error' );
		} else {
			list( $clean, $ierr ) = ThemeManager::parseImport( (string) file_get_contents( $f['tmp_name'] ) );
			if ( $ierr ) {
				$list   = array();
				foreach ( array_slice( $ierr, 0, 8, true ) as $k => $m ) {
					$list[] = "$k: $m";
				}
				$notice = sp_admin_notice( 'Import refused, nothing was changed. ' . implode( ' · ', $list ), 'error' );
			} else {
				$errors = Settings::save( $clean, $staff );
				AuditLog::add( 'theme.import', 'theme', '', 'Imported theme settings', array( 'fields' => array_keys( $clean ) ) );
				$notice = $errors ? sp_admin_notice( 'Import failed.', 'error' ) : sp_admin_notice( 'Imported ' . count( $clean ) . ' setting(s).' );
			}
		}
	}
}

$saved   = (string) Settings::get( 'theme.active', ThemeManager::DEFAULT_THEME );
$values  = Settings::all();
$token   = sp_h( sp_csrf_token() );
$out     = sp_admin_page_start( 'Themes', 'Choose how the public site and the staff area look. A theme changes every page; your logo, names and footer come from Institution Settings.' ) . $notice;
$out    .= '<section class="sp-admin-section" aria-labelledby="h-themes"><h2 id="h-themes">Installed themes</h2><div class="sp-theme-cards">';
foreach ( ThemeManager::choosable() as $slug => $m ) {
	$t    = ThemeManager::effectiveTokens( $slug, $values );
	$sw   = '';
	foreach ( array( 'header-bg', 'primary', 'accent', 'surface', 'text' ) as $c ) {
		$sw .= '<span style="background:' . Html::e( $t[ "--sp-color-$c" ] ?? '#fff' ) . '"></span>';
	}
	$isActive = $slug === $saved;
	$prev     = ThemeManager::preview( $slug );
	$out     .= '<article class="sp-theme-card"' . ( $isActive ? ' aria-current="true"' : '' ) . '>'
	          . ( $prev !== '' ? '<img class="sp-theme-card__preview" src="' . Html::e( rtrim( (string) $AssetPath, '/' ) . '/' . $prev ) . '" alt="" loading="lazy" width="640" height="400">' : '' )
	          . '<div class="sp-theme-card__swatch" aria-hidden="true">' . $sw . '</div><div class="sp-theme-card__body">'
	          . '<h3>' . Html::e( $m['name'] ) . ( $isActive ? ' <span class="sp-badge sp-badge--success">Active</span>' : '' ) . '</h3><p>' . Html::e( $m['description'] ?? '' ) . '</p>'
	          . '<p class="sp-meta">Version ' . Html::e( $m['version'] ) . ' · ' . Html::e( ThemeManager::scheme( $slug ) ) . ( ( $m['contrast'] ?? '' ) === 'high' ? ' · high contrast' : '' ) . '</p>'
	          . ( ( $lay = array_filter( ThemeManager::layout( $slug ), fn( $v ) => $v !== 'standard' ) ) ? '<p class="sp-meta">Layout: ' . Html::e( implode( ' · ', array_map( fn( $k, $v ) => "$k $v", array_keys( $lay ), $lay ) ) ) . '</p>' : '' )
	          . '<div class="sp-cluster">';
	if ( ! $isActive ) {
		$out .= '<form method="post"><input type="hidden" name="sp_csrf" value="' . $token . '"><button class="sp-btn" name="activate" value="' . Html::e( $slug ) . '">Activate<span class="sp-visually-hidden"> ' . Html::e( $m['name'] ) . '</span></button></form>';
	}
	$out .= '<form method="post"><input type="hidden" name="sp_csrf" value="' . $token . '"><button class="sp-btn sp-btn--secondary" name="preview" value="' . Html::e( $slug ) . '">Preview<span class="sp-visually-hidden"> ' . Html::e( $m['name'] ) . '</span></button></form></div></div></article>';
}
$out .= '</div><p class="sp-help">Add your own theme by creating a folder in assets/themes/ (see docs/THEME-DEVELOPER-GUIDE.md). Core updates never overwrite folders they do not ship.</p></section>';

$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . $token . '"><section class="sp-admin-section" aria-labelledby="h-custom"><h2 id="h-custom">Customise</h2>'
      . '<p class="sp-help">Applies to the active theme. The dark and high-contrast themes keep their own colours so they stay readable.</p><div class="sp-form-grid">';
foreach ( sp_admin_keys( array( 'appearance' ) ) as $k ) {
	if ( $k !== 'theme.active' ) {
		$out .= sp_admin_field( $k, $values[ $k ], $errors );
	}
}
$out .= '</div><div class="sp-actions"><button class="sp-btn" name="customise" value="1">Save appearance</button></div></section></form>';
$out .= '<section class="sp-admin-section" aria-labelledby="h-io"><h2 id="h-io">Export, import and restore</h2>'
      . '<p class="sp-help">Export saves the theme, colours, typefaces, logo, navigation, footer and homepage options to a file you can import on another SubjectsPlus site.</p><div class="sp-cluster">'
      . '<a class="sp-btn sp-btn--secondary" href="themes.php?export=1">Export settings</a>'
      . '<form method="post" enctype="multipart/form-data" class="sp-cluster"><input type="hidden" name="sp_csrf" value="' . $token . '"><label for="f-import">Settings file</label> <input type="file" id="f-import" name="file" accept="application/json,.json" required> <button class="sp-btn" name="import" value="1">Import</button></form>'
      . '<form method="post" data-sp-confirm="Restore the theme\'s own colours, typefaces and layout?"><input type="hidden" name="sp_csrf" value="' . $token . '"><button class="sp-btn sp-btn--danger" name="restore" value="1">Restore defaults</button></form>'
      . '</div></section></div><script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
