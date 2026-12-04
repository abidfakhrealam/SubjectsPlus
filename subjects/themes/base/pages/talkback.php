<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php

use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\TalkbackService;
use SubjectsPlus\Control\TalkbackComment;
use SubjectsPlus\Control\MailMessage;
use SubjectsPlus\Control\Mailer;
use SubjectsPlus\Control\SlackMessenger;
use SubjectsPlus\Control\Template;


// 4.8.5: the base footer no longer needs jQuery, so this page loads none


/**
 *
 * @global $AssetPath
 */
global $AssetPath;


global $talkback_use_email;

/**
 * global for the reply email address for subjectsplus administrator
 * @global $administrator_email
 */
global $administrator_email;


/**
 * @todo this should be defined in branch_metadata.php
 * @var $talkback_to_address_label
 */
global $talkback_to_address_label;

/**
 *
 * @var $talkback_subject_line
 */
global $talkback_subject_line;

/**
 * globals for Mailer class
 * @global $email_host
 */
global $email_host;

/**
 *
 * @var $email_port
 */
global $email_port;

/**
 *
 * @var $email_smtp_auth
 */
global $email_smtp_auth;

/**
 *
 * @var $email_smtp_debug
 */
global $email_smtp_debug;

/**
 * globals for ReCaptcha
 * @global $talkback_use_recaptcha
 */
global $talkback_use_recaptcha;

/**
 *
 * @var $talkback_recaptcha_secret_key
 */
global $talkback_recaptcha_secret_key;

/**
 *
 * @var $talkback_recaptcha_site_key
 */
global $talkback_recaptcha_site_key;

/**
 * globals for Slack Message
 * @global $talkback_use_slack
 */
global $talkback_use_slack;

/**
 *
 * @var $talkback_slack_channel
 */
global $talkback_slack_channel;

/**
 *
 * @var $talkback_slack_webhook_url
 */
global $talkback_slack_webhook_url;

/**
 *
 * @var $talkback_slack_emoji
 */
global $talkback_slack_emoji;


/**
 * Show headshots true/false
 * @global $talkback_show_headshot
 */
global $talkback_show_headshot;


/**
 * local variables used in subjectsplus header.php
 * @var $page_title
 */
$page_title = sp__( "Talk Back" );

/**
 *
 * @var $page_description
 */
$page_description = sp__( "Share your comments and suggestions about the library" );

/**
 *
 * @var $page_keywords
 */
$page_keywords = sp__( "library, comments, suggestions, complaints" );

/**
 * email address taken from comment form
 * @var $this_name
 */
$this_name = "";

/**
 * comment taken from comment form
 * @var $this_comment
 */
$this_comment = "";


/**
 *
 * @var $today
 */
$today = getdate();

/**
 *
 * @var $month
 */
$month = $today['month'];

/**
 *
 * @var $mday
 */
$mday = $today['mday'];

/**
 *
 * @var $year
 */
$year = $today['year'];

/**
 *
 * @var $this_year
 */
$this_year = date( "Y" );

/**
 *
 * @var $todaycomputer
 */
$todaycomputer = date( 'Y-m-d H:i:s' );

/**
 *
 * @var $is_robot
 */
$is_robot = true;

/**
 * @todo this should be defined in branch_metadata.php
 * @var $insertCommentFeedback
 */
$insertCommentFeedback = "";

/**
 * @todo this should be defined in branch_metadata.php
 * @var $insertCommentSuccessFeedback
 */
$insertCommentSuccessFeedback = sp__( "Thank you for your feedback.  We will try to post a response within the next three business days." );

/**
 * @todo this should be defined in branch_metadata.php
 * @var $insertCommentFeedbackFail
 */
$insertCommentFeedbackFail = sp__( "There was a problem with your submission.  Please try again." ) . PHP_EOL;
$insertCommentFeedbackFail .= sp__( "If you continue to get an error, please contact the <a href='mailto:{$administrator_email}'>administrator</a>" );


/**
 * @todo this should be defined in branch_metadata.php
 * @var $recaptcha_response
 */
$recaptcha_response = "";

/**
 * @todo this should be defined in branch_metadata.php
 * @var $recaptcha_response_fail
 */
$recaptcha_response_fail = sp__("Recaptcha score is too low. Your comment was not submitted: ");

/**
 * this can be overriden in branch_metadata.php
 * @var $form_action
 */
$form_action = "talkback.php";

/**
 *
 * @var $set_filter
 */
$set_filter  = "";

/**
 *
 * @var $cat_filters
 */
$cat_filters = "";


/**
 * $branch_filter is used to filter comments by branch
 * it is set in branch_metadata.php
 *
 * @var $branch_filter
 *
 */
$branch_filter = "";



/**
 * Include the page metadata based on the theme used
 * Variables set here will be used in the appropriate theme header
 * @global $subjects_theme
 */
include(theme_file("views/talkback/page_metadata.php", $subjects_theme));


/**
 * Include the branch_metadata based on the theme used
 * @global $subjects_theme
 */
