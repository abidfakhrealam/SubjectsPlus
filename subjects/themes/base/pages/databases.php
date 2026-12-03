<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file databases.php
 *   @brief Display the databases A-Z page
 *
 *   @author adarby
 *   @date jan 2012
 */

use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\CompleteMe;
use SubjectsPlus\Control\DbHandler;    

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";

// 4.8.4: databases with filters (pages/includes/databases-finder.php), unless the site chose the classic
// list or the address asks for it (?letter=…, ?subject_id=…, a search posted by the classic box)
if ( sp_setting( 'databases.view', 'filters' ) !== 'classic' && ! isset( $_GET['letter'] ) && ! isset( $_GET['subject_id'] )
	&& ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'POST' && ( $sp_finder_page = sp_theme_page_path( 'includes/databases-finder.php' ) ) !== null ) {
	include $sp_finder_page;
	return;
}



$db = new Querier;
$connection = $db->getConnection();

$use_jquery = array("ui");

$page_title = sp__("Database List");
$description = sp__("An alphabetical list of the electronic resources available.");
$keywords = sp__("library, research, electronic journals, databases, electronic resources, full text, online, magazine, articles, paper, assignment");

// set a default if the letter isn't set
if (!isset($_GET["letter"])) {
  $_GET["letter"] = "A";
  $page_title .= ":  A";
} else {
  $page_title .= ": " . ucfirst(scrubData($_GET["letter"]));
}

// Deal with databases by subject display
if (!isset($_GET["subject_id"])) {
  $_GET["subject_id"] = "";
  $clean_id = "";
} else {
  $clean_id = scrubData($_GET["subject_id"], "integer");
}



if ($_GET["letter"] == "bysub") {
  $page_title = sp__("Database List By Subject");
  if ($clean_id == "") {
    $_GET["subject_id"] = "";
    $show_subjects = TRUE;
  } else {
    $show_subjects = FALSE;
	  // add subject name to title

	  $statement = $connection->prepare("SELECT subject FROM subject WHERE subject_id = :id AND type = 'Subject' AND active = '1'");
	  $statement->bindParam(":id", $clean_id);
	  $statement->execute();
	  $myrow = $statement->fetchAll();
	  

        if ( isset( $myrow[0][0] ) ) { $page_title .= ": " . $myrow[0][0]; } // unknown or hidden subject: no suffix
  }
} else {
  $_GET["subject_id"] = "";
  $show_subjects = FALSE;
}

// Deal with databases by type display
if ($_GET["letter"] == "bytype") {
  $page_title = sp__("Database List By Format");
  if (!isset($_GET["type"])) {
    $_GET["type"] = "";
    $show_types = TRUE;
  } else {
    $clean_type = ucfirst(scrubData($_GET["type"]));
    $pretty_type = ucwords(preg_replace('/_/', ' ', $clean_type));
    $page_title .= ": " . $pretty_type;
    $show_types = FALSE;
  }
} else {
  $_GET["type"] = "";
  $show_types = FALSE;
  $clean_type = "";
}

// Add a quick search
$description_search = 0; // init to negative
if (isset($_POST["searchterm"])) {
  $_GET["letter"] = "%" . $_POST["searchterm"];
  $page_title = sp__("Database List: Search Results");
  $description_search = 1; // if you want to search descriptions, too, set to 1; otherwise to 0
}

// Databases by vendor / publisher (4.7.1)
$show_vendors = false;
if ( $_GET["letter"] == "byvendor" ) {
	$sp_vendor = isset( $_GET["vendor"] ) && is_string( $_GET["vendor"] ) ? trim( $_GET["vendor"] ) : "";
	$page_title = sp__( "Database List By Vendor / Publisher" ) . ( $sp_vendor !== "" ? ": " . htmlspecialchars( $sp_vendor, ENT_QUOTES, "UTF-8" ) : "" );
	$show_vendors = ( $sp_vendor === "" );
}

$alphabet = getLetters("databases", $_GET["letter"], 1, TRUE);

// Get our newest databases

$connection = $db->getConnection();
$statement = $connection->prepare("SELECT title, location, access_restrictions FROM title t, location_title lt, location l WHERE t.title_id = lt.title_id AND l.location_id = lt.location_id AND eres_display = 'Y' order by t.title_id DESC limit 0,5");
$statement->execute();
$rnew = $statement->fetchAll(); 

$newlist = "<ul>\n";
foreach ($rnew as $myrow) {
  $db_url = "";

  // add proxy string if necessary
  if ($myrow[0][2] != 1) {
    $db_url = ""; // off-campus link now built by sp_access_url()
  }

  $newlist .= "<li><a href=\"" . htmlspecialchars( sp_access_url( $myrow[1], $myrow[2] ) ) . "\">$myrow[0]</a></li>\n";
}
$newlist .= "</ul>\n";

// Featured Databases //

  $featured_list = "";
  $featured = FALSE;
  
