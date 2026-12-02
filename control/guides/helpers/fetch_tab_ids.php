<?php
/**
 * Created by PhpStorm.
 * User: cbrownroberts
 * Date: 9/1/16
 * Time: 10:27 AM
 */

require_once("../../includes/autoloader.php");
require_once("../../includes/config.php");
require_once( __DIR__ . "/../../includes/staff_only.php" ); // staff only

use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\Guide\TabData;

header('Content-Type: application/json');
// only people who may edit this guide (4.8; it answered for any guide)
\SubjectsPlus\Control\Guide\GuideAccess::requireGuide( (int) ( $_GET['subject_id'] ?? 0 ), true );


$db = new Querier;

$tabs = new TabData($db);
$tabs->fetchTabIdsBySubjectId($_GET['subject_id']);


echo $tabs->toJSON();