<?php

/**
 *   @file guide_data.php
 *   @brief Manages some CRUDdy stuff.  Called by guide.js and guide.php.
 *
 *   @author adarby
 *   @date Dec 2012
 */
use SubjectsPlus\Control\Querier;

$subcat = "guides";
$header = "noshow"; // authentication only

include("../../includes/header.php");

$location = "";
$is_sidebar = "";
$our_subject_id = "";

//print_r($_POST);

///////////////////////////
// Determine Column (main or sidebar)
// * establishes differently sized input and textareas
///////////////////////////

if (isset($_REQUEST["to"])) {
    $location = $_REQUEST["to"];
    $is_sidebar = strpos($_REQUEST["to"], "sidebar");
}

if (isset($_REQUEST["this_subject_id"])) {
  $our_subject_id = $_REQUEST["this_subject_id"];
}



if ($is_sidebar !== false) {
    $cols = 30;
    $rows = 4;
    $title_input_size = "";
} else {
    $cols = 50;
    $rows = 4;
    $title_input_size = "";
}



/////////////////////////
// Per-guide permissions (4.7.1): the guide being edited, and every guide the box is placed on
/////////////////////////
use SubjectsPlus\Control\Guide\GuideAccess;
if ($our_subject_id !== "") {
    GuideAccess::requireGuide((int) $our_subject_id);
}
switch ($_POST["flag"] ?? "") {
    case "update":
    case "settings":
        GuideAccess::requireAll(GuideAccess::guidesForPluslet((int) ($_POST["update_id"] ?? 0)));
        break;
    case "delete":
        GuideAccess::requireGuide((int) ($_POST["subject_id"] ?? 0));
        GuideAccess::requireAll(GuideAccess::guidesForPluslet((int) ($_POST["delete_id"] ?? 0)));
        break;
}

// keep the guide's original in its version history before its first change (4.8)
if (in_array($_POST["flag"] ?? "", array("update", "settings", "insert", "delete"), true)) {
    foreach (array_unique(array_filter(array((int) $our_subject_id, (int) ($_POST["subject_id"] ?? 0), (int) ($_POST["this_subject_id"] ?? 0)))) as $sp_versioned_guide) {
        \SubjectsPlus\Core\GuideVersions::baseline($sp_versioned_guide);
    }
}

/////////////////////////
// Route Request
/////////////////////////