include(theme_file("views/talkback/branch_metadata.php", $subjects_theme));


if ( isset( $_GET['c'] ) ) {
	$cat_tags = '%' . scrubData( $_GET['c'] ) . '%';

} else {
	$cat_tags = "%%";

}

if ( isset( $_GET["t"] ) && $_GET["t"] == "prev" ) {
	$comment_year = 'prev';
	$comment_header =  sp__( "Comments from Previous Years" );
	$current_comments_link = "?v=".$branch_filter;
	$current_comments_label = sp__( "See this year" );

} else {
	$comment_year = 'current';
	$comment_header = sp__( "Comments from " ) . $this_year;
	$current_comments_link = "?t=prev&v=".$branch_filter;
	$current_comments_label = sp__( "See previous years" );
}

if ( isset( $all_cattags ) ) {

	/**
	 * @todo add a filter that displays all responses
	 */
	foreach ( $all_cattags as $value ) {
		if ( isset( $_GET["c"] ) && $value == $_GET["c"] ) {
			$tag_class  = "ctag-on";
			$cat_filter = $value;
		} else {
			$tag_class = "";
		}
		$cat_filters .= " <a href='talkback.php?t=$comment_year&v=$branch_filter&c=$value' class='$tag_class'>$value</a>";
	}
}




/**
 * init Querier to pass to TalkbackService class
 * @var $db
 */
$db = new Querier();

/**
 * init TalkbackService
 * requires an instance of Querier to be passed to the class
 * @var $talkbackService
 */
$talkbackService = new TalkbackService($db);

/**
 * Get Active Comments and Pass off to if/else block for use with template
 * @var $comments_response
 */
$comments_response = $talkbackService->getComments($comment_year, $this_year, $branch_filter, $cat_tags);

// if talkback id is provided, return comments specific to the talkback instance
if (isset($_GET["talkback_id"])) {
	$_GET["talkback_id"] = scrubData($_GET["talkback_id"], "integer");
	$comments_response = $talkbackService->getCommentsWithTalkbackId($_GET["talkback_id"]);
}


/**
 * Set the $comments template var
 * @var $comments
 */
if(!empty($comments_response)) {
	$comments = $comments_response;
} else {
	$comments = sp__( "There are no comments just yet.  Be the first!" );
}




/**
 * init the $recaptcha_response var for use with the template after it's set in the if/else block
 * @var $recaptcha_response
 */
$recaptcha_response = "";

