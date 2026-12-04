<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file faq.php
 *   @brief Display faqs
 *
 *   @author adarby
 *   @date Sep 28, 2009
 *   @todo The interface for this is pretty lacklustre.  Make it better!
 */

use SubjectsPlus\Control\Dropdown;
use SubjectsPlus\Control\CompleteMe;
use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\TextTokenizer;




$description = "A searchable, sortable list of Frequently Asked Questions";
$keywords = "FAQ, FAQs, help, questions";


//initialized passed variables
$postvar_coll_id = '';
$postvar_subject_id = '';
$postvar_faq_id = '';

if(isset($_REQUEST['coll_id']))
{
	$postvar_coll_id = $_REQUEST['coll_id'];
}

if(isset($_REQUEST['subject_id']))
{
	$postvar_subject_id = $_REQUEST['subject_id'];
}

if(isset($_REQUEST['faq_id']))
{
	$postvar_faq_id = $_REQUEST['faq_id'];
}

// This is the id of the collection that will appear by default
$default_faqpage_id = "1";

// This is the introductory text on the landing page.  If someone is doing a search, a browse by subject
// or looking at a FAQ collection, this text is overwritten in the if ($displaytype == "search") section
// at around line 125 below.  Put in the different intro text there, if you want.

$intro = sp__("<p>You can <strong>search</strong> the FAQs, <strong>browse</strong> them <strong>by subject</strong>, see <strong>collections</strong> of FAQs (i.e., different groupings of FAQs for different purposes/audiences), or browse the Basic FAQs, below.</p>");

 
// init our faq result.  
$faq_result = "";


// Make sure the GET and POST data is clean/appropriate
if (isset($_REQUEST["coll_id"])) {
    $postvar_coll_id = scrubData($_REQUEST["coll_id"], "integer");
} else {
  $postvar_coll_id = "";
}

if (isset($_POST['subject_id'])) {
    $postvar_subject_id = scrubData($_POST["subject_id"], "integer");
} else {
  $postvar_subject_id = "";
}

if (isset($_REQUEST['faq_id'])) {
    $postvar_faq_id = scrubData($_REQUEST["faq_id"], "integer");
} else {
  $postvar_faq_id = "";
}


// the search box sends ?searchterm= (GET); older forms POST it (4.8.5: both are read, the words are not escaped twice)
$sp_faq_q = '';
foreach ( array( $_GET['searchterm'] ?? null, $_POST['searchterm'] ?? null ) as $sp_v ) {
	if ( is_string( $sp_v ) && trim( $sp_v ) !== '' ) {
		$sp_faq_q = mb_substr( trim( strip_tags( $sp_v ) ), 0, 200 );
		break;
	}
}
$search_clause = $sp_faq_q;
if ( isset( $_GET['subject_id'] ) && $postvar_subject_id === '' ) {
	$postvar_subject_id = scrubData( $_GET['subject_id'], 'integer' );
}

////////////////
// Get list of subjects for sidebar
///////////////

$db= new Querier();


