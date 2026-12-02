<?php
/**
 * Recycle bin maintenance (CLI):  php tools/recycle-bin.php --list | --purge-expired
 * --purge-expired permanently deletes items older than $sp_recycle_retention_days (default 30).
 */
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 403 );
	exit;
}
require dirname( __DIR__ ) . '/control/includes/config.php';
require dirname( __DIR__ ) . '/lib/vendor/autoload.php';
use SubjectsPlus\Core\RecycleBin;

if ( in_array( '--purge-expired', $argv, true ) ) {
	$r = RecycleBin::purgeExpired();
	foreach ( $r as $t => $n ) {
		echo "$t: $n purged\n";
	}
	echo $r ? '' : "Retention is 0 (keep until purged by hand): nothing purged.\n";
	if ( class_exists( '\\SubjectsPlus\\Core\\Log' ) && array_sum( $r ) ) {
		\SubjectsPlus\Core\Log::info( 'recycle_bin.purge_expired', $r );
	}
	exit( 0 );
}
foreach ( RecycleBin::items( fn() => true ) as $i ) {
	printf( "%-8s %6d  %-50s deleted %s%s\n", $i['type'], $i['id'], mb_substr( $i['title'], 0, 50 ), $i['deleted_at'], $i['purge_on'] ? " (purged on {$i['purge_on']})" : '' );
}
