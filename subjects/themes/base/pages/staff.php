<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php

/**
 *   @file services/staff.php
 *   @brief staff listings
 *
 *   @author adarby
 *   @date august, 2010
 *   @todo
 */

use SubjectsPlus\Control\Staff;
use SubjectsPlus\Control\StaffDisplay;
use SubjectsPlus\Control\CompleteMe;
use SubjectsPlus\Control\Querier;

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";



$page_title = sp__( "Library Staff" );
$description = "Library contact list.";
$keywords = "staff list, librarians, contacts";


//////////
// Generate List
//////////

$intro = "<br />";

$our_cats = array("A-Z", "By Department","Subject Librarians A-Z", "Librarians by Subject Specialty");

if (!isset($_GET["letter"]) || $_GET["letter"] == "") {$_GET["letter"] = "A-Z";}

$selected_letter = scrubData($_GET["letter"]);

$alphabet = getLetters($our_cats, $selected_letter);

if ($selected_letter == "A-Z") {

$intro = "<p><i class=\"fa fa-info-circle\" aria-hidden=\"true\"></i> " . sp__("Click on a name for more information.") ."</p><br />";

}

$staff_data = new StaffDisplay();
$out = $staff_data->writeTable($selected_letter);


// Assemble the content for our main pluslet
$display = $alphabet . $intro . $out;

////////////////////////////
// Now we are finally read to display the page
////////////////////////////

include(theme_file("includes/header.php", $subjects_theme));

?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<?php echo sp_card( sp__( 'Staff Listing' ), $display ); ?>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo \SubjectsPlus\Core\Html::e( sp__( 'Find people' ) ); ?>">
		<?php echo sp_card( sp__( 'Find People' ), sp_side_search( 'search.php', sp__( 'Name, subject or department' ), 'searchterm', array( 'type' => 'staff' ) ) ); ?>
	</aside>
</div>

<?php

////////////
// Footer
///////////

include(theme_file("includes/footer.php", $subjects_theme));

?>