switch ($_POST["flag"]) {
    case "drop":

        // post[from] could be: pluslet-cloneid-1481
        $box_type = explode("-", (string) $_POST["from"]);

        // New or Clone or Special?
        // TODO special type
        if ($box_type[1] == "cloneid") {
            $isclone = 1;
            $our_type = $_POST["item_type"];
            $our_id = $box_type[2];
            //print "Okay, it's a clone! <p>";
        } else {
            $isclone = 0;
            $our_type = $box_type[2];
            $our_id = "";
        }

        $obj = "SubjectsPlus\Control\Pluslet_" . preg_replace("/[^A-Za-z0-9]/", "", (string) $our_type); // a class name, never a path
        //global $obj;
        $record = new $obj($our_id, "", $our_subject_id, $isclone);
        print $record->output("edit", "admin");


        break;
    case "modify":

        $obj = "SubjectsPlus\Control\Pluslet_" . preg_replace("/[^A-Za-z0-9]/", "", (string) ($_POST["type"] ?? ""));
        //global $obj;
        $record = new $obj($_POST["edit"], "", $our_subject_id);
        print $record->output("edit", "admin");

        return;
        break;

    case "insert":
        //print "<p>now we're doing an insert, sez guide_data.php";
        // if it's a clone, note that
        $this_id = modifyDB("", "insert");


        if ($this_id) {
            $obj = "SubjectsPlus\Control\Pluslet_" . preg_replace("/[^A-Za-z0-9]/", "", (string) ($_POST["item_type"] ?? ""));
            //print "obj = $obj<p>";
            //global $obj;
            $record = new $obj($this_id, "", $our_subject_id);

            print $record->output("view", "admin");
        } else {
            print "<p>data2.php says there was a problem</p>";
        }

        break;

    case "update":
        //print "<p>now we're doing an update, sez data2.php";
        // find out if this is a clone or not

        $this_id = modifyDB($_POST["update_id"], "update");

        $obj = "SubjectsPlus\Control\Pluslet_" . preg_replace("/[^A-Za-z0-9]/", "", (string) ($_POST["item_type"] ?? ""));
        //global $obj;
        $record = new $obj($_POST["update_id"], "", $our_subject_id);
        print $record->output("view", "admin");

        break;

    case "settings":
    	$this_id = modifyDB($_POST["update_id"], "settings");

    	$obj = "SubjectsPlus\Control\Pluslet_" . preg_replace("/[^A-Za-z0-9]/", "", (string) ($_POST["item_type"] ?? ""));
    	//global $obj;
    	$record = new $obj($_POST["update_id"], "", $our_subject_id);
    	print $record->output("view", "admin");

    	break;

    case "delete":
    	$db = new Querier();

        $delete_id = scrubData($_POST["delete_id"], "int");
        $subject_id = scrubData($_POST["subject_id"], "int");

        // keep the box in the recycle bin with its place in the guide (4.8)
        $place = $db->query("SELECT p.title, t.label AS tab_label, t.tab_index, sec.section_index, ps.pcolumn, s.subject AS guide_name
            FROM pluslet p JOIN pluslet_section ps ON ps.pluslet_id = p.pluslet_id JOIN section sec ON sec.section_id = ps.section_id
            JOIN tab t ON t.tab_id = sec.tab_id JOIN subject s ON s.subject_id = t.subject_id
            WHERE p.pluslet_id = " . (int) $delete_id . " AND s.subject_id = " . (int) $subject_id . " AND p.type != 'Special' LIMIT 1");
        $recycled = null;
        if (is_array($place) && !empty($place[0])) {
            $recycled = \SubjectsPlus\Core\RecycleSnapshot::capture('box', (int) $delete_id, trim(strip_tags(html_entity_decode((string) $place[0]['title'], ENT_QUOTES, 'UTF-8'))), array(
                'subject_id' => (int) $subject_id, 'guide' => (string) $place[0]['guide_name'], 'tab' => (string) $place[0]['tab_label'],
                'tab_index' => (int) $place[0]['tab_index'], 'section_index' => (int) $place[0]['section_index'], 'pcolumn' => (int) $place[0]['pcolumn'],
            ));
        }
        $q = "DELETE FROM `pluslet` where pluslet_id = '$delete_id' AND type != 'Special'";
        $r = $db->exec($q);
        \SubjectsPlus\Core\RecycleSnapshot::confirm($recycled);

    	//added by dgonzalez because if pluslet is special, no deletetion so need to manually delete relationship
    	if( $r === 0 ) // exec() returns a row count (count() of an int is a TypeError on PHP 8)
    	{
    		$q2 = "DELETE ps FROM `pluslet_section` ps
    				INNER JOIN section sec
    				ON ps.section_id = sec.section_id
    				INNER JOIN tab t
    				ON sec.tab_id = t.tab_id
    				INNER JOIN subject s
    				ON t.subject_id = s.subject_id
    				WHERE ps.pluslet_id = " . (int) $delete_id . " AND s.subject_id = " . (int) $subject_id;

    		$r2 = $db->exec($q2);
    	}

    	//removed by david because new db referential integrity does this automatically
    /*    
    $q2 = "DELETE FROM `pluslet_subject` where pluslet_id = '$delete_id' AND subject_id = '$subject_id'";
        $r2 = $db->query($q2);
*/      
  //print $q2;

        print !empty($recycled) && \SubjectsPlus\Core\RecycleSnapshot::kept($recycled)
            ? _("<div class=\"feedback\" style=\"display: block;\">Box moved to the Recycle Bin</div>")
            : _("<div class=\"feedback\" style=\"display: block;\">Box Removed</div>");
        break;
}

/////////////////
// modifyDB
//////////////////

function modifyDB($id, $type) {
    $db = new Querier;
   /*  print "<pre>";
      print_r($_POST);
      print "</pre>"; */
    // Uses the data from the POST vars to update
    $pluslet_title = isset($_POST["pluslet_title"]) ? $_POST["pluslet_title"] : '';
    $pluslet_body = isset($_POST["pluslet_body"])? $_POST["pluslet_body"] : '';
    $pluslet_type = isset($_POST["item_type"]) ? $_POST["item_type"] : '';
    $pluslet_extra = isset($_POST["special"]) ? $_POST["special"] : '';
    // box settings are flags / a style name: never pasted into SQL as sent (they were)
    $pluslet_hide_titlebar = (int) ($_POST["boxsetting_hide_titlebar"] ?? 0);
    $pluslet_collapse_body = (int) ($_POST["boxsetting_collapse_titlebar"] ?? 0);
    $pluslet_favorite_box = (int) ($_POST["favorite_box"] ?? 0);
    $pluslet_target_blank_links = (int) ($_POST['boxsetting_target_blank_links'] ?? 0);


    if (isset($_POST["boxsetting_titlebar_styling"])) {

        $pluslet_titlebar_styling = preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $_POST["boxsetting_titlebar_styling"]);

    } else {

        $pluslet_titlebar_styling = null;
    }

    // If clone isn't set, set to 0
    if (isset($_POST["clone"])) {
        $pluslet_clone = $_POST["clone"];
    } else {
        $pluslet_clone = 0;
    }
    // let's not have those errant slashes
    $pluslet_title = stripcslashes($pluslet_title);
    $pluslet_body = stripslashes((string) $pluslet_body);
    $pluslet_body = sp_sanitize_staff_html($pluslet_body); // only when $sp_sanitize_staff_html is on and the editor is not an administrator
    $pluslet_extra = stripslashes((string) $pluslet_extra);
    switch ($type) {
        case "insert":
            $q = sprintf("INSERT INTO pluslet (title, body, type, clone, extra, hide_titlebar, collapse_body, titlebar_styling, favorite_box, target_blank_links) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", $db->quote($pluslet_title), $db->quote($pluslet_body), $db->quote($pluslet_type), $db->quote($pluslet_clone), $db->quote($pluslet_extra), $db->quote($pluslet_hide_titlebar), $db->quote($pluslet_collapse_body), $db->quote($pluslet_titlebar_styling), $db->quote($pluslet_favorite_box), $db->quote($pluslet_target_blank_links));
            $db = new Querier;
            $r = $db->exec($q);
            if ($r) {
                               $id = $db->last_id();

            	            } else {
                print "<p>There was a problem with your insert:</p>";
                print "<p>$q</p>";

                                $id = false;
            }
            break;
        case "update":
            // update pluslet table
            //print "$pluslet_extra";
            //$q = sprintf("UPDATE pluslet set title = '%s', body = '%s', type = '%s', extra = '%s' WHERE pluslet_id = '$id'", $db->quote($pluslet_title), $db->quote($pluslet_body), $db->quote($pluslet_type), $db->quote($pluslet_clone), $pluslet_extra);
            $q = "UPDATE pluslet SET
                title=" . $db->quote($pluslet_title) . ",
                body=" . $db->quote($pluslet_body) . ",
                type=" . $db->quote($pluslet_type) . ",
                extra=" . $db->quote($pluslet_extra) . ",
                hide_titlebar  = '$pluslet_hide_titlebar',
                collapse_body = '$pluslet_collapse_body',
                titlebar_styling = '$pluslet_titlebar_styling',
                favorite_box = '$pluslet_favorite_box',
                target_blank_links = '$pluslet_target_blank_links'
                WHERE pluslet_id = " . (int) $id;
            $r = $db->exec($q);
            //print $q;
            if ($r === FALSE) {
                print "<p>There was a problem with your insert:</p>";
                print "<p>$q</p>";
                $id = false;
            }
            break;
        case "settings":
        	// update pluslet table for only settings
        	$q = "UPDATE pluslet SET
                hide_titlebar  = '$pluslet_hide_titlebar',
                collapse_body = '$pluslet_collapse_body',
                titlebar_styling = '$pluslet_titlebar_styling',
                favorite_box = '$pluslet_favorite_box',
                target_blank_links = '$pluslet_target_blank_links'
                WHERE pluslet_id = " . (int) $id;
        	$r = $db->exec($q);
        	//print $q;
        	if ($r === FALSE) {
        		print "<p>There was a problem with your insert:</p>";
        		print "<p>$q</p>";
        		$id = false;
        	}
        	break;
        case "delete":
            $q = "DELETE FROM pluslets WHERE pluslet_id = '$id'";
            $r = $db->query($q);
            break;
    }
    return $id;
}
