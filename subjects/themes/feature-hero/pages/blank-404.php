<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Not-found page (guide.php and others redirect here). Sends HTTP 404 and offers a way on.
 */
require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";
$page_title = sp__( "Page not found" );


if ( ! headers_sent() ) {
	http_response_code( 404 );
}
$noheadersearch = true;
include( theme_file( "includes/header.php", $subjects_theme ) );
?>
<div class="sp-card">
	<div class="sp-card__body sp-stack">
		<p><?php echo sp_h( sp__( "We could not find that page. It may have been renamed, moved or taken down." ) ); ?></p>
		<form class="sp-search-form" role="search" method="post" action="search.php">
			<label class="sp-visually-hidden" for="nf-search"><?php echo sp_h( sp__( "Search" ) ); ?></label>
			<input type="text" id="nf-search" name="searchterm" placeholder="<?php echo sp_h( sp__( "Search guides, databases, FAQs…" ) ); ?>">
			<input type="submit" class="pure-button" value="<?php echo sp_h( sp__( "Search" ) ); ?>">
		</form>
		<ul>
			<li><a href="index.php"><?php echo sp_h( sp__( "All research guides" ) ); ?></a></li>
			<li><a href="databases.php"><?php echo sp_h( sp__( "Databases A–Z" ) ); ?></a></li>
			<li><a href="faq.php"><?php echo sp_h( sp__( "Frequently asked questions" ) ); ?></a></li>
		</ul>
	</div>
</div>
<?php include( theme_file( "includes/footer.php", $subjects_theme ) ); ?>
