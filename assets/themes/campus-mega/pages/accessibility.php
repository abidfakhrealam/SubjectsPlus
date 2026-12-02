<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/** Accessibility statement written in Admin → Institution Settings (sanitised when saved and read). */
require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";
$page_title = sp__( 'Accessibility statement' );
$text       = (string) sp_setting( 'policy.accessibility_text', '' );
include theme_file( 'includes/header.php', $subjects_theme );
echo $text !== '' ? '<div class="sp-card"><div class="sp-card__body">' . $text . '</div></div>'
	: '<p class="sp-empty">' . sp_h( sp__( 'No accessibility statement has been published yet.' ) ) . '</p>';
include theme_file( 'includes/footer.php', $subjects_theme );
