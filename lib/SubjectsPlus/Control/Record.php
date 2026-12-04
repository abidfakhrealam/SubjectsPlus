<?php
   namespace SubjectsPlus\Control;
/**
 *   @file sp_Record
 *   @brief manage records
 *
 *   @author agdarby, rgilmour
 *   @date Nov 2010
 *   @todo better blunDer interaction, better message, maybe hide the blunder errors until the end
 */

use SubjectsPlus\Control\Querier;

#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Record {

	private $_record_id;
	private $_prefix;
	private $_title;
	private $_alternate_title;
	private $_description;
  private $_internal_notes; /* added v 4.1 */
	private $_location_id;
	/** @var int|string the record (title) id posted by the editor */
	private $_title_id;
	/** @var int|null the location the A–Z list links to (4.8.6); null: not in the form */
	private $_primary_location = null;
	private $_location;
	private $_call_number;
	private $_format;
	private $_access_restrictions;
	private $_display_note;
	private $_eres_display;
	private $_ctags;
  private $_record_status; /* added v 4.1 */
	private $_vendor = null; /* added v 4.7.1: Vendor / Publisher (null = not posted, leave unchanged) */
	private $_subject;
	private $_rank;
	private $_source;
	private $_description_override;
	private $_subject_count;
	private $_subjects;
	private $_az_display;
	private $_def_source;
	private $_note;
	private $_message;
	private $_locations;
	private $_helpguide;
    private $_dbbysub_active;
	public $_debug;

	public function __construct($record_id="", $flag="") {

		if ($flag == "" && $record_id == "") {
			$flag = "empty";
		}

		switch ($flag) {
			case "empty":
        // don't set anything; this will create an empty record
			break;
			case "post":
        // prepare record for insertion or update
        // data stored in title table
  			$this->_title_id = $_POST["title_id"];
  			$this->_prefix = $_POST["prefix"];
  			$this->_title = $_POST["title"];
  			$this->_alternate_title = $_POST["alternate_title"];
  			$this->_description = $_POST["description"];
        $this->_internal_notes = $_POST["internal_notes"];
        $this->_vendor = isset($_POST["vendor"]) && is_string($_POST["vendor"]) ? $_POST["vendor"] : null;
        $this->_primary_location = isset($_POST["primary_location_id"]) && is_scalar($_POST["primary_location_id"]) ? (int) $_POST["primary_location_id"] : null; // 4.8.6

        // data stored in location table
        $this->_location_id = $_POST["location_id"]; // array
        $this->_location = $_POST["location"]; // array
        $this->_call_number = $_POST["call_number"]; // array, will be stored in location field
        $this->_format = $_POST["format"]; // array INT
        $this->_access_restrictions = $_POST["access_restrictions"]; // array
        $this->_display_note = $_POST["display_note"]; // array
        $this->_eres_display = $_POST["eres_display"]; // array
        $this->_ctags = $_POST["ctags"]; // array
        $this->_helpguide = $_POST["helpguide"] ?? array(); // array (absent for staff without eresource_mgr)
        $this->_record_status = isset($_POST["record_status"]) ? $_POST['record_status'] : "Active";
        // data stored in rank table
        $this->_subject = $_POST["subject"]; // array
        $this->_rank = $_POST["rank"]; // array
        $this->_source = $_POST["source"]; // array
        $this->_description_override = $_POST["description_override"]; // array
        $this->_dbbysub_active = $_POST["dbbysub_active"]; // array

        $this->_subject_count = count($this->_subject); // # of items in above arrays

        break;
        case "delete":
        // kind of redundant, but just set up to delete appropriate tables?
        // title_id only needed?
        $this->_record_id = $record_id;

        break;
        default:
        $this->_record_id = $record_id;

        /////////////
        // Get title table info (title, description)
        /////////////
        $querier = new Querier();
        $q1 = "select title_id, pre, title, alternate_title, description, internal_notes from title where title_id = " . $this->_record_id;
        $titleArray = $querier->query($q1);

        $this->_debug .= "<p>Title query: $q1";
        // Test if these exist, otherwise go to plan B
        if ($titleArray == FALSE) {
        	$this->_message = "There is no active record with that ID.  Why not create a new one?";
        } else {
        	$this->_prefix = $titleArray[0]["pre"];
        	$this->_title = $titleArray[0]["title"];
        	$this->_alternate_title = $titleArray[0]["alternate_title"];
        	$this->_description = $titleArray[0]["description"];
          $this->_internal_notes = $titleArray[0]["internal_notes"];
          $this->_vendor = RecordVendor::get($this->_record_id);
        }

        ///////////////////
        // Query Rank table
        // used to get our set of subjects
        // ////////////////

        $querier2 = new Querier();
        $q2 = "select `rank`, `rank`.subject_id, title_id, so.source_id, rank_id, description_override, subject, source, dbbysub_active
        FROM `rank`, subject, source so
        WHERE `rank`.subject_id = subject.subject_id
        AND `rank`.source_id = so.source_id
        AND dbbysub_active = 1
        AND title_id = " . $this->_record_id . "
        ORDER BY subject";

        $this->_subjects = $querier2->query($q2);

        $this->_debug .= "<p>Rank query: $q2";

        /////////////
        // Locations
        /////////////

        $querier3 = new Querier();
        $q3 = "SELECT l.location_id, format, call_number, location, access_restrictions, eres_display, display_note, ctags, helpguide, record_status" . (RecordSettings::ready() ? ", eres_display_saved" : "") . " FROM location_title lt, location l WHERE lt.location_id = l.location_id AND lt.title_id = " . (int) $this->_record_id;
        //print $q3;
        $this->_locations = $querier3->query($q3);

        $this->_debug .= "<p>Location query: $q3";

        /////////////
        // Default Source
        /////////////

        $querier4 = new Querier();
        $q4 = "SELECT `rank`.source_id, source.source, count(`rank`.source_id) as counter
        FROM `rank`, source
        WHERE `rank`.source_id = source.source_id
        AND title_id = " . (int) $this->_record_id . "
        GROUP BY `rank`.source_id, source.source
        ORDER BY counter DESC, source ASC
        LIMIT 0, 1";
        $this->_def_source = $querier4->query($q4);

        $this->_debug .= "<p>Source query: $q4";

        break;
     }
  }

    /** Stored values are HTML-cleaned (entities encoded): decode once, then escape for an attribute. */
    private static function attr($v) {
        return sp_h(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Vendor / Publisher input (with the names already in use as suggestions). */
    private function vendorField() {
        if (!RecordVendor::ready()) {
            return '';
        }
        $opts = '';
        foreach (RecordVendor::allVendors() as $v) {
            $opts .= '<option value="' . sp_h($v) . '">';
        }
        return '<label for="record_vendor">' . _("Vendor / Publisher") . '</label>
  	<input type="text" name="vendor" id="record_vendor" class="pure-input-1" maxlength="255" list="record_vendor_list" value="' . self::attr($this->_vendor) . '" />
  	<datalist id="record_vendor_list">' . $opts . '</datalist>';
    }

    public function outputForm($wintype="") {

  	global $wysiwyg_desc;
  	global $IconPath;

  	$action = htmlentities($_SERVER['PHP_SELF']) . "?record_id=" . $this->_record_id;

  	if ($wintype != "") {
  		$action .= "&wintype=pop";
  	}

    // set up
    print "<div class=\"pure-g\">";

  	echo "
  	<form action=\"" . $action . "\" method=\"post\" id=\"new_record\" accept-charset=\"UTF-8\" enctype=\"multipart/form-data\" class=\"pure-form pure-form-stacked\">
  	<input type=\"hidden\" name=\"title_id\" value=\"" . $this->_record_id . "\" />
  	<div class=\"pure-u-1-3\">
  	<div class=\"pluslet\">
    <div class=\"titlebar\">
      <div class=\"titlebar_text\">" . _("Record") . " (ID " . $this->_record_id . ")</div>
      <div class=\"titlebar_options\"></div>
    </div>
    <div class=\"pluslet_body\">
        <label for=\"prefix\">" . _("Prefix") . "</label>
      	<input type=\"text\" name=\"prefix\" id=\"prefix\" class=\"pure-input-1-4\" value=\"" . self::attr($this->_prefix) . "\" />

        <label for=\"record_title\">" . _("Record Title") . "</label>
        <input type=\"text\" name=\"title\" id=\"record_title\" class=\"pure-input-1 required_field\" value=\"" . self::attr($this->_title) . "\" />

  	<label for=\"alternate_record_title\">" . _("Alternate Title") . "</label>
  	<input type=\"text\" name=\"alternate_title\" id=\"alternate_record_title\" class=\"pure-input-1\" value=\"" . self::attr($this->_alternate_title) . "\" />
" . $this->vendorField() . "

  	<label for=\"description\">" . _("Description") . "</label>

  	";

	if ($wysiwyg_desc == 1) {
		echo \SubjectsPlus\Core\Editor::render('description', (string) $this->_description, 'basic', array('label' => _("Description"), 'height' => 200));
	} else {
		echo "<textarea name=\"description\" id=\"description\" rows=\"4\" cols=\"70\">" . sp_h(stripslashes((string) $this->_description)) . "</textarea>";
	}

    print "<label for=\"internal_notes\">" . _("Internal Notes") . "</label>

    ";

    if ($wysiwyg_desc == 1) {
      echo \SubjectsPlus\Core\Editor::render('internal_notes', (string) $this->_internal_notes, 'basic', array('label' => _("Internal Notes"), 'height' => 120));
    } else {
      echo "<textarea name=\"internal_notes\" id=\"internal_notes\" rows=\"4\" cols=\"70\">" . sp_h(stripslashes((string) $this->_internal_notes)) . "</textarea>";
    }

	echo "</div></div>"; // end pluslet_body, end pluslet
  print "</div>"; // end 1/3 grid
  print "<div class=\"pure-u-1-3\">";

  // Loop through locations
	self::buildLocation();


	$add_loc = "<div class=\"add_location\"><button alt=\"add new location\"  class=\"pure-button pure-button-success\" border=\"0\" /> Add another location</div>";

  print $add_loc;

  // 4.8.6: with more than one location, choose the one the A–Z list and record.php?id= open; the others are listed as
  // "Also available" on the Databases page and the record's details page
  print $this->primaryLocationBox();

	echo "</div>
	<!-- right hand column -->";
  print "<div class=\"pure-u-1-3\">";


	$content = "
	<input type=\"submit\" name=\"submit_record\" class=\"pure-button pure-button-primary\" value=\"" . _("Save Record Now") . "\" />";
    // if it's not a new record, and we're authorized, show delete button
	if ($this->_record_id != "") {
		if (isset($_SESSION["eresource_mgr"]) && $_SESSION["eresource_mgr"] == "1") {
			$content .= " <input type=\"submit\" name=\"delete_record\" class=\"pure-button delete_button pure-button-warning\" value=\"" . _("Move to Recycle Bin") . "\" />";
		} else {
			$content .= " <input type=\"submit\" name=\"recommend_delete\" class=\"pure-button pure-button-warning\" value=\"" . _("Recommend Delete") . "\" />";
		}
	}
    // get edit history
	$last_mod = _("Last modified: ") . lastModded("record", $this->_record_id);
	$title = "<div id=\"last_edited\">$last_mod</div>";

  makePluslet($title, $content, "no_overflow");

    // workflow and custom fields
    if (RecordSettings::ready()) {
        $this->outputWorkflowBox();
        $fieldsHtml = RecordFields::formHtml($this->_record_id);
        if ($fieldsHtml !== '') {
            makePluslet("<i class=\"fa fa-list-alt\"></i> " . _("Additional details"), $fieldsHtml, "no_overflow sp-custom-fields");
        }
    }

    /////////////////
    // Default Source
    /////////////////

	$querierSource = new Querier();
	$qSource = "select source_id, source from source order by source";
	$defsourceArray = $querierSource->query($qSource);
  // let's not have an undefined offset
  if (!isset($this->_def_source[0][0])) {
    $this->_def_source[0][0] = "1"; // this sets it to the first type, which is by default Journals/Magazines
  }


	$sourceMe = new Dropdown("default_source_id", $defsourceArray, $this->_def_source[0][0]);
	$source_string = $sourceMe->display();

	echo "<div class=\"pluslet\">
    <div class=\"titlebar\">
      <div class=\"titlebar_text\"><i class=\"fa fa-book\"></i> " . _("Default Source Type") . "</div>
      <div class=\"titlebar_options\"></div>
    </div>
    <div class=\"pluslet_body\">

	$source_string
	</div></div>"; // end pluslet_body, end pluslet

    /////////////////
    // Subjects
    /////////////////

	$subject_list = "";

	if ($this->_subjects == FALSE) {
      // No results
		$subject_list = "";
	} else {
      // loop through results
		foreach ($this->_subjects as $value) {

			$subject_list .= self::outputSubject($value);
		}
	}

	if (isset($_SESSION["eresource_mgr"]) && $_SESSION["eresource_mgr"] == "1") {
		$all_string = getSubBoxes('', 50, "all");
		$subject_string = getSubBoxes('', 50, "subject");

		echo "
		<div class=\"pluslet no_overflow\">
		  <div class=\"titlebar\">
			<div class=\"titlebar_text\">" . _("Subjects") . "</div>
			<div class=\"titlebar_options\"></div>
		  </div>
		  <div class=\"pluslet_body\">
		  
		  <!-- ctags for subjects by type -->
		  <div id=\"ctags_selection\" align=\"left\" style=\"margin-top: 2%; margin-bottom: 2%;\">
		  	<span id=\"subject_tag\" class=\"toggle-on\">DB by Subject</span>
		  	<span id=\"all_tag\" class=\"toggle-off\">All</span>
		  </div>

		  <select id=\"select_subject\" name=\"subject_id[]\" aria-label=\"" . sp_h(_("Add a subject")) . "\"><option value=\"\">" . _("-- Select Subject--") . "</option>
		  $subject_string
		  </select>
		  <div id=\"subject_list\">$subject_list</div> <!-- subjects inserted here -->
		  </div>
		  </div>
		  <script nonce=\"{$GLOBALS['sp_csp_nonce']}\" type=\"text/javascript\">
			$(document).ready(function() {
				$('#all_tag').click(function() {
					$('#select_subject').empty().append('<option value=\"\">" . _("-- Select --") . "</option>" .  str_replace("'", "\\'", $all_string) . "');
					$('#select_subject').val('').change();
					$('#all_tag').attr('class', 'toggle-on');
					$('#subject_tag').attr('class', 'toggle-off');
				});

				$('#subject_tag').click(function() {
					$('#select_subject').empty().append('<option value=\"\">" . _("-- Select Subject--") . "</option>" .  str_replace("'", "\\'", $subject_string) . "');	
					$('#select_subject').val('').change();
					$('#all_tag').attr('class', 'toggle-off');
					$('#subject_tag').attr('class', 'toggle-on');
				});

			});
		  </script>
		 
		  ";
	} else {
		$subject_string = getSubBoxes('', 50);
		echo "
		<div class=\"pluslet no_overflow\">
		  <div class=\"titlebar\">
			<div class=\"titlebar_text\">" . _("Subjects") . "</div>
			<div class=\"titlebar_options\"></div>
		  </div>
		  <div class=\"pluslet_body\">
		  
		  <select id=\"select_subject\" name=\"subject_id[]\" aria-label=\"" . sp_h(_("Add a subject")) . "\"><option value=\"\">" . _("-- Select --") . "</option>
		  $subject_string
		  </select>
		  <div id=\"subject_list\">$subject_list</div> <!-- subjects inserted here -->
		  </div>
		  </div>";
	}

// 	echo "
//   <div class=\"pluslet no_overflow\">
//     <div class=\"titlebar\">
//       <div class=\"titlebar_text\">" . _("Subjects") . "</div>
//       <div class=\"titlebar_options\"></div>
//     </div>
//     <div class=\"pluslet_body\">
	
// 	<select id=\"select_subject\" name=\"subject_id[]\" aria-label=\"" . sp_h(_("Add a subject")) . "\"><option value=\"\">" . _("-- Select --") . "</option>
// 	$subject_string
// 	</select>
// 	<div id=\"subject_list\">$subject_list</div> <!-- subjects inserted here -->
// 	</div>
// 	</div>";

  	$this->outputRelatedPluslets();
  	print "</div></form>";
    // the Workflow box's buttons submit this separate form (forms cannot be nested)
    if (RecordSettings::ready() && $this->_record_id != "") {
        print "<form id=\"sp-wf-form\" method=\"post\" action=\"workflow.php\"></form>";
    }
}

    /** "Main link" chooser (4.8.6): shown when the record has two or more saved locations. */
    private function primaryLocationBox() {
        if ( ! Schema::hasColumn( 'title', 'primary_location_id' ) || ! is_array( $this->_locations ) || count( $this->_locations ) < 2 ) {
            return '';
        }
        $db  = ( new Querier() )->getConnection();
        $st  = $db->prepare( 'SELECT primary_location_id FROM title WHERE title_id = ?' );
        $st->execute( array( (int) $this->_record_id ) );
        $cur = (int) $st->fetchColumn();
        $h   = function ( $v ) { return htmlspecialchars( html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES, 'UTF-8' ); };
        $out = '<div class="pluslet"><div class="titlebar"><div class="titlebar_text">' . _( 'Main link' ) . '</div></div><div class="pluslet_body">'
            . '<label for="primary_location_id">' . _( 'The location the A–Z list opens' ) . '</label><select name="primary_location_id" id="primary_location_id">'
            . '<option value="0">' . _( '(the first location shown on the A–Z list)' ) . '</option>';
        foreach ( $this->_locations as $l ) {
            $label = trim( (string) ( $l['location'] !== '' ? $l['location'] : $l['call_number'] ) );
            $out  .= '<option value="' . (int) $l['location_id'] . '"' . ( (int) $l['location_id'] === $cur ? ' selected' : '' ) . '>' . $h( mb_strimwidth( $label, 0, 70, '…' ) ) . ( $l['eres_display'] === 'Y' ? '' : ' ' . _( '(not on the A–Z list)' ) ) . '</option>';
        }

        return $out . '</select><p class="smaller">' . _( 'The other locations are listed under “Also available” on the Databases page. Save the record to choose a location you have just added.' ) . '</p></div></div>';
    }

    public function buildLocation() {

  global $record_status;

	$this->_boxcount = 1;

    ///////////////
    // Location > Format
    ///////////////

	// values managed in Admin > Record Settings (active ones, in the chosen order)
	$formatArray = RecordSettings::formats();

    ////////////////
    // Location Restrictions
    ////////////////

	$restrictionsArray = RecordSettings::restrictions();

    // Test if these exist, otherwise go to plan B
	if ($this->_locations == FALSE) {
      // no location
      // create format box for later
		$formatMe = new Dropdown("format[]", $formatArray);
		$this->_formats = $formatMe->display();

      // create restrictions box for later
		$restrictMe = new Dropdown("access_restrictions[]", $restrictionsArray);
		$this->_restrictions = $restrictMe->display();

      // create status box for later (new records get the "new records" status)
        $this->_record_status = self::statusWidget(RecordSettings::initialStatus());

		$new_loc = self::outputLocation();
	} else {

		foreach ($this->_locations as $value) {
        //print "<pre>";print_r($value);print "</pre>";
// SELECT l.location_id, format, call_number, location, access_restrictions, eres_display, display_note, ctags
        // FROM location_title lt, location l
        // WHERE lt.location_id = l.location_id AND lt.title_id = " . $this->_record_id;
        /////////////////
        // Hidden location id
        ///////////////////

			$this->_location_id = $value[0];

        /////////////////
        // Location > Url (or call number)
        /////////////////

			$this->_location = $value["location"];

        // create format box
			$formatMe = new Dropdown("format[]", RecordSettings::formats(false, $value["format"]), $value["format"]);
			$this->_formats = $formatMe->display();

			$this->_format = $value["format"];

        // create restrictions box
			$restrictMe = new Dropdown("access_restrictions[]", RecordSettings::restrictions(false, $value["access_restrictions"]), $value["access_restrictions"]);
			$this->_restrictions = $restrictMe->display();

        // create status box; array comes from config.php
      $this->_record_status = self::statusWidget((string) $value["record_status"]);

        ///////////////
        // Display Note
        ///////////////

			$this->_note = $value["display_note"];
			$this->_display_note = $value["display_note"];

        ///////////////
        // A-Z List
        ///////////////

			$this->_az_display = (isset($value["eres_display_saved"]) && $value["eres_display_saved"] === "Y") ? "Y" : $value["eres_display"]; // intended A-Z setting

        ///////////////
        // Secret? call number
        ///////////////

			$this->_call_number = $value["call_number"];

        //////////////
        // Ctags
        //////////////

			$this->_ctags = $value["ctags"];

        //////////////
        // Help Guide
        //////////////

			$this->_helpguide = $value["helpguide"];

			$new_loc = self::outputLocation();

			$this->_boxcount++;

      } // End location inner loop
    } // End location test outer loop
 }

    /**
     * the Workflow box on the record page — current status, the actions this person may take,
     * trial dates, the original request and the history.
     */
    private function outputWorkflowBox() {
        $h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
        $badge = function ($name) use ($h) {
            $s = RecordSettings::status((string) $name);
            $c = $s ? $s['color'] : '#777777';
            return "<span class=\"wf-badge\" style=\"background:" . $h($c) . ";color:" . sp_brand_on(sp_brand_color($c) ?: '#777777') . "\">" . $h($name) . "</span>";
        };
        if (empty($_SESSION['sp_wf_record_csrf'])) {
            $_SESSION['sp_wf_record_csrf'] = bin2hex(random_bytes(32));
        }
        $out = "";
        $isNew = ($this->_record_id == "");
        $current = $isNew ? RecordSettings::initialStatus() : (string) Workflow::currentStatus($this->_record_id);
        $st = RecordSettings::status($current);
        $out .= "<p>" . _("Status") . ": " . $badge($current !== '' ? $current : _("(none)"))
            . ($st && !(int) $st['is_public'] ? " <small>" . _("not shown to the public") . "</small>" : "") . "</p>";
        if (!$isNew && $st && !(int) $st['is_public']) {
            $out .= "<p><small>" . _("If “A-Z DB List” is switched on, the record appears in the A–Z list once it reaches a public status.") . "</small></p>";
        }
        if ($st && $st['description'] !== '') {
            $out .= "<p><small>" . $h($st['description']) . "</small></p>";
        }

        if (!$isNew) {
            $actions = Workflow::allowedActions($current);
            $out .= "<input type=\"hidden\" name=\"csrf\" value=\"" . $h($_SESSION['sp_wf_record_csrf']) . "\" form=\"sp-wf-form\">"
                . "<input type=\"hidden\" name=\"title_id\" value=\"" . (int) $this->_record_id . "\" form=\"sp-wf-form\">";
            if (Workflow::enforced()) {
                if ($actions) {
                    $out .= "<label for=\"wf_comment\">" . _("Comment (optional unless marked *)") . "</label>"
                        . "<textarea id=\"wf_comment\" name=\"comment\" rows=\"2\" class=\"pure-input-1\" form=\"sp-wf-form\"></textarea><p class=\"wf-actions\">";
                    foreach ($actions as $a) {
                        $out .= "<button type=\"submit\" form=\"sp-wf-form\" name=\"transition\" value=\"" . (int) $a['transition_id'] . "\" class=\"pure-button wf-action\""
                            . " style=\"border-left:5px solid " . $h($a['color']) . "\"" . ($a['require_comment'] ? " data-need-comment=\"1\"" : "") . ">"
                            . $h($a['label']) . ($a['require_comment'] ? " *" : "") . "</button> ";
                    }
                    $out .= "</p><p><small>" . _("Save your other changes first — these buttons only change the status.") . "</small></p>";
                } else {
                    $out .= "<p><small>" . _("You cannot change this record's status. An e-resource manager or approver can.") . "</small></p>";
                }
            }
        } else {
            $out .= "<p><small>" . _("New records start with this status.") . "</small></p>";
        }

        // trial dates (used by date rules)
        $ts = $te = "";
        if (!$isNew) {
            $ts = (string) Workflow::recordDate($this->_record_id, 'trial_start');
            $te = (string) Workflow::recordDate($this->_record_id, 'trial_end');
        }
        $out .= "<div class=\"pure-g\"><div class=\"pure-u-1-2\"><label for=\"wf_trial_start\">" . _("Trial start") . "</label><input type=\"date\" id=\"wf_trial_start\" name=\"wf_trial_start\" value=\"" . $h($ts) . "\"></div>"
            . "<div class=\"pure-u-1-2\"><label for=\"wf_trial_end\">" . _("Trial end") . "</label><input type=\"date\" id=\"wf_trial_end\" name=\"wf_trial_end\" value=\"" . $h($te) . "\"></div></div>"
            . "<input type=\"hidden\" name=\"wf_trial_posted\" value=\"1\">";

        if (!$isNew) {
            $req = Workflow::requestFor($this->_record_id);
            if ($req) {
                $out .= "<div class=\"wf-request\"><strong>" . _("Requested by") . ":</strong> " . $h($req['name']) . " &lt;<a href=\"mailto:" . $h($req['email']) . "\">" . $h($req['email']) . "</a>&gt;"
                    . ($req['department'] !== '' ? ", " . $h($req['department']) : "") . " · " . $h(date('j M Y', strtotime($req['created_at'])))
                    . ($req['justification'] ? "<br>" . nl2br($h($req['justification'])) : "") . "</div>";
            }
            $hist = Workflow::history($this->_record_id, 20);
            if ($hist) {
                $out .= "<details class=\"wf-history\"" . (count($hist) <= 3 ? " open" : "") . "><summary>" . _("History") . " (" . count($hist) . ")</summary><ul>";
                foreach ($hist as $e) {
                    $who = $e['staff_name'] ?: ($e['via'] === 'rule' ? _("automatic rule") : ($e['via'] === 'request' ? _("request form") : _("system")));
                    $out .= "<li><small>" . $h(date('j M Y H:i', strtotime($e['created_at']))) . "</small> " . ($e['from_status'] ? $badge($e['from_status']) . " → " : "") . $badge($e['to_status'])
                        . " <small>" . $h($who) . "</small>" . ($e['comment'] ? "<br><em>" . nl2br($h($e['comment'])) . "</em>" : "") . "</li>";
                }
                $out .= "</ul></details>";
            }
        }
        $out .= "<style" . ( function_exists( 'sp_csp_style_nonce' ) ? sp_csp_style_nonce() : '' ) . ">.wf-badge{display:inline-block;padding:.1em .55em;border-radius:1em;font-size:.85em;white-space:nowrap}.wf-action{margin:.15em 0;background:#fff;color:#222;border:1px solid #999}.wf-history ul{padding-left:1.1em}.wf-request{background:#f6f8fb;padding:.5em;border-radius:4px;margin:.5em 0}</style>"
            . "<script nonce=\"{$GLOBALS['sp_csp_nonce']}\">document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('.wf-action');if(b&&b.dataset.needComment&&!document.getElementById('wf_comment').value.trim()){e.preventDefault();alert('" . addslashes(_("Please add a comment for this action.")) . "');document.getElementById('wf_comment').focus();}});</script>";
        makePluslet("<i class=\"fa fa-random\"></i> " . _("Workflow"), $out, "no_overflow sp-workflow");
    }

    /**
     * status control for a location. With a workflow defined, the status is changed with the
     * buttons in the Workflow box, so here it is only shown; otherwise it is a normal dropdown.
     */
    private static function statusWidget($current) {
        if (Workflow::enforced()) {
            $s = RecordSettings::status($current);
            $c = $s ? $s['color'] : '#777777';
            return "<input type=\"hidden\" name=\"record_status[]\" value=\"" . htmlspecialchars($current, ENT_QUOTES) . "\" />"
                . "<span class=\"wf-badge\" style=\"background:" . htmlspecialchars($c) . ";color:" . sp_brand_on(sp_brand_color($c) ?: '#777777') . "\">" . htmlspecialchars($current !== '' ? $current : _("(none)")) . "</span>";
        }
        $statusMe = new Dropdown("record_status[]", RecordSettings::statusOptions($current), $current);
        return $statusMe->display();
    }

    private function outputLocation() {
 	global $IconPath;
 	global $all_ctags;
 	global $wysiwyg_desc;
 	global $BaseURL;

 	if ($this->_call_number) {
 		$input_callnum_class = "call_num_box_vis";
 	} else {
 		$input_callnum_class = "call_num_box";
 	}

 	// do we want the checkurl image?
  $checkurl_text = _("Check URL");
 	$checkurl_icon = "<span class=\"checkurl_img_wrapper\"><i alt=\"$checkurl_text\" title=\"$checkurl_text\" border=\"0\" class=\"fa fa-globe fa-2x clickable\" /></i></span>";

   // get appropriate text for format box title line
   $format_label_text = _("Location (Enter URL)");  // default for new record

 	switch ($this->_format) {
 		case 1:
 		$format_label_text = _("Location (Enter URL)");
 		break;
 		case 2:
 		$format_label_text = _("Location (Enter Call Number)");
 		$checkurl_icon = "";
 		break;
 		case 3:
 		$format_label_text = _("Location (Enter Persistent Catalog URL--include http://)");
 		break;
 	}
 	echo "
 	<div class=\"pluslet location_box\">
    <div class=\"titlebar\">
      <div class=\"titlebar_text\">" . _("Location") . "</div>
      <div class=\"titlebar_options\"></div>
    </div>
    <div class=\"pluslet_body\">
 	<label for=\"location[]\">$format_label_text</label>
 	<input type=\"hidden\" value=\"{$this->_location_id}\" name=\"location_id[]\" />

  <input type=\"text\" class=\"record_location check_url pure-input-2-3 required_field \" name=\"location[]\" aria-label=\"" . sp_h(strip_tags($format_label_text)) . "\" value=\"{$this->_location}\" />
  $checkurl_icon
 	<span class=\"smaller url_feedback\"></span>
 	<div class=\"$input_callnum_class\"><span class=\"record_label\">" . _("Call Number") . "</span><br /><input type=\"text\" value=\"{$this->_call_number}\" name=\"call_number[]\" size=\"20\" /></div>
 	<br class=\"clear-both\" />
 	<div style=\"float: left; margin-right: 1em;\"><label for=\"format[]\">" . _("Format") . "</label>
 	{$this->_formats}</div>
 	<div style=\"float: left; margin-right: 1em;\"><label for=\"format[]\">" . _("Access Restrictions") . "</label>
 	{$this->_restrictions}<br /></div>
  <div style=\"float: left; margin-right: 1em;\"><label for=\"record_status[]\">" . _("Status") . "</label>
  {$this->_record_status}<br /></div>
  ";

 	if (isset($_SESSION["eresource_mgr"]) && $_SESSION["eresource_mgr"] == "1") {
 		echo "<div style=\"float: left;\"><br />";

      // A-Z DB List
 		$a_z_string = "<input type=\"hidden\" name=\"eres_display[]\" value=\"" . $this->_az_display . "\" />";
 		$az_text = _("A-Z DB List");
 		if ($this->_az_display == "Y") {
 			$a_z_string .= "<span class=\"aztag-on\">$az_text</span>";
 		} else {
 			$a_z_string .= "<span class=\"aztag-off\">$az_text</span>";
 		}

 		echo "
 		$a_z_string<br /></div>
 		<label for=\"display_note[]\">" . _("Display Note") . "</label>";

 		if ($wysiwyg_desc == 1 && $this->_boxcount == 1) {
 			// the editor goes in the first location box only (further boxes are added by AJAX as plain fields)
 			echo \SubjectsPlus\Core\Editor::render('display_note[]', (string) $this->_display_note, 'basic', array('id' => 'display_note-1', 'label' => _("Display Note"), 'height' => 80));
 		} else {
 			echo "<textarea name=\"display_note[]\" rows=\"2\" cols=\"50\" aria-label=\"" . sp_h(_("Display Note")) . "\">" . sp_h(stripslashes((string) $this->_display_note)) . "</textarea>";
 		}

    echo "
    <label for=\"helpguide[]\">" . _("Help Guide Location") . "</label>
    <input type=\"text\" value=\"{$this->_helpguide}\" name=\"helpguide[]\" id=\"helpguide[]\"  size=\"60\" class=\"pure-input-2-3\" />
    ";
 } else {
 	echo "<br /><br /><input type=\"hidden\" name=\"eres_display[]\" value=\"{$this->_az_display}\">
 	<input type=\"hidden\" name=\"display_note[]\" value=\"{$this->_note}\" />";
 }

 echo "<input type=\"hidden\" name=\"ctags[]\" value=\"" . $this->_ctags . "\" />
 <label for=\"ctags[]\">" . _("Format Tags") . " (ctags)</label> ";

 $current_ctags = explode("|", (string) $this->_ctags);
    $tag_count = 0; // added because if you have a lot of ctags, it just stretches the div forever

    foreach ($all_ctags as $value) {
    	if ($tag_count == 5) {
    		echo "<br />";
    		$tag_count = 0;
    	}

    	if (in_array($value, $current_ctags)) {
    		echo "<span class=\"ctag-on\">$value</span>";
    	} else {
    		echo "<span class=\"ctag-off\">$value</span>";
    	}
    	$tag_count++;
    }

    echo "<div class=\"delete_location\">" . _("X Delete this location") . "</div>
    </div></div>"; // end pluslet_body, end pluslet
 }

    public function outputSubject($value) {
 	global $IconPath;

 	$subject_name = Truncate($value[6], 25, '');
 	$source_name = Truncate($value[7], 15, '');

    // check if the note override icon should be active or in
 	if ($value[5] != "") {
 		$note_fa = "";
 	} else {
 		$note_fa = "fa-inactive";
 	}

    // check if the source override icon should be active or in
 	if ($value[3] != $this->_def_source[0][0]) {
    //on
 		$source_fa = "";
 	} else {
    //off
 		$source_fa = "fa-inactive";
 	}

 	$oursubjects = "
 	<div class=\"pure-g selected_item_wrapper\">
 	<div class=\"pure-u-1-2\">
 	<input name=\"subject[]\" value=\"$value[1]\" type=\"hidden\" />
 	<input name=\"rank[]\" value=\"$value[0]\" type=\"hidden\" />
 	<input name=\"dbbysub_active[]\" value=\"$value[8]\" type=\"hidden\" />
 	<input name=\"source[]\" value=\"$value[3]\" id=\"hidden_source-$value[1]-$value[3]\" type=\"hidden\" />
 	$subject_name <span class=\"small_extra\">$source_name</span><br />
 	<textarea style=\"display: none; clear: both;\" class=\"desc_override\" name=\"description_override[]\" rows=\"4\" cols=\"35\">$value[5]</textarea>
 	</div>
 	<div class=\"pure-u-1-2\">
 	<i class=\"fa fa-lg fa-trash delete_sub clickable\" alt=\"" . _("remove subject") . "\" title=\"" . _("remove subject") . "\"></i>
 	<i class=\"fa fa-lg fa-book $source_fa source_override clickable\" id=\"source_override-$value[1]-$value[3]\" alt=\"" . _("change source type") . "\" title=\"" . _("change source type") . "\" border=\"0\" /></i>
 	<i class=\"fa fa-lg fa-file-text-o $note_fa note_override clickable\" id=\"note_override-$value[1]-$value[3]\" alt=\"" . _("add description override") . "\" title=\"" . _("add description override") . "\" border=\"0\" /></i>
 	</div>
 	</div>";

 	return $oursubjects;
 }

    public function outputRelatedPluslets()
 {
 	global $BaseURL;

 	$db = new Querier();

 	$q = "SELECT sub.subject_id, p.pluslet_id, t.tab_index, p.title, sub.subject
			FROM pluslet p
			INNER JOIN pluslet_section ps
			ON p.pluslet_id = ps.pluslet_id
			INNER JOIN section s
			ON ps.section_id = s.section_id
			INNER JOIN tab t
			ON s.tab_id = t.tab_id
			INNER JOIN subject sub
			ON t.subject_id = sub.subject_id
			WHERE p.body LIKE '%{{dab},{{$this->_record_id}}%'";

 	$lobjRows = $db->query($q);

 	$lstrBody = "";

 	foreach( $lobjRows as $lobjRow )
 	{
 		$lstrBody .= "<div><a href=\"{$BaseURL}control/guides/guide.php?subject_id={$lobjRow['subject_id']}#box-{$lobjRow['tab_index']}-{$lobjRow['pluslet_id']}\">
						{$lobjRow['subject']} <span class=\"small_extra\">{$lobjRow['title']}</span>
						</a></div>";
 	}

 	makePluslet( 'Referenced in Pluslets', $lstrBody, 'no-overflow' );
 }

    public function deleteRecord() {
		DatabaseFinder::clearCache(); // the Databases page keeps the A–Z records for a minute (4.8.5)

        // make sure they're allowed to delete
        if (!isset($_SESSION["eresource_mgr"]) || $_SESSION["eresource_mgr"] != "1") {
            $this->_debug = _("Permission denied to delete.");
            return FALSE;
        }

      $db = new Querier;
      $recycled = \SubjectsPlus\Core\RecycleSnapshot::capture('record', (int) $this->_record_id, (string) $this->_title);

      // Delete the location, location_title and title records
        $q = "DELETE location , location_title, title
        FROM location,location_title, title
        WHERE location.location_id = location_title.location_id
        AND title.title_id = location_title.title_id
        AND title.title_id = '" . $this->_record_id . "'";

        $delete_result = $db->exec($q);

        $this->_debug = "<p>Del query: $q";

      if (isset($delete_result)) {
            $q2 = "DELETE FROM `rank` WHERE title_id = '" . $this->_record_id . "'";

            $delete_result2 = $db->exec($q2);
            \SubjectsPlus\Core\RecycleSnapshot::confirm($recycled);

            $this->_debug .= "<p>Del query 2: $q2";
        } else {
          // message
            \SubjectsPlus\Core\RecycleSnapshot::confirm($recycled);
            $this->_message = _("There was a problem with your delete (stage 1 of 2).");
            return FALSE;
        }

        if (isset($delete_result2)) {
          // message
            $this->_message = $recycled ? _("Record moved to the Recycle Bin (Admin → Recycle Bin).") : _("Record deleted.");

          // /////////////////////
          // Alter chchchanges table
          // table, flag, item_id, title, staff_id
          ////////////////////

            $updateChangeTable = changeMe("record", "delete", $this->_record_id, $this->_title, $_SESSION['staff_id']);

            return TRUE;
        } else {
          // message
            $this->_message = _("There was a problem with your delete (stage 2 of 2).");
            return FALSE;
        }
     }

 public function insertRecord($notrack = 0) {
		DatabaseFinder::clearCache(); // the Databases page keeps the A–Z records for a minute (4.8.5)

    // dupe check
    ////////////////
    // Insert title table
    ////////////////
    $db = new Querier;

	 $this->_title           = str_replace( '"', "", $this->_title );
	 $this->_title           = str_replace( '"', "", $this->_title );

	 $this->_alternate_title = str_replace( '"', "", $this->_alternate_title );
	 $this->_alternate_title = str_replace( "'", "", $this->_alternate_title );

	 $this->_prefix          = str_replace( '"', "", $this->_prefix );
	 $this->_prefix          = str_replace( "'", "", $this->_prefix );

	 $our_title           = $db->quote( scrubData( $this->_title ) );
	 $our_alternate_title = $db->quote( scrubData( $this->_alternate_title ) );
	 $our_prefix          = $db->quote( scrubData( $this->_prefix ) );

 	$qInsertTitle = "INSERT INTO title (title, alternate_title, description, internal_notes, pre) VALUES (
 		" . $our_title . ",
 		" . $our_alternate_title . ",
 		" . $db->quote(scrubData($this->_description, "richtext")) . ",
    " . $db->quote(scrubData($this->_internal_notes, "richtext")) . ",
 		" . $our_prefix . "
 		)";

$rInsertTitle = $db->exec($qInsertTitle);

$this->_debug .= "<p>1. insert title: $qInsertTitle</p>";
if (!$rInsertTitle) {
	echo blunDer("We have a problem with the insert title query: $qInsertTitle");
}

$this->_record_id = $db->last_id();
$this->_title_id = $this->_record_id;
if ($this->_vendor !== null) {
	RecordVendor::save($this->_record_id, $this->_vendor);
}

    /////////////////////
    // insert into rank
    ////////////////////

self::modifyRank();

    /////////////////////
    // insert/update locations
    ////////////////////

self::modifyLocation();

    // /////////////////////
    // Alter chchchanges table
    // table, flag, item_id, title, staff_id
    ////////////////////
if ($notrack != 1) {
	$updateChangeTable = changeMe("record", "insert", $this->_record_id, $our_title, $_SESSION['staff_id']);
}


    // message
$this->_message = _("Thy Will Be Done.  Record added.");
}

public function updateRecord($notrack = 0) {
		DatabaseFinder::clearCache(); // the Databases page keeps the A–Z records for a minute (4.8.5)

  $db  = new Querier;

    // dupe check
    /////////////////////
    // update title table
    /////////////////////

	$db = new Querier();

	$this->_title           = str_replace( '"', "", $this->_title );
	$this->_title           = str_replace( '"', "", $this->_title );

	$this->_alternate_title = str_replace( '"', "", $this->_alternate_title );
	$this->_alternate_title = str_replace( "'", "", $this->_alternate_title );

	$this->_prefix          = str_replace( '"', "", $this->_prefix );
	$this->_prefix          = str_replace( "'", "", $this->_prefix );


	$our_title           = $db->quote( scrubData( $this->_title ) );
	$our_alternate_title = $db->quote( scrubData( $this->_alternate_title ) );
	$our_prefix          = $db->quote( scrubData( $this->_prefix ) );

	$qUpTitle = "UPDATE title SET title = " . $our_title . ", alternate_title = " . $our_alternate_title . ", description = " . $db->quote( scrubData( $this->_description, "richtext" ) ) . ", internal_notes = " . $db->quote( scrubData( $this->_internal_notes, "richtext" ) ) . ", pre = " . $our_prefix . " WHERE title_id = " . scrubData( $this->_title_id, "integer" );

	$rUpTitle = $db->exec( $qUpTitle );
	if ( $this->_vendor !== null ) {
		RecordVendor::save( (int) $this->_title_id, $this->_vendor );
	}

	/////////////////////
	// clear rank
	/////////////////////

	$qClearRank = "DELETE FROM `rank` WHERE title_id = " . $this->_title_id;

	$rClearRank = $db->exec( $qClearRank );

	$this->_debug .= "<p>2. clear rank: $qClearRank</p>";

	if ( $rClearRank === false ) {
		echo blunDer( "We have a problem with the clear rank query: $qClearRank" );
	}

    /////////////////////
    // insert into rank
    ////////////////////

	self::modifyRank();

    // wipe entry from intervening table, location_title
	$qClearLoc = "DELETE FROM location_title WHERE title_id = " . scrubData($this->_title_id, "integer");
	$rClearLoc = $db->exec($qClearLoc);

	$this->_debug .= "<p>4. wipe location_title: $qClearLoc</p>";
	if ($rClearLoc === FALSE) {
		echo blunDer("We have a problem with the clear locations query: $qClearLoc");
	}

    /////////////////////
    // insert/update locations
    ////////////////////

	self::modifyLocation();

	// 4.8.6: the main link, if it is one of this record's locations
	if ( $this->_primary_location !== null && Schema::hasColumn( 'title', 'primary_location_id' ) ) {
		$pdo = $db->getConnection();
		$ok  = $pdo->prepare( 'SELECT COUNT(*) FROM location_title WHERE title_id = ? AND location_id = ?' );
		$ok->execute( array( (int) $this->_title_id, $this->_primary_location ) );
		$pdo->prepare( 'UPDATE title SET primary_location_id = ? WHERE title_id = ?' )
			->execute( array( (int) $ok->fetchColumn() > 0 ? $this->_primary_location : null, (int) $this->_title_id ) );
	}

    // /////////////////////
    // Alter chchchanges table
    // table, flag, item_id, title, staff_id
    ////////////////////

	if ($notrack != 1) {
		$updateChangeTable = changeMe("record", "update", $this->_title_id, $our_title, $_SESSION['staff_id']);
	}

    // message
	$this->_message = _("Thy Will Be Done.  Record updated.");
}

function modifyRank() {
	$db = new Querier();

	for ($i = 0; $i < $this->_subject_count; $i++) {
		$qUpRank = "INSERT INTO `rank` (`rank`, subject_id, title_id, source_id, dbbysub_active, description_override) VALUES (
			'" . scrubData($this->_rank[$i], "integer") . "', ";
		//added dgonzalez to check whether the value must be inserted into database as NULL
		$qUpRank .= scrubData($this->_subject[$i], "integer") != 0 ? "'" . scrubData($this->_subject[$i], "integer") . "'," : "NULL, ";
		$qUpRank .= scrubData($this->_title_id, "integer") != 0 ? "'" . scrubData($this->_title_id, "integer") . "'," : "NULL, ";
		$qUpRank .= scrubData($this->_source[$i], "integer") != 0 ? "'" . scrubData($this->_source[$i], "integer") . "'," : "NULL, ";
        $qUpRank .= scrubData($this->_dbbysub_active[$i], "integer") != 0 ? "'" . scrubData($this->_dbbysub_active[$i], "integer") . "'," : "0, ";
		$qUpRank .= $db->quote(scrubData($this->_description_override[$i], "richtext")) . ")";

		$rUpRank = $db->exec($qUpRank);

		$this->_debug .= "<p>3. (update rank loop) : $qUpRank</p>";
		if ($rUpRank === FALSE)
		{
			echo blunDer("We have a problem with the rank query: $qUpRank");
		}
	}
}

function modifyLocation() {
	$db = new Querier();

	foreach ($this->_location_id as $key => $value) {
      // wipe entry in location_title

		if ($value == "") {

        // Blank location, do an insert
			$qInsertLoc = "INSERT INTO location (format, call_number, location, access_restrictions, eres_display, display_note, ctags, helpguide, record_status) VALUES (
				'" . scrubData($this->_format[$key], "integer") . "',
				" . $db->quote(scrubData($this->_call_number[$key])) . ",
				" . $db->quote(scrubData($this->_location[$key])) . ",
				'" . scrubData($this->_access_restrictions[$key], "integer") . "',
				'" . scrubData($this->_eres_display[$key]) . "',
				" . $db->quote(scrubData($this->_display_note[$key], "richtext")) . ",
				" . $db->quote(scrubData($this->_ctags[$key])) . ",
				" . $db->quote(scrubData($this->_helpguide[$key] ?? "")) . ",
        " . $db->quote(scrubData($this->_record_status[$key])) . "
				)";

      $rInsertLoc = $db->exec($qInsertLoc);

      $this->_debug .= "<p>5a. insert location loop: $qInsertLoc</p>";
      if (!$rInsertLoc) {
      	echo blunDer("We have a problem with the insert locations query: $qInsertLoc");
      }

      $current_location_id = $db->last_id();

    } else {
        // Existing location, do an update
    	$qUpLoc = "UPDATE location SET format = '" . scrubData($this->_format[$key], "integer") .
    	"', call_number = '" . scrubData($this->_call_number[$key]) .
    	"', location = '" . scrubData($this->_location[$key]) .
    	"', access_restrictions = '" . scrubData($this->_access_restrictions[$key], "integer") .
    	"', eres_display = '" . scrubData($this->_eres_display[$key]) .
    	"', display_note = '" . scrubData($this->_display_note[$key], "richtext") .
    	"', ctags = " . $db->quote(scrubData($this->_ctags[$key])) .
    	", helpguide = " . $db->quote(scrubData($this->_helpguide[$key] ?? "")) .
      ", record_status = " . $db->quote(scrubData($this->_record_status[$key])) .
    	" WHERE location_id = " . scrubData($this->_location_id[$key], "integer");

    	$rUpLoc = $db->exec($qUpLoc);

    	$this->_debug .= "<p>5b. update location loop: $qUpLoc</p>";
      	if ($rUpLoc === FALSE) {
      		echo blunDer("We have a problem with the update locations query: $qUpLoc");
      	}

    	$current_location_id = scrubData($this->_location_id[$key]);
    	$this->_debug .= "<p>current loc id = $current_location_id";
    }
      // If/else over, now do an insert to location_title

$qInsertLocTitle = "INSERT INTO location_title (title_id, location_id) VALUES (
	" . scrubData($this->_title_id, "integer") . ",
	$current_location_id
	)";
$this->_debug .= "<p>6. insert into location_title: $qInsertLocTitle</p>";
;
$rInsertLocTitle = $db->exec($qInsertLocTitle);

if (!$rInsertLocTitle) {
	echo blunDer("We have a problem with the insert location_title query: $qInsertLocTitle");
}
}
}

function getMessage() {
	return $this->_message;
}

function getRecordId() {
	return $this->_record_id;
}

function deBug() {
	print $this->_debug;
}

}
