<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file index.php
 *   @brief Display the subject guides splash page
 *
 *   @author adarby
 *   @date mar 2011
 */

//added in order to hide errors if SP not yet installed.  
if( !file_exists( "../control/includes/config.php" ) || filesize( "../control/includes/config.php" ) < 10 )
{
  header("Location: ../control/installer/");
  exit;
}

use SubjectsPlus\Control\CompleteMe;
use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\Guide\GuideList;

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";



// Now, check if they want to use an SP guide as the splash page
if (isset($guide_index_page) && $guide_index_page != "") { 
  if (isset($mod_rewrite) && $mod_rewrite == TRUE) {
    header("Location:" . $guide_path . $guide_index_page); 
  } else {
    header("Location:" . $guide_path . "guide.php?subject=" . $guide_index_page); 
  }
}

// 4.8.5: only the classic homepage ("home": "standard") still uses jQuery UI
$use_jquery = ( function_exists( 'sp_layout' ) && sp_layout( 'home' ) !== 'standard' && (string) ( $subjects_theme ?? '' ) === '' ) ? null : array("ui");

$page_title = $resource_name;
$description = sp__("The best stuff for your research.  No kidding.");
$keywords = sp__("research, databases, subjects, search, find");
$noheadersearch = TRUE;

$db = new Querier;
$connection = $db->getConnection();

// let's use our Pretty URLs if mod_rewrite = TRUE or 1
if ($mod_rewrite == 1) {
   $guide_path = "";
} else {
   $guide_path = "guide.php?subject=";
}


if (isset($_GET['type']) && in_array(($_GET['type']), $guide_types)) {

    // use the submitted value
    $view_type = scrubData($_GET['type']);
} else {
    $view_type = "all";
}

// Get the subjects for jquery autocomplete
$suggestibles = "";  // init


$q = "select subject, shortform from subject where active = '1' AND type != 'Placeholder' order by subject";


$statement = $connection->prepare($q);
$statement->execute();
$r = $statement->fetchAll();

//initialize $suggestibles
$suggestibles = '';

foreach ($r as $myrow) {
    $item_title = trim($myrow[0][0]);


	if(!isset($link))
	{
		$link = '';
	}

    $suggestibles .= "{text:\"" . htmlspecialchars($item_title) . "\", url:\"$link$myrow[1][0]\"}, ";

}

$suggestibles = trim($suggestibles, ', ');


// Get our newest guides
// ****************************

$q2 = "select subject, subject_id, shortform from subject where active = '1' and type != 'Placeholder' order by subject_id DESC limit 0,5";

$statement = $connection->prepare($q2);
$statement->execute();
$r2 = $statement->fetchAll();

$newest_guides = "<ul>\n";

foreach ($r2 as $myrow2 ) {
    $guide_location = $guide_path . $myrow2[2];
    $newest_guides .= "<li><a href=\"$guide_location\">" . trim($myrow2[0]) . "</a></li>\n";
}

$newest_guides .= "</ul>\n";



// Get our newest databases
// ****************************

$qnew = "SELECT title, location, access_restrictions FROM title t, location_title lt, location l WHERE t.title_id = lt.title_id AND l.location_id = lt.location_id AND eres_display = 'Y' order by t.title_id DESC limit 0,5";

$statement = $connection->prepare($qnew);
$statement->execute();
$rnew = $statement->fetchAll();

$newlist = "<ul>\n";
    foreach ($rnew as $myrow) {
    $db_url = "";

    // add proxy string if necessary
    if ($myrow[2] != 1) {
        $db_url = ""; // off-campus link now built by sp_access_url()
    }

    $newlist .= "<li><a href=\"" . htmlspecialchars( sp_access_url( $myrow[1], $myrow[2] ) ) . "\">$myrow[0]</a></li>\n";
}
$newlist .= "</ul>\n";



$searchbox = '
<div class="autoC" id="autoC" style="margin: 1em 2em 2em 0;">
    <form id="sp_admin_search" class="pure-form" method="get" action="search.php">
        <span class="titlebar_text">' .  sp__("Search Research Guides") . '</span>
        <input type="text" placeholder="Search" autocomplete="off" name="searchterm" size="" id="sp_search" class="ui-autocomplete-input autoC"><span role="status" aria-live="polite" class="ui-helper-hidden-accessible"></span>
        <input type="submit" alt="Search" name="submitsearch" id="topsearch_button" class="pure-button pure-button-topsearch" value="Go">
    </form>
</div>
';


// Add header now, because we need a value ($v2styles) from it
include(theme_file("includes/header.php", $subjects_theme));

