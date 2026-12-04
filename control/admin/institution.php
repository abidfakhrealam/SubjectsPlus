<?php
/**
 * Admin → Institution Settings: name, contact details, logo, footer, policies, navigation, homepage.
 * Values are validated by SubjectsPlus\Core\Settings before they are stored (see that class).
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Institution Settings";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$groups = array(
	'identity'   => array( 'Institution', 'Who you are. Shown in the header, footer and page titles.' ),
	'branding'   => array( 'Logo and icon', 'Use files on your own server (Admin → Media or assets/images/public/) or an https:// address.' ),
	'footer'     => array( 'Footer', '' ),
	'policies'   => array( 'Policies and statements', 'Links in the footer. If you have no accessibility page elsewhere, write the statement here: it is published at subjects/accessibility.php.' ),
	'navigation' => array( 'Navigation and social media', 'Use a page of this site (databases.php, faq.php, events.php …) or a full https:// address.' ),
	'homepage'   => array( 'Homepage', '' ),
	'hours'      => array( 'Opening hours', 'Shown on the homepages as “Open now · until 22:00” and as this week\'s hours, in the time zone set above. Write 08:00-22:00, several periods as 08:00-12:00, 13:00-17:00, or “closed”; leave every day empty to show nothing (the free-text “Opening hours” above is then used).' ),
	'editing'    => array( 'Editing', 'The editor has a visual mode and an HTML mode. Content the visual mode cannot keep exactly (tables, embedded video, custom styles) opens in HTML mode. People who may not use HTML mode see such content read-only. HTML mode allows any markup, including scripts, so restrict it if staff accounts are not fully trusted.' ),
);
$errors = array();
$notice = '';
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save institution settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( isset( $_POST['restore'] ) && isset( $groups[ $_POST['restore'] ] ) ) {
		Settings::restoreDefaults( sp_admin_keys( array( $_POST['restore'] ) ) );
		AuditLog::add( 'settings.restore', 'settings', (string) $_POST['restore'], 'Restored default institution settings' );
		$notice = sp_admin_notice( 'Defaults restored for “' . $groups[ $_POST['restore'] ][0] . '”.' );
	} else {
		$input  = sp_admin_posted_settings( sp_admin_keys( array_keys( $groups ) ) );
		$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
		if ( $errors ) {
			$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
		} else {
			AuditLog::add( 'settings.update', 'settings', 'institution', 'Updated institution settings', array( 'fields' => array_keys( $input ) ) );
			$notice = sp_admin_notice( 'Institution settings saved. They apply to every public and staff page.' );
		}
	}
}
$values = Settings::all();
if ( $errors && isset( $input ) ) {
	foreach ( $input as $k => $v ) {
		$values[ $k ] = $v; // show what was typed next to the error
	}
}
$out = sp_admin_page_start( 'Institution Settings', 'Your organization\'s identity, contact details, footer, policies and navigation. Colours and typefaces are under Admin → Themes.' ) . $notice;
$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . sp_h( sp_csrf_token() ) . '">';
foreach ( $groups as $g => list( $title, $lead ) ) {
	$out .= '<section class="sp-admin-section" aria-labelledby="h-' . $g . '"><h2 id="h-' . $g . '">' . sp_h( $title ) . '</h2>' . ( $lead ? '<p class="sp-help">' . sp_h( $lead ) . '</p>' : '' ) . '<div class="sp-form-grid">';
	foreach ( sp_admin_keys( array( $g ) ) as $k ) {
		$out .= sp_admin_field( $k, $values[ $k ], $errors );
	}
	$out .= '</div></section>';
}
$out .= '<div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save settings</button>'
      . '<a class="sp-btn sp-btn--secondary" href="' . sp_h( $PublicPath ) . 'index.php" target="_blank" rel="noopener">View public site</a></div></form>';
$out .= '<section class="sp-admin-section"><h2>Restore defaults</h2><p class="sp-help">Removes the saved values of one group; config.php values or the neutral defaults apply again.</p><div class="sp-cluster">';
foreach ( $groups as $g => list( $title ) ) {
	$out .= '<form method="post"><input type="hidden" name="sp_csrf" value="' . sp_h( sp_csrf_token() ) . '"><button class="sp-btn sp-btn--danger" name="restore" value="' . $g . '">Restore ' . sp_h( strtolower( $title ) ) . '</button></form>';
}
$out .= '</div></section></div>';
$out .= '<script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
