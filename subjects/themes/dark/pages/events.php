<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Public events: upcoming list (default), past events (archive) and a month calendar, with search
 * and filters. Subscribe link: events-ics.php (all published events as an iCalendar feed).
 */
require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";
use SubjectsPlus\Core\Events;
use SubjectsPlus\Core\Html;

$page_title = sp__( "Events" );

$view  = in_array( $_GET['view'] ?? '', array( 'past', 'calendar' ), true ) ? $_GET['view'] : 'upcoming';
$f     = array( 'q' => mb_substr( trim( (string) ( $_GET['q'] ?? '' ) ), 0, 100 ), 'category' => preg_replace( '/[^a-z0-9-]/', '', (string) ( $_GET['category'] ?? '' ) ),
	'type' => array_key_exists( $_GET['type'] ?? '', Events::LOCATION_TYPES ) ? $_GET['type'] : '' );
$month = preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) ( $_GET['month'] ?? '' ) ) ? $_GET['month'] : date( 'Y-m' );
$page  = max( 1, (int) ( $_GET['page'] ?? 1 ) );
$per   = 20;
$now   = new DateTimeImmutable( 'now' );
$ready = Events::ready();
$items = array();
if ( $ready ) {
	if ( $view === 'past' ) {
		$items = array_reverse( Events::publicOccurrences( $now->modify( '-3 years' ), $now, $f, 2000 ) );
		$items = array_values( array_filter( $items, fn( $o ) => ( $o['occurs_until'] ?? $o['occurs_at'] ) < $now->format( 'Y-m-d H:i:s' ) ) );
	} elseif ( $view === 'calendar' ) {
		$first = new DateTimeImmutable( $month . '-01' );
		$items = Events::publicOccurrences( $first, $first->modify( 'last day of this month 23:59:59' ), $f );
	} else {
		$items = Events::publicOccurrences( $now, $now->modify( '+2 years' ), $f, 2000 );
	}
}
$total = count( $items );
$q     = fn( array $extra ) => Html::e( '?' . http_build_query( array_filter( array_merge( array( 'view' => $view, 'q' => $f['q'], 'category' => $f['category'], 'type' => $f['type'] ), $extra ) ) ) );
$fmtDate = fn( $d ) => ( new DateTimeImmutable( $d ) )->format( 'l, j F Y' );
$fmtTime = fn( $d ) => ( new DateTimeImmutable( $d ) )->format( 'g:i a' );

include( theme_file( "includes/header.php", $subjects_theme ) );

echo '<nav class="pills-container" aria-label="' . Html::e( sp__( 'Event views' ) ) . '"><ul>';
foreach ( array( 'upcoming' => 'Upcoming', 'calendar' => 'Calendar', 'past' => 'Past events' ) as $k => $l ) {
	echo '<li><a class="sp-pill' . ( $view === $k ? ' sp-pill--active" aria-current="page' : '' ) . '" href="' . $q( array( 'view' => $k ) ) . '">' . Html::e( sp__( $l ) ) . '</a></li>';
}
echo '<li><a class="sp-pill" href="events-ics.php">' . Html::e( sp__( 'Subscribe (iCalendar)' ) ) . '</a></li></ul></nav>';

echo '<form class="sp-card" method="get" role="search" aria-label="' . Html::e( sp__( 'Search events' ) ) . '"><div class="sp-card__body sp-cluster">'
	. '<input type="hidden" name="view" value="' . Html::e( $view ) . '">' . ( $view === 'calendar' ? '<input type="hidden" name="month" value="' . Html::e( $month ) . '">' : '' )
	. '<span class="sp-field"><label for="ev-q">' . Html::e( sp__( 'Search' ) ) . '</label> <input type="search" id="ev-q" name="q" value="' . Html::e( $f['q'] ) . '"></span>';
if ( $ready && ( $cats = Events::categories() ) ) {
	echo '<span class="sp-field"><label for="ev-cat">' . Html::e( sp__( 'Category' ) ) . '</label> <select id="ev-cat" name="category"><option value="">' . Html::e( sp__( 'All' ) ) . '</option>';
	foreach ( $cats as $c ) {
		echo '<option value="' . Html::e( $c['slug'] ) . '"' . ( $f['category'] === $c['slug'] ? ' selected' : '' ) . '>' . Html::e( $c['name'] ) . '</option>';
	}
	echo '</select></span>';
}
echo '<span class="sp-field"><label for="ev-type">' . Html::e( sp__( 'Format' ) ) . '</label> <select id="ev-type" name="type"><option value="">' . Html::e( sp__( 'All' ) ) . '</option>';
foreach ( Events::LOCATION_TYPES as $k => $l ) {
	echo '<option value="' . $k . '"' . ( $f['type'] === $k ? ' selected' : '' ) . '>' . Html::e( sp__( $l ) ) . '</option>';
}
echo '</select></span><input type="submit" class="pure-button" value="' . Html::e( sp__( 'Show' ) ) . '"></div></form>';

echo '<p role="status" class="sp-meta">' . Html::e( sprintf( sp__( '%d event(s)' ), $total ) ) . '</p>';

