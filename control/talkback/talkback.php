<?php
/**
 *   @file talkback.php
 *   @brief Answer/edit a talkback submission
 *
 *   @author adarby
 *   @date Jan 2011
 * 	  @todo Add a delete button if a) it's one of the creators, or b) it's the admin
 */

use SubjectsPlus\Control\Talkback;

$subcat = "talkback";
$page_title = "Manage TalkBack";

// Suppress header if it is to be shown in colorbox or popup window
if ( isset( $_REQUEST["wintype"] ) && $_REQUEST["wintype"] == "pop") {
    $no_header = "yes";
}

// init
$feedback = "";
$no_form = "";

include("../includes/header.php");


// Test our record_id, if it exists; must be integer

$raw_id = $_POST["talkback_id"] ?? $_GET["talkback_id"] ?? null;
$check_id = is_scalar($raw_id) && filter_var((string) $raw_id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) !== false;
if ($check_id == TRUE) {
    $ok_record_id = (int) $raw_id;
} else {
    $ok_record_id = "";
}

// Deletion must never be triggered by a link or cross-origin request.
if (isset($_GET["delete_record"])) {
    sp_deny(405, 'Use POST to delete a TalkBack record.');
}
if (isset($_POST["delete_record"])) {
    sp_require_same_origin();
    // make sure there's a record_id

    if ($ok_record_id != "") {
        // do the delete
        $record = new Talkback($ok_record_id, "delete");
        $record->deleteRecord();
        //$record->deBug();
        // Show feedback
        $feedback = $record->getMessage();
        // don't display the form again
        $no_form = TRUE;
    } else {
        $feedback = "There is no record by that ID.";
    }
}

if (isset($_POST["submit_record"])) {
    sp_require_same_origin();

    // Submit form

    $record = new Talkback($_POST["talkback_id"], "post");

    //////////////////////////////////
    // Is this an Insert or an update?
    //////////////////////////////////

    if ($_POST["talkback_id"] == "") {
        $record->insertRecord();
        $ok_record_id = $record->getRecordId();
    } else {
        $record->updateRecord();
    }

    // Show feedback
    $feedback = $record->getMessage();
    // See all the queries?
    //$record->deBug();
}

$record = new Talkback($ok_record_id);

// show feedback if it isn't already set
if (!$feedback) {
    $feedback = $record->getMessage();
}

if (isset($_GET["wintype"]) && $_GET["wintype"]  == "pop") {
    print "<div id=\"maincontent\">";
} else {
  $_GET["wintype"] = "";
}

echo feedBack($feedback);

/////////////////////////
// SHOW FORM
// If the form isn't suppressed, output it.  It will be blank if there's no id
/////////////////////////

if (!$no_form) {
    $record->outputForm($_GET["wintype"]);
}

//$record->deBug();

include("../includes/footer.php");
?>

<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript">

    $(function (){
        ///////////////
        /* tags     */
        ///////////////

        $(document).on('click', "span[class*=ctag-]", function() {

            var all_tags = "";

            // change to other class
            if ($(this).attr("class") == "ctag-off") {
                $(this).attr("class", "ctag-on");
            } else {
                $(this).attr("class", "ctag-off");
            }

            // determine the new selected items
            $(this).parent().find(".ctag-on").each(function(i) {
                var this_ctag = $(this).text();
                all_tags = all_tags + this_ctag + "|";
               

            });
            // strip off final pipe (|)
            all_tags = all_tags.replace( /[|]$/, "" );
            // set new value to hidden form field
        	
            $('.cattag-data').val(all_tags);


        });

        ////////////////
        // Check Submit
        // When the form has been submitted, check required fields
        ////////////////

        $("#new_record").submit( function () {

            // If a required field is empty, set zonk to 1, and change the bg colour
            // of the offending field
            var alerter = 0;

            $("*[class*=required_field]").each(function() {
                // get contents of string, trim off whitespace
                var our_contents = $(this).val();
                var our_contents  = jQuery.trim(our_contents );

                if (our_contents  == '') {
                    $(this).attr("style", "background-color:#FFDFDF");
                    alerter = 1;
                } else {
                    $(this).attr("style", "background-color:none");
                }

                return alerter;

            });



            if (alerter == 1) {
                alert("<?php print _("You must complete all required form fields."); ?>");
                return false;
            }

        });

        //////////////////
        // Make sure that delete was intentional
        //////////////////
        $(document).on('click', '.delete_button', function(event) {

            $(this).after('<div class="rec_delete_confirm"><?php print $rusure; ?>  <a id="confirm-yes-<?php print $ok_record_id; ?>"><?php print $textyes; ?></a> | <a id="confirm-no"><?php print $textno; ?></a></div>');

            return false;
        });


        $(document).on('click', 'a[id*=confirm-yes]', function(event) {
            var this_record_id = $(this).attr("id").split("-");
            // see if we're in a popup window, and tweak string accordingly
            var pop_status = <?php print sp_js( ( $_REQUEST["wintype"] ?? "" ) === "pop" ? "pop" : "" ); ?>;

            // deleting is a POST with the session token (GET is refused, see the top of this file)
            var form = $('<form method="post"></form>').attr('action', 'talkback.php' + (pop_status ? '?wintype=' + pop_status : ''));
            form.append($('<input type="hidden" name="talkback_id">').val(this_record_id[2]));
            form.append($('<input type="hidden" name="delete_record" value="1">'));
            form.append($('<input type="hidden" name="sp_csrf">').val(<?php print sp_js( sp_csrf_token() ); ?>));
            $('body').append(form);
            form.trigger('submit');

            return false;

        });

        $(document).on('click', 'a[id*=confirm-no]', function(event) {

            $(this).parent().remove();

            return false;
        });


    });


</script>
