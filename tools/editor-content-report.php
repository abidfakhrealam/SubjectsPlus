<?php
/**
 * Which stored content opens in the editor's HTML mode, and why (read-only, CLI).
 *
 *   php tools/editor-content-report.php            summary per field
 *   php tools/editor-content-report.php --list     also every item, with its reasons
 *   php tools/editor-content-report.php --json     machine-readable
 *
 * The editor never changes stored content by itself: items listed here are shown in HTML mode
 * and saved exactly as they are unless somebody converts or edits them. Use the report to plan
 * clean-up (for example replacing old layout tables) or to decide who may use HTML mode
 * (Admin → Institution Settings → Editing).
 */
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 403 );
	exit;
}
require dirname( __DIR__ ) . '/control/includes/config.php';
require dirname( __DIR__ ) . '/lib/vendor/autoload.php';

use SubjectsPlus\Core\Db;
use SubjectsPlus\Core\Editor;

$fields = array( // label => [table, id column, title expression, content column]
	'Guide boxes'          => array( 'pluslet', 'pluslet_id', 'title', 'body', "type IN ('Basic','Card','LinkList','SubjectSpecialist')" ),
	'FAQ answers'          => array( 'faq', 'faq_id', 'question', 'answer', '1=1' ),
	'Record descriptions'  => array( 'title', 'title_id', 'title', 'description', '1=1' ),
	'Record notes'         => array( 'title', 'title_id', 'title', 'internal_notes', '1=1' ),
	'Location notes'       => array( 'location', 'location_id', 'location', 'display_note', '1=1' ),
	'TalkBack answers'     => array( 'talkback', 'talkback_id', 'question', 'answer', '1=1' ),
	'Video descriptions'   => array( 'video', 'video_id', 'title', 'description', '1=1' ),
	'Staff biographies'    => array( 'staff', 'staff_id', "CONCAT(fname, ' ', lname)", 'bio', '1=1' ),
);
$pdo = Db::pdo();
if ( ! $pdo ) {
	fwrite( STDERR, "No database connection (check control/includes/config.php).\n" );
	exit( 1 );
}
$list   = in_array( '--list', $argv, true );
$json   = in_array( '--json', $argv, true );
$report = array();
foreach ( $fields as $label => list( $table, $idCol, $titleExpr, $col, $where ) ) {
	if ( ! Db::hasTable( $table ) ) {
		continue;
	}
	$row = array( 'field' => $label, 'total' => 0, 'empty' => 0, 'visual' => 0, 'html' => 0, 'reasons' => array(), 'items' => array() );
	$st  = $pdo->query( "SELECT `$idCol` AS id, $titleExpr AS title, `$col` AS content FROM `$table` WHERE $where" );
	foreach ( $st as $r ) {
		$row['total']++;
		$content = (string) $r['content'];
		if ( trim( $content ) === '' ) {
			$row['empty']++;
			continue;
		}
		$why = Editor::unsupported( $content );
		if ( ! $why ) {
			$row['visual']++;
			continue;
		}
		$row['html']++;
		foreach ( $why as $w ) {
			$row['reasons'][ $w ] = ( $row['reasons'][ $w ] ?? 0 ) + 1;
		}
		if ( $list || $json ) {
			$row['items'][] = array( 'id' => (int) $r['id'], 'title' => mb_substr( (string) $r['title'], 0, 80 ), 'reasons' => $why );
		}
	}
	arsort( $row['reasons'] );
	$report[] = $row;
}
if ( $json ) {
	echo json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}
printf( "%-22s %7s %7s %8s %7s\n", 'Field', 'Items', 'Empty', 'Visual', 'HTML' );
foreach ( $report as $r ) {
	printf( "%-22s %7d %7d %8d %7d\n", $r['field'], $r['total'], $r['empty'], $r['visual'], $r['html'] );
	foreach ( array_slice( $r['reasons'], 0, 8, true ) as $w => $n ) {
		printf( "    %5d × %s\n", $n, $w );
	}
	foreach ( $r['items'] as $i ) {
		printf( "      #%-6d %s — %s\n", $i['id'], $i['title'], implode( '; ', $i['reasons'] ) );
	}
}
echo "\n\"HTML\" items open in the editor's HTML mode and are saved unchanged unless someone converts or edits them.\n";
