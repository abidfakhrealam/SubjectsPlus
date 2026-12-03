<?php
/**
 *   @file manage.php
 *   @brief Deal with files and records stored in SP
 *
 *   @author adarby, rgilmour
 *   @date april 2011; updated mar 2013--removed staff_pluslet table functionality, thus we can delete this table.
 */

use SubjectsPlus\Control\Querier;


$subsubcat = "";
$subcat = "guides";
$page_title = "Manage Files, Record Associations, etc.";

include("../includes/header.php");

//init
$all_guides = "";

//////////
// File mgr
// not ready yet; so all commented out
// with a lot of files in fckuserfiles, php timed out
///////////////


$ignoreMe = array("headshot.jpg"); // files we don't care about
//this users
$this_user = explode("@", (string) $_SESSION["email"]);
/*
  // Collect the filenames from the following two locations and their subdirectories
  $fckuserfilesPath = "../../assets/fckuserfiles";
  $spuserfilesPath = "../../assets/users";
  $fckFiles = listdir($fckuserfilesPath);
  $userFiles = listdir($spuserfilesPath);
  $files = array_merge($fckFiles, $userFiles);
 */


// admin can add parameter to see all
//change dgonzalez v2.0 to use getAssestPath function (dynamic)
// SP-SEC-002: ?view= was appended to the path unchecked (directory listing outside assets/users).
// Admins may list everything or one staff folder; everyone else only their own folder.
$sp_own_folder = sp_user_folder_name( $_SESSION["email"] ?? '' );
$sp_view       = (string) ( $_GET["view"] ?? '' );
if ( ! empty( $_SESSION["admin"] ) && $sp_view === "all" ) {
    $userPath = getAssetPath() . "users";
} elseif ( ! empty( $_SESSION["admin"] ) && preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $sp_view ) && strpos( $sp_view, '..' ) === false ) {
    $userPath = getAssetPath() . "users" . DIRECTORY_SEPARATOR . "_" . $sp_view;
} else {
    $userPath = getAssetPath() . "users" . DIRECTORY_SEPARATOR . ( $sp_own_folder !== '' ? $sp_own_folder : '_' );
}
if ( ! is_dir( $userPath ) ) {
    $userPath = '';
}

// Collect the filenames from the following two locations and their subdirectories
// SP-SEC-003: the shell_exec("find " . $path) branch was removed (shell command built from a path).
$userFiles = $userPath !== '' ? listdir($userPath) : array();

$querier = new Querier;

$file_list = "<table width=\"98%\" class=\"striper\">
    <tr>
    <th>" . _("File") . "</th>
    <th>" . _("Size") . "</th>
    <th>" . _("Owner") . "</th>
    <th>" . _("Guides") . "</th>
    <th>" . _("Delete") . "</th>
    </tr>";

