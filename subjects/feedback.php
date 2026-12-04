<?php
/**
 * "Was this helpful?" votes (4.8.7), POST only: type=faq, id, vote=yes|no, or note=… after a "No".
 * Called by fetch() from layouts.js (answers JSON) or by the plain form without JavaScript (redirects back).
 * Stores no personal data; see SubjectsPlus\Control\Feedback.
 */
use SubjectsPlus\Control\Feedback;

require_once __DIR__ . '/../control/includes/functions.php'; // loads config.php
require_once __DIR__ . '/../control/includes/autoloader.php';

header( 'Cache-Control: no-store' );
header( 'X-Robots-Tag: noindex' );
$json = stripos( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'application/json' ) !== false;
$out  = function ( int $status, string $result, string $back ) use ( $json ) {
	http_response_code( $status );
	if ( $json ) {
		header( 'Content-Type: application/json' );
		echo json_encode( array( 'result' => $result ) );
	} else {
		header( 'Location: ' . $back );
	}
	exit;
};

if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
	header( 'Allow: POST' );
	http_response_code( 405 );
	exit;
}
// from this site only: a browser always sends Origin with a POST from a page
$origin = (string) ( $_SERVER['HTTP_ORIGIN'] ?? '' );
if ( $origin !== '' && parse_url( $origin, PHP_URL_HOST ) !== parse_url( 'http://' . ( $_SERVER['HTTP_HOST'] ?? '' ), PHP_URL_HOST ) ) {
	$out( 403, 'invalid', 'faq.php' );
}

$type = (string) ( $_POST['type'] ?? '' );
$id   = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? (int) $_POST['id'] : 0;
$back = 'faq.php?faq_id=' . $id;
if ( isset( $_POST['note'] ) && is_string( $_POST['note'] ) ) {
	$r = Feedback::addNote( $type, $id, $_POST['note'], sp_client_ip() );
	$out( $r === 'ok' ? 200 : 400, $r, $back . '&fb=note' );
}
$vote = (string) ( $_POST['vote'] ?? '' );
if ( ! in_array( $vote, array( 'yes', 'no' ), true ) ) {
	$out( 400, 'invalid', $back );
}
$r = Feedback::record( $type, $id, $vote === 'yes', '', sp_client_ip() );
$out( $r === 'ok' || $r === 'again' ? 200 : ( $r === 'busy' ? 429 : 400 ), $r, $back . '&fb=' . ( $vote === 'yes' ? 'yes' : 'no' ) );
