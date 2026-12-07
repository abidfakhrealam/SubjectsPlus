<?php
/**
 * Admin → Study Tools (4.8.8): the citation helper, guides readable offline, and the Content Health threshold.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Study tools";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors = array();
$notice = '';
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save these settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$input  = sp_admin_posted_settings( sp_admin_keys( array( 'studytools' ) ) );
	$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
	if ( $errors ) {
		$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
	} else {
		AuditLog::add( 'settings.update', 'settings', 'studytools', 'Updated study tools', array( 'values' => $input ) );
		$notice = sp_admin_notice( 'Study tools saved.' );
	}
}
$values = Settings::all();
if ( $errors && isset( $input ) ) {
	$values = array_merge( $values, $input );
}
$out = sp_admin_page_start( 'Study tools', 'Tools for students on the public pages.' ) . $notice
	. '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . Html::e( sp_csrf_token() ) . '">'
	. '<section class="sp-admin-section" aria-labelledby="h-st-cite"><h2 id="h-st-cite">Citation helper</h2><p class="sp-help">A page (<a href="' . Html::e( $PublicPath ) . 'cite.php" target="_blank" rel="noopener">cite.php</a>) and a guide box that write a reference in APA 7, MLA 9, Chicago, Harvard and IEEE from a DOI (Crossref), an ISBN (your Koha catalogue when reading lists are connected, then Open Library) or typed details, with RIS and BibTeX downloads. Look-ups are made by this server; nothing about the visitor is sent.</p><div class="sp-form-grid">'
	. sp_admin_field( 'cite.enabled', $values['cite.enabled'], $errors ) . '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-st-off"><h2 id="h-st-off">Guides readable offline</h2><p class="sp-help">Visitors can save a guide with “Save for offline” and read it later without a connection, on the same device (phones included). The site must be served over https. Switching this off also removes the saved copies the next time a visitor opens a page.</p><div class="sp-form-grid">'
	. sp_admin_field( 'offline.enabled', $values['offline.enabled'], $errors )
	. sp_admin_field( 'offline.recent', $values['offline.recent'], $errors ) . '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-st-ch"><h2 id="h-st-ch">Content Health</h2><p class="sp-help">The report is under Guides → <a href="../guides/content_health.php">Content Health</a>.</p><div class="sp-form-grid">'
	. sp_admin_field( 'health.stale_months', $values['health.stale_months'], $errors ) . '</div></section>'
	. '<div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save</button></div></form></div>'
	. '<script src="' . Html::e( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
