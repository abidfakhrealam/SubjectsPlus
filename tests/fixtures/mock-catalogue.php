<?php
/**
 * A pretend Koha and Alma for the reading-list tests (tests/security/sp-security.cjs). Run with PHP's built-in
 * server: php -S 127.0.0.1:8099 tests/fixtures/mock-catalogue.php
 *
 * Koha:  client "sp-test" / secret "sp-secret" (OAuth2), records 101 (1 of 2 available), 102 (on loan, ISBN
 *        9780306406157), 103 (library use only), 104 (no copies); anything else 404.
 * Alma:  API key "alma-test-key"; course ECO101 (id C1) with one reading list of two citations (MMS 991000001,
 *        available; 991000002, online only).
 */
$path   = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$auth   = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' );
$out    = function ( int $code, $data, string $type = 'application/json' ) {
	http_response_code( $code );
	header( 'Content-Type: ' . $type );
	echo is_string( $data ) ? $data : json_encode( $data );
	exit;
};
file_put_contents( sys_get_temp_dir() . '/sp-mock-catalogue.log', $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND );

// ---------------------------------------------------------------- Koha
if ( $path === '/api/v1/oauth/token' ) {
	if ( ( $_POST['grant_type'] ?? '' ) === 'client_credentials' && ( $_POST['client_id'] ?? '' ) === 'sp-test' && ( $_POST['client_secret'] ?? '' ) === 'sp-secret' ) {
		$out( 200, array( 'access_token' => 'tok123', 'token_type' => 'Bearer', 'expires_in' => 3600 ) );
	}
	$out( 400, array( 'error' => 'unauthorized_client' ) );
}
if ( strpos( $path, '/api/v1/public/' ) === 0 ) {
	$out( 403, array( 'error' => 'Configuration prevents the usage of this endpoint by unprivileged users' ) );
}
if ( strpos( $path, '/api/v1/' ) === 0 ) {
	if ( $auth !== 'Bearer tok123' ) {
		$out( 401, array( 'error' => 'Authentication failure.' ) );
	}
	$bibs = array(
		101 => array( 'title' => 'Principles of economics', 'author' => 'Mankiw, N. Gregory', 'copyright_date' => 2020, 'isbn' => '9781305585126' ),
		102 => array( 'title' => 'The wealth of nations', 'author' => 'Smith, Adam', 'copyright_date' => 1776, 'isbn' => '9780306406157' ),
		103 => array( 'title' => 'Handbook of statistics <b>(reference)</b>', 'author' => 'Rao, C. R.', 'copyright_date' => 1999, 'isbn' => '' ),
		104 => array( 'title' => 'A title without copies', 'author' => '', 'copyright_date' => 2001, 'isbn' => '' ),
	);
	$items = array(
		101 => array( array( 'item_id' => 1, 'callnumber' => '330 MAN', 'checked_out_date' => null, 'not_for_loan_status' => 0, 'lost_status' => 0, 'withdrawn' => 0 ),
		              array( 'item_id' => 2, 'callnumber' => '330 MAN', 'checked_out_date' => '2026-11-20', 'not_for_loan_status' => 0, 'lost_status' => 0, 'withdrawn' => 0 ) ),
		102 => array( array( 'item_id' => 3, 'callnumber' => '330.153 SMI', 'checked_out_date' => '2026-11-01', 'not_for_loan_status' => 0, 'lost_status' => 0, 'withdrawn' => 0 ) ),
		103 => array( array( 'item_id' => 4, 'callnumber' => 'R 519.5 RAO', 'checked_out_date' => null, 'not_for_loan_status' => 1, 'lost_status' => 0, 'withdrawn' => 0 ) ),
		104 => array(),
	);
	if ( $path === '/api/v1/biblios' ) {
		$q = json_decode( (string) ( $_GET['q'] ?? '' ), true );
		$want = trim( (string) ( $q['isbn']['-like'] ?? '' ), '%' );
		foreach ( $bibs as $id => $b ) {
			if ( $want !== '' && $b['isbn'] === $want ) {
				$out( 200, array( array( 'biblio_id' => $id ) + $b ) );
			}
		}
		$out( 200, array() );
	}
	if ( preg_match( '#^/api/v1/biblios/(\d+)(/items)?$#', $path, $m ) ) {
		$id = (int) $m[1];
		if ( ! isset( $bibs[ $id ] ) ) {
			$out( 404, array( 'error' => 'Object not found' ) );
		}
		$out( 200, empty( $m[2] ) ? array( 'biblio_id' => $id ) + $bibs[ $id ] : $items[ $id ] );
	}
	$out( 404, array( 'error' => 'Not found' ) );
}

