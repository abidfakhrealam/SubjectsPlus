<?php

/**
 *   @file guide_bits.php
 *   @brief Inserting elements via .load
 *
 *   @author adarby
 *   @date
 *   @todo
 */

use SubjectsPlus\Control\Mailer;
use SubjectsPlus\Control\MailMessage;
use SubjectsPlus\Control\Querier;

    
$subsubcat = "";
$subcat = "records";
$page_title = "Guide Bits include";
$header = "noshow";


include("../../includes/header.php");

// Connect to database


//print_r($_POST);

switch ($_REQUEST["type"]) {

    case "add_item":

        $item_name = scrubData($_POST["our_item_text"]);
        $item_id = scrubData($_POST["our_item_id"], 'integer');

        echo "
        <div style=\"margin-bottom: 10px !important;padding: 5px !important;\">
		<div class=\"selected_item\">
			<input name=\"staff_id[]\" value=\"$item_id\" type=\"hidden\" />
			<i class=\"fa fa-bars\" aria-hidden=\"true\"></i>
			$item_name<br />
		</div>
		<div class=\"selected_item_options\">
            <i class=\"fa fa-times delete_item delete_staff pointer\"  alt=\"delete\" title=\"remove\"></i>
		</div>
        </div>";

        break;
    case "add_parent":

        $item_name = scrubData($_POST["our_item_text"]);
        $item_id = scrubData($_POST["our_item_id"], 'integer');

        echo "
    <div class=\"selected_item_wrapper\">
        <div class=\"selected_item\">
            <input name=\"parent_id[]\" value=\"$item_id\" type=\"hidden\" />
            $item_name<br />
        </div>
        <div class=\"selected_item_options\">
            <i class=\"fa fa-times delete_item pointer\" alt=\"delete\" title=\"remove\"></i>
        </div>
    </div>";

    break;

    case "add_department":

        $item_name = scrubData($_POST["our_item_text"]);
        $item_id = scrubData($_POST["our_item_id"], 'integer');

        echo "
    <div class=\"selected_item_wrapper\">
        <div class=\"selected_item\">
            <input name=\"parent_id[]\" value=\"$item_id\" type=\"hidden\" />
            $item_name<br />
        </div>
        <div class=\"selected_item_options\">
            <i class=\"fa fa-times delete_item pointer\" alt=\"delete\" title=\"remove\"></i>
        </div>
    </div>";

        break;        
    case "add_discipline":
        $item_name = scrubData($_POST["our_item_text"]);
        $item_id = scrubData($_POST["our_item_id"], 'integer');

        echo "
    <div class=\"selected_item_wrapper\">
        <div class=\"selected_item\">
            <input name=\"discipline_id[]\" value=\"$item_id\" type=\"hidden\" />
            $item_name<br />
        </div>
        <div class=\"selected_item_options\">
            <i class=\"fa fa-times delete_item pointer\" alt=\"delete\" title=\"remove\"></i>
        </div>
    </div>";

        break;
    case "test_shortform":

        if ($_GET["subject_id"] == "") {
            // INSERT
            $qcheck = "SELECT shortform FROM subject WHERE shortform = " . $db->quote(scrubData($_GET["value"])); // was quoted twice (SQL error)
        } else {
            // UPDATE
            $qcheck = "SELECT shortform FROM subject WHERE shortform = " . $db->quote(scrubData($_GET["value"])) . " AND subject_id != " . (int) $_GET["subject_id"];
        }

        //print $qcheck;
        $rcheck = $db->query($qcheck);

        if (count($rcheck) == 0) {
            echo "ok";
        } else {
            echo "dupe";
        }
        break;
    case "email_link_report":
        // SP-SEC-005: any records user could send any text, from the administrator address, to
        // the owners of any guide. Now POST only, plain text, and only for guides you can edit.
        if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'POST' ) {
            sp_deny( 405, 'Method not allowed.' );
        }
        $sp_lr_db  = new Querier;
        $sp_lr_st  = $sp_lr_db->getConnection()->prepare( "SELECT subject_id FROM subject WHERE shortform = ?" );
        $sp_lr_st->execute( array( (string) ( $_POST["shortform"] ?? '' ) ) );
        $sp_lr_sid = (int) $sp_lr_st->fetchColumn();
        if ( $sp_lr_sid < 1 || ! \SubjectsPlus\Control\Guide\GuideAccess::canEdit( $sp_lr_sid ) ) {
            sp_deny( 403, 'You can only send link reports for guides you edit.' );
        }
        $message_body = nl2br( sp_h( trim( preg_replace( '/[ \t]+/', ' ', strip_tags( str_ireplace( array( '</tr>', '<br>', '<br />' ), "\n", stripslashes( (string) ( $_POST["linkresults"] ?? '' ) ) ) ) ) ) ) );
        $mail_to = '';
        $subject_line = _("LinkChecker Results for ") . preg_replace('/[\r\n]+/', ' ', (string) ($_POST["shortform"] ?? ''));

        if ($_POST["sendto"] == "send_report2all") {
            $q = "SELECT subject, email
                FROM subject s, staff_subject ss, staff st
                WHERE s.subject_id = ss.subject_id
                AND ss.staff_id = st.staff_id
                AND s.shortform = " . ( new Querier )->quote( (string) ( $_POST["shortform"] ?? '' ) );
            //print $q;

            $db = new Querier;
            $r = $db->query($q);

            foreach ($r as $row) {

                $mail_to .= $row[1] . ",";
            }

            $mail_to = trim($mail_to, ',');
        } else {
            $mail_to = $_SESSION["email"];
        }

        print "Sending mail to: " . sp_h( $mail_to );
        //print_r($_POST);

        $sp_mail_ok = sp_send_mail($administrator_email, $mail_to, $subject_line, $message_body);
        break;
    case "delete_file":
        // SP-SEC-001: the folder and file name came straight from the request and were passed to
        // unlink(), so any staff member with the records permission could delete any file the web
        // server can write (including config.php). Now: POST only, folder/name validated, the
        // resolved path must stay inside assets/users/<folder>/, and non-admins only touch their own folder.
        if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'POST' ) {
            sp_deny( 405, 'Method not allowed.' );
        }
        $sp_is_admin = ! empty( $_SESSION['admin'] );
        $sp_own      = sp_user_folder_name( $_SESSION['email'] ?? '' );
        $sp_target   = sp_resolve_user_file( dirname( __DIR__, 3 ) . '/assets/users', (string) ( $_POST['folder_hint'] ?? '' ),
                                             (string) ( $_POST['path'] ?? '' ), $sp_is_admin, $sp_own );
        if ( $sp_target === null ) {
            http_response_code( 403 );
            print _( "That file cannot be deleted." );
            break;
        }
        // 4.8: the file goes to the recycle bin (Admin → Recycle Bin) and can be restored from there;
        // only when the bin is not available (database update not applied) is it deleted at once
        $sp_rel  = basename( dirname( $sp_target ) ) . '/' . basename( $sp_target );
        $sp_item = \SubjectsPlus\Core\RecycleSnapshot::captureUpload( $sp_target, basename( dirname( $sp_target ) ), basename( $sp_target ) );
        if ( $sp_item ) {
            if ( class_exists( '\\SubjectsPlus\\Control\\AuditLog' ) ) {
                \SubjectsPlus\Control\AuditLog::add( 'file.delete', 'file', $sp_rel, 'Moved a staff upload to the recycle bin' );
            }
            print sp_h( sp__( 'Moved to the Recycle Bin. You can restore it from there.' ) );
        } elseif ( ! \SubjectsPlus\Core\RecycleSnapshot::available() && @unlink( $sp_target ) ) {
            if ( class_exists( '\\SubjectsPlus\\Control\\AuditLog' ) ) {
                \SubjectsPlus\Control\AuditLog::add( 'file.delete', 'file', $sp_rel, 'Deleted a staff upload' );
            }
            print _( "Deleted." );
        } else {
            http_response_code( 500 );
            print _( "The file could not be deleted." );
        }
        break;
}
?>
