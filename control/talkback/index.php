<?php
/**
 *   @file index.php
 *   @brief handles RUD (Read, Update, Delete) for talkback module.
 *   Note that C (create) is handled only from a talkback submission from
 *   public website
 *
 *   @author adarby
 *   @date march 2011
 */
use SubjectsPlus\Control\Querier;

$subcat = "talkback";
$page_title = "Talk Back Admin";
$default_limit = 25; // # of items to show by default; you can change this!

include("../includes/header.php");
print '<div class="sp-page sp-section-page">' . sp_section_head( sp__( 'TalkBack' ), sp__( 'TalkBack' ), sp__( 'Questions and comments sent through the public TalkBack form: answer them here.' ) ); // 4.8: page head and layout


/////////////////
// 4.8.6: questions held by Admin → Form Security (display = 'Spam'): approve (they join the list as unanswered) or delete
////////////////
$spam_view   = ( $_GET['filter'] ?? '' ) === 'spam';
$spam_notice = '';
if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['spam_action'] ) ) {
	sp_require_csrf_token();
	$ids = array_values( array_filter( array_map( 'intval', (array) ( $_POST['tb'] ?? array() ) ) ) );
	if ( $ids ) {
		$in  = implode( ',', array_fill( 0, count( $ids ), '?' ) );
		$pdo = ( new Querier() )->getConnection();
		if ( $_POST['spam_action'] === 'approve' ) {
			$pdo->prepare( "UPDATE talkback SET display = 'No' WHERE display = 'Spam' AND talkback_id IN ($in)" )->execute( $ids );
			$spam_notice = sprintf( sp__( '%d question(s) moved to the list.' ), count( $ids ) );
		} elseif ( $_POST['spam_action'] === 'delete' ) {
			$pdo->prepare( "DELETE FROM talkback WHERE display = 'Spam' AND talkback_id IN ($in)" )->execute( $ids );
			$spam_notice = sprintf( sp__( '%d question(s) deleted.' ), count( $ids ) );
		}
		if ( class_exists( '\\SubjectsPlus\\Control\\AuditLog' ) ) {
			\SubjectsPlus\Control\AuditLog::add( 'talkback.spam_' . ( $_POST['spam_action'] === 'approve' ? 'approve' : 'delete' ), 'talkback', implode( ',', $ids ), 'Possible spam: ' . (string) $_POST['spam_action'] );
		}
	}
}
$spam_count = (int) ( new Querier() )->getConnection()->query( "SELECT COUNT(*) FROM talkback WHERE display = 'Spam'" )->fetchColumn();

/////////////////
// See if a filter has been added
////////////////

if (isset($_GET["tbtag"]) && $_GET["tbtag"] != "") {
  $set_tag = scrubData($_GET["tbtag"]);
} else {
  $set_tag = "";
}

if (isset($_GET["cattag"]) && $_GET["cattag"] != "") {
	$set_cattag = scrubData($_GET["cattag"]);
} else {
	$set_cattag = "";
}

//////////////////////
// LIMITS
// Set up limit for use in page; in sql; and acceptable range of limits
//
//////////////////////

// See if user has submitted limit
if (isset($_GET["show"]) && $_GET["show"] != "") {
  $set_limit = scrubData($_GET["show"]);

  // Now we set things up for use in our query
  switch ($_GET["show"]) {
    case "10":
    case "25":
    case "50":
      $our_sql_limit = "LIMIT 0," . $_GET["show"];
      $set_limit = $_GET["show"];
      break;
    case "all":
      $our_sql_limit = "";
      $set_limit = "all";
      break;
    default:
      $our_sql_limit = "LIMIT 0, 25";
      $set_limit = $default_limit;
  }
} else {
  $set_limit = $default_limit;
  $our_sql_limit = "LIMIT 0, 25";
}

// set up which numbers one can choose from
$num_filters = array("10", "25", "50", "all");  // you can change this

// Now put together the show limit for SQL purposes
$our_limit = ""; // init

// Determine what to show:
// Loop through all available tags; determine which is IT

$our_filter = ""; // init -- used in limit URL
$cat_filter = ""; //init
$filters = ""; // init
$cat_filters = ""; // init


// let's add the default no filter to our array
$prepend_array = array("All" => "All");

$all_tbtags = $prepend_array + $all_tbtags;
$all_cattags = $prepend_array + $all_cattags;

foreach ($all_tbtags as $key => $value) {
  if (isset($_GET["tbtag"]) && $key == $_GET["tbtag"]) {
    $tag_class = "ctag-on";
    $our_filter = $key;
  } else {
    $tag_class = "ctag-off";
  }
  $filters .= " <span class=\"$tag_class\"><a href=\"index.php?tbtag=$key&show=$set_limit&cattag=\" class=\"filter_results\">$key</a></span>";
}

