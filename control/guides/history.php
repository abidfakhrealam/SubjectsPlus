<?php
/**
 * Guides → (guide) → Version history: earlier versions of a guide's tabs and boxes, what changed,
 * and restore. Open to everyone who may edit the guide.
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\Guide\GuideAccess;
use SubjectsPlus\Core\GuideVersions;
use SubjectsPlus\Core\Html;

$subsubcat  = "";
$subcat     = "guides";
$page_title = "Version history";
ob_start(); // the permission check below may still answer 403 after the page header was built
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';

$subjectId = (int) ( $_REQUEST['subject_id'] ?? 0 );
GuideAccess::requireGuide( $subjectId );
$pdo  = \SubjectsPlus\Core\Db::pdo();
$st   = $pdo->prepare( 'SELECT subject, shortform FROM subject WHERE subject_id = ?' );
$st->execute( array( $subjectId ) );
$guide = $st->fetch( PDO::FETCH_ASSOC );
if ( ! $guide ) {
	print '<div class="sp-admin-page"><h1>Version history</h1>' . sp_admin_notice( 'This guide does not exist.', 'error' ) . '</div>';
	include( "../includes/footer.php" );
	exit;
}
$name   = (string) $guide['subject'];
$notice = '';
if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$vid = (int) ( $_POST['version_id'] ?? 0 );
	$v   = GuideVersions::get( $vid );
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( ! $v || (int) $v['subject_id'] !== $subjectId ) {
		$notice = sp_admin_notice( 'That version does not belong to this guide.', 'error' );
	} else {
		$res = GuideVersions::restore( $vid );
		if ( $res['ok'] ) {
			AuditLog::add( 'guide.version_restore', 'guide', (string) $subjectId, 'Restored the version of ' . $v['created_at'] );
		}
		$notice = sp_admin_notice( $res['ok'] ? $res['message'] : 'Not restored: ' . $res['message'], $res['ok'] ? 'success' : 'error' );
	}
}

$editor = $CpanelPath . 'guides/guide.php?subject_id=' . $subjectId;
$out    = '<div class="sp-admin-page"><nav class="sp-breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="' . Html::e( $CpanelPath ) . 'index.php">Home</a></li>'
	. '<li><a href="' . Html::e( $CpanelPath ) . 'guides/">Guides</a></li><li><a href="' . Html::e( $editor ) . '">' . Html::e( $name ) . '</a></li><li aria-current="page">Version history</li></ol></nav>'
	. '<h1>Version history: ' . Html::e( $name ) . '</h1>'
	. '<p class="sp-lead">A version of the guide’s tabs and boxes is kept every time it is saved (the newest ' . GuideVersions::keep() . '). Restoring keeps the current state as a version first, so it can be undone. Guide settings such as the title or the owners are not part of the history.</p>'
	. $notice;

if ( ! GuideVersions::available() ) {
	$out .= sp_admin_notice( 'The version history needs the database update 2026_11_24_guide_versions (Admin → Upgrade).', 'error' );
} else {
	$versions = GuideVersions::versions( $subjectId );
	$compare  = isset( $_GET['compare'] ) ? GuideVersions::get( (int) $_GET['compare'] ) : null;
	if ( $compare && (int) $compare['subject_id'] === $subjectId ) {
		$d    = GuideVersions::compare( $compare['snapshot'], GuideVersions::snapshot( $subjectId ) );
		$out .= '<section class="sp-admin-section" aria-labelledby="cmp-h"><h2 id="cmp-h">Changes since the version of ' . Html::e( $compare['created_at'] ) . '</h2>';
		if ( ! $d['tabs'] && ! $d['boxes'] ) {
			$out .= '<p>The guide is the same as this version.</p>';
		}
		$words = array( 'added' => 'Added', 'removed' => 'Removed', 'reordered' => 'Tabs reordered', 'changed' => 'Text changed', 'formatting' => 'Formatting changed', 'moved' => 'Moved to another tab', 'settings' => 'Box settings changed' );
		if ( $d['tabs'] ) {
			$out .= '<h3>Tabs</h3><ul class="sp-history-list">';
			foreach ( $d['tabs'] as list( $label, $status ) ) {
				$out .= '<li><span class="sp-badge sp-badge--' . Html::e( $status ) . '">' . Html::e( $words[ $status ] ?? $status ) . '</span> ' . Html::e( $label ) . '</li>';
			}
			$out .= '</ul>';
		}
		if ( $d['boxes'] ) {
			$out .= '<h3>Boxes</h3><ul class="sp-history-list">';
			foreach ( $d['boxes'] as list( $title, $status, $tab, $diff ) ) {
				$out .= '<li><span class="sp-badge sp-badge--' . Html::e( $status ) . '">' . Html::e( $words[ $status ] ?? $status ) . '</span> <strong>' . Html::e( $title ) . '</strong>'
					. ( $tab !== '' ? ' <span class="sp-meta">(tab “' . Html::e( $tab ) . '”)</span>' : '' )
					. ( $diff !== '' ? '<div class="sp-diff">' . $diff . '</div>' : '' ) . '</li>';
			}
			$out .= '</ul><p class="sp-help">In the text, <del>removed words</del> are struck through and <ins>added words</ins> are underlined.</p>';
		}
		$out .= '</section>';
	}
	if ( ! $versions ) {
		$out .= '<div class="sp-empty">No versions yet. The first one is kept when the guide is next changed.</div>';
	} else {
		$token = sp_h( sp_csrf_token() );
		$out  .= '<div class="sp-admin-section"><table class="sp-table"><caption class="sp-visually-hidden">Versions of this guide, newest first</caption><thead><tr><th scope="col">Saved</th><th scope="col">By</th><th scope="col">What</th><th scope="col">Content</th><th scope="col">Actions</th></tr></thead><tbody>';
		foreach ( $versions as $i => $v ) {
			$when = Html::e( $v['created_at'] );
			$out .= '<tr><td>' . $when . ( $i === 0 ? ' <span class="sp-badge">latest</span>' : '' ) . '</td><td>' . Html::e( trim( (string) $v['by_name'] ) ?: '—' ) . '</td><td>' . Html::e( $v['note'] ) . '</td><td>' . Html::e( $v['summary'] ) . '</td><td class="sp-cluster">'
				. '<a class="sp-btn sp-btn--secondary" href="?subject_id=' . $subjectId . '&amp;compare=' . (int) $v['version_id'] . '#cmp-h">Compare with now<span class="sp-visually-hidden"> (version of ' . $when . ')</span></a>'
				. '<form method="post" data-sp-confirm="Restore the version of ' . $when . '? The current state is kept in the history."><input type="hidden" name="sp_csrf" value="' . $token . '"><input type="hidden" name="subject_id" value="' . $subjectId . '"><input type="hidden" name="version_id" value="' . (int) $v['version_id'] . '">'
				. '<button class="sp-btn sp-btn--secondary" name="restore" value="1">Restore<span class="sp-visually-hidden"> the version of ' . $when . '</span></button></form></td></tr>';
		}
		$out .= '</tbody></table></div>';
	}
}
$out .= '<p><a href="' . Html::e( $editor ) . '">Back to the guide</a></p></div><script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
