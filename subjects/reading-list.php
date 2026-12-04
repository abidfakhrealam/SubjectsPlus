<?php
/**
 * Course reading lists (4.8.8): subjects/reading-list.php lists the courses, ?list=N shows one list, and
 * ?list=N&format=json asks the catalogue again for a few titles whose availability is out of date (called by
 * assets/js/public/sp-reading-list.js). The page itself is in the active theme (pages/reading-list.php).
 */
use SubjectsPlus\Control\RateLimiter;
use SubjectsPlus\Control\ReadingList;

require_once __DIR__ . '/../control/includes/theme-pages.php';

if ( ( $_GET['format'] ?? '' ) === 'json' ) {
	header( 'Content-Type: application/json' );
	header( 'Cache-Control: no-store' );
	header( 'X-Robots-Tag: noindex' );
	$id   = isset( $_GET['list'] ) && is_scalar( $_GET['list'] ) ? (int) $_GET['list'] : 0;
	$list = ReadingList::enabled() ? ReadingList::get( $id ) : null;
	if ( ! $list || ! (int) $list['visible'] ) {
		http_response_code( 404 );
		echo json_encode( array( 'items' => new stdClass() ) );
		exit;
	}
	$found = array();
	// one catalogue round per list every 20 seconds, and 60 per visitor address per hour
	if ( ! RateLimiter::ready() || ( RateLimiter::hit( 'readinglist:ip:' . sp_client_ip(), 60, 3600 )[0] && RateLimiter::hit( 'readinglist:list:' . $id, 1, 20 )[0] ) ) {
		ReadingList::refresh( $id, 25, 8 );
	}
	$stale = false;
	foreach ( ReadingList::items( $id ) as $it ) {
		if ( $it['avail_status'] !== '' ) {
			$found[ (int) $it['item_id'] ] = array( 'status' => $it['avail_status'], 'text' => $it['avail_text'] );
		}
		$stale = $stale || ReadingList::isStale( $it );
	}
	echo json_encode( array( 'items' => $found ?: new stdClass(), 'more' => $stale ) );
	exit;
}

require sp_theme_page( 'reading-list.php' );