foreach ($all_cattags as $value) {
	if (isset($_GET["cattag"]) && $value == $_GET["cattag"]) {
		$tag_class = "ctag-on";
		$cat_filter = $value;
	} else {
		$tag_class = "ctag-off";
	}
	$cat_filters .= " <span class=\"$tag_class\"><a href=\"index.php?tbtag=$our_filter&show=$set_limit&cattag=$value\" class=\"filter_results\">$value</a></span>";
}

// layout for our # to show

$show_links = ""; // init

foreach ($num_filters as $value) {
  if ($value == $set_limit) {
    $tag_class = "ctag-on";
  } else {
    $tag_class = "ctag-off";

  }
  $show_links .= " <span class=\"$tag_class\"><a href=\"index.php?tbtag=$our_filter&show=$value&cattag=$cat_filter\" class=\"filter_results\">$value</a></span>";
}

/////////////////////
// Query
// First make sure there is a tb tag
///////////

if (isset($_GET["tbtag"]) && $_GET["tbtag"] != '' && $_GET["tbtag"] != 'All' ) {
  $sql_where = "WHERE tbtags LIKE " . ( new Querier() )->quote( "%" . $set_tag . "%" );
} else {
  $sql_where = "";
}

if (isset($_GET["cattag"]) && $_GET["cattag"] != '' && $_GET["cattag"] != 'All' ) {
	$sp_cattag = ( new Querier() )->quote( '%' . (string) $_GET["cattag"] . '%' ); // was pasted into SQL
	if( $sql_where == '' ) $sql_where .= "WHERE cattags LIKE " . $sp_cattag;
	else $sql_where .= " AND cattags LIKE " . $sp_cattag;
} else {
	$sql_where .= "";
}

// held questions only in their own view
$sql_where .= ( $sql_where === '' ? 'WHERE ' : ' AND ' ) . ( $spam_view ? "display = 'Spam'" : "display <> 'Spam'" );

$querierTBYES = new Querier();
$qTBYES = "SELECT talkback_id, question, q_from, date_submitted, DATE_FORMAT(date_submitted, '%b %D %Y') as date_formatted, answer, a_from, display, last_revised_by, tbtags, cattags
    FROM talkback
    $sql_where
    ORDER BY date_submitted DESC
    $our_sql_limit";

//print $qTBYES;

$tbArrayYes = $querierTBYES->query($qTBYES);

$tb_yes_answer = genTalkBacks($tbArrayYes, 1);
if ( $spam_view ) {
	$tb_yes_answer = sp_tb_spam_list( $tbArrayYes );
}

///////////////
// Prepare layout
////////////////

$spam_link = $spam_view
	? '<p><a href="index.php">' . sp_h( sp__( '← All questions' ) ) . '</a></p>'
	: ( $spam_count > 0 ? '<p><a class="sp-btn sp-btn--secondary" href="index.php?filter=spam">' . sp_h( sprintf( sp__( 'Possible spam (%d)' ), $spam_count ) ) . '</a></p>' : '' );
$tb_body = ( $spam_notice !== '' ? '<div class="sp-notice sp-notice--success" role="status">' . sp_h( $spam_notice ) . '</div>' : '' ) . $spam_link . "
  <p>" . _("Show:") . $show_links ."</p>
  <p>" . _("Site Filter:") . $filters ."</p>
  <p>" . _("Topic Filter:") . $cat_filters ."</p>
  <br /><br />
   $tb_yes_answer
";

/////////////////
// Show Results
////////////////

$about_tb_body = "
<p>" . _("TalkBack questions come via the web form on the public TalkBack page. An email should be sent to the admin when a new one arrives, and they may be answered here.") . "</p>
<br />
    <ul>
    <li><a target=\"_blank\" href=\"$TalkBackPath\">" . _("TalkBack Public Page") ."</a></li>
</ul>
";

print "
<div class=\"pure-g\">
  <div class=\"pure-u-2-3\">  
  ";
makePluslet(_("View and Answer TalkBacks"), $tb_body, "no_overflow");

print "</div>"; // close pure-u-2-3
print "<div class=\"pure-u-1-3\">";

makePluslet(_("About TalkBack"), $about_tb_body, "no_overflow");

print "</div>"; // close pure-u-1-3
print "</div>"; // close pure-g


print '</div>'; // .sp-section-page
include("../includes/footer.php");

/////////////////
// genTalkBacks
// format our tb data
////////////////