// Themes with their own homepage structure (theme.json "layout": { "home": … }).
if ( function_exists( 'sp_layout' ) && sp_layout( 'home' ) !== 'standard' && (string) ( $subjects_theme ?? '' ) === '' ) {
	require_once sp_theme_page( 'includes/layout/home.php' );
	echo sp_render_home( sp_layout( 'home' ), $PublicPath );
	include(theme_file("includes/footer.php", $subjects_theme));
	return;
}
// Shared presentation component: existing query and rendering logic remains unchanged.
echo sp_page_banner('Explore subject guides', 'Find curated resources and expert guidance for your research.');
echo sp_home_widgets( $PublicPath ); // Admin → Institution Settings → Homepage

// put together our main result display
//**************************************


    // let's use our Pretty URLs if mod_rewrite = TRUE or 1
        if ($mod_rewrite == 1) {
           $guide_path = "";
        } else {
           $guide_path = $PublicPath . "guide.php?subject=";
        }

    // We don't want our placeholder
    if (in_array('Placeholder', $guide_types)) { unset($guide_types[array_search('Placeholder',$guide_types)]); }

    $layout = ""; //init

    // let's grab our collections
    $collection_results = listCollections("","2col");


    // loop through our source types
      foreach ($guide_types as $key => $value) {

              $guide_list = new GuideList($db,$value, 1);
              
              $all_guides = $guide_list->toArray(); // get our full listing of guides as an array
              
              $total_rows = count($all_guides); // total number of guides
              
              $switch_row = round($total_rows / 2);

          if ($total_rows > 0) {

              $col_1 = "<div class=\"pure-u-1 pure-u-md-1-2\"><ul class=\"guide-listing\">";
              $col_2 = "<div class=\"pure-u-1 pure-u-md-1-2\"><ul class=\"guide-listing\">";

              $row_count = 1;

              foreach ($all_guides as $myrow) {

                  $guide_location = $guide_path . $myrow['shortform'];
                  $list_bonus = "";

                  if ($myrow[6] != "") {$list_bonus .= $myrow[6] . "<br /><br />";} // add description
                  if ($myrow[7] != "") {$list_bonus .= "<strong>Keywords:</strong> " . $myrow[7]; } // add keywords
              
              $our_item = "<li><i class=\"fa fa-plus-circle\"></i> <a href=\"$guide_location\">" . htmlspecialchars_decode($myrow[1]) . "</a>
              <div class=\"guide_list_bonus\">$list_bonus</div>
              </li>";

                if ($row_count <= $switch_row) {
                  // first col
                  $col_1 .= $our_item;
                  
                } else {
                  // even
                  $col_2 .= $our_item;
                }

                  $row_count++;

              } //end foreach

              $col_1 .= "</ul></div>";
              $col_2 .= "</ul></div>";

              $trimmed_guide_type = str_replace(' ', '-', $value);

              $layout .= "<div class=\"guide_list_container\"><div class=\"pure-g guide_list\"><div class=\"pure-u-1 guide_list_header\"><a name=\"section-$trimmed_guide_type\"></a><h3>" . htmlspecialchars( sp__( $value ) ) . "</h3></div>" . $col_1 . $col_2 ."</div></div>";
              
          } //end if

      }//end foreach



      //EXPERTS
    //**************************************
    // get all of our librarian experts into an array
    $qexperts = "SELECT s.staff_id, MAX(CONCAT(s.fname, ' ', s.lname)) AS fullname, MAX(s.email) AS email, MAX(s.tel) AS tel, MAX(s.title) AS title, MIN(sub.subject) AS subject FROM staff s, staff_subject ss, subject sub
          WHERE s.staff_id = ss.staff_id
          AND ss.subject_id = sub.subject_id
          AND s.active = 1
          AND sub.active = 1
          AND ptags LIKE '%librarian%'
          AND sub.type = 'Subject'
          GROUP BY s.staff_id
          ORDER BY RAND()
          LIMIT 0,4";

    $statement = $connection->prepare($qexperts);
    $statement->execute();
    $expertArray = $statement->fetchAll();
    

    // init list item
    $expert_item = "";   
    
    // additional text 
    $bonus_text = sp__("Need help? Ask an expert!");

    // additional text 
    $button_text = sp__("See all experts");     

    foreach ($expertArray as $key => $value) {

      $exp_image = getHeadshotFull($value['email']);
      //$exp_profile = "<div class=\"expert-img\">" . $exp_image . "</div><div class=\"expert-label\">" . $value['fullname'] . "</div><div class=\"expert-title\">" . $value['title'] ."</div><div class=\"expert-subjects\">" . $value['subject'] ."</div>";

      $librarian_email = $value['email'];
      $name_id = explode("@", (string) $librarian_email);

      $exp_profile = "<li><div class=\"expert-img\">" . $exp_image . "</div><div class=\"expert-label\"><a href=\"" . PATH_TO_SP . "subjects/staff_details.php?name=" . $name_id[0] . "\">" . $value['fullname'] . "</a><br /><div class=\"expert-subject-min\">" . $value['subject'] . "</div></div><div class=\"expert-tooltip\" id=\"tooltip-" . $name_id[0] . "\"><div class=\"expert-title\">" . $value['title'] ."</div><div class=\"expert-subjects\"><strong>" . sp__( "Subjects:" ) . "</strong> " . $value['subject'] ." ...</div></div></li>";

      $expert_item .= $exp_profile;    
    }

    $guide_experts = "$expert_item";



     // ANCHOR buttons for guide types
    //**************************************
    $guide_type_btns = "<ul>";

    // We don't want our placeholder
    if (in_array('Placeholder', $guide_types)) { unset($guide_types[array_search('Placeholder',$guide_types)]); }

    foreach ($guide_types as $key) {
        $trimmed_guide_type = str_replace(' ', '-', $key);

        $guide_type_btns .= "<li><a id=\"show-" . $trimmed_guide_type . "\" name=\"show$trimmed_guide_type\" href=\"#section-" . $trimmed_guide_type . "\">";
        
        $guide_type_btns .= sp__( ucfirst($key) . " Guides" ) . "</a></li>\n"; // translatable
    }

    $guide_type_btns .= "<li><a id=\"show-Collection\" name=\"showCollection\" href=\"#section-Collection\">" . sp__( "Collections" ) . "</a></li></ul>";





