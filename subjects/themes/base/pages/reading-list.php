<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Course reading lists (4.8.8): all visible lists (searchable by course code, title or instructor), or one list
 * (?list=N) with the availability of each title. See SubjectsPlus\Control\ReadingList.
 */
use SubjectsPlus\Control\ReadingList;

$sp_rl_id   = isset( $_GET['list'] ) && is_scalar( $_GET['list'] ) ? (int) $_GET['list'] : 0;
$sp_rl      = ReadingList::enabled() && $sp_rl_id > 0 ? ReadingList::get( $sp_rl_id ) : null;
$sp_rl_q    = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? mb_substr( trim( $_GET['q'] ), 0, 80 ) : '';
if ( $sp_rl && (int) $sp_rl['visible'] ) {
	$page_title = $sp_rl['title'];
} else {
	$page_title = sp__( 'Course reading lists' );
	if ( $sp_rl_id > 0 ) {
		http_response_code( 404 );
	}
}
$description = sp__( 'Reading lists of courses, with the availability of each title in the library.' );
include theme_file( 'includes/header.php', $subjects_theme );

if ( ! ReadingList::enabled() ) {
	echo '<p class="sp-empty">' . sp_h( sp__( 'Reading lists are not available.' ) ) . '</p>';
} elseif ( $sp_rl && (int) $sp_rl['visible'] ) {
	echo '<p class="sp-reading-list__back"><a href="reading-list.php">' . sp_h( sp__( 'All reading lists' ) ) . '</a></p>';
	echo ReadingList::render( $sp_rl_id, false, '' );
} else {
	if ( $sp_rl_id > 0 ) {
		echo '<p class="sp-empty" role="alert">' . sp_h( sp__( 'This reading list is not available.' ) ) . '</p>';
	}
	$sp_rl_all = ReadingList::lists( true, $sp_rl_q );
	echo '<form class="sp-reading-lists__find" method="get" action="reading-list.php" role="search" aria-label="' . sp_h( sp__( 'Find a reading list' ) ) . '">'
		. '<label for="sp_rl_q">' . sp_h( sp__( 'Course code, title or teacher' ) ) . '</label> '
		. '<input type="search" id="sp_rl_q" name="q" value="' . sp_h( $sp_rl_q ) . '" maxlength="80"> '
		. '<button type="submit" class="sp-button">' . sp_h( sp__( 'Find' ) ) . '</button></form>';
	if ( ! $sp_rl_all ) {
		echo '<p class="sp-empty">' . sp_h( $sp_rl_q !== '' ? sp__( 'No reading list matches your search.' ) : sp__( 'No reading lists have been published yet.' ) ) . '</p>';
	} else {
		echo '<ul class="sp-reading-lists">';
		foreach ( $sp_rl_all as $l ) {
			$meta = array_filter( array( $l['course_code'], $l['term'], $l['instructor'] ) );
			echo '<li class="sp-reading-lists__item"><a href="reading-list.php?list=' . (int) $l['list_id'] . '">' . sp_h( $l['title'] ) . '</a>'
				. ( $meta ? ' <span class="sp-reading-lists__meta">' . sp_h( implode( ' · ', $meta ) ) . '</span>' : '' )
				. ' <span class="sp-reading-lists__count">' . sp_h( sprintf( sp__( '%d titles' ), (int) $l['items'] ) ) . '</span></li>';
		}
		echo '</ul>';
	}
}
include theme_file( 'includes/footer.php', $subjects_theme );
