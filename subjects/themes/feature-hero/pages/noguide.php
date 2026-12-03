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

$use_jquery = array("ui"); 

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";


include(theme_file("includes/header.php", $subjects_theme));

?>

  <div class="pure-g">
    <div class="pure-u-1-2">

  <div class="pluslet no_overflow">
    <div class="titlebar">
      <div class="titlebar_text"><?php print sp__("Guide Unavailable"); ?></div>
      <div class="titlebar_options"></div>
    </div>
    <div class="pluslet_body">
    <?php print sp__("This guide is currently unavailable. It may be under maintenance, or just resting.") ?>
    <br />
    <a href="index.php"><?php print sp__("Find another guide."); ?></a>
    </div>
    </div>

    </div>
    <div class="pure-u-1-2">

    </div>
  </div>


<?php 

//print "<pre>";
//print_r($results);

include(theme_file("includes/footer.php", $subjects_theme));

?>
