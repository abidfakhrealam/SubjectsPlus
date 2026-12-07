<?php
/**
 * Content Health report from the command line (4.8.8); the same report as Guides → Content Health.
 *
 *   php tools/content-health.php                  # scores per area and the number of items to fix
 *   php tools/content-health.php --csv > out.csv  # every issue as CSV
 *   php tools/content-health.php --email-owners   # email each guide owner the problems of their guides
 *
 * Cron example (first Monday of the month, 7:00): 0 7 1-7 * 1 www-data php /var/www/sp/tools/content-health.php --email-owners
 */

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 403 );
	exit( "Run this script from the command line.\n" );
}

$root = dirname( __DIR__ );
chdir( $root . '/control/includes' );
require $root . '/control/includes/config.php';
require $root . '/control/includes/functions.php';
require_once $root . '/control/includes/autoloader.php';

use SubjectsPlus\Control\ContentHealth;

$report = ContentHealth::report();
if ( in_array( '--csv', $argv, true ) ) {
	$out = fopen( 'php://stdout', 'w' );
	foreach ( ContentHealth::rows( $report['issues'] ) as $r ) {
		fputcsv( $out, $r, ',', '"', '' );
	}
	exit( 0 );
}
if ( in_array( '--email-owners', $argv, true ) ) {
	echo ContentHealth::emailOwners( $report ) . " email(s) sent.\n";
	exit( 0 );
}
foreach ( ContentHealth::AREAS as $k => $label ) {
	$n = count( array_filter( $report['issues'], fn( $i ) => $i['area'] === $k && $i['severity'] !== 'tip' ) );
	printf( "%-16s %3d%%  %4d in use, %4d to fix\n", $label, $report['scores'][ $k ], $report['totals'][ $k ], $n );
}