// requires featured in ctags field in control/includes/config.php
$connection = $db->getConnection();
$featured_statement = $connection->prepare("select distinct title, location, access_restrictions, title.title_id as this_record
        FROM title, location, location_title
        WHERE ctags LIKE '%featured%'
        AND title.title_id = location_title.title_id
        AND location.location_id = location_title.location_id
        ORDER BY title");
$featured_statement->execute();

$featured_list = "";

if ($rfeatured = $featured_statement->fetchAll()) {
  $featured_list = "<ul>\n";
  foreach ($rfeatured as $myrow) {

    // add proxy string if necessary
    if ($myrow[2] != 1) {
      $db_url = ""; // off-campus link now built by sp_access_url()
    } else {
      $db_url = "";
    }

    $featured_list .= "<li><a href=\"" . htmlspecialchars( sp_access_url( $myrow[1], $myrow[2] ) ) . "\">$myrow[0]</a></li>\n";

  }

  $featured_list .= "</ul>\n";
  $featured = TRUE;

} 


// Intro text
$intro = "";

if (isset($_POST["searchterm"])) {
  $selected = scrubData($_POST["searchterm"]);
  $intro .= "<p style=\"background-color: #eee; padding: .3em; border: 1px solid #ccc; width: 75%;\">Search results for <strong>$selected</strong></p><br />";
}

$intro .= "<br class=\"clear-both\" />
<div style=\"float: right; padding: 0 1.5em .5em 0;\"><a id=\"expander\" style=\"cursor: pointer;\">" . sp__( "expand all descriptions" ) . "</a></div>";

// Create our table of databases object

$our_items = new DbHandler();

$out = "";

// if we're showing the subject list, do so

if ( $show_vendors ) {
	$out .= $our_items->displayVendors();
} elseif ($show_subjects == TRUE) {
  $out .= $our_items->displaySubjects();

} elseif ($show_types == TRUE) {

  $out .= $our_items->displayTypes();
} else {
  // if it's the type type, show filter tip
  if (isset($clean_type) && $clean_type != "") {
    $out .= "<div class=\"faq_filter\">displaying databases filtered by $clean_type >> <a href=\"databases.php?letter=bytype\">view all types</a></div>";
  }

  // otherwise display our results from the database list
   
  $out .= $our_items->writeTable($_GET["letter"], $clean_id, $description_search);
}

// Assemble the content for our main pluslet/box
$display = $intro . $out;

include(theme_file("includes/header.php", $subjects_theme));
// Shared presentation component: existing query and rendering logic remains unchanged.
echo sp_page_banner('Databases A–Z', 'Browse electronic resources by name, subject, or format.');

// Our version 2 vs version 3 styles choice

if (isset ($v2styles) && $v2styles == 1) {
  $db_results = "<form class=\"pure-form\">$alphabet</form>
  $display";

  $layout = makePluslet("", $db_results, "","",FALSE);
} else {
  print "version 3 styles not set up yet";
}


////////////////////////////
// Now we are finally read to display the page
////////////////////////////

?>

<div class="pure-g">
<div class="pure-u-1 pure-u-lg-2-3">

      <?php print $layout; ?>

</div>
<div class="pure-u-1 pure-u-lg-1-3 database-page">
  <!-- start pluslet -->
  <div class="pluslet">
    <div class="titlebar">
      <div class="titlebar_text"><?php print sp__("Search Databases"); ?></div>
    </div>
    <div class="pluslet_body">
          <?php
          $input_box = new CompleteMe("quick_search", "databases.php", $proxyURL, sp__( "Quick Search" ), "records", 30);
          $input_box->displayBox();
          ?>
    </div>
  </div>
  <!-- end pluslet -->

  <?php if ($featured) { ?>
  <!-- start pluslet -->
  <div class="pluslet">
    <div class="titlebar">
      <div class="titlebar_text"><?php print sp__("Featured Databases"); ?></div>
    </div>
    <div class="pluslet_body"> <?php print $featured_list; ?> </div>
  </div>
  <!-- end pluslet -->
  <?php } ?>  

  <!-- start pluslet -->
  <div class="pluslet">
    <div class="titlebar">
      <div class="titlebar_text"><?php print sp__("Newest Databases"); ?></div>
    </div>
    <div class="pluslet_body"> <?php print $newlist; ?> </div>
  </div>
  <!-- end pluslet -->

  <div class="pluslet">
    <div class="titlebar">
      <div class="titlebar_text"><?php print sp__("Key to Icons"); ?></div>
    </div>
    <div class="pluslet_body"> <?php global $all_ctags; print showIcons($all_ctags, 1); ?></div>
  </div>
  <br />

</div>
</div>



<?php
///////////////////////////
// Load footer file
///////////////////////////

include(theme_file("includes/footer.php", $subjects_theme));
?>

<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript" language="javascript">

  $(document).ready(function(){
  
/*  We use this at UM to track database clicks as events in GA
    $(".trackContainer a").click(function() {
      _gaq.push(['_trackEvent', 'OutboundLink', 'Click', $(this).text()]);
      // alert($(this).text());
    });
*/
    var stripeholder = ".zebra";
    // add rowstriping
    stripeR();


    $(document).on("change", "[id*=show]", function() {

      var showtype_id = $(this).attr("id").split("-");
      //alert("u clicked: " + showtype_id[1]);
      unStripeR();
      $(".type-" + showtype_id[1]).toggle();
      stripeR();

    });

    // show db details
    $(document).on("click", "span[id*=bib-]", function() {
      var bib_id = $(this).attr("id").split("-");
      $(this).parent().parent().find(".list_bonus").toggle()
    });

    // show all db details
    $("#expander").click(function() {
      $(".list_bonus").toggle()
    })

    function stripeR(container) {
      $(".zebra").not(":hidden").filter(":even").addClass("evenrow");
      $(".zebra").not(":hidden").filter(":odd").addClass("oddrow");
    }

    function unStripeR () {
      $(".zebra").removeClass("evenrow");
      $(".zebra").removeClass("oddrow");
    }


  });
</script>