function genTalkBacks($tbArray, $show_response = 1) {
  global $IconPath;

  $row_count1 = 0;
  $row_count2 = 0;
  $colour1 = "evenrow";
  $colour2 = "oddrow";
  $tb_answer = "";

  if (!is_array($tbArray)) {
    return "<strong>" . _("Alas, there are no items with this tag.") . "</strong>";
  }

  foreach ($tbArray as $key=>$value) {
    $tb_tagger = "";
    $row_colour = ($row_count2 % 2) ? $colour1 : $colour2;

    if ($value[2]) {
      $q_from = $value[2];
    } else {
      $q_from = _("Anonymous");
    }

    if ($value["answer"] == '') {
      $row_colour = "tb_highlight";
    }

  	//show tag even if answer is not empty
	$tb_tagger = "<span class=\"ctag-on\">" . $value["tbtags"] . "</span>";

    if (isset($show_response) && $show_response == 0) {
      $first_div_width = "90%";
      $last_mod_tb = "";
    } else {
      $first_div_width = "45%";
      $short_answer = stripslashes(htmlspecialchars_decode(TruncByWord($value["answer"], 15)));
      $last_mod_tb = lastModded("talkback", $value["talkback_id"], 0, 1);
    }

    $short_question = Truncate($value["question"], 200);


    if ($last_mod_tb) {
      $mod_line = _("--") . $last_mod_tb;
    } else {
      $mod_line = "";
    }

    if (isset($value["cattags"]) && $value["cattags"] != "") {
      $cattags = "<br /><span class=\"ctag-off\" style=\"font-size: 10px;\">" . $value["cattags"] . "</span>";
    } else {
      $cattags = "";
    }

    $tb_answer .= "
            <div style=\"clear: both; float: left;  padding: 3px 5px; width: 98%;\" class=\"striper $row_colour\">
                <div style=\"float: left; width: 32px; max-width: 5%;\"><a class=\"showmedium-reloader\" style=\"color: #333;\" href=\"talkback.php?talkback_id=$value[0]&amp;wintype=pop\" aria-label=\"" . _("Edit") . "\"><i class=\"fa fa-pencil fa-lg\" aria-hidden=\"true\"></i></a></div>
                <div style=\"float: left; width: $first_div_width;\">
                 $tb_tagger<strong>Q:</strong> $short_question <span class=\"sp-meta\" style=\"font-size: 12px; color: #343b45;\">($q_from, $value[date_formatted])</span>
                 $cattags
                </div>";

    if (isset($show_response) && $show_response == 1) {
      $tb_answer .= "<div style=\"float: left; width: 45%; margin-left: 4%;\">
                 <strong>A:</strong> $short_answer <span class=\"sp-meta\" style=\"font-size: 12px; color: #343b45;\">$mod_line</span>
                </div>
            ";
    }
    $tb_answer .= "</div>";


    $row_count2++;
  }
  return $tb_answer;
}

/** The held questions, with Approve and Delete (4.8.6). Text is escaped: these were never checked by anyone. */
function sp_tb_spam_list( $rows ) {
	if ( ! is_array( $rows ) || ! $rows ) {
		return '<p>' . sp_h( sp__( 'No questions are held.' ) ) . '</p>';
	}
	$out = '<p class="sp-help">' . sp_h( sp__( 'These questions were held by the form protection (Admin → Form Security): too many links, or sent without JavaScript. No email was sent for them. Approve the real ones; they then appear in the list, unanswered and not yet public.' ) ) . '</p>'
		. '<form method="post" action="index.php?filter=spam"><input type="hidden" name="sp_csrf" value="' . sp_h( sp_csrf_token() ) . '">'
		. '<table class="sp-table"><thead><tr><th scope="col"><span class="sp-visually-hidden">' . sp_h( sp__( 'Select' ) ) . '</span></th><th scope="col">' . sp_h( sp__( 'Question' ) ) . '</th><th scope="col">' . sp_h( sp__( 'From' ) ) . '</th><th scope="col">' . sp_h( sp__( 'Sent' ) ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$id   = (int) $r['talkback_id'];
		$out .= '<tr><td><input type="checkbox" name="tb[]" value="' . $id . '" id="tb-' . $id . '" aria-label="' . sp_h( sprintf( sp__( 'Select question %d' ), $id ) ) . '"></td>'
			. '<td><label for="tb-' . $id . '">' . nl2br( sp_h( html_entity_decode( strip_tags( (string) $r['question'] ), ENT_QUOTES, 'UTF-8' ) ) ) . '</label></td>'
			. '<td>' . sp_h( (string) $r['q_from'] ) . '</td><td>' . sp_h( (string) $r['date_formatted'] ) . '</td></tr>';
	}

	return $out . '</tbody></table><div class="sp-actions"><button class="sp-btn" name="spam_action" value="approve">' . sp_h( sp__( 'Approve selected' ) ) . '</button> '
		. '<button class="sp-btn sp-btn--danger" name="spam_action" value="delete">' . sp_h( sp__( 'Delete selected' ) ) . '</button></div></form>';
}
