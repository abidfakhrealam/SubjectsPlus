<?php
/**
 * Chat console data (4.8.8), JSON for assets/js/admin/sp-chat-console.js. Staff with the TalkBack permission.
 * Every call is also the person's heartbeat: while the console is open and "Available" is on, visitors can start
 * a chat.
 *
 *   GET  ?action=state                        queue, own availability, how many are available
 *   GET  ?action=messages&session=N&after=M   messages of one conversation
 *   POST action=available  on=0|1
 *   POST action=reply      session, body
 *   POST action=close      session
 * POSTs need the session's CSRF token (X-CSRF-Token, added by sp-csrf.js).
 */
use SubjectsPlus\Control\LiveChat;

$subcat     = "chat";
$page_title = "Chat";
$header     = "noshow";
include( "../includes/header.php" );

header( 'Content-Type: application/json' );
header( 'Cache-Control: no-store' );
$reply = function ( int $status, array $data ) {
	http_response_code( $status );
	echo json_encode( $data );
	exit;
};
if ( ! LiveChat::ready() ) {
	$reply( 503, array( 'result' => 'Apply the database updates first.' ) );
}
$me     = (int) ( $_SESSION['staff_id'] ?? 0 );
$action = (string) ( $_REQUEST['action'] ?? 'state' );
$sid    = isset( $_REQUEST['session'] ) && is_scalar( $_REQUEST['session'] ) ? (int) $_REQUEST['session'] : 0;
$post   = ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST';

switch ( $action ) {
	case 'state':
		$avail = LiveChat::heartbeat( $me );
		$reply( 200, array( 'available' => $avail, 'agents' => LiveChat::agentsOnline(), 'open' => LiveChat::libraryOpen(), 'mode' => LiveChat::mode(), 'queue' => LiveChat::queue() ) );
		// no break: $reply exits
	case 'messages':
		$s = LiveChat::session( $sid );
		if ( ! $s ) {
			$reply( 404, array( 'result' => 'gone' ) );
		}
		$reply( 200, array( 'status' => $s['status'], 'messages' => LiveChat::messages( $sid, max( 0, (int) ( $_GET['after'] ?? 0 ) ) ) ) );
		// no break
	case 'available':
		if ( $post ) {
			$on = ! empty( $_POST['on'] ) && $_POST['on'] !== '0';
			LiveChat::heartbeat( $me, $on );
			\SubjectsPlus\Control\AuditLog::add( 'chat.available', 'staff', (string) $me, $on ? 'Available for chat' : 'Not available for chat' );
			$reply( 200, array( 'available' => $on ) );
		}
		break;
	case 'reply':
		if ( $post ) {
			$r = LiveChat::staffSays( $sid, $me, isset( $_POST['body'] ) && is_string( $_POST['body'] ) ? $_POST['body'] : '' );
			$reply( $r === 'ok' ? 200 : ( $r === 'closed' ? 409 : 400 ), array( 'result' => $r ) );
		}
		break;
	case 'close':
		if ( $post && LiveChat::session( $sid ) ) {
			LiveChat::close( $sid, 'staff' );
			$reply( 200, array( 'result' => 'ok' ) );
		}
		break;
}
$reply( 400, array( 'result' => 'invalid' ) );