// ---------------------------------------------------------------- Crossref and Open Library (citation helper, 4.8.8)
if ( strpos( $path, '/works/' ) === 0 ) {
	$doi = rawurldecode( substr( $path, 7 ) );
	if ( strtolower( $doi ) !== '10.1234/abc.2021' ) {
		$out( 404, 'Resource not found.', 'text/plain' );
	}
	$out( 200, array( 'status' => 'ok', 'message' => array( 'DOI' => '10.1234/abc.2021', 'type' => 'journal-article', 'title' => array( 'Deep learning for libraries' ),
		'author' => array( array( 'family' => 'Garcia', 'given' => 'Maria' ), array( 'family' => 'Lee', 'given' => 'Kim S.' ) ),
		'container-title' => array( 'Library Journal' ), 'volume' => '12', 'issue' => '4', 'page' => '101-115', 'publisher' => 'Example Press',
		'issued' => array( 'date-parts' => array( array( 2021, 5 ) ) ) ) ) );
}
if ( $path === '/api/books' ) {
	$key = (string) ( $_GET['bibkeys'] ?? '' );
	$out( 200, $key === 'ISBN:9780141036144' ? array( $key => array( 'title' => 'Nineteen eighty-four', 'authors' => array( array( 'name' => 'George Orwell' ) ),
		'publish_date' => '2008', 'publishers' => array( array( 'name' => 'Penguin' ) ), 'publish_places' => array( array( 'name' => 'London' ) ) ) ) : new stdClass() );
}
// ---------------------------------------------------------------- alert webhook (4.8.8)
if ( $path === '/hook' ) {
	file_put_contents( sys_get_temp_dir() . '/sp-mock-hook.log', file_get_contents( 'php://input' ) . "\n", FILE_APPEND );
	$out( 200, 'ok', 'text/plain' );
}

// ---------------------------------------------------------------- Alma
if ( strpos( $path, '/almaws/v1/' ) === 0 ) {
	if ( $auth !== 'apikey alma-test-key' ) {
		$out( 400, array( 'errorsExist' => true, 'errorList' => array( 'error' => array( array( 'errorCode' => 'UNAUTHORIZED' ) ) ) ) );
	}
	if ( $path === '/almaws/v1/courses' ) {
		$code = preg_replace( '/^code~/', '', (string) ( $_GET['q'] ?? '' ) );
		$out( 200, $code === '' || stripos( 'ECO101', (string) $code ) !== false
			? array( 'course' => array( array( 'id' => 'C1', 'code' => 'ECO101', 'name' => 'Introduction to Economics', 'term' => array( array( 'value' => 'AUTUMN', 'desc' => 'Autumn' ) ),
				'instructor' => array( array( 'first_name' => 'Asha', 'last_name' => 'Rao' ) ) ) ), 'total_record_count' => 1 )
			: array( 'total_record_count' => 0 ) );
	}
	if ( $path === '/almaws/v1/courses/C1/reading-lists' ) {
		$out( 200, array( 'reading_list' => array( array( 'id' => 'RL1', 'name' => 'Core reading' ) ) ) );
	}
	if ( $path === '/almaws/v1/courses/C1/reading-lists/RL1/citations' ) {
		$out( 200, array( 'citation' => array(
			array( 'id' => '1', 'metadata' => array( 'title' => 'Microeconomics', 'author' => 'Varian, Hal', 'publication_date' => '2014', 'isbn' => '978-0-393-92391-2', 'mms_id' => '991000001' ),
				'section_info' => array( 'name' => 'Week 1' ), 'public_note' => 'Read chapters 1-3' ),
			array( 'id' => '2', 'metadata' => array( 'article_title' => 'The market for lemons', 'journal_title' => 'Quarterly Journal of Economics', 'author' => 'Akerlof, George', 'publication_date' => '1970', 'mms_id' => '991000002' ),
				'section_info' => array( 'name' => 'Week 2' ) ),
		) ) );
	}
	if ( $path === '/almaws/v1/bibs' ) {
		$bibs = array();
		foreach ( explode( ',', (string) ( $_GET['mms_id'] ?? '' ) ) as $mms ) {
			if ( $mms === '991000001' ) {
				$bibs[] = array( 'mms_id' => $mms, 'anies' => array( '<record><datafield tag="AVA" ind1=" " ind2=" "><subfield code="e">available</subfield><subfield code="f">3</subfield><subfield code="g">1</subfield><subfield code="q">Main Library</subfield><subfield code="d">338.5 VAR</subfield></datafield></record>' ) );
			} elseif ( $mms === '991000002' ) {
				$bibs[] = array( 'mms_id' => $mms, 'anies' => array( '<record><datafield tag="AVE" ind1=" " ind2=" "><subfield code="e">Available</subfield></datafield></record>' ) );
			}
		}
		$out( 200, array( 'bib' => $bibs, 'total_record_count' => count( $bibs ) ) );
	}
	$out( 404, array( 'errorsExist' => true ) );
}
$out( 404, 'not found', 'text/plain' );
