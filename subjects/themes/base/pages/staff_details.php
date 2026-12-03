<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file services/staff_details.php
 *   @brief
 *
 *   @author adarby
 *   @date July 1, 2010
 *   @todo
 */

use SubjectsPlus\Control\Querier;

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";



$db = new Querier;
$connection = $db->getConnection();


    
$page_title = sp__( "Library Staff Details" );
$subfolder = "services";

// Get array of acceptable users

$q = "SELECT email FROM staff WHERE user_type_id IN (" . \SubjectsPlus\Control\UserTypes::publicSql() . ") and active = '1'";

$statement = $connection->prepare($q);
$statement->execute();
$r = $statement->fetchAll();


foreach ($r as $okemail) {

    $names = explode("@", (string) $okemail[0]);
    $ok_names[] = $names[0];
}

// Check if our user-submitted name is okay & active; else redirect to staff listing page

if (isset($_GET['name']) && in_array(($_GET['name']), $ok_names)) {
    // use the submitted name
    $check_this = $_GET['name'];
} else {
    // use the first good email address
    header("location:{$PublicPath}staff.php");
    exit;
}

// agd 2011 using a LIKE in the $qstaffer query below
// this way it gets people with different email endings, e.g.,
// (e.g. @library.example.org and @example.org)
//$full_email = $check_this . $email_key;

/* Set local variables */

//////////////// Here's the Sidebar, be careful with the syntax! //////////////
// $staffpath is necessary because of mod_rewriting screwing up paths
$StaffPath = $PublicPath . "staff.php";

$statement = $connection->prepare("SELECT s.staff_id, MAX(lname) AS lname, MAX(fname) AS fname, MAX(title) AS title, MAX(tel) AS tel, MAX(s.email) AS email, MAX(d.name) AS name, MAX(bio) AS bio, MIN(subject_id) AS subject_id
FROM staff s
LEFT JOIN department d on s.department_id = d.department_id
LEFT JOIN staff_subject ss ON s.staff_id = ss.staff_id
WHERE s.email LIKE ?
GROUP BY s.staff_id"); // ONLY_FULL_GROUP_BY-safe (was GROUP BY s.lname with plain columns)

$statement->execute(array("$check_this@%"));
$staffmem = $statement->fetchAll();
if ( ! $staffmem ) { // unknown name: back to the staff list instead of a page full of PHP warnings
    header( "location:{$PublicPath}staff.php" );
    exit;
}

$tel = $tel_prefix . $staffmem[0][4];

$fullname = $staffmem[0][2] . " " . $staffmem[0][1];

$sp_photo = $UserPath . "/_$check_this/headshot_large.jpg";
if ( function_exists( 'sp_is_legacy_default_headshot' ) && sp_is_legacy_default_headshot( dirname( __DIR__ ) . "/assets/users/_" . basename( (string) $check_this ) . "/headshot_large.jpg" ) ) {
	$sp_photo = $AssetPath . 'images/headshot_large.jpg'; // not the old logo copied as a "photo"
}
$info = "<img src=\"" . sp_h( $sp_photo ) . "\" alt=\"" . sp__( "Picture:" ) . " {$staffmem[0][2]} {$staffmem[0][1]}\"
title=\"" . sp__( "Picture:" ) . " {$staffmem[0][2]} {$staffmem[0][1]}\"  align=\"left\" class=\"staff_photo\" />
<p style=\"margin-top; 0; padding-top: 0; font-size: larger;\"><strong>$fullname</strong><br />
{$staffmem[0][3]}<br />
<i class=\"fa fa-envelope\" aria-hidden=\"true\"></i> <a href=\"mailto:{$staffmem[0][5]}\">{$staffmem[0][5]}</a><br />
<i class=\"fa fa-phone\" aria-hidden=\"true\"></i> $tel";


$info .= "</p>";

if ($staffmem[0][7] != "") {
    $info .= "<br class=\"clear-both\" /><br />" . $staffmem[0][7];
}


// If it's a ref librarian, show their subjects
$subject_listing = ""; // init in case they don't have subs

if ($staffmem[0][8] != "") {

    // Get a list of subjects for this person
    // Maybe you could make a better query above to include this info

    $statement = $connection->prepare("SELECT s.subject_id, subject, shortform
                                        FROM staff_subject ss, subject s
                                        WHERE ss.subject_id = s.subject_id
	                                    AND ss.staff_id = :staff_id
	                                    AND active = '1'
	                                    AND s.type = 'Subject'
	                                    ORDER BY subject");

    $statement->bindParam(":staff_id", $staffmem[0][0]);
    $statement->execute();
    $r = $statement->fetchAll();


    $total_rows = count($r);
    $per_row = ceil($total_rows / 2);

    $row_count = 0;
    $colour1 = "odd";
    $colour2 = "even";

    $subject_listing = "<p class=\"clear-both\"><br /><strong>" . sp__( "Subject Liaison for" ) . " . . . </strong></p>
<div style=\"float: left; width: 47%\">";

    foreach ($r as $mysubs) {

        if ($mod_rewrite == 1) {
            $linky = $mysubs[2];
        } else {
            $linky = "guide.php?subject=" . $mysubs[2];
        }

        if ($row_count == $per_row) {
            $subject_listing .= "</div><div style=\"float: left; width: 47%\">";
        }

        $subject_listing .= "<a href=\"$linky\">{$mysubs[1]}</a><br /> ";

        $row_count++;
    }

    $subject_listing .= "</div><br style=\"clear:both\" />";
}

// Assemble the content for our main pluslet
$display = $info . $subject_listing;

$page_title = sp__("Staff Listing: ") . $fullname;

////////////////////////////
// Now we are finally read to display the page
////////////////////////////

include(theme_file("includes/header.php", $subjects_theme));

?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<?php echo sp_card( '', $display, 'sp-staff-details' ); ?>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo \SubjectsPlus\Core\Html::e( sp__( 'More' ) ); ?>">
		<?php echo sp_card( sp__( 'Library staff' ), '<p><a href="staff.php">' . \SubjectsPlus\Core\Html::e( sp__( 'All staff, A–Z' ) ) . '</a></p><p><a href="staff.php?letter=Subject%20Librarians%20A-Z">'
			. \SubjectsPlus\Core\Html::e( sp__( 'Subject librarians' ) ) . '</a></p>' . sp_side_search( 'search.php', sp__( 'Find someone else' ), 'searchterm', array( 'type' => 'staff' ) ) ); ?>
	</aside>
</div>

<?php
////////////
// Footer
///////////

include(theme_file("includes/footer.php", $subjects_theme));

?>
