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




$page_title = sp__( "Library Staff" );
$description = "Library contact list.";
$keywords = "staff list, librarians, contacts";


//////////
// Generate List
//////////

$intro = "<br />";

// 4.8.7: "Directory" (cards with a filter) is the first view; the older tables stay one click away
$our_cats = array( "Directory", "A-Z", "By Department", "Subject Librarians A-Z", "Librarians by Subject Specialty" );

if ( ! isset( $_GET["letter"] ) || $_GET["letter"] == "" ) {
	$_GET["letter"] = "Directory";
}
$selected_letter = scrubData( $_GET["letter"] );
$alphabet        = getLetters( $our_cats, $selected_letter );

if ( $selected_letter === "Directory" ) {
	$display = $alphabet . sp_staff_directory( StaffDisplay::directory() );
} else {
	$intro   = $selected_letter == "A-Z" ? "<p>" . sp__( "Click on a name for more information." ) . "</p>" : "";
	$display = $alphabet . $intro . ( new StaffDisplay() )->writeTable( $selected_letter );
}

/** The directory: a filter (name, title, subject, department), then a card per person (4.8.7). */
function sp_staff_directory( array $people ): string {
	global $tel_prefix;
	$e     = fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
	$depts = array_values( array_unique( array_filter( array_column( $people, 'department' ) ) ) );
	sort( $depts );
	$out = '<div class="sp-staffdir" data-sp-staffdir><div class="sp-staffdir__filters" data-sp-staffdir-filters hidden>'
		. '<label for="sp-staffdir-q">' . $e( sp__( 'Filter by name, subject or role' ) ) . '</label><input type="search" id="sp-staffdir-q" autocomplete="off">';
	if ( count( $depts ) > 1 ) {
		$out .= '<label for="sp-staffdir-dept">' . $e( sp__( 'Department' ) ) . '</label><select id="sp-staffdir-dept"><option value="">' . $e( sp__( 'All departments' ) ) . '</option>';
		foreach ( $depts as $d ) {
			$out .= '<option>' . $e( $d ) . '</option>';
		}
		$out .= '</select>';
	}
	$out .= '<label class="sp-staffdir__check"><input type="checkbox" id="sp-staffdir-lib"> ' . $e( sp__( 'Subject librarians only' ) ) . '</label>'
		. '<p class="sp-meta" role="status" aria-live="polite" data-sp-staffdir-count></p></div><ul class="sp-staffdir__list">';
	foreach ( $people as $p ) {
		$name     = trim( $p['fname'] . ' ' . $p['lname'] );
		$initials = mb_strtoupper( mb_substr( $p['fname'], 0, 1 ) . mb_substr( $p['lname'], 0, 1 ) );
		$photo    = sp_headshot_is_placeholder( $p['email'] ) ? '' : getHeadshot( $p['email'], 'medium', 'sp-staffdir__photo', false, '' ); // no real photo: initials
		$subjects = '';
		foreach ( $p['subjects'] as $sub ) {
			$subjects .= '<li><a href="guide.php?subject=' . $e( rawurlencode( $sub['shortform'] ) ) . '">' . $e( $sub['title'] ) . '</a></li>';
		}
		$hay = mb_strtolower( implode( ' ', array( $name, $p['title'], $p['department'], implode( ' ', array_column( $p['subjects'], 'title' ) ) ) ) );
		$out .= '<li class="sp-staffdir__card" data-sp-text="' . $e( $hay ) . '" data-sp-dept="' . $e( $p['department'] ) . '"' . ( $p['subjects'] ? ' data-sp-lib="1"' : '' ) . '>'
			. ( $photo !== '' ? '<span class="sp-staffdir__avatar">' . $photo . '</span>' : '<span class="sp-staffdir__avatar sp-staffdir__avatar--initials" aria-hidden="true">' . $e( $initials ) . '</span>' )
			. '<div class="sp-staffdir__body"><h3><a href="' . $e( $p['url'] ) . '">' . $e( $name ) . '</a></h3>'
			. ( $p['title'] !== '' ? '<p class="sp-staffdir__title">' . $e( $p['title'] ) . '</p>' : '' )
			. ( $p['department'] !== '' ? '<p class="sp-meta">' . $e( $p['department'] ) . '</p>' : '' )
			. ( $subjects !== '' ? '<ul class="sp-kid-chips" aria-label="' . $e( sprintf( sp__( 'Subjects of %s' ), $name ) ) . '">' . $subjects . '</ul>' : '' )
			. '<p class="sp-staffdir__contact">' . ( $p['email'] !== '' ? '<a href="mailto:' . $e( $p['email'] ) . '">' . $e( $p['email'] ) . '</a>' : '' )
			. ( $p['tel'] !== '' ? ' <span>' . $e( trim( ( $tel_prefix ?? '' ) . ' ' . $p['tel'] ) ) . '</span>' : '' ) . '</p></div></li>';
	}

	return $out . '</ul><p class="sp-empty" data-sp-staffdir-none hidden>' . $e( sp__( 'Nobody matches. Try fewer letters, or search the whole site.' ) ) . '</p></div>';
}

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
