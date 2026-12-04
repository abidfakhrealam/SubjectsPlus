<?php
/**
 * Admin → Search Insights (4.8.7): what visitors search for on the public site, and which searches find nothing.
 * Only words and daily counts are kept (see SubjectsPlus\Control\SearchInsights).
 * @since 4.8.7
 */
use SubjectsPlus\Control\SearchInsights;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Search Insights";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$days = (int) ( $_GET['days'] ?? 30 );
if ( ! in_array( $days, array( 7, 30, 90, 365 ), true ) ) {
	$days = 30;
}
$tot  = SearchInsights::totals( $days );
$zero = SearchInsights::top( $days, true, 50 );
$top  = SearchInsights::top( $days, false, 50 );
$pub  = (string) ( $PublicPath ?? '../../subjects/' );

$out = sp_admin_page_start( 'Search Insights', 'What visitors search for on the public site. Searches that find nothing show what to add: a guide, an FAQ, another name for a database (Records → a record → Alternate title) or keywords on a guide. Only the words and a daily count are kept; searches that contain an email address or a long number are not kept.' );
if ( ! SearchInsights::ready() ) {
	$out .= sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to start counting searches.', 'error' );
}
$out .= '<nav class="sp-feedback-period" aria-label="Period"><ul>';
foreach ( array( 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year' ) as $d => $label ) {
	$out .= '<li><a href="?days=' . $d . '"' . ( $d === $days ? ' aria-current="page"' : '' ) . '>' . sp_h( $label ) . '</a></li>';
}
$out .= '</ul></nav>';
$share = $tot['searches'] ? (int) round( 100 * $tot['zero'] / $tot['searches'] ) : 0;
$out  .= '<dl class="sp-insight-totals"><div><dt>Searches</dt><dd>' . $tot['searches'] . '</dd></div><div><dt>Different searches</dt><dd>' . $tot['terms'] . '</dd></div>'
	. '<div><dt>Found nothing</dt><dd>' . $tot['zero'] . ' <span class="sp-help">(' . $share . '%)</span></dd></div></dl>';

$table = function ( array $rows, string $id, string $title, string $empty ) use ( $pub ) {
	$h = '<section class="sp-admin-section" aria-labelledby="' . $id . '"><h2 id="' . $id . '">' . sp_h( $title ) . '</h2>';
	if ( ! $rows ) {
		return $h . '<p class="sp-empty">' . sp_h( $empty ) . '</p></section>';
	}
	$h .= '<table class="sp-table"><thead><tr><th scope="col">Search</th><th scope="col">Times</th><th scope="col">Results now</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$h .= '<tr><th scope="row"><a href="' . sp_h( $pub . 'search.php?searchterm=' . rawurlencode( $r['term'] ) ) . '" target="_blank" rel="noopener">' . sp_h( $r['term'] ) . '</a></th><td>' . $r['searches'] . '</td><td>' . $r['results'] . '</td></tr>';
	}

	return $h . '</tbody></table></section>';
};
$out .= '<div class="sp-insight-grid">'
	. $table( $zero, 'h-si-zero', 'Searches that found nothing', 'No search found nothing in this period.' )
	. $table( $top, 'h-si-top', 'Most frequent searches', 'No searches in this period yet.' ) . '</div></div>';
print $out;
include( "../includes/footer.php" );
