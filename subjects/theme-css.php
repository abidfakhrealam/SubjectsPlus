<?php
/**
 * Generated theme stylesheet: design tokens of a theme with the institution's colours, typefaces
 * and display options applied. Served as a normal stylesheet (CSP: style-src 'self'); the URL
 * carries a version hash, so it can be cached for a long time.
 */
if ( ! is_readable( dirname( __DIR__ ) . '/control/includes/config.php' ) ) {
	http_response_code( 404 );
	exit;
}
require dirname( __DIR__ ) . '/control/includes/config.php';
require dirname( __DIR__ ) . '/lib/vendor/autoload.php';

use SubjectsPlus\Core\ThemeManager;

$theme = isset( $_GET['t'] ) && is_string( $_GET['t'] ) && ThemeManager::exists( $_GET['t'] ) ? $_GET['t'] : ThemeManager::active();
try {
	$css = ThemeManager::css( $theme );
} catch ( \Throwable $e ) {
	error_log( 'SubjectsPlus theme CSS failed: ' . get_class( $e ) );
	$css = '/* theme unavailable: shared defaults apply */';
}
$etag = '"' . substr( hash( 'sha256', $css ), 0, 32 ) . '"';
header( 'Content-Type: text/css; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'ETag: ' . $etag );
header( isset( $_GET['v'] ) ? 'Cache-Control: public, max-age=31536000, immutable' : 'Cache-Control: no-cache' );
if ( trim( (string) ( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) ) === $etag ) {
	http_response_code( 304 );
	exit;
}
echo $css;