if ($userFiles) {
    $rowcount = 1;
    foreach ($userFiles as $f) {
        $nameParts = array_reverse(preg_split("/[\/\\\\]/", $f));

        $shortName = $nameParts[0];
        $nu = explode( DIRECTORY_SEPARATOR . "assets" . DIRECTORY_SEPARATOR . "users", $f);
        //print "<p>" . $nu[1];
        $location_hint = $nameParts[1];
        $linky = $UserPath . $nu[1];

        if (!in_array($shortName, $ignoreMe) && $shortName[0] !== '.') { // can we ignore it? (dotfiles such as .gitkeep / .htaccess are never listed)
            $fileInfo = stat($f);
            $fileSizeKb = number_format($fileInfo['size'] / 1000, 0);

/*
            $findOwnersQuery = "SELECT s.fname, s.lname
                        FROM pluslet p, pluslet_staff ps, staff s
                        WHERE
                        p.pluslet_id = ps.pluslet_id AND
                        s.staff_id = ps.staff_id AND
                        p.body LIKE '%" . $shortName . "%'";
            print $findOwnersQuery;

            $findOwnerResult = $querier->query($findOwnersQuery);
            $owner = $findOwnerResult[0]['fname'] . " " . $findOwnerResult[0]['lname'];

            $findGuidesQuery = "SELECT s.subject, s.subject_id
                        FROM pluslet p, pluslet_subject ps, subject s
                        WHERE
                        p.pluslet_id = ps.pluslet_id AND
                        s.subject_id = ps.subject_id AND
                        p.body LIKE '%" . $location_hint . "/" . $shortName . "%'";

            //print $findGuidesQuery;
            $findGuidesResult = $querier->query($findGuidesQuery);
            $guides = array(); // for the list of guides in which the file appears

            if ($findGuidesResult) {
                foreach ($findGuidesResult as $row) {
                    $guideName = $row['subject'];
                    $guideId = $row['subject_id'];
                    $guides["$guideId"] = $guideName;
                }
            }
*/
        	$db = new Querier();


            $findGuidesQuery = "
				SELECT st.fname, st.lname, s.subject, s.subject_id
				FROM pluslet p INNER JOIN pluslet_section ps
				ON p.pluslet_id = ps.pluslet_id
				INNER JOIN section sec
				ON ps.section_id = sec.section_id
				INNER JOIN tab t
				ON sec.tab_id = t.tab_id
				INNER JOIN subject s
				ON t.subject_id = s.subject_id
				INNER JOIN staff_subject ss
				ON s.subject_id = ss.subject_id
				INNER JOIN staff st
				ON ss.staff_id = st.staff_id
				WHERE p.body LIKE " . $db->quote('%' . $location_hint . "/" .$shortName. '%') . "
                OR p.body LIKE " . $db->quote('%' . $location_hint . trim( " \\ " ) . $shortName. '%') . "
                OR p.body LIKE " . $db->quote('%' . $location_hint . trim( " \\ " ) . "image" . trim( " \\ " ) . $shortName. '%') . "
                OR p.body LIKE " . $db->quote('%' . $location_hint . "/image/" . $shortName. '%');

            $findGuidesResult = $querier->query($findGuidesQuery);
            $guides = array(); // for the list of guides in which the file appears

            if ($findGuidesResult) {

                foreach ($findGuidesResult as $row) {
                    $owner = $row['fname'] . " " . $row['lname'];
                    $guideName = $row['subject'];
                    $guideId = $row['subject_id'];
                    $guides["$guideId"] = $guideName;
                }
            }else
            {
            	$owner = '';
            }

            if (empty($guides)) { // the file is an orphan--flag it!
                $tr = "<tr class=\"zebra oddrow\" id=\"item-$rowcount\">";
            } else {
                $tr = "<tr class=\"zebra\" id=\"item-$rowcount\">";
            }

            $file_list .= $tr . "<td><a class=\"showmedium\" href=\"" . sp_h($linky) . "\">" . sp_h($shortName) . "</a></td><td>$fileSizeKb kb</td><td>" . sp_h($owner) . "</td><td>";

            foreach ($guides as $gid => $full) {
                $file_list .= "<a href='" . $CpanelPath . "guides/guide.php?subject_id=" . (int) $gid . "'>" . sp_h($full) . "</a><br />";
            }

            $file_list .= "</td>
            <td><a id=\"delete-$rowcount\" href=\"#\" role=\"button\" aria-label=\"" . sp_h(_("Delete") . " " . $shortName) . "\" data-folder=\"" . sp_h($location_hint) . "\" data-file=\"" . sp_h($shortName) . "\" name=\"file-$rowcount\"><i class=\"fa fa-trash fa-lg\" alt=\"" . _("Delete Item") . "\"></i></a></td></tr>";
        }
        $rowcount++;
    }
} else {
    $file_list .="<tr><td colspan=\"5\">" . _("No files found.") . "</td></tr>";
}
$file_list .= '</table>';



///////////
// Record mgr
/////////////

$subs_option_boxes = getSubBoxes("", "", 1);

$dropdown_intro_text = _("Please check with the guide's owner before modifying");

$all_guides .= "
<form method=\"get\" action=\"manage_items.php\" name=\"form\">
<label for=\"sp-manage-guide\">" . _("Guide") . "</label><br>
<select name=\"subject_id\" id=\"sp-manage-guide\" size=\"1\">
<option value=\"\">" . _("-- Choose Guide --") . "</option>
$subs_option_boxes
</select>
<br /><br />
<input type=\"submit\" name=\"submit\" value=\"" . _("Submit") . "\" />
</form>";

$manage_all_box = "<p>" . _("Use this to organize which items are associated with a record, and thus displayed in 'All Items by Source' box.") . "</p>
$all_guides
<br />
<p><i class=\"fa fa-pencil fa-lg\" alt=\"" . _("Edit icon") . "\"></i> " . _("Note: You can also do this in a guide, by clicking on the pencil icon for an 'All Items by Source' box.") . "</p>
<div id=\"test_url\"></div>";

// Uploads Box //
$uploads_box = "<p>" . _("Highlighted items are not used in any guide.") . " " . _("Deleted files go to the Recycle Bin, where they can be restored.") . "</p><p id=\"sp-upload-status\" class=\"sp-meta\" role=\"status\"></p>";

// Allow admin to see all
if ( isset( $_SESSION["admin"] ) && $_SESSION["admin"] == 1 ) {
    $uploads_box .= "<p>" . _("Admin Tip: add ?view=all to this page's URL to see all users' items.") . "</p>";
}