////////////////////////////
// Now we are finally read to display the page
////////////////////////////

?>
<div class="pure-g" id="guidesplash">
  <div class="pure-u-1 pure-u-lg-2-3" id="listguides">

      <div class="index-search-area">        
          <?php 
          $input_box = new CompleteMe("quick_search", "search.php", $proxyURL, sp__( "Find Guides" ), "guides");
          $input_box->displayBox();
          print "<div class=\"pills-label\">" . sp__("Select:") ."</div><div class=\"pills-container\">" . $guide_type_btns . "</div>";
          print $layout;   
          print $collection_results;
          ?>
      </div>
  
  </div><!--end 2/3 main area-->

  <div class="pure-u-1 pure-u-lg-1-3">

      
          <div class="find-expert-area-circ">
                  <h3 class="titlebar_text"><?php print sp__( "Find an Expert" ); ?></h3>
                  <p><?php print $bonus_text; ?></p>
                  <ul class="expert-list-circ">                   
                      <?php print $guide_experts; ?>
                  </ul>
                  <div class="expert-btn-area"><a href="<?php print PATH_TO_SP; ?>subjects/staff.php?letter=Subject Librarians A-Z" class="expert-button"><?php print $button_text; ?></a></div>
          </div>
      

      <!-- start pluslet -->
        <div class="pluslet">
            <div class="titlebar">
                <div class="titlebar_text"><?php print sp__("Newest Guides"); ?></div>
            </div>
            <div class="pluslet_body"> <?php print $newest_guides; ?> </div>
        </div>
      <!-- end pluslet -->

                 
      <!-- start pluslet -->
        <div class="pluslet">
            <div class="titlebar">
                <div class="titlebar_text"><?php print sp__("Newest Databases "); ?></div>
            </div>
            <div class="pluslet_body"> <?php print $newlist; ?> </div>
        </div>
      <!-- end pluslet -->           
                 

  </div><!--end 1/3 sidebar area-->

</div>
<?php
///////////////////////////
// Load footer file
///////////////////////////

include(theme_file("includes/footer.php", $subjects_theme));

?>

<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript" language="javascript">
    $(document).ready(function(){

        // add rowstriping
        stripeR();


        $("[id*=show]").on("change", function() {

            var showtype_id = $(this).attr("id").split("-");
            //alert("u clicked: " + showtype_id[1]);
            unStripeR();
            $(".type-" + showtype_id[1]).toggle();
            stripeR();


        });

        function stripeR() {
            $(".zebra").not(":hidden").filter(":even").addClass("evenrow");
            $(".zebra").not(":hidden").filter(":odd").addClass("oddrow");
        }

        function unStripeR () {
            $(".zebra").removeClass("evenrow");
            $(".zebra").removeClass("oddrow");
        }

        // Toggle details for all guides in a category list
        $('.guide-list-expand').click(function () {
            $(this).parent().find('.guide_list_bonus').toggle();
        });

        // Toggle details for each guide list item
          $( '.fa-plus-circle' ).click(function() {
             $(this).toggleClass('fa-plus-circle fa-minus-circle');
             $(this).parent().find('.guide_list_bonus').toggle();            
          });

        //add class to ui-autocomplete dropdown
        $( ".ui-autocomplete" ).addClass( "index-search-dd" );

    });
</script>
