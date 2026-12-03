<?php
/**
 * Public pages live in the themes: subjects/themes/<theme>/pages/<page>.php.
 *
 * Each public URL (subjects/databases.php, subjects/guide.php …) is a small router that loads
 * SubjectsPlus and then runs the copy of that page in the active theme:
 *
 *   require_once __DIR__ . '/../control/includes/theme-pages.php';
 *   require sp_theme_page( 'databases.php' );
 *
 * Lookup order: the active theme, then the themes it extends, then base. (Until 4.8.2 an older-style
 * override folder named by $subjects_theme in config.php came first; that ended in 4.8.3.) Theme pages are complete copies (logic and
 * HTML) that can be changed freely; tools/theme-pages.php reports which copies differ from base and
 * brings unchanged copies up to date after an upgrade.
 *
 * Theme page files refuse to run unless SP_THEME_PAGE is defined, and the web server refuses
 * .php under subjects/themes/ (subjects/themes/.htaccess, docs/server/nginx-subjectsplus.conf).
 */

// The router is included from the global scope, so config.php's variables stay global.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/autoloader.php';

// pages pass $subjects_theme to theme_file(); since 4.8.4 config.php may not set it (it became $lti_layout)
$subjects_theme = isset( $subjects_theme ) && is_string( $subjects_theme ) ? $subjects_theme : '';

if ( ! defined( 'SP_THEME_PAGE' ) ) {
	define( 'SP_THEME_PAGE', true );
}
require_once __DIR__ . '/theme-pages-functions.php';

