<?php
/**
 * Citation helper (4.8.8): find a work by DOI or ISBN, or type its details, and get the reference in APA, MLA,
 * Chicago, Harvard and IEEE. Works without JavaScript (the form is sent to this page). ?export=ris|bibtex with
 * the same fields downloads the reference for a reference manager. The page is in the active theme
 * (pages/cite.php); see SubjectsPlus\Control\Citation.
 */
use SubjectsPlus\Control\Citation;
use SubjectsPlus\Control\RateLimiter;

require_once __DIR__ . '/../control/includes/theme-pages.php';

$sp_cite_q      = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? mb_substr( trim( $_GET['q'] ), 0, 300 ) : '';
$sp_cite_work   = null;
$sp_cite_error  = '';
$sp_cite_manual = ( $_GET['mode'] ?? '' ) === 'manual';
if ( ! Citation::enabled() ) {
	http_response_code( 404 );
} elseif ( $sp_cite_manual ) {
	$sp_cite_work = Citation::fromForm( array_map( fn( $v ) => is_string( $v ) ? $v : '', $_GET ) );
	if ( ! $sp_cite_work && isset( $_GET['title'] ) ) {
		$sp_cite_error = sp__( 'Give the work at least a title.' );
	}
} elseif ( $sp_cite_q !== '' ) {
	if ( Citation::identify( $sp_cite_q )[0] === '' ) {
		$sp_cite_error = sp__( 'Enter a DOI (for example 10.1000/xyz123) or an ISBN, or enter the details yourself.' );
	} elseif ( RateLimiter::ready() && ! RateLimiter::hit( 'cite:' . sp_client_ip(), 40, 600 )[0] ) {
		$sp_cite_error = sp__( 'Too many look-ups from your connection. Please wait a few minutes.' );
	} else {
		$sp_cite_work = Citation::lookup( $sp_cite_q );
		if ( ! $sp_cite_work ) {
			$sp_cite_error = sp__( 'Nothing was found for that DOI or ISBN. Check it, or enter the details yourself.' );
		}
	}
}

$sp_cite_export = (string) ( $_GET['export'] ?? '' );
if ( $sp_cite_work && in_array( $sp_cite_export, array( 'ris', 'bibtex' ), true ) ) {
	header( 'Content-Type: ' . ( $sp_cite_export === 'ris' ? 'application/x-research-info-systems' : 'application/x-bibtex' ) . '; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="reference.' . ( $sp_cite_export === 'ris' ? 'ris' : 'bib' ) . '"' );
	header( 'X-Robots-Tag: noindex' );
	echo $sp_cite_export === 'ris' ? Citation::ris( $sp_cite_work ) : Citation::bibtex( $sp_cite_work );
	exit;
}
if ( ( $_GET['format'] ?? '' ) === 'json' ) {
	header( 'Content-Type: application/json' );
	header( 'X-Robots-Tag: noindex' );
	echo json_encode( $sp_cite_work ? array( 'work' => $sp_cite_work, 'styles' => Citation::formatAll( $sp_cite_work ) ) : array( 'error' => $sp_cite_error ) );
	exit;
}

require sp_theme_page( 'cite.php' );
