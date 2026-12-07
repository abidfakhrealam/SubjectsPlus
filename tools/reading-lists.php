<?php
/**
 * Course reading lists from the command line (4.8.8).
 *
 *   php tools/reading-lists.php list                 # all lists: id, course, titles, last availability check
 *   php tools/reading-lists.php refresh [--all] [-v] # ask Koha / Alma again for titles older than the cache time
 *                                                    # (with --all: every title of every shown list)
 *   php tools/reading-lists.php test                 # check the Koha and Alma connections
 *
 * Cron example (every 30 minutes, as the web server user):
 *   *\/30 * * * * www-data php /var/www/sp/tools/reading-lists.php refresh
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

use SubjectsPlus\Control\ReadingList;
use SubjectsPlus\Control\ReadingList\Alma;
use SubjectsPlus\Control\ReadingList\Koha;

if ( ! ReadingList::ready() ) {
	fwrite( STDERR, "Reading list tables not found. Apply the database updates first (php tools/migrate.php).\n" );
	exit( 1 );
}
$cmd     = $argv[1] ?? '';
$opts    = array_slice( $argv, 2 );
$all     = in_array( '--all', $opts, true );
$verbose = in_array( '-v', $opts, true ) || in_array( '--verbose', $opts, true );

switch ( $cmd ) {
	case 'list':
		foreach ( ReadingList::lists() as $l ) {
			printf( "%5d  %-14s %-40s %4d titles  %s%s\n", $l['list_id'], mb_substr( $l['course_code'], 0, 14 ), mb_substr( $l['title'], 0, 40 ), $l['items'],
				$l['synced_at'] ?? 'never checked', (int) $l['visible'] ? '' : '  (hidden)' );
		}
		exit( 0 );
	case 'refresh':
		if ( ! ReadingList::enabled() ) {
			fwrite( STDERR, "Reading lists are switched off (Admin → Reading lists).\n" );
			exit( 1 );
		}
		$total = 0;
		foreach ( ReadingList::lists( true ) as $l ) {
			$n      = count( ReadingList::refresh( (int) $l['list_id'], ReadingList::MAX_ITEMS, 120, $all ) );
			$total += $n;
			if ( $verbose ) {
				printf( "%5d  %-40s %d titles checked\n", $l['list_id'], mb_substr( $l['title'], 0, 40 ), $n );
			}
		}
		echo "$total titles checked.\n";
		exit( 0 );
	case 'test':
		$bad = 0;
		foreach ( array( 'Koha' => new Koha(), 'Alma' => new Alma() ) as $name => $c ) {
			if ( ! $c->configured() ) {
				echo "$name: not set up\n";
				continue;
			}
			list( $ok, $msg ) = $c->test();
			echo "$name: $msg\n";
			$bad += $ok ? 0 : 1;
		}
		exit( $bad ? 1 : 0 );
	default:
		fwrite( STDERR, "Usage: php tools/reading-lists.php list | refresh [--all] [-v] | test\n" );
		exit( 2 );
}