$connection = $db->getConnection();
$statement = $connection->prepare("select distinct s.subject_id, s.subject
    from faq f, faq_subject fs, subject s 
    WHERE f.faq_id = fs.faq_id 
    AND fs.subject_id = s.subject_id
    AND active = '1'
    ORDER BY subject");
$statement->execute();


$oursubs = $statement->fetchAll();

if ($oursubs) {
    $guideMe = new Dropdown("subject_id", $oursubs, $postvar_subject_id, "40");
    $guide_string = $guideMe->display();
}


/* Set local variables */
$suggestion_text = '';


if ($sp_faq_q !== '') {

    $displaytype = "search";
    $page_title = sp__( "Library FAQs: Search Results" );
} elseif (isset($_GET['page']) && $_GET['page'] == "all") {
    $displaytype = "all";
    $page_title = sp__( "Show All FAQs" );
} elseif ($postvar_subject_id != "") {
    $displaytype = "bysubject";
    $page_title = sp__( "FAQs by Subject" );
} elseif ($postvar_coll_id != "") {
    $displaytype = "collection";

	// Get the name of the collection
    $db = new Querier;
    $connection = $db->getConnection();
    $statement = $connection->prepare("SELECT name, description FROM faqpage WHERE faqpage_id = :postvar_coll_id");
    $statement->bindParam(":postvar_coll_id", $postvar_coll_id);
    $statement->execute();
    $name = $statement->fetchAll();
    

    $page_title = "FAQS: {$name[0][0]}";
    $intro = stripslashes(htmlspecialchars_decode($name[0][1]));
} elseif ($postvar_faq_id != "") {
    $displaytype = "single";
    $page_title = sp__( "Library FAQs" );
} else {
    $displaytype = "splashpage";
    $page_title = sp__( "Library FAQs" );
}

include(theme_file("includes/header.php", $subjects_theme));

if ($displaytype == "search") {

	$connection = $db->getConnection();
	$statement = $connection->prepare("SELECT faq_id, question, answer, keywords
	FROM `faq`
	WHERE question like :search_clause1 OR answer like :search_clause2 OR keywords like :search_clause3 Group BY question");
	
    $search_clause = "%" . $search_clause . "%";
	$statement->bindParam(":search_clause1", $search_clause);
	$statement->bindParam(":search_clause2", $search_clause);
	$statement->bindParam(":search_clause3", $search_clause);
	
	$statement->execute();
	
   

    $intro = '<p>' . sprintf( sp__( 'FAQs that mention %s.' ), '<strong>' . \SubjectsPlus\Core\Html::e( $sp_faq_q ) . '</strong>' ) . '</p>';
} elseif ($displaytype == "all") {

	$connection = $db->getConnection();
	$statement = $connection->prepare("SELECT distinct faq_id, question, answer, keywords
	FROM `faq`
	ORDER BY question");
	$statement->execute();
	

    $intro = "";
} elseif ($displaytype == "bysubject") {
	$connection = $db->getConnection();
	$statement = $connection->prepare("
        SELECT f.faq_id, question, answer, f.keywords, subject
	FROM `faq` f, faq_subject fs, subject s
	WHERE f.faq_id = fs.faq_id
	AND fs.subject_id = s.subject_id
	AND s.subject_id = :postvar_subject_id
	ORDER BY question");
	$statement->bindParam(':postvar_subject_id', $postvar_subject_id);
	$statement->execute();
	
       $intro = "";
} elseif ($displaytype == "single") {
	$connection = $db->getConnection();
	$statement = $connection->prepare("SELECT faq_id, question, answer, keywords
	FROM `faq`
	WHERE faq_id = :postvar_faq_id");
    $statement->bindParam(':postvar_faq_id',$postvar_faq_id);
	$statement->execute();

        $intro = "";
} elseif ($displaytype == "collection") {
	$connection = $db->getConnection();
	$statement = $connection->prepare( "SELECT f.faq_id, question, answer, keywords
	FROM faq f, faq_faqpage ff, faqpage fp
	WHERE f.faq_id = ff.faq_id
	AND fp.faqpage_id = ff.faqpage_id
	AND fp.faqpage_id = :postvar_coll_id
	ORDER BY fp.name, question");
	$statement->bindParam(':postvar_coll_id',$postvar_coll_id);
	$statement->execute();

    $intro = "";
} else {

    // This is the default
	$connection = $db->getConnection();
	$statement = $connection->prepare("SELECT f.faq_id, question, answer, keywords
    FROM faq f 
    LEFT OUTER JOIN faq_faqpage ff
    ON f.faq_id = ff.faq_id
    LEFT OUTER JOIN faqpage fp
    ON fp.faqpage_id = ff.faqpage_id
    AND fp.faqpage_id = :default_faqpage_id
    ORDER BY f.question");


	$statement->bindParam(":default_faqpage_id", $default_faqpage_id);
	$statement->execute();
}

if (isset($debugger) && $debugger == "yes") {
    print "<p class=\"debugger\">$full_query<br /><strong>from</strong> this file</p>";
}

/**
 * "Was this helpful?" under an answer (4.8.7). Plain forms that work without JavaScript; layouts.js sends them with
 * fetch() and shows the note box after "No". After a vote without JavaScript, ?fb=yes|no|note shows the next step.
 */
function sp_faq_feedback( int $id ): string {
	if ( ! \SubjectsPlus\Control\Feedback::ready() ) {
		return '';
	}
	$e     = fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
	$state = (int) ( $_GET['faq_id'] ?? 0 ) === $id ? (string) ( $_GET['fb'] ?? '' ) : '';
	$thanks = '<p class="sp-feedback__thanks" data-sp-fb-thanks' . ( in_array( $state, array( 'yes', 'note' ), true ) ? '' : ' hidden' ) . '>' . $e( sp__( 'Thank you for your feedback.' ) ) . '</p>';
	$note   = '<form class="sp-feedback__note" method="post" action="feedback.php" data-sp-fb-note' . ( $state === 'no' ? '' : ' hidden' ) . '>'
		. '<input type="hidden" name="type" value="faq"><input type="hidden" name="id" value="' . $id . '">'
		. '<label for="sp-fb-note-' . $id . '">' . $e( sp__( 'Thank you. What was missing or unclear? (optional, no personal details please)' ) ) . '</label>'
		. '<textarea id="sp-fb-note-' . $id . '" name="note" rows="2" maxlength="500"></textarea>'
		. '<button type="submit" class="sp-button sp-button--small">' . $e( sp__( 'Send' ) ) . '</button></form>';
	$ask    = '<form class="sp-feedback__ask" method="post" action="feedback.php" data-sp-fb-ask' . ( $state !== '' ? ' hidden' : '' ) . '>'
		. '<input type="hidden" name="type" value="faq"><input type="hidden" name="id" value="' . $id . '">'
		. '<span id="sp-fb-q-' . $id . '">' . $e( sp__( 'Was this answer helpful?' ) ) . '</span> '
		. '<button type="submit" name="vote" value="yes" class="sp-feedback__btn" aria-describedby="sp-fb-q-' . $id . '">' . $e( sp__( 'Yes' ) ) . '</button> '
		. '<button type="submit" name="vote" value="no" class="sp-feedback__btn" aria-describedby="sp-fb-q-' . $id . '">' . $e( sp__( 'No' ) ) . '</button></form>';

	return '<div class="sp-feedback" data-sp-feedback aria-live="polite">' . $ask . $note . $thanks . '</div>';
}

$full_result = $statement->fetchAll();

$result_count = count($full_result);

if ($result_count != 0) {

$index = "";
$results = "";
    $row_count = 1;
	$index = '';
    $results = '';

    foreach ($full_result as $myrow) {

        $show_row_count = "";
        $faq_id = $myrow[0];
        $question = stripslashes(htmlspecialchars_decode($myrow[1]));
        $answer = stripslashes(htmlspecialchars_decode($myrow[2]));
        $answer = preg_replace('/<\/?div.*?>/ ', '', $answer);
       
        $keywords = $myrow["3"];

        if ($result_count > 1) {
            $index .= "<li><a href=\"#faq-$row_count\">" . strip_tags( $question ) . "</a></li>\n";
            $show_row_count = $row_count . ". ";
        }

        $tokenizer = new TextTokenizer($answer);
        $tokenizer->tokenizeText();
        $answer = $tokenizer->getTokenizedText();

        $results .= "<article class=\"sp-faq\" id=\"faq-$row_count\">
		<h2 class=\"sp-faq__q question\">$show_row_count" . strip_tags( $question ) . "</h2>
		<div class=\"sp-faq__a answer\">$answer</div>
		<p class=\"sp-faq__link\"><a href=\"faq.php?faq_id=" . (int) $faq_id . "\">" . sp__( 'Link to this answer' ) . "</a></p>
		" . sp_faq_feedback( (int) $faq_id ) . "
		</article>\n";

        // Add 1 to the row count, for the "even/odd" row striping

        $row_count++;
    }
} else {

    $results = '<p class="sp-empty">' . sp__( 'No FAQs found. Try other words, or ask a librarian.' ) . '</p>';
}

$collections_query = "SELECT f.faqpage_id, f.name
FROM faqpage f, faq_faqpage ff
WHERE f.faqpage_id = ff.faqpage_id
GROUP BY f.faqpage_id, f.name
ORDER BY f.name";

$statement = $connection->prepare($collections_query);
$statement->execute();
$collections_result = $statement->fetchAll();

// create the option
$coll_items = "<li><a href=\"faq.php?page=all\">" . sp__( "All" ) . "</a></li>";

foreach ($collections_result as $myrow1) {
    $coll_id = $myrow1[0];
    $coll_name = $myrow1[1];

    $coll_items .= "<li><a href=\"faq.php?coll_id=" . (int) $coll_id . "\"" . ( (string) $postvar_coll_id === (string) $coll_id ? ' aria-current="page"' : '' ) . ">" . \SubjectsPlus\Core\Html::e( html_entity_decode( (string) $coll_name, ENT_QUOTES, 'UTF-8' ) ) . "</a></li>";
}

?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<?php if ( isset( $intro ) && trim( strip_tags( (string) $intro ) ) !== '' ) : ?><div class="sp-faq-intro"><?php echo $intro; ?></div><?php endif; ?>
		<?php if ( ! empty( $index ) && $result_count > 1 ) : ?>
		<nav class="sp-card sp-faq-index" aria-label="<?php echo \SubjectsPlus\Core\Html::e( sp__( 'Questions on this page' ) ); ?>"><div class="sp-card__body"><ol class="sp-link-list"><?php echo $index; ?></ol></div></nav>
		<?php endif; ?>
		<?php if ( $result_count > 3 ) : // 4.8.6: narrow the questions on this page as you type (layouts.js) ?>
		<div class="sp-faq-filter" data-sp-faq-filter hidden><label for="sp-faq-filter"><?php echo \SubjectsPlus\Core\Html::e( sp__( 'Filter these questions' ) ); ?></label>
			<input type="search" id="sp-faq-filter" autocomplete="off"><span class="sp-meta" role="status" aria-live="polite"></span></div>
		<?php endif; ?>
		<?php echo $results; ?>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo \SubjectsPlus\Core\Html::e( sp__( 'Find FAQs' ) ); ?>">
		<?php
		echo sp_card( sp__( 'Search FAQs' ), sp_side_search( 'faq.php', sp__( 'Words in the question or answer' ), 'searchterm', array(), '', $sp_faq_q ) );
		if ( ! empty( $oursubs ) ) {
			$sp_opts = '<option value="">' . \SubjectsPlus\Core\Html::e( sp__( '— choose —' ) ) . '</option>';
			foreach ( $oursubs as $sp_s ) {
				$sp_opts .= '<option value="' . (int) $sp_s[0] . '"' . ( (string) $postvar_subject_id === (string) $sp_s[0] ? ' selected' : '' ) . '>' . \SubjectsPlus\Core\Html::e( html_entity_decode( (string) $sp_s[1], ENT_QUOTES, 'UTF-8' ) ) . '</option>';
			}
			echo sp_card( sp__( 'Browse FAQs by Subject' ), '<form class="sp-side-search" method="get" action="faq.php"><label for="sp-faq-subject">' . \SubjectsPlus\Core\Html::e( sp__( 'Subject' ) ) . '</label>'
				. '<div class="sp-side-search__row"><select id="sp-faq-subject" name="subject_id">' . $sp_opts . '</select><button type="submit" class="sp-button">' . \SubjectsPlus\Core\Html::e( sp__( 'Show' ) ) . '</button></div></form>' );
		}
		echo sp_card( sp__( 'Browse FAQs by Collection' ), '<ul class="sp-link-list">' . $coll_items . '</ul>' );
		?>
	</aside>
</div>
<?php

include(theme_file("includes/footer.php", $subjects_theme));
