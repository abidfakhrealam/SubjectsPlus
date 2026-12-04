<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Not-found page (guide.php and others redirect here). Sends HTTP 404 and offers a way on.
 */
$page_title = sp__( "Page not found" );


if ( ! headers_sent() ) {
	http_response_code( 404 );
}
$noheadersearch = true;
include( theme_file( "includes/header.php", $subjects_theme ) );
?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<div class="sp-card sp-notfound">
			<div class="sp-card__body sp-stack">
				<p class="sp-notfound__code" aria-hidden="true">404</p>
				<p><?php echo sp_h( sp__( "We could not find that page. It may have been renamed, moved or taken down." ) ); ?></p>
				<form class="sp-side-search" role="search" method="get" action="search.php">
					<label for="nf-search"><?php echo sp_h( sp__( "Search guides, databases and FAQs" ) ); ?></label>
					<div class="sp-side-search__row"><input type="search" id="nf-search" name="searchterm" autocomplete="off">
					<button type="submit" class="sp-button"><?php echo sp_h( sp__( "Search" ) ); ?></button></div>
				</form>
				<ul class="sp-notfound__links">
					<li><a href="index.php"><?php echo sp_h( sp__( "All research guides" ) ); ?></a></li>
					<li><a href="databases.php"><?php echo sp_h( sp__( "Databases A–Z" ) ); ?></a></li>
					<li><a href="faq.php"><?php echo sp_h( sp__( "Frequently asked questions" ) ); ?></a></li>
					<li><a href="talkback.php"><?php echo sp_h( sp__( "Ask a librarian" ) ); ?></a></li>
				</ul>
			</div>
		</div>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo sp_h( sp__( "Newest guides" ) ); ?>">
		<?php
		// 4.8.6: a way on: the newest guides
		$sp_new = \SubjectsPlus\Core\HomeData::newestGuides( 5 );
		if ( $sp_new ) {
			$sp_li = '';
			foreach ( $sp_new as $sp_g ) {
				$sp_li .= '<li><a href="' . sp_h( $sp_g['url'] ) . '">' . sp_h( $sp_g['title'] ) . '</a></li>';
			}
			echo sp_card( sp__( 'Newest guides' ), '<ul class="sp-link-list">' . $sp_li . '</ul>' );
		}
		?>
	</aside>
</div>
<?php include( theme_file( "includes/footer.php", $subjects_theme ) ); ?>
