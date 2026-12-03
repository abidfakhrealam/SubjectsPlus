<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file noguide.php
 *   @brief Page for when a guide is suppressed or unavailable page
 *
 *   @author AGD
 *   @date Jan 2019
 */


$page_title = "Search Results";


require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";


include(theme_file("includes/header.php", $subjects_theme));

?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<?php echo sp_card( sp__( 'Guide Unavailable' ), '<p>' . sp__( 'This guide is currently unavailable. It may be under maintenance, or just resting.' ) . '</p>'
			. sp_side_search( 'search.php', sp__( 'Search for another guide' ), 'searchterm', array( 'type' => 'guides' ), 'guides' )
			. '<p><a href="index.php">' . sp__( 'Find another guide.' ) . '</a> · <a href="collection.php">' . sp__( 'Guide collections' ) . '</a></p>' ); ?>
	</div>
</div>

<?php 

//print "<pre>";
//print_r($results);

include(theme_file("includes/footer.php", $subjects_theme));

?>
