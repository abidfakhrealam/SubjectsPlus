<?php
/**
 * @file config_bits.php
 * @brief Personal settings saved from the staff home page (Workspace): the background.
 *
 * 4.8: was broken — it printed a whole page header into the box and used a database connection that
 * did not exist, so nothing was saved. Now a small JSON endpoint (POST, staff only, same-origin).
 */
require_once __DIR__ . '/autoloader.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/staff_only.php'; // signed-in staff; refuses cross-site requests

use SubjectsPlus\Control\Querier;

header( 'Content-Type: application/json; charset=utf-8' );
header( 'Cache-Control: no-store' );

if ( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) !== 'POST' ) {
	http_response_code( 405 );
	echo json_encode( array( 'ok' => false, 'message' => 'POST only' ) );
	exit;
}

switch ( (string) ( $_POST['type'] ?? '' ) ) {
	case 'set_css':
		global $all_bgs;
		$choice  = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $_POST['css_file'] ?? '' ) );
		$allowed = array_map( 'strval', (array) ( $all_bgs ?? array() ) );
		if ( ! in_array( $choice, $allowed, true ) ) {
			http_response_code( 400 );
			echo json_encode( array( 'ok' => false, 'message' => sp__( 'Unknown background.' ) ) );
			exit;
		}
		$db    = new Querier();
		$id    = (int) $_SESSION['staff_id'];
		$row   = $db->query( 'SELECT extra FROM staff WHERE staff_id = ' . $id );
		$extra = json_decode( (string) ( $row[0]['extra'] ?? $row[0][0] ?? '' ), true );
		$extra = is_array( $extra ) ? $extra : array();
		$extra['css'] = $choice; // keep any other personal settings stored there
		$db->exec( 'UPDATE staff SET extra = ' . $db->quote( (string) json_encode( $extra ) ) . ' WHERE staff_id = ' . $id );
		$_SESSION['css'] = $choice;
		echo json_encode( array( 'ok' => true, 'css' => $choice, 'message' => sprintf( sp__( 'Background set to %s.' ), ucfirst( $choice ) ) ) );
		break;

	default:
		http_response_code( 400 );
		echo json_encode( array( 'ok' => false, 'message' => 'Unknown request' ) );
}
