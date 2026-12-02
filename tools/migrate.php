<?php
/**
 * Database updates from the command line.
 *
 *   php tools/migrate.php                apply pending updates (take a backup first)
 *   php tools/migrate.php --status       list updates and when they were applied
 *   php tools/migrate.php --preflight    read-only checks before upgrading (server, privileges,
 *                                        pending SQL incl. the MySQL 1171 nullable-primary-key guard)
 *   php tools/migrate.php --dry-run      print the SQL that would run, change nothing
 *   php tools/migrate.php --verify       compare the database with the reference schema of this release
 *   php tools/migrate.php --integrity    count orphaned / duplicate rows (read-only)
 *   php tools/migrate.php --snapshot     print the schema as JSON (used to build the reference)
 *
 * Exit status: 0 OK, 1 problem found or update failed, 2 cannot connect / bad usage.
 */

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 403 );
	exit( "Run this script from the command line.\n" );
}

$root       = dirname( __DIR__ );
$configFile = $root . '/control/includes/config.php';
if ( ! is_readable( $configFile ) ) {
	fwrite( STDERR, "Cannot read $configFile. Install SubjectsPlus first.\n" );
	exit( 2 );
}

// config.php only defines variables; load it in this scope.
require $configFile;
require __DIR__ . '/migrations.php';

try {
	$pdo = sp_migrate_connect( $hname, $uname, $pword, $dbName_SPlus, isset( $db_port ) ? $db_port : '', isset( $db_cert_path ) ? $db_cert_path : '' );
} catch ( PDOException $e ) {
	fwrite( STDERR, "Cannot connect to the database: " . preg_replace( '/\s+/', ' ', $e->getMessage() ) . "\n" );
	exit( 2 );
}
$args = array_slice( $argv, 1 );
$ref  = __DIR__ . '/schema/reference-schema.json';

if ( in_array( '--status', $args, true ) ) {
	foreach ( sp_migrate_status( $pdo ) as $id => $s ) {
		printf( "%-45s %s  %s\n", $id, $s['applied_at'] !== null ? 'applied ' . $s['applied_at'] : 'PENDING', $s['description'] );
	}
	exit( 0 );
}

if ( in_array( '--snapshot', $args, true ) ) {
	echo json_encode( sp_schema_snapshot( $pdo ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}

if ( in_array( '--integrity', $args, true ) ) {
	$bad = 0;
	foreach ( sp_schema_integrity( $pdo ) as $label => $n ) {
		printf( "%-50s %s\n", $label, $n ? "$n  <-- review" : 'ok' );
		$bad += $n;
	}
	echo $bad ? "\nRows above need review. Nothing was changed; fix them by hand after a backup.\n" : "\nNo integrity problems found.\n";
	exit( $bad ? 1 : 0 );
}

if ( in_array( '--verify', $args, true ) ) {
	if ( ! is_readable( $ref ) ) {
		fwrite( STDERR, "Reference schema $ref is missing from this release.\n" );
		exit( 2 );
	}
	$diff   = sp_schema_compare( sp_schema_snapshot( $pdo ), json_decode( file_get_contents( $ref ), true ) );
	$errors = 0;
	foreach ( $diff as $d ) {
		echo strtoupper( $d[0] ), ': ', $d[1], "\n";
		$errors += $d[0] === 'error' ? 1 : 0;
	}
	echo $diff ? '' : "Schema matches the reference of this release.\n";
	echo $errors ? "\n$errors error(s): the application expects these. Run the pending database updates.\n" : '';
	exit( $errors ? 1 : 0 );
}

if ( in_array( '--preflight', $args, true ) || in_array( '--dry-run', $args, true ) ) {
	$problems = 0;
	$srv      = sp_schema_server( $pdo );
	if ( in_array( '--preflight', $args, true ) ) {
		printf( "Server        %s %s (%s, minimum %s)\n", $srv['product'], $srv['version'], $srv['supported'] ? 'supported' : 'NOT SUPPORTED', $srv['minimum'] );
		printf( "SQL mode      %s\n", $srv['sql_mode'] === '' ? '(empty)' : $srv['sql_mode'] );
		printf( "Charset       %s\n", $srv['charset'] );
		printf( "Privileges    %s\n", $srv['can_ddl'] ? 'CREATE and ALTER available' : 'MISSING CREATE/ALTER — updates will fail' );
		$problems += ( $srv['supported'] ? 0 : 1 ) + ( $srv['can_ddl'] ? 0 : 1 );
	}
	$pending = array();
	foreach ( sp_migrate_status( $pdo ) as $id => $s ) {
		if ( $s['applied_at'] === null ) {
			$pending[ $id ] = sp_migrate_expand( $pdo, sp_migrations()[ $id ][1] );
		}
	}
	printf( "Pending       %d update(s)\n", count( $pending ) );
	foreach ( $pending as $id => $statements ) {
		echo "  - $id (" . count( $statements ) . " statement(s))\n";
		if ( in_array( '--dry-run', $args, true ) ) {
			foreach ( $statements as $sql ) {
				echo '      ', preg_replace( '/\s+/', ' ', trim( $sql ) ), ";\n";
			}
		}
		foreach ( sp_schema_nullable_pk_problems( $pdo, $statements ) as $p ) {
			echo "    PROBLEM: $p\n";
			$problems++;
		}
	}
	echo $problems ? "\n$problems problem(s). Fix them before upgrading.\n" : "\nNo blocking problems. Take a database backup, then run: php tools/migrate.php\n";
	exit( $problems ? 1 : 0 );
}

try {
	$count = sp_migrate_apply( $pdo, function ( $line ) { echo $line, "\n"; } );
} catch ( Exception $e ) {
	fwrite( STDERR, "Stopped. Fix the problem above and run this again; finished steps are kept.\n" );
	exit( 1 );
}
echo $count ? "$count migration(s) applied.\n" : "Database is up to date.\n";
