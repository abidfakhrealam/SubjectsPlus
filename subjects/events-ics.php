<?php
/** iCalendar feed: all published events (?e=<slug> for one event). */
include( __DIR__ . "/../control/includes/config.php" );
include( __DIR__ . "/../control/includes/functions.php" );
include( __DIR__ . "/../control/includes/autoloader.php" );
use SubjectsPlus\Core\Events;

if ( ! Events::ready() ) {
	http_response_code( 404 );
	exit;
}
$slug = preg_replace( '/[^a-z0-9-]/', '', (string) ( $_GET['e'] ?? '' ) );
if ( $slug !== '' ) {
	$one    = Events::publicBySlug( $slug );
	$events = $one ? array( $one ) : array();
	if ( ! $one ) {
		http_response_code( 404 );
		exit;
	}
} else {
	$now    = new DateTimeImmutable();
	$events = Events::publicOccurrences( $now->modify( '-90 days' ), $now->modify( '+2 years' ), array(), 2000 );
}
header( 'Content-Type: text/calendar; charset=utf-8' );
header( 'Content-Disposition: ' . ( $slug !== '' ? 'attachment' : 'inline' ) . '; filename="' . ( $slug !== '' ? $slug : 'events' ) . '.ics"' );
header( 'X-Content-Type-Options: nosniff' );
echo Events::ics( $events, sp_base_url(), sp_site_name() . ' – ' . sp__( 'Events' ) );
