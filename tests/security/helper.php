<?php
/**
 * Server-side helper for tests/security/sp-security.cjs. Run it as the web server user, from any
 * folder, against an installed copy of SubjectsPlus:
 *
 *   sudo -u www-data php tests/security/helper.php <site root> <command> [arguments]
 *
 * Commands
 *   sql "<query>"              run a query with the site's own database settings; rows as TSV
 *   config <name> <json> ...   set variables in config.php (the first call keeps a copy of the file)
 *   config-restore             put the copied config.php back
 *   age-session <id> <seconds> [recheck]  move the session's last activity back (idle sign-out test);
 *                              with recheck, the account is checked again on the next request
 *   sanitize <admin 0|1>       read HTML on stdin, print it as saved by staff with the setting on
 *   charset                    text columns that are not utf8mb4_unicode_ci, then an emoji round trip
 *
 * For test installations only: it changes config.php and the database.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
[ , $root, $cmd ] = array_pad( $argv, 3, '' );
$includes = rtrim( $root, '/' ) . '/control/includes';
$config   = $includes . '/config.php';
if ( ! is_file( $config ) ) {
	fwrite( STDERR, "No config.php under $includes\n" );
	exit( 2 );
}

if ( $cmd === 'config' ) {
	if ( ! is_file( $config . '.security-test' ) ) {
		copy( $config, $config . '.security-test' );
	}
	$src = rtrim( preg_replace( '/\?>\s*$/', '', rtrim( file_get_contents( $config ) ) ) );
	for ( $i = 3; $i + 1 < $argc; $i += 2 ) { // name json [name json ...]
		$name = $argv[ $i ];
		if ( ! preg_match( '/^[a-z_][a-z0-9_]*$/i', $name ) ) {
			fwrite( STDERR, "bad name $name\n" );
			exit( 2 );
		}
		$src  = rtrim( preg_replace( '/^\$' . $name . ' = .*; \/\/ security test$/m', '', $src ) );
		$src .= "\n" . '$' . $name . ' = ' . var_export( json_decode( $argv[ $i + 1 ], true ), true ) . '; // security test';
	}
	file_put_contents( $config, $src . "\n" );
	exit( 0 );
}
if ( $cmd === 'config-restore' ) {
	if ( is_file( $config . '.security-test' ) ) {
		rename( $config . '.security-test', $config );
	}
	exit( 0 );
}

chdir( $includes );
require 'functions.php';
require 'autoloader.php';
$db = ( new \SubjectsPlus\Control\Querier() )->getConnection();

switch ( $cmd ) {
	case 'sql':
		$st = $db->query( (string) ( $argv[3] ?? '' ) );
		if ( $st === false ) {
			fwrite( STDERR, 'SQL error: ' . implode( ' ', $db->errorInfo() ) . "\n" );
			exit( 1 );
		}
		if ( $st && $st->columnCount() ) {
			foreach ( $st->fetchAll( PDO::FETCH_NUM ) as $row ) {
				echo implode( "\t", array_map( 'strval', $row ) ), "\n";
			}
		}
		break;

	case 'age-session':
		$id = (string) ( $argv[3] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9,-]{16,128}$/', $id ) ) {
			exit( 2 );
		}
		session_id( $id );
		session_start();
		$_SESSION['sp_last_activity'] = time() - (int) ( $argv[4] ?? 0 );
		if ( ! empty( $argv[5] ) ) {
			$_SESSION['sp_account_checked'] = 0; // re-check the account on the next request
		}
		session_write_close();
		echo "ok\n";
		break;

	case 'sanitize': // sanitize <admin 0|1> [mode true|all] [raw_html 0|1]
		$GLOBALS['sp_sanitize_staff_html'] = ( $argv[4] ?? 'true' ) === 'all' ? 'all' : true;
		$_SESSION                          = array( 'admin' => (int) ( $argv[3] ?? 0 ), 'raw_html' => (int) ( $argv[5] ?? 0 ) );
		echo scrubData( stream_get_contents( STDIN ), 'richtext' );
		break;

	case 'sso': // sso <email> [trust_mfa 0|1]: sign in as after single sign-on; prints "pending" or "signed-in"
		$_SESSION = array();
		$r        = sp_external_login( (string) ( $argv[3] ?? '' ), array( 'id' => 'test', 'type' => 'oidc', 'trust_mfa' => ( $argv[4] ?? '0' ) === '1' ) );
		echo $r === 'success' ? ( ! empty( $_SESSION['sp_2fa_pending'] ) ? 'pending' : ( checkSession() === 'ok' ? 'signed-in' : 'no-session' ) ) : 'refused: ' . $r, "\n";
		break;

	case 'sso-groups': // sso-groups <email> <group,group> [given] [family]: single sign-on with groups (4.8.8); prints the result and the account's permissions
		$_SESSION = array();
		$email    = (string) ( $argv[3] ?? '' );
		$r        = sp_external_login( $email, array( 'id' => 'test', 'type' => 'oidc', 'trust_mfa' => true ),
			array( 'groups' => array_filter( explode( ',', (string) ( $argv[4] ?? '' ) ) ), 'given' => (string) ( $argv[5] ?? '' ), 'family' => (string) ( $argv[6] ?? '' ) ) );
		$st = $db->prepare( 'SELECT ptags FROM staff WHERE email = ?' );
		$st->execute( array( strtolower( $email ) ) );
		$p = $st->fetchColumn();
		echo ( $r === 'success' ? 'signed-in' : 'refused' ), "\t", $p === false ? '(no account)' : (string) $p, "\n";
		break;

	case 'link-alerts': // run the database link alerts once (4.8.8); prints "broken fixed"
		list( $b, $f ) = \SubjectsPlus\Control\LinkAlerts::run();
		echo "$b $f\n";
		break;

	case 'charset':
		echo (int) $db->query( "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
			AND collation_name IS NOT NULL AND collation_name <> 'utf8mb4_unicode_ci'" )->fetchColumn(), "\n";
		$q = 'Security test ' . bin2hex( random_bytes( 4 ) ) . ' 📚 café';
		$db->prepare( 'INSERT INTO faq (question, answer, keywords) VALUES (?, ?, ?)' )->execute( array( $q, '🎓', 'x' ) );
		$st = $db->prepare( 'SELECT answer FROM faq WHERE question = ?' );
		$st->execute( array( $q ) );
		echo $st->fetchColumn() === '🎓' ? "emoji ok\n" : "emoji lost\n";
		$db->prepare( 'DELETE FROM faq WHERE question = ?' )->execute( array( $q ) );
		break;

	default:
		fwrite( STDERR, "unknown command\n" );
		exit( 2 );
}
