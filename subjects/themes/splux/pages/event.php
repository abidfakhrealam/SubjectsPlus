<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/** One event (published and visible), with schema.org data, calendar download and registration link. */
require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";
use SubjectsPlus\Core\Events;
use SubjectsPlus\Core\Html;

$slug = preg_replace( '/[^a-z0-9-]/', '', (string) ( $_GET['e'] ?? '' ) );
$ev   = $slug !== '' && Events::ready() ? Events::publicBySlug( $slug ) : null;
if ( ! $ev ) {
	header( 'Location: blank-404.php' );
	exit;
}
$page_title  = $ev['title'];
$description = $ev['summary'];
$now         = new DateTimeImmutable();
$next        = Events::occurrences( $ev, $now, $now->modify( '+2 years' ) );
$fmt         = fn( $d, $allDay ) => ( new DateTimeImmutable( $d ) )->format( $allDay ? 'l, j F Y' : 'l, j F Y, g:i a' );
include( theme_file( "includes/header.php", $subjects_theme ) );

if ( $ev['status'] === 'cancelled' ) {
	echo '<div class="sp-alert sp-alert--danger" role="note"><strong>' . Html::e( sp__( 'Cancelled.' ) ) . '</strong> ' . Html::e( $ev['cancellation_note'] ) . '</div>';
}
echo '<div class="pure-g"><div class="pure-u-1 pure-u-md-2-3"><div class="sp-card"><div class="sp-card__body">';
if ( $ev['summary'] !== '' ) {
	echo '<p><strong>' . Html::e( $ev['summary'] ) . '</strong></p>';
}
echo (string) $ev['description']; // sanitised (allow-list) when saved
echo '</div></div></div><div class="pure-u-1 pure-u-md-1-3"><div class="sp-card"><div class="sp-card__body"><h2>' . Html::e( sp__( 'Details' ) ) . '</h2><dl>';
echo '<dt>' . Html::e( sp__( 'When' ) ) . '</dt><dd><time datetime="' . Html::e( str_replace( ' ', 'T', $ev['starts_at'] ) ) . '">' . Html::e( $fmt( $ev['starts_at'], $ev['all_day'] ) ) . '</time>'
	. ( $ev['ends_at'] ? ' – ' . Html::e( substr( $ev['ends_at'], 0, 10 ) === substr( $ev['starts_at'], 0, 10 ) && ! $ev['all_day'] ? ( new DateTimeImmutable( $ev['ends_at'] ) )->format( 'g:i a' ) : $fmt( $ev['ends_at'], $ev['all_day'] ) ) : '' ) . '</dd>';
if ( $ev['recurrence'] !== 'none' ) {
	echo '<dt>' . Html::e( sp__( 'Repeats' ) ) . '</dt><dd>' . Html::e( sp__( Events::RECURRENCE[ $ev['recurrence'] ] ) ) . ( $ev['recurrence_until'] ? ', ' . Html::e( sp__( 'until' ) ) . ' ' . Html::e( $ev['recurrence_until'] ) : '' ) . '</dd>';
	if ( count( $next ) > 0 ) {
		echo '<dt>' . Html::e( sp__( 'Next dates' ) ) . '</dt><dd><ul>';
		foreach ( array_slice( $next, 0, 5 ) as $o ) {
			echo '<li>' . Html::e( $fmt( $o['occurs_at'], $ev['all_day'] ) ) . '</li>';
		}
		echo '</ul></dd>';
	}
}
echo '<dt>' . Html::e( sp__( 'Format' ) ) . '</dt><dd>' . Html::e( sp__( Events::LOCATION_TYPES[ $ev['location_type'] ] ?? '' ) ) . '</dd>';
if ( $ev['location_name'] !== '' || $ev['location_address'] !== '' ) {
	echo '<dt>' . Html::e( sp__( 'Where' ) ) . '</dt><dd>' . Html::e( $ev['location_name'] ) . ( $ev['location_address'] !== '' ? '<br>' . Html::e( $ev['location_address'] ) : '' ) . '</dd>';
}
if ( $ev['speakers'] !== '' ) {
	echo '<dt>' . Html::e( sp__( 'Speakers' ) ) . '</dt><dd>' . Html::e( $ev['speakers'] ) . '</dd>';
}
if ( ! empty( $ev['category'] ) ) {
	echo '<dt>' . Html::e( sp__( 'Category' ) ) . '</dt><dd>' . Html::e( $ev['category'] ) . '</dd>';
}
if ( $ev['capacity'] !== null ) {
	echo '<dt>' . Html::e( sp__( 'Places' ) ) . '</dt><dd>' . (int) $ev['capacity'] . '</dd>';
}
echo '</dl><p class="sp-stack">';
if ( $ev['status'] !== 'cancelled' && $ev['registration_url'] !== '' ) {
	echo '<a class="sp-button" href="' . Html::e( $ev['registration_url'] ) . '">' . Html::e( sp__( 'Register' ) ) . '</a> ';
}
if ( $ev['status'] !== 'cancelled' && $ev['online_url'] !== '' ) {
	echo '<a class="sp-button sp-button--secondary" href="' . Html::e( $ev['online_url'] ) . '">' . Html::e( sp__( 'Join online' ) ) . '</a> ';
}
echo '<a class="sp-button sp-button--secondary" href="events-ics.php?e=' . Html::e( rawurlencode( $ev['slug'] ) ) . '">' . Html::e( sp__( 'Add to calendar' ) ) . '</a></p>';
echo '<p><a href="events.php">' . Html::e( sp__( 'All events' ) ) . '</a></p></div></div></div></div>';

// structured data for search engines (not executed by browsers)
$ld = array( '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $ev['title'], 'startDate' => date( 'c', strtotime( $ev['starts_at'] ) ),
	'eventStatus' => 'https://schema.org/' . ( $ev['status'] === 'cancelled' ? 'EventCancelled' : 'EventScheduled' ),
	'eventAttendanceMode' => 'https://schema.org/' . array( 'physical' => 'OfflineEventAttendanceMode', 'online' => 'OnlineEventAttendanceMode', 'hybrid' => 'MixedEventAttendanceMode' )[ $ev['location_type'] ],
	'description' => $ev['summary'], 'organizer' => array( '@type' => 'Organization', 'name' => sp_site_name() ) );
if ( $ev['ends_at'] ) {
	$ld['endDate'] = date( 'c', strtotime( $ev['ends_at'] ) );
}
if ( $ev['location_name'] !== '' ) {
	$ld['location'] = array( '@type' => 'Place', 'name' => $ev['location_name'], 'address' => $ev['location_address'] );
}
echo '<script nonce="' . ( $GLOBALS['sp_csp_nonce'] ?? '' ) . '" type="application/ld+json">' . json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
include( theme_file( "includes/footer.php", $subjects_theme ) );
