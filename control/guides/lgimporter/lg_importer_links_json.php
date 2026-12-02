<?php  
/**
 *   @file import_libguides_links.php
 *   @brief This send the libguides importer an id, imports those links into the database, and gives a JSON response indicating sucess or failure, along with more detailed results.
 *   @author little9 (Jamie Little)
 *   @date June 2014
 */

header("Content-Type: application/json; charset=UTF-8");

include('../../includes/autoloader.php');
include('../../includes/config.php');
include('../../includes/functions.php');
require_once( __DIR__ . "/../../includes/staff_only.php" ); // staff only
sp_require_role( 'records' ); // same permission as the importer page (subcat "guides"); was any signed-in staff


use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\LGImport;
use SubjectsPlus\Control\Logger;
use SubjectsPlus\Control\Import\LinkRewriter;

$db = new Querier;
$log = new Logger;
$cm = sp_apply_filters( 'lgimport.link_rewriter', new \SubjectsPlus\Control\Import\NullLinkRewriter() ); // institution-specific link rules come from plugins

if ( ( $sp_lg_missing = LGImport::missingMessage() ) !== '' ) { // 4.7.1: friendly answer instead of HTTP 500
	echo json_encode( array( 'error' => $sp_lg_missing ) );
	exit;
}
$libguides_importer = new LGImport('libguides.xml',$log,$db,$cm);


// Set the guide id 
$libguides_importer->setGuideID($_GET['libguide']);


// Load all the links from the XML
$libguides_links = $libguides_importer->loadLibGuidesLinksXML();

echo $libguides_links;











