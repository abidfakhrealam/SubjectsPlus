<?php
/**
 * Guides → Content Health (4.8.8): what needs attention across public guides, A–Z records, FAQs, TalkBack and
 * reading lists, with a score per area. Everyone with guide access sees it; "Only my guides" narrows the guide
 * issues to the guides one edits. CSV export; owners can be emailed their own list (also from cron:
 * php tools/content-health.php --email-owners). See SubjectsPlus\Control\ContentHealth.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\ContentHealth;
use SubjectsPlus\Control\Spreadsheet;
use SubjectsPlus\Core\Html;

$subsubcat  = "";
$subcat     = "guides";
$page_title = "Content Health";
if ( isset( $_GET['download'] ) ) {
	$header = "noshow";
}
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role( 'records' );

$report = ContentHealth::report();
$area   = isset( $_GET['area'], ContentHealth::AREAS[ $_GET['area'] ] ) ? (string) $_GET['area'] : '';
$sev    = isset( $_GET['severity'], ContentHealth::SEVERITIES[ $_GET['severity'] ] ) ? (string) $_GET['severity'] : '';
$mine   = ! empty( $_GET['mine'] );
$me     = strtolower( (string) ( $_SESSION['email'] ?? '' ) );
$shown  = array_values( array_filter( $report['issues'], function ( $i ) use ( $area, $sev, $mine, $me ) {
	return ( $area === '' || $i['area'] === $area ) && ( $sev === '' || $i['severity'] === $sev )
		&& ( ! $mine || ( $i['area'] === 'guides' && in_array( $me, array_map( 'strtolower', $i['owners'] ), true ) ) );
} ) );

if ( isset( $_GET['download'] ) ) {
	Spreadsheet::send( 'content-health-' . date( 'Y-m-d' ), array( array( 'name' => 'Content health', 'rows' => ContentHealth::rows( $shown ) ) ), 'csv' );
	exit;
}
$notice = '';
if ( $_SERVER['REQUEST_METHOD'] === 'POST' && ( $_POST['action'] ?? '' ) === 'email' && sp_has_role() ) {
	$n = ContentHealth::emailOwners( $report );
	AuditLog::add( 'health.email', 'report', 'content_health', "Content Health emailed to $n guide owner(s)" );
	$notice = sp_admin_notice( $n ? "$n guide owner(s) were emailed the problems and warnings of their guides." : 'No email was sent: no guide owner has problems or warnings, or mail is not set up.', $n ? 'success' : 'warning' );
}

$e   = fn( $s ) => Html::e( (string) $s );
$qs  = function ( array $over ) use ( $area, $sev, $mine ) {
	return 'content_health.php?' . http_build_query( array_filter( array_merge( array( 'area' => $area, 'severity' => $sev, 'mine' => $mine ? 1 : '' ), $over ), fn( $v ) => $v !== '' && $v !== null ) );
};
$out = sp_admin_page_start( 'Content Health', 'What needs attention across the public site: guides, A–Z databases, FAQs, TalkBack and reading lists. The score is the share of items with no problem or warning. Generated ' . $report['generated'] . '.' ) . $notice;

// scores
$out .= '<ul class="sp-health-cards">';
foreach ( ContentHealth::AREAS as $k => $label ) {
	$n     = 0;
	foreach ( $report['issues'] as $i ) {
		$n += $i['area'] === $k && $i['severity'] !== 'tip' ? 1 : 0;
	}
	$score = $report['scores'][ $k ];
	$out  .= '<li class="sp-health-card sp-health-card--' . ( $score >= 90 ? 'good' : ( $score >= 70 ? 'fair' : 'poor' ) ) . '"><a href="' . $e( $qs( array( 'area' => $k ) ) ) . '">'
		. '<span class="sp-health-card__score">' . $score . '%</span><span class="sp-health-card__label">' . $e( $label ) . '</span>'
		. '<span class="sp-health-card__detail">' . $report['totals'][ $k ] . ' in use · ' . $n . ' to fix</span></a></li>';
}
$out .= '</ul>';

// filters
$opt = function ( array $list, string $cur ) use ( $e ) {
	$o = '<option value="">All</option>';
	foreach ( $list as $k => $l ) {
		$o .= '<option value="' . $e( $k ) . '"' . ( $k === $cur ? ' selected' : '' ) . '>' . $e( $l ) . '</option>';
	}

	return $o;
};
$out .= '<form method="get" class="sp-health-filter sp-cluster"><div class="sp-field"><label for="ch-area">Area</label><select id="ch-area" name="area">' . $opt( ContentHealth::AREAS, $area ) . '</select></div>'
	. '<div class="sp-field"><label for="ch-sev">Severity</label><select id="ch-sev" name="severity">' . $opt( ContentHealth::SEVERITIES, $sev ) . '</select></div>'
	. '<div class="sp-field"><span><input type="checkbox" id="ch-mine" name="mine" value="1"' . ( $mine ? ' checked' : '' ) . '> <label for="ch-mine">Only my guides</label></span></div>'
	. '<div class="sp-actions"><button type="submit" class="sp-btn sp-btn--secondary">Show</button> <a class="sp-btn sp-btn--secondary" href="' . $e( $qs( array( 'download' => 1 ) ) ) . '">Download as CSV</a></div></form>';

// issues
$out .= '<section class="sp-admin-section" aria-labelledby="h-ch-list"><h2 id="h-ch-list">' . count( $shown ) . ' item(s)</h2>';
if ( ! $shown ) {
	$out .= '<p>Nothing to fix here.</p>';
} else {
	$out .= '<table class="sp-table sp-health-table"><thead><tr><th scope="col">Severity</th><th scope="col">Area</th><th scope="col">Item</th><th scope="col">Issue</th></tr></thead><tbody>';
	foreach ( array_slice( $shown, 0, 1000 ) as $i ) {
		$out .= '<tr><td><span class="sp-health-sev sp-health-sev--' . $e( $i['severity'] ) . '">' . $e( ContentHealth::SEVERITIES[ $i['severity'] ] ) . '</span></td>'
			. '<td>' . $e( ContentHealth::AREAS[ $i['area'] ] ) . '</td><th scope="row"><a href="../' . $e( $i['link'] ) . '">' . $e( $i['item'] !== '' ? $i['item'] : '(untitled)' ) . '</a></th><td>' . $e( $i['issue'] ) . '</td></tr>';
	}
	$out .= '</tbody></table>' . ( count( $shown ) > 1000 ? '<p>The first 1000 are shown; the CSV has them all.</p>' : '' );
}
$out .= '</section>';
if ( sp_has_role() ) {
	$out .= '<section class="sp-admin-section" aria-labelledby="h-ch-mail"><h2 id="h-ch-mail">Tell the guide owners</h2><p class="sp-help">Each owner gets one email with the problems and warnings of their own guides. To do this every month, add <code>php tools/content-health.php --email-owners</code> to cron.</p>'
		. '<form method="post"><input type="hidden" name="sp_csrf" value="' . $e( sp_csrf_token() ) . '"><input type="hidden" name="action" value="email"><button type="submit" class="sp-btn sp-btn--secondary">Email the guide owners now</button></form></section>';
}
$out .= '</div>';
print $out;
include( "../includes/footer.php" );
