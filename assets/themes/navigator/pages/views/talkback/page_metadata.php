<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * local variables used in subjectsplus header.php
 * @var $page_title
 */
$page_title = sp__( "Talkback" );

/**
 *
 * @var $page_description
 */
$page_description = sp__( "Share your comments and suggestions about the library" );

/**
 *
 * @var $page_keywords
 */
$page_keywords = sp__( "library, comments, suggestions, complaints" );