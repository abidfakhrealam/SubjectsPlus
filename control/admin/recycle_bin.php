<?php
/**
 * Admin → Recycle Bin: restore or permanently delete removed content. Each content type keeps its
 * own permission (guides: administrators; records: eresource_mgr; FAQs: faq; videos: videos;
 * TalkBack: talkback; events: events); the person who deleted an item may also restore it.
 * Only administrators delete permanently. Items are purged automatically after the retention period.
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\RecycleBin;

$subsubcat  = "";
$subcat     = "";
$page_title = "Recycle Bin";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';

$can    = fn( $perm ) => sp_has_role( $perm );
$notice = '';
if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$type = (string) ( $_POST['type'] ?? '' );
	$id   = (int) ( $_POST['id'] ?? 0 );
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( ! RecycleBin::canManage( $type, $id, $can ) ) {
		$notice = sp_admin_notice( 'You cannot change that item.', 'error' );
	} elseif ( isset( $_POST['restore'] ) ) {
		$res = RecycleBin::restoreItem( $type, $id );
		if ( $res['ok'] ) {
			AuditLog::add( 'recycle.restore', $type, (string) $id, 'Restored from the recycle bin' );
			$notice = sp_admin_notice( 'Restored.' . ( $res['skipped'] ? ' ' . $res['skipped'] . ' link(s) to things deleted since (for example removed staff accounts or guides) were left out.' : '' ) );
		} else {
			$notice = sp_admin_notice( 'Not restored: ' . $res['message'], 'error' );
		}
	} elseif ( isset( $_POST['purge'] ) && ( sp_has_role() ) && RecycleBin::purge( $type, $id ) ) { // only administrators delete for good
		AuditLog::add( 'recycle.purge', $type, (string) $id, 'Permanently deleted from the recycle bin' );
		$notice = sp_admin_notice( 'Permanently deleted.' );
	} else {
		$notice = sp_admin_notice( 'Nothing changed (the item is gone, or only administrators may delete permanently).', 'error' );
	}
}
$token = sp_h( sp_csrf_token() );
$days  = RecycleBin::retentionDays();
$items = RecycleBin::items( $can );
$out   = sp_admin_page_start( 'Recycle Bin', $days ? "Deleted items are kept for $days days, then removed for good." : 'Deleted items are kept until an administrator deletes them permanently.' ) . $notice;
if ( ! $items ) {
	$out .= '<div class="sp-empty">The recycle bin is empty.</div>';
} else {
	$out .= '<div class="sp-admin-section"><table class="sp-table"><caption class="sp-visually-hidden">Deleted items</caption><thead><tr><th scope="col">Item</th><th scope="col">Type</th><th scope="col">Deleted</th><th scope="col">Removed for good on</th><th scope="col">Actions</th></tr></thead><tbody>';
	foreach ( $items as $i ) {
		$hidden = '<input type="hidden" name="sp_csrf" value="' . $token . '"><input type="hidden" name="type" value="' . Html::e( $i['type'] ) . '"><input type="hidden" name="id" value="' . (int) $i['id'] . '">';
		$out   .= '<tr><td>' . Html::e( $i['title'] ) . ( $i['summary'] ? '<br><span class="sp-meta">' . Html::e( $i['summary'] ) . '</span>' : '' ) . '</td><td>' . Html::e( $i['label'] ) . '</td><td>' . Html::e( $i['deleted_at'] ) . ( $i['deleted_by'] ? '<br><span class="sp-meta">by ' . Html::e( $i['deleted_by'] ) . '</span>' : '' ) . '</td><td>' . Html::e( $i['purge_on'] ?: '—' ) . '</td>'
		         . '<td class="sp-cluster"><form method="post">' . $hidden . '<button class="sp-btn sp-btn--secondary" name="restore" value="1">Restore<span class="sp-visually-hidden"> ' . Html::e( $i['title'] ) . '</span></button></form>'
		         . ( sp_has_role() ? '<form method="post" data-sp-confirm="Delete “' . Html::e( $i['title'] ) . '” permanently? This cannot be undone.">' . $hidden . '<button class="sp-btn sp-btn--danger" name="purge" value="1">Delete permanently<span class="sp-visually-hidden"> ' . Html::e( $i['title'] ) . '</span></button></form>' : '' )
		         . '</td></tr>';
	}
	$out .= '</tbody></table></div>';
}
$out .= '<p class="sp-help">Deleted guides (with their tabs and boxes), records, FAQs, videos, TalkBack comments and events come here. A restored item gets back its address, editors and links to guides, unless the other side was deleted in the meantime.</p></div><script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
