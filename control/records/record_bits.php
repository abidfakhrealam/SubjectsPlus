<?php

/**
 *   @file record_bits.php
 *   @brief Inserting elements via .load into record.php
 *
 *   @author adarby
 *   @date
 *   @todo scrub post vars
 */
$subsubcat = "";
$subcat = "records";
$page_title = "AZRecord Bits include";
$header = "noshow";

use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\DBConnector;
use SubjectsPlus\Control\Dropdown;
use SubjectsPlus\Control\Record;
use SubjectsPlus\Control\LinkChecker;
use SubjectsPlus\Control\Mailer;
use SubjectsPlus\Control\MailMessage;

include("../includes/header.php");

// Connect to database


//print_r($_POST);

switch ($_POST["type"]) {
    case "location":

        $record = new Record();
        $record->buildLocation();

        break;
    case "add_subject":

        $subject_name = sp_h(Truncate($_POST["our_sub_text"] ?? '', 25, ''));
        $source_name = sp_h(Truncate($_POST["our_source_text"] ?? '', 15, ''));

        echo "<div class=\"selected_item_wrapper\"><div class=\"selected_item\" id=\"root-" . (int) ($_POST["our_source_id"] ?? 0) . "\"><input type=\"hidden\" name=\"rank[]\" value=\"0\" /><input name=\"dbbysub_active[]\" value=\"1\" type=\"hidden\"/><input type=\"hidden\" name=\"subject[]\" value=\"" . (int) ($_POST["our_sub_id"] ?? 0) . "\" /><input type=\"hidden\" id=\"hidden_source-" . (int) ($_POST["our_sub_id"] ?? 0) . "-" . (int) ($_POST["our_source_id"] ?? 0) . "\" name=\"source[]\" value=\"" . (int) ($_POST["our_source_id"] ?? 0) . "\" />" . $subject_name . "<span class=\"small_extra\"> " . $source_name . " </span><br />
        <textarea class=\"desc_override desc-area\" name=\"description_override[]\" rows=\"4\" cols=\"35\"></textarea></div>
        <div class=\"selected_item_options\"><i class=\"fa fa-lg fa-trash delete_sub clickable\" alt=\"" . _("remove subject") . "\" title=\"" . _("remove subject") . "\"></i>
        <i class=\"fa fa-book fa-lg\"></i>
        <i class=\"fa fa-lg fa-file-text-o source_override clickable\" id=\"source_override-" . (int) ($_POST["our_sub_id"] ?? 0) . "-" . (int) ($_POST["our_source_id"] ?? 0) . "\"></i> </div></div>";

        break;
    case "source_override":

        // load list of sources
        $querierSource = new Querier();
        $qSource = "select source_id, source from source order by source";
        $defsourceArray = $querierSource->query($qSource);

        $sourceMe = new Dropdown("source_override[]", $defsourceArray, $_POST["our_source_id"]);
        $source_string = $sourceMe->display();

        echo "<span class=\"record-source-override\">" . _("Source Override") . "<br />$source_string <img src=\"$IconPath/list-add.png\" class=\"add_source\" id=\"add_source_id-" . (int) ($_POST["our_subject_id"] ?? 0) . "-" . (int) ($_POST["our_source_id"] ?? 0) . "\" alt=\"" . _("add source override") . "\" title=\"" . _("add source override") . "\" border=\"0\">
        <i class=\"fa fa-times clickable cancel_add_source\" id=\"cancel_add_source_id-" . (int) ($_POST["our_subject_id"] ?? 0) . "-" . (int) ($_POST["our_source_id"] ?? 0) . "\" alt=\"" . _("never mind") . "\" title=\"" . _("never mind") . "\" border=\"0\"></i></span>";

        break;
    case "new_record_label":
        switch ($_POST["format_type_id"]) {
            case 1:
                $label_text = _("Location (Enter URL)");
                break;
            case 2:
                $label_text = _("Location (Enter Call Number)");
                break;
            case 3:
                $label_text = _("Location (Enter Persistent Catalog URL--include http://)");
                break;
        }

        print $label_text;
        break;
    case "check_title":

        break;
    case "check_url":

        // check link
    	if( isset($_POST['useProxy']) && $_POST['useProxy'] == 'TRUE' )
    		$lobjLinkChecker = new LinkChecker($proxyURL, 5, FALSE);
    	else
    		$lobjLinkChecker = new LinkChecker('', 5, FALSE);

    	$lobjError = $lobjLinkChecker->checkUrl($_REQUEST["checkurl"]);

        if ($lobjError['message'] == "") {
            $feedback = _("This URL looks OK to me");
            print "<i class=\"fa fa-check fa-2x\" alt=\"check url\" border=\"0\" id=\"check_url\" alt=\"$feedback\" title=\"$feedback\" ></i> ";
        } else {
            $feedback = _("This URL looks dodgy; better check it");
            print "<i class=\"fa fa-exclamation-triangle fa-2x alert-colour\" alt=\"check url\" border=\"0\" id=\"check_url\" alt=\"$feedback\" title=\"$feedback\" /></i> ";
        }

        break;
    case "recommend_delete":
        $del_record = $CpanelPath . "records/record.php?record_id=" . (int) ($_POST["our_id"] ?? 0);
        $message_body = "<p>" . _("The following record is recommended for delete") . ":</p>
            <p><a href=\"$del_record\">$del_record</a></p>";
        $sp_mail_ok = sp_send_mail($_SESSION['email'], $administrator_email, _("SubjectsPlus: AZRecord Delete Recommendation"), $message_body);
        echo $sp_mail_ok ? "<div class=\"rec_delete_confirm\">" . _("Delete request sent to ") . htmlspecialchars($administrator_email) . "</div>" : "<div class=\"rec_delete_confirm\">" . _("The email could not be sent. Please tell an administrator.") . "</div>";
        break;
}
?>