$uploads_box .= "<br />$file_list";

// Print out //

print "
<div class=\"pure-g\">
  <div class=\"pure-u-1-2\">  
  ";

makePluslet(_("Manage your Uploads"), $uploads_box, "no_overflow");

print "</div>"; // close pure-u-
print "<div class=\"pure-u-1-2\">";

makePluslet(_("Manage All Items by Source"), $manage_all_box, "no_overflow");

print "</div>"; // close pure-u-
print "</div>"; // close pure

include("../includes/footer.php");

////////////////////
// functions used in the non-find option
///////////////////
// two functions from http://php.net/manual/en/function.readdir.php
// used for recursively reading directories
function listdir($dir='.') {
    if (!is_dir($dir)) {
        return false;
    }

    $files = array();
    listdiraux($dir, $files);

    return $files;
}

function listdiraux($dir, &$files) {
    $handle = opendir($dir);
    while (($file = readdir($handle)) !== false) {
        if ($file == '.' || $file == '..') {
            continue;
        }
        $filepath = $dir == '.' ? $file : $dir . '/' . $file;
        if (is_link($filepath))
            continue;
        if (is_file($filepath))
            $files[] = $filepath;
        else if (is_dir($filepath))
            listdiraux($filepath, $files);
    }
    closedir($handle);
}

// end functions
?>
<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript">

    $(function (){

        ///////////////////////

        $(document).on('click', '#submit', function() {

            // generate new url
            // http://www.ithacalibrary.com/research/delish_feed.php?label=Art%20History:%20New%20Books%202010-2011&tag=arthis1011,arthis1011plus&notes=yes&num=1
            var url_start = '<?php print $DelishPath; ?>';
            var label = $('#del_label').val();
            var tag = $('#del_tag').val();
            var folder = $('#del_folder').val();
            var notes = $('#del_notes').val();
            var completed_url = url_start + "?folder=' + folder";

            if (tag.length != 0) {
                completed_url += '&tag=' + tag;
            }
            if (label.length != 0) {
                completed_url += '&label=' + label;
            }

            if (notes == 'yes') {
                completed_url += '&notes=yes';
            } else {
                completed_url += '&notes=no';
            }

            var final_string = '<a target="_blank" href="' + completed_url + '">' + completed_url + '</a>';
            $('#test_url').html(final_string);

            return false;
        });


        // Delete an upload: confirm in a row under it; the file goes to the Recycle Bin (4.8)
        $(document).on('click', 'a[id^=delete-]', function (event) {
            event.preventDefault();
            var id = $(this).attr('id').split('-')[1];
            var name = $(this).attr('data-file');
            $('#confirm-' + id).remove();
            var row = $('<tr class="sp-confirm-row" id="confirm-' + id + '"><td colspan="5"></td></tr>');
            row.find('td').append($('<span>').text(<?php echo json_encode( sp__( 'Move this file to the Recycle Bin?' ) ); ?> + ' ' + name + ' '))
                .append($('<button type="button" class="sp-btn" data-yes>').attr('data-id', id).text(<?php echo json_encode( sp__( 'Move to Recycle Bin' ) ); ?>))
                .append(' ')
                .append($('<button type="button" class="sp-btn sp-btn--secondary" data-no>').text(<?php echo json_encode( sp__( 'Cancel' ) ); ?>));
            $('#item-' + id).after(row);
            row.find('[data-yes]').trigger('focus');
        });

        $(document).on('click', '.sp-confirm-row [data-yes]', function () {
            var id = $(this).attr('data-id');
            var link = $('#delete-' + id);
            var status = $('#sp-upload-status');
            $.post('helpers/guide_bits.php', { type: 'delete_file', path: link.attr('data-file'), folder_hint: link.attr('data-folder') })
                .done(function (msg) {
                    $('#confirm-' + id).remove();
                    $('#item-' + id).remove();
                    status.html($('<span>').text($('<div>').html(msg).text() + ' ')).append($('<a href="../admin/recycle_bin.php">').text(<?php echo json_encode( sp__( 'Open the Recycle Bin' ) ); ?>));
                })
                .fail(function (x) {
                    $('#confirm-' + id).remove();
                    status.text($('<div>').html(x.responseText || '').text() || <?php echo json_encode( sp__( 'The file could not be deleted.' ) ); ?>);
                    link.trigger('focus');
                });
        });

        $(document).on('click', '.sp-confirm-row [data-no]', function () {
            var id = $(this).closest('tr').attr('id').split('-')[1];
            $(this).closest('tr').remove();
            $('#delete-' + id).trigger('focus');
        });
    });


</script>
