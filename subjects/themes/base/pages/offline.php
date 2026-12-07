<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Guides readable offline (4.8.8): explanation and the guides saved on this device (sp-offline.js fills the list).
 */
$page_title  = sp__( 'Guides on this device' );
$description = sp__( 'Guides you saved for reading without a connection.' );
include theme_file( 'includes/header.php', $subjects_theme );
?>
<div class="sp-offline-page">
	<p><?php echo sp_h( sp__( 'This page, and the guides listed here, can be read without an internet connection on this device. Save a guide with the “Save for offline” button at the top of the guide; the guides you opened most recently are kept too.' ) ); ?></p>
	<h2><?php echo sp_h( sp__( 'Saved guides' ) ); ?></h2>
	<ul id="sp-offline-list" class="sp-offline-list"></ul>
	<p id="sp-offline-empty" class="sp-empty"><?php echo sp_h( sp__( 'No guides are saved on this device yet.' ) ); ?></p>
	<noscript><p><?php echo sp_h( sp__( 'Reading guides offline needs JavaScript.' ) ); ?></p></noscript>
	<p><a href="index.php"><?php echo sp_h( sp__( 'All guides' ) ); ?></a></p>
</div>
<?php
include theme_file( 'includes/footer.php', $subjects_theme );