if ( isset( $_POST['the_suggestion'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' ) {

	// clean up post variables
	// 4.7.1: the forms call this field "name" (default theme) or "suggestion_email" (other themes), so the
	// address people typed was never used and every comment came from "Anonymous"
	$sp_tb_email = $_POST["email_suggestion"] ?? $_POST["suggestion_email"] ?? $_POST["name"] ?? null;
	if ( is_string( $sp_tb_email ) && trim( $sp_tb_email ) !== '' ) {
		$this_name = scrubData( trim( $sp_tb_email ) );
	} else {
		$this_name = $administrator_email;
	}

	if ( isset( $_POST["the_suggestion"] ) ) {
		$this_comment = scrubData( $_POST["the_suggestion"] );
	} else {
		$this_comment = "";
	}


	if( $this_name == $administrator_email) {
		$this_comment_from = "Anonymous";
	} else {
		$this_comment_from = $this_name;
	}

	/**
	 * TalkbackComment object
	 * @var $newComment
	 */
	$newComment = new TalkbackComment();
	$newComment->setQuestion( $this_comment );
	$newComment->setQFrom( $this_comment_from );
	$newComment->setDateSubmitted( $todaycomputer );
	$newComment->setDisplay( 'No' );
	$newComment->setTbtags( $branch_filter );
	$newComment->setAnswer( '' );

	/**
	 * create the html email template
	 * @var $tpl_name
	 * @var $tpl
	 * @var $html_message
	 */
	$tpl_name     = 'html_msg';
	$tpl          = new Template( __DIR__ . '/views/talkback' );
	$html_message = $tpl->render( $tpl_name, array(
		'this_name'    => $this_comment_from,
		'this_comment' => $this_comment,
		'datetime'     => date( 'D M j, Y, g:i a' )

	) );

	/**
	 * configure MailMessage
	 * @var $mailMessege
	 */
	$mailMessege = new MailMessage();
	// sent from the site's own address; the visitor's address goes in Reply-To (SPA-08)
	$mailMessege->setFromAddress( $administrator_email );
	$mailMessege->setFromLabel( 'SubjectsPlus TalkBack' );
	if ( $this_name !== $administrator_email ) {
		$mailMessege->setReplyToAddress( $this_name );
	}
	$mailMessege->setToAddress( $administrator_email );
	$mailMessege->setToAddressLabel( $talkback_to_address_label );
	$mailMessege->setSubject( $talkback_subject_line );
	$mailMessege->setMsgHTML( $html_message );


	/**
	 * configure Mailer and send email
	 * @var $mailer
	 */
	$mailer            = new Mailer( $mailMessege );
	$mailer->Host      = $email_host;
	$mailer->Port      = $email_port;
	$mailer->SMTPAuth  = $email_smtp_auth;
	$mailer->SMTPDebug = $email_smtp_debug;

	$msg = sp__( "New Comment via Talkback" ) . PHP_EOL;
	$msg .= "$this_comment" . PHP_EOL;
	$msg .= sp__( "From: " ) . $this_comment_from . PHP_EOL;
	$msg .= sp__( "Date submitted: " ) . date( 'D M j, Y, g:i a' ) . PHP_EOL;
	$msg .= sp__( "Tags: " ) . $set_filter . PHP_EOL;

	/**
	 * send comment to slack channel talkback
	 * @var $slackMsg
	 */
	$slackMsg = new SlackMessenger();
	$slackMsg->setChannel( $talkback_slack_channel );
	$slackMsg->setIcon( $talkback_slack_emoji );
	$slackMsg->setWebhookurl( $talkback_slack_webhook_url );
	$slackMsg->setMessage( $msg );


	// 4.8.6: Admin → Form Security (token, trap field, time, rate and link limits, challenge). Before, a request
	// without "recaptcha_response" skipped reCAPTCHA altogether.
	list( $sp_fg_verdict, $sp_fg_reason ) = \SubjectsPlus\Control\FormGuard::check( 'talkback', $_POST, (string) ( $_POST['the_suggestion'] ?? '' ) . ' ' . (string) $this_comment_from );
	if ( trim( (string) $this_comment ) === '' && $sp_fg_verdict !== 'refuse' ) {
		$sp_fg_verdict = 'refuse';
		$sp_fg_reason  = 'empty';
	}
	if ( $sp_fg_verdict === 'refuse' ) {
		$is_robot              = true;
		$insertCommentFeedback = '<p class="sp-alert sp-alert--danger" role="alert">' . htmlspecialchars( $sp_fg_reason === 'empty' ? sp__( 'Please write your question or comment.' ) : \SubjectsPlus\Control\FormGuard::message( $sp_fg_reason ), ENT_QUOTES, 'UTF-8' ) . '</p>';
	} elseif ( $sp_fg_verdict === 'hold' ) {
		// kept for staff under "Possible spam"; no email or Slack message, the visitor sees the usual thanks
		$is_robot = true;
		$newComment->setDisplay( 'Spam' );
		$talkbackService->insertComment( $newComment );
		$insertCommentFeedback = $insertCommentSuccessFeedback;
		$this_comment          = '';
		$this_name             = '';
	} else {
		$is_robot = false;
	}

	if($is_robot === false) {

		// insert the new comment into the db, send to email option, send to slack option, and provide user feedback
		if( $talkbackService->sendCommunications(true, $newComment, $talkback_use_email, $mailer, $talkback_use_slack, $slackMsg) ) {
			$insertCommentFeedback = $insertCommentSuccessFeedback;
			$this_comment          = ''; // 4.8.6: sent: an empty form again
			$this_name             = '';
		} else {
			$insertCommentFeedback = $insertCommentFeedbackFail;
		}
	}

}



/**
 * Include the header based on the theme used
 * @global $subjects_theme
 */
// Looks wrong but matches previous behavior.
include(theme_file("includes/header.php", $subjects_theme, $subjects_theme));


/**
 * Pass the template parameters to the public view template based on the theme used
 * @global $subjects_theme
 * @var $tpl_folder
 */
$tpl_folder = __DIR__ . '/views/talkback';

/**
 *
 * @var $tpl_name
 */
$tpl_name = 'public';

/**
 *
 * @var $tpl
 */
$tpl = new Template( $tpl_folder );
echo $tpl->render( $tpl_name, array(
	'asset_path'                  => $AssetPath,
	'page_title'                  => $page_title,
	'page_description'            => $page_description,
	'page_keywords'               => $page_keywords,
	'form_action'                 => $form_action,
	'tb_bonus_css'                => $tb_bonus_css,
	'comments'                    => $comments,
	'this_name'                   => $this_name,
	'this_comment'                => $this_comment,
	'talkback_show_headshot'      => $talkback_show_headshot,
	'cat_filters'                 => $cat_filters,
	'set_filter'                  => $set_filter,
	'comment_year'                => $comment_year,
	'comment_header'              => $comment_header,
	'current_comments_link'       => $current_comments_link,
	'current_comments_label'      => $current_comments_label,
	'insertCommentFeedback'       => $insertCommentFeedback,
	'form_guard'                  => \SubjectsPlus\Control\FormGuard::config( 'talkback' )['open'] ? \SubjectsPlus\Control\FormGuard::fields( 'talkback' ) : null,

));



/**
 * Include the footer based on the theme used
 * @global $subjects_theme
 */
// Looks wrong but matches previous behavior
include(theme_file("includes/footer.php", $subjects_theme, $subjects_theme));

