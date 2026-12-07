<?php
/**
 * "Ask a librarian" chat for visitors (4.8.8), JSON only; used by assets/js/public/sp-chat.js.
 *
 *   GET  ?action=status                          offered now? (mode, online, opening hours)
 *   POST action=start  question, name, email     → session, token (keep it: it is the only key to the chat)
 *   GET  ?action=poll&session=N&after=M          new messages (token in the X-Chat-Token header)
 *   POST action=send   session, body             (token in the header)
 *   POST action=close  session, rating 1-5       (token in the header)
 *
 * Every POST must come from this site (Origin) and carry X-Requested-With; see SubjectsPlus\Control\LiveChat.
 */
use SubjectsPlus\Control\LiveChat;

require_once __DIR__ . '/../control/includes/functions.php'; // loads config.php
require_once __DIR__ . '/../control/includes/autoloader.php';

header( 'Content-Type: application/json' );
header( 'Cache-Control: no-store' );
header( 'X-Robots-Tag: noindex' );
$reply = function ( int $status, array $data ) {
	http_response_code( $status );
	echo json_encode( $data );
	exit;
};

$action = (string) ( $_REQUEST['action'] ?? 'status' );
$post   = ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST';
if ( $action === 'status' ) {
	$reply( 200, LiveChat::status() );
}
if ( LiveChat::mode() !== 'builtin' ) {
	$reply( 404, array( 'result' => 'off' ) );
}
if ( in_array( $action, array( 'start', 'send', 'close' ), true ) ) {
	$origin = (string) ( $_SERVER['HTTP_ORIGIN'] ?? '' );
	$host   = (string) preg_replace( '/:\d+$/', '', (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
	if ( ! $post || ( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) !== 'sp-chat' || ( $origin !== '' && strcasecmp( (string) parse_url( $origin, PHP_URL_HOST ), $host ) !== 0 ) ) {
		$reply( 403, array( 'result' => 'invalid' ) );
	}
}
$str = fn( string $k ) => isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? $_POST[ $k ] : '';

if ( $action === 'start' ) {
	list( $r, $id, $token ) = LiveChat::start( $str( 'question' ), $str( 'name' ), $str( 'email' ), (string) ( $_SERVER['HTTP_REFERER'] ?? '' ), sp_client_ip(), $str( 'sp_website' ) );
	$reply( $r === 'ok' ? 200 : ( $r === 'busy' ? 429 : ( $r === 'offline' ? 409 : 400 ) ), $r === 'ok' ? array( 'result' => 'ok', 'session' => $id, 'token' => $token ) : array( 'result' => $r ) );
}

$id    = isset( $_REQUEST['session'] ) && is_scalar( $_REQUEST['session'] ) ? (int) $_REQUEST['session'] : 0;
$token = (string) ( $_SERVER['HTTP_X_CHAT_TOKEN'] ?? '' );
$s     = LiveChat::bySession( $id, $token );
if ( ! $s ) {
	$reply( 404, array( 'result' => 'gone' ) );
}
switch ( $action ) {
	case 'poll':
		$after = isset( $_GET['after'] ) && is_scalar( $_GET['after'] ) ? max( 0, (int) $_GET['after'] ) : 0;
		if ( $s['status'] !== 'closed' ) {
			LiveChat::touchVisitor( $id );
		}
		$reply( 200, array( 'status' => $s['status'], 'online' => $s['status'] !== 'waiting' || LiveChat::agentsOnline() > 0, 'messages' => LiveChat::messages( $id, $after ) ) );
		// no break: $reply exits
	case 'send':
		$r = LiveChat::visitorSays( $s, $str( 'body' ) );
		$reply( $r === 'ok' ? 200 : ( $r === 'busy' ? 429 : ( $r === 'closed' ? 409 : 400 ) ), array( 'result' => $r ) );
		// no break
	case 'close':
		LiveChat::close( $id, 'visitor', (int) $str( 'rating' ) );
		$reply( 200, array( 'result' => 'ok' ) );
}
$reply( 400, array( 'result' => 'invalid' ) );
