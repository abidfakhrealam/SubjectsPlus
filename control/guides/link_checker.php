<?php
/**
 *   @file link_checker.php
 *   @brief check links in a given guide
 *
 *   @author rgilmour, gspomer, dgonzalez
 *   @date Apr 2013
 */

use SubjectsPlus\Control\LinkChecker;

/**
 * The link checker needs PHP's cURL extension. Without it the page used to stop after the header
 * (an uncaught exception: a blank page when PHP errors are not displayed).
 */
function sp_link_checker_or_notice() {
	try {
		return new LinkChecker( (string) ( $GLOBALS['proxyURL'] ?? '' ) );
	} catch ( \Throwable $e ) {
		error_log( 'SubjectsPlus link checker: ' . $e->getMessage() );
		echo '<div class="sp-page"><div class="sp-notice sp-notice--error" role="alert"><p><strong>'
			. sp_h( sp__( 'The link checker cannot run on this server.' ) ) . '</strong></p><p>'
			. ( function_exists( 'curl_init' )
				? sp_h( sp__( 'It stopped with an error; details are in the web server error log.' ) )
				: sp_h( sp__( 'It needs the PHP cURL extension, which is not enabled. Ask your server administrator to enable it (php.ini: extension=curl, then restart the web server). Admin → System Health lists the missing extensions.' ) ) )
			. '</p></div></div>';
		return null;
	}
}
    
//set up variable whether to include head nav or not
if( isset($_GET['wintype']) && $_GET['wintype'] == 'pop') $no_header = "yes"; //if popup, do not display header

//depending on type, show and run link checker form
if( isset($_GET['type']) && strtolower( $_GET['type'] ) == 'records' )
{
	//set header variables and include header file
	$subcat = "records";
	$page_title = "Records Link Checker";
	$use_jquery = array("ui_styles");
	include("../includes/header.php");

	//create new link checker object (4.8: explain instead of a blank page when it cannot run)
	$lobjLinkChecker = sp_link_checker_or_notice();
	if ( ! $lobjLinkChecker ) { include( '../includes/footer.php' ); exit; }

	$lobjLinkChecker->displayHTMLForm('record');
	if(isset($_POST['LinkCheckRecords']))
	{
		$lobjLinkChecker->checkRecordsLinks();
	}

}else
{
	//set header variables and include header file
	$subcat = "guides";
	$page_title = "Guide Link Checker";
	$use_jquery = array("ui_styles");
	include("../includes/header.php");

	//create new link checker object (4.8: explain instead of a blank page when it cannot run)
	$lobjLinkChecker = sp_link_checker_or_notice();
	if ( ! $lobjLinkChecker ) { include( '../includes/footer.php' ); exit; }

	$lobjLinkChecker->displayHTMLForm('subject');
	if(isset($_POST['subject_id']))
	{
		$lobjLinkChecker->checkSubjectLinks($_POST['subject_id']);
	}

}

include('../includes/footer.php'); ?>