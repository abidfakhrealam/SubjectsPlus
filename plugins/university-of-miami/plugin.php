<?php
/**
 * University of Miami Libraries institution pack. $plugin is a SubjectsPlus\Core\PluginContext.
 * Everything that used to be hard-coded for UM in the core lives here now.
 */
use SubjectsPlus\Institution\Miami\CatalogMigrator;

require_once __DIR__ . '/lib/Helpers/CatalogMigrator.php';
require_once __DIR__ . '/lib/Helpers/SearchBox.php';

// URLs and paths the moved templates use
$GLOBALS['sp_um_assets'] = rtrim( $plugin->assetUrl( '' ), '/' ) . '/';
$GLOBALS['sp_core_root'] = dirname( __DIR__, 2 );

// guide header types um, um-new, chc, med: templates/includes/header_<type>.php and footer_<type>.php
$plugin->filter( 'theme.file', function ( $found, $requested, $type ) {
	if ( $found !== '' ) {
		return $found;
	}
	$file = __DIR__ . '/templates/includes/' . basename( (string) $requested );

	return in_array( $type, array( 'um', 'um-new', 'chc', 'med' ), true ) && is_file( $file ) ? $file : $found;
}, 10, 3 );
$plugin->filter( 'guide.minimal_header_types', fn( $types ) => array_merge( (array) $types, array( 'um-new' ) ) );

// a headshot identical to the UM logo means "no photo"
$plugin->filter( 'staff.headshot', function ( $html, $email, $size, $dir ) {
	$f = $dir !== '' && is_file( $dir . 'headshot.jpg' ) ? $dir . 'headshot.jpg' : '';

	return $f !== '' && md5_file( $f ) === '91b8c9ec083c5abc898a5c482aac959e' ? '' : $html;
}, 10, 4 );

if ( $plugin->setting( 'profile_urls', true ) ) {
	$plugin->filter( 'staff.profile_url', fn( $url, $name ) => '/subjects/profile/' . rawurlencode( (string) $name ), 10, 2 );
}

// LibGuides import: UM proxy and catalogue rules
$plugin->filter( 'lgimport.link_rewriter', fn() => new CatalogMigrator() );