if ( $view === 'calendar' ) {
	$first = new DateTimeImmutable( $month . '-01' );
	$byDay = array();
	foreach ( $items as $o ) {
		$byDay[ substr( $o['occurs_at'], 0, 10 ) ][] = $o;
	}
	echo '<div class="sp-cluster"><a class="sp-button sp-button--secondary" href="' . $q( array( 'month' => $first->modify( '-1 month' )->format( 'Y-m' ) ) ) . '">← ' . Html::e( sp__( 'Previous month' ) ) . '</a>'
		. '<h2 style="margin:0">' . Html::e( $first->format( 'F Y' ) ) . '</h2>'
		. '<a class="sp-button sp-button--secondary" href="' . $q( array( 'month' => $first->modify( '+1 month' )->format( 'Y-m' ) ) ) . '">' . Html::e( sp__( 'Next month' ) ) . ' →</a></div>';
	echo '<div class="sp-table-wrap"><table class="sp-calendar"><caption class="sp-visually-hidden">' . Html::e( sp__( 'Events in' ) . ' ' . $first->format( 'F Y' ) ) . '</caption><thead><tr>';
	foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $d ) {
		echo '<th scope="col"><abbr title="' . Html::e( sp__( $d ) ) . '">' . Html::e( substr( sp__( $d ), 0, 3 ) ) . '</abbr></th>';
	}
	echo '</tr></thead><tbody><tr>';
	$lead = (int) $first->format( 'N' ) - 1;
	echo str_repeat( '<td></td>', $lead );
	$days = (int) $first->format( 't' );
	for ( $d = 1, $col = $lead; $d <= $days; $d++, $col++ ) {
		if ( $col && $col % 7 === 0 ) {
			echo '</tr><tr>';
		}
		$key = $first->format( 'Y-m-' ) . str_pad( (string) $d, 2, '0', STR_PAD_LEFT );
		echo '<td' . ( $key === date( 'Y-m-d' ) ? ' aria-current="date"' : '' ) . '><span class="sp-calendar__day">' . $d . '</span>';
		foreach ( $byDay[ $key ] ?? array() as $o ) {
			echo '<a class="sp-calendar__event" href="event.php?e=' . Html::e( rawurlencode( $o['slug'] ) ) . '">' . ( $o['all_day'] ? '' : Html::e( $fmtTime( $o['occurs_at'] ) ) . ' ' ) . Html::e( $o['title'] ) . ( $o['status'] === 'cancelled' ? ' (' . Html::e( sp__( 'cancelled' ) ) . ')' : '' ) . '</a>';
		}
		echo '</td>';
	}
	echo str_repeat( '<td></td>', ( 7 - ( $col % 7 ) ) % 7 ) . '</tr></tbody></table></div>';
} elseif ( ! $items ) {
	echo '<div class="sp-empty">' . Html::e( $f['q'] || $f['category'] || $f['type'] ? sp__( 'No events match your search. Try fewer words or clear the filters.' ) : ( $view === 'past' ? sp__( 'No past events yet.' ) : sp__( 'No upcoming events at the moment. Please check back soon.' ) ) ) . '</div>';
} else {
	echo '<ul class="sp-event-list">';
	foreach ( array_slice( $items, ( $page - 1 ) * $per, $per ) as $o ) {
		echo '<li class="sp-card sp-event' . ( $o['status'] === 'cancelled' ? ' sp-event--cancelled' : '' ) . '"><div class="sp-card__body">'
			. '<h2 class="sp-event__title"><a href="event.php?e=' . Html::e( rawurlencode( $o['slug'] ) ) . '">' . Html::e( $o['title'] ) . '</a>'
			. ( $o['status'] === 'cancelled' ? ' <span class="sp-badge sp-badge--danger">' . Html::e( sp__( 'Cancelled' ) ) . '</span>' : '' ) . '</h2>'
			. '<p class="sp-meta"><time datetime="' . Html::e( str_replace( ' ', 'T', $o['occurs_at'] ) ) . '">' . Html::e( $fmtDate( $o['occurs_at'] ) ) . ( $o['all_day'] ? '' : ', ' . Html::e( $fmtTime( $o['occurs_at'] ) ) ) . '</time>'
			. ' · ' . Html::e( sp__( Events::LOCATION_TYPES[ $o['location_type'] ] ?? '' ) ) . ( $o['location_name'] !== '' ? ' · ' . Html::e( $o['location_name'] ) : '' )
			. ( ! empty( $o['category'] ) ? ' · ' . Html::e( $o['category'] ) : '' ) . '</p>'
			. ( $o['summary'] !== '' ? '<p>' . Html::e( $o['summary'] ) . '</p>' : '' ) . '</div></li>';
	}
	echo '</ul>';
	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<nav aria-label="' . Html::e( sp__( 'Pages' ) ) . '"><ul class="sp-pagination">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			echo '<li>' . ( $i === $page ? '<span aria-current="page">' . $i . '</span>' : '<a href="' . $q( array( 'page' => $i ) ) . '">' . $i . '</a>' ) . '</li>';
		}
		echo '</ul></nav>';
	}
}
include( theme_file( "includes/footer.php", $subjects_theme ) );
