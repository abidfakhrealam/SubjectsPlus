<?php
// Report all PHP errors--helpful for debugging; turn off in production
//ini_set('display_errors',1);
//error_reporting(E_ALL);

// In case this isn't set at server level.  Otherwise, PHP throws a warning.
// List of settings here:  http://www.php.net/manual/en/timezones.php
// date_default_timezone_set('America/New_York');

// These are the options which will show up when someone creates a new guide.
// If you change the name of one of your guide types after you've added content,
// you will need to update the type field of the subject table so that it matches
// the new naming.  Adding a new type shouldn't require any changes.
$guide_types = array( "Subject", "Course", "Topic");

// These are the tags that a given record location can have associated with it.  They
// will be used in a pipe-delimited list in the ctags field of the location table.
// In versions > 1.0.x, these will fill a drop down of format types
$all_ctags = array( "full_text", "openurl", "images", "video", "audio", "Mobile_Enabled", "New_Databases");

// These are used for the videos module.  Basically, list places you store videos
// If you add types, you'll have to modify the files to deal with these types
// as only Vimeo and YouTube API integration is in place
// vtags are quick and dirty way of creating collections; see $all_ctags etc. above
$video_storage_types = array("Vimeo", "YouTube", "Local");
$all_vtags = array( "collections", "instruction", "events", "exhibit", "services");

// These are the tags that denote permissions for a staff member.  They
// will be used in a pipe-delimited list in the ptags field of the staff table.
$all_ptags = array("talkback", "faq", "records", "eresource_mgr", "approver", "videos", "admin", "librarian", "supervisor", "view_map", "allguides", "events", "raw_html");

// These are the tags associated with TalkBack entries.  Used in a pipe-delimited
// list in the tbtags field of the talkback table. They can be
// used to sort our route talkback submissions.  The array key is the library name,
// the key is the email address to which notification should be sent.  No value = send to admin.
$all_tbtags = array( "main" => "");

// These are the tags associated with TalkBack entries.  Used in a pipe-delimited
// list in the cattags field of the talkback table. They can be
// used to tag talkbacks with categories.
$all_cattags = array( "Noise", "Resources", "Computers", "Facilities", "Services");

// To add a new background option (for the admin), create a new css file (e.g.
// sp/assets/css/green.css ) and then add "green" to this array.  Boom!
$all_bgs = array("basic", "flocking", "metamorphosis", "nasa");


// Talkback options
$talkback_show_headshot    = "";
$talkback_use_email        = "";
$talkback_to_address_label = "";
$talkback_subject_line     = "";


$talkback_use_recaptcha        = "";
$talkback_recaptcha_site_key   = "";
$talkback_recaptcha_secret_key = "";

$talkback_use_slack         = "";
$talkback_slack_webhook_url = "";
$talkback_slack_channel     = "";
$talkback_slack_emoji       = "";


// Problem Report Options
$problem_report_use = "";
$problem_report_basic = "";

$problem_report_use_email = "";
$problem_report_email_recipients = "";

$problem_report_use_recaptcha = "";
$problem_report_recaptcha_secret_key = "";
$problem_report_recaptcha_site_key = "";

$problem_report_use_slack = "";
$problem_report_slack_channel = "";
$problem_report_slack_webhook_url = "";
$problem_report_slack_emoji       = "";


// This array contains the list of columns that should be omitted in the user forms
// First Name, Last Name, Email Address, Ptags, and Password cannot be omitted
// Available options: 'title', 'department', 'position_number', 'classification', 'priority', 'supervisor', 'tel',
// 'fax', 'intercom', 'room_number', 'user_type', 'personal_information' (entire Personal Information section),
// 'emergency_contact' (entire Emergency Contact Information section)
$omit_user_columns = array( );

// This array contains the list of columns that should be required in the user forms
// First Name, Last Name, Email Address, and Password are always required!
// Available options: 'title', 'position_number', 'classification', 'priority', 'tel',
// 'fax', 'intercom', 'room_number', 'address', 'city', 'state', 'zip', 'home_phone', 'cell_phone',
// 'lat_long', 'emergency_contact' (all three emergency contact information)
$require_user_columns = array( "title" );

//used to declare which pluslets are activated in new box drop-down

$pluslets_activated = array("Basic", "Heading", "LinkList", "Card", "HTML5Video", "SubjectSpecialist", "4", "Feed", "SocialMedia", "WorldCat", "Catalog", "ArticlesPlus", "GoogleBooks", "GoogleScholar", "GoogleSearch",  "Related", "TOC", "2", "1", "GuideSearch", "GuideSelect", "NewDBs", "NewGuides", "CollectionList", "GuideList", "Experts");


// These are used to allow the admin to set different 'themes' for the pluslet titlebar
// which the guide author may choose from

// Box title styles staff can choose (label => CSS class). ts-regular / ts-alternative are styled by every
// theme; older classes (ts-umcream, ts-umgreen, ts-whiteblack, ts-blackwhite) keep working.
$titlebar_styles = array( "Regular heading" => "ts-regular", "Alternative heading" => "ts-alternative");

// These are the default statuses a record in the Record module might have
// This is new in v 4.1
$record_status = array("Active", "Inactive", "Trial", "Rejected");

//This sets the max width of the guide container
$guide_container_width = array( "1160px");

//Global Subject Specialist Pluslet Heading
$default_subject_specialist_heading = "Librarians";

//Headshot Thumbnail Width
$headshot_thumb_width = "70";

//Headshot Large Width
$headshot_large_width = "225";

// SerSol provided disciplines; you may use for SerSol purposes, or add your own
// In order to activate disciplines (which could function as parents to subjects/guides/topics)
// You need to set this to TRUE
$use_disciplines = FALSE;

// allow users to update their own bios and/or photos via the control home page
// set to TRUE or FALSE
$user_bio_update = TRUE;
$user_photo_update = TRUE;

/* The base URL of your SubjectsPlus installation, e.g.,
   http://www.yoursite.edu/subsplus/
   or
   http://www.yoursite.edu/library/sp/
   Make sure to include the trailing slash!
*/
$BaseURL = "http://127.0.0.1/sp/";

/* Name of this resource, i.e., SubjectsPlus */
$resource_name = "SubjectsPlus";

/* Name of your college/university/institution */
$institution_name = "University Library";

/* Code used to create customizations */
$institution_code = "";

$email_smtp_debug = "";
$email_host       = "";
$email_port       = "";
$email_smtp_auth  = "";
$email_username   = "";
$email_password   = "";



/* Name/email address for SubjectsPlus administrator */
$administrator = "Library Webmaster";
$administrator_email = "";

/* The email server you will use for mailing results in TalkBack
   e.g. mail.yoursite.edu or www.yoursite.edu
   The email function MIGHT still work without a value in here */
$email_server = "";

/* Ending of campus email addresses, including @ sign; used in
   staff listings page
   e.g., @yourcampus.edu */
$email_key = "@library.edu";

/* For the staff page display.
   i.e., we store the last four digits, say, "1234", so we will
   prefix with "(123) 456-"; the short allows a shorter
   option for some circumstances, i.e., leave off the area code.*/
$tel_prefix = "";
$tel_prefix_short = "";

///Shibboleth
// Use Shibboleth for logging in
// (Assumes that you have a staff table with email addresses)
//
$use_shibboleth = FALSE;
$shibboleth_logout = "";
//////////////////////
// MySQL
//////////////////////

/* MySQL hostname.  Usually "localhost", but could be, say,
   mysql.yourhost.edu */
$hname = "127.0.0.1";

/* MySQL username and password */
$uname = "";
$pword = "";

$db_port = "3306";

/* the $db_cert_path is currently being used when hosting SubjectsPlus in an Azure Web Apps for Container environment.
** it is necessary for encrypting the mysql connection
*/

$db_cert_path = "";

/* Name of the SubjectsPlus database, i.e., subsplus.  May have a
   prefix on a shared host, i.e., yoursite_subsplus. */
$dbName_SPlus = "subjectsplus";

//////////////////////
// Open database links with a target=blank
$target_blank = TRUE;
//////////////////////

/////////////////////
// Blackboard LTI views only: "med" = the medical-library layout. (Called $subjects_theme until 4.8.4,
// which is still read. The public site theme is chosen in Admin → Themes.)
$lti_layout = "";
/////////////////////

/////////////////////
// Use override CSS
// for light theming of site via CSS without renaming files
$css_override = "";
/////////////////////

//////////////////////
// Header switcher
// This allows SP to mimic the style of different sites,
// e.g., for a differently-branded branch library
//////////////////////

$guide_headers = array( 'default' );

//////////////////////
// Mmm . . . delicious
//////////////////////

// This is used to create a display page of del.icio.us feeds
// This is the username for your library's feeds; used by subjects/delish_feed.php
$DefaultDelishFolder = "";

//////////////////////
// OK types for file uploads
// File types staff may upload with the editor's "Link to an uploaded file" button.
// (Images are always limited to JPEG, PNG, GIF and WebP.)
//////////////////////

$upload_whitelist = array( "jpg", "png", "gif", "jpeg", "doc", "docx", "xls", "txt", "pdf", "ppt", "pptx");

//////////////////////
// More Paths
// You shouldn't need to modify these
/////////////////////

/* $CpanelPath leads to the control folder
   i.e., http://www.yourlibrary.edu/subsplus/control/
   Make sure you include the trailing slash! */
$CpanelPath = $BaseURL . "control/";

/* $PublicPath leads to the subjects folder
   i.e., http://www.yourlibrary.edu/subsplus/subjects/
   Make sure you include the trailing slash! */
$PublicPath = $BaseURL . "subjects/";

/* $FAQPath leads to the public view of your FAQs.
   You don't have to modify this.  The FAQ module is optional. */
$FAQPath = $PublicPath . "faq.php";

/*  $TalkBackPath leads to the Talk Back or suggestion box page
   You don't have to modify this.  The TalkBack module is optional  */
$TalkBackPath = $PublicPath . "talkback.php";

/*  $VideoPath leads to the video page
   You don't have to modify this.  The Video module is optional */
$VideoPath = $PublicPath . "video.php";

/* $DBPath leads to the A-Z list of databases.
   You shouldn't have to modify this */
$DBPath = $PublicPath . "databases.php";

/* Path to the public delish page
   You shouldn't have to modify this */
$DelishPath = $PublicPath . "delish_feed.php";

/* Path to the asset folder
   You shouldn't have to modify this */
$AssetPath = $BaseURL . "assets/";

/* Path to the user folder
   You shouldn't have to modify this */
$UserPath = $AssetPath . "users";

/* Path to the Icon folder
   You shouldn't have to modify this */
$IconPath = $AssetPath . "images/icons";

/* Paths to the temp folder for uploaded files
   You shouldn't have to modify this */
$guides_temp_path = "uploads/";

/* Default image used on the collections page */
$collection_thumbnail = "books.jpg";
$collection_thumbnail_default = "$AssetPath/images/guide_thumbs/" . $collection_thumbnail;

//////////////////////////////////
// I18N support information here
// uncomment and change language
// for international support
// look for instructions on wiki
// http://www.subjectsplus.com/wiki/index.php?title=Internationalization_1.0
/////////////////////////////////



// Enter desired language here
//$language = 'en_EN';
// This SHOULD compute your path correctly; otherwise, try hard coding:
//example:  $LocalePath = "/home/myname/www/sp/assets/locale";
//$LocalePath = dirname(dirname(dirname(__FILE__))) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'locale';

//putenv("LC_ALL=$language");
//setlocale(LC_ALL, $language);
//$domain = 'messages';
//bindtextdomain($domain, $LocalePath);
//textdomain($domain);


/////////////////////
// Allows for "pretty" URLs
// using apache's mod_rewrite
// rewrites done via subjects/.htaccess
// set to TRUE or FALSE
////////////////////

$mod_rewrite = FALSE;

//////////////////////////
// Connections to Outside Resources
//////////////////////////

/* $open_string and $close_string are used to create a link to an
   * item in your Catalog.  Your subject search term is sandwiched
   * between these two strings.  E.g., in a Voyager
   * Catalog, it looks like this:
   *
   * $open_string = "https://catalog.library.edu/cgi-bin/Pwebrecon.cgi?DB=local&Search_Arg=";
   * $close_string = "&BOOL1=all+of+these&Search_Code=SUBJ_&HIST=1&HIST=1&SUBMIT=Go%21&CNT=25";
   *
   * $open_string_kw = "https://catalog.library.edu/cgi-bin/Pwebrecon.cgi?Search_Arg=";
   * $close_string_kw = "&Search_Code=GKEY^*&CNT=25&HIST=1";
   *
   * $open_string_cn = "https://catalog.library.edu/cgi-bin/Pwebrecon.cgi?DB=local&SAB1=";
   * $close_string_cn = "&BOOL1=as+a+phrase&FLD1=Keyword+Anywhere+%28GKEY%29&GRP1=AND+with+next+set&SAB2=&BOOL2=all+of+these&FLD2=Keyword+Anywhere+%28GKEY%29&GRP2=AND+with+next+set&SAB3=&BOOL3=all+of+these&FLD3=Keyword+Anywhere+%28GKEY%29&SL=None&CNT=20";
   *
   * $open_string_bib = "https://catalog.library.edu/cgi-bin/Pwebrecon.cgi?BBID=";
   *
   * If your catalog doesn't need a "close_string", leave it blank. */
$open_string = "";
$close_string = "";

// Keyword Search
$open_string_kw = "";
$close_string_kw = "";

// Call Number (DVDs and Reserves only)

$open_string_cn = "";
$close_string_cn = "";

// Bib

$open_string_bib = "";

/* String which should be prepended if you use a proxy server
   e.g. http://ezproxy.yourcampus.edu:2048/login?url=   */
$proxyURL = "";

/////////////////////////
// Rich-text editing
// SubjectsPlus uses its bundled Quill 2 editor (assets/vendor/quill). Who may switch it to HTML
// mode is set in Admin -> Institution Settings -> Editing.
/////////////////////////

/* $wysiwyg_desc = 1 shows the rich-text editor for record, FAQ, video, TalkBack and staff-biography
   fields; 0 shows plain HTML text areas there. (Guide boxes always use the editor.)
   The old $CKBasePath / $CKPath settings are no longer used and can be removed. */
$wysiwyg_desc = 1;

/* Used with the authentication script. Auto generated by installer/updater */

$salt = "a5h&vv5$#45";

/* show PHP warnings and notices on screen. Keep FALSE on the live site (they are written to the
   PHP error log instead); set TRUE only on a test server while developing. */
$sp_debug = FALSE;

/* secret used to encrypt optional staff personal data when $stats_encryption_enabled is TRUE.
   Generated by the installer. If you set it by hand, use a long random string (40+ characters) and
   keep a copy somewhere safe -- if it is lost, encrypted staff data cannot be recovered. */
$sp_encryption_key = "";

/* login throttling. After this many failed logins for one email within the window
   (minutes), further attempts are refused until the window passes. Requires tools/migrate.php. */
$sp_login_max_attempts = 5;
$sp_login_window_minutes = 15;

/* staff sign-in methods. Any combination can be switched on; the login page shows one
   button per provider. A person can only sign in if a SubjectsPlus staff account with the same
   email already exists and is active -- nobody is created automatically.
   See INSTALL.md ("Staff sign-in") for how to register SubjectsPlus with each service.     */
/* SQL mode for SubjectsPlus' database connection. The default matches MariaDB's defaults,
   which this version is tested with, and also makes it work on MySQL 8 (WampServer), whose
   stricter ONLY_FULL_GROUP_BY / zero-date rules break some older SubjectsPlus queries.
   Set to 'server' to use the database server's own setting instead. */
$sp_db_sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

/* guide reviews. Guides are due for review this many months after the last review (0 = off);
   owners of public guides get a weekly email while overdue (daily task tools/workflow-daily.php).
   $sp_guide_show_reviewed shows "Last reviewed: <date>" at the bottom of public guides. */
$sp_guide_review_months = 6;
$sp_guide_show_reviewed = TRUE;

/* language of the public pages. With two or more languages listed, visitors switch with links in
   the header (remembered in a cookie). Staff pages always stay in English. Translations live in
   assets/locale/<code>/public.php (English text => translation; missing text stays English).
   A Hindi translation ships with SubjectsPlus; to offer it, use
   array( 'en' => 'English', 'hi' => 'हिन्दी' ).                                                  */
$sp_public_language        = 'en';
$sp_public_languages       = array( 'en' => 'English' );
$sp_public_language_switch = TRUE;

/* how guide tabs are shown on the public page when a guide does not choose for itself
   (guide settings: "Tabs on the public page"): 'top' = tabs across the top (horizontal),
   'side' = tabs down the left side (vertical). */
$sp_guide_tab_style = 'top';

/* first month (1-12) of the academic year, used by the usage report's "this / last academic year"
   quick picks (Records > Import & Export > Usage reports). 7 = July-June, 9 = September-August. */
$sp_academic_year_start_month = 7;

/* currency code suggested for new money fields in Record Settings (ISO 4217, e.g. 'USD', 'EUR', 'INR'); empty = none */
$sp_default_currency = '';

/* branding for the public pages. Colours must be hex (#8a1538). Leave empty to keep the
   theme's own look. Text colour on the brand colour is chosen automatically for readability. */
$sp_brand = array(
	'name'     => '',   // e.g. 'University Library'
	'logo'     => '',   // e.g. 'https://library.library.edu/images/logo.png' or a file in assets/images/public/
	'home_url' => '',   // where the logo links to
	'primary'  => '',   // header background, e.g. '#7a1f2b'
	'accent'   => '',   // buttons and focus outline
	'favicon'  => '',
);

$sp_auth_local = TRUE;              // also show the email + password form
$sp_auth_allowed_domains = array(); // e.g. array("library.edu"); empty = any domain
$sp_auth_providers = array(
	/*
	array(
		'id' => 'microsoft', 'type' => 'oidc', 'label' => 'Sign in with Microsoft (Outlook)',
		'issuer' => 'https://login.microsoftonline.com/YOUR-TENANT-ID/v2.0',
		'client_id' => '', 'client_secret' => '',
	),
	array(
		'id' => 'google', 'type' => 'oidc', 'label' => 'Sign in with Google',
		'issuer' => 'https://accounts.google.com', 'hosted_domain' => 'library.edu',
		'client_id' => '', 'client_secret' => '',
	),
	array(
		'id' => 'koha', 'type' => 'sip2', 'label' => 'Library account (Koha)',
		'host' => 'koha.library.edu', 'port' => 6001, 'tls' => FALSE,
		'sip_login' => '', 'sip_password' => '', 'location' => '', 'institution' => '',
		'email_from' => 'BE',      // 'BE' = email from the ILS record; 'barcode' = card number + email_suffix
		'email_suffix' => '',      // e.g. '@library.edu' when email_from = 'barcode'
	),
	array(
		'id' => 'sso', 'type' => 'saml', 'label' => 'University single sign-on',
		'login_url' => '/Shibboleth.sso/Login', 'email_attribute' => 'mail',
		'groups_attribute' => 'isMemberOf', // 4.8.8: groups for Admin → Single Sign-On Roles (OpenID Connect: 'groups_claim', default groups / roles)
		'trust_server_variable' => FALSE, // set TRUE only after the web server protects control/auth-saml.php
	),
	*/
);

// Configuration of api usage. Whether to turn the api service on or off, and
// the security key for api use

$api_enabled = FALSE;
$api_key = ""; // generated by the installer; the API refuses every request while this is empty
// API limits (4.7.1): requests per minute per client key (0 = no limit; a key's own limit in Admin → API Clients wins),
// and per IP address for requests with a missing or wrong key
$api_rate_limit = 120;
$api_rate_limit_failed = 20;
// web sites allowed to call the API from a browser (CORS), e.g. array("https://www.library.edu"); empty = none
$api_cors_origins = array();

// Audit log (Admin → Audit Log): days to keep entries; 0 = keep forever
$sp_audit_retention_days = 730;

// Usage statistics: store visitor IP addresses shortened (last part removed) and skip known bots
$stats_anonymise_ip = TRUE;
$stats_skip_bots = TRUE;
// Record page views and link clicks at all (subjects/track.php). FALSE: nothing is stored, and Admin ->
// Usage Statistics and the guide analytics show no new data. Independent of $stats_enabled (guide stats menu).
$stats_record_usage = TRUE;

// Staff sessions: sign out after this many minutes without activity (0 = never)
$sp_session_idle_minutes = 60;

// Staff pages require the session's CSRF token on every request that changes data (FALSE: Origin/Referer checks only)
$sp_csrf_tokens = TRUE;

// Clean HTML that staff save in guide boxes, FAQ answers, record descriptions, bios and video notes
// (scripts, event handlers and forms are removed; formatting, tables, images, links and YouTube/Vimeo
// iframes stay). FALSE: off (the default, because it changes what some staff can embed). TRUE: for
// everyone except administrators. 'all' (4.8.5): administrators too. Either way, people given the
// "raw_html" permission in Admin → Users keep their HTML as written.
$sp_sanitize_staff_html = FALSE;

// Staff can reset a forgotten password by email (control/password-reset.php); needs a mail server ($email_host)
$sp_password_reset = TRUE;

// Scheduled link checker (tools/link-check.php): seconds per request, links checked per run, days between checks
$link_check_timeout = 10;
$link_check_batch = 300;
$link_check_interval_days = 7;

// Content-Security-Policy sent by SubjectsPlus (4.7.1): "baseline" (default), "strict" (no scripts, styles,
// fonts or frames from other sites except those listed in $sp_csp_allow), "report-only" (strict policy
// reported, not enforced: check the browser console first) or "off" (only what the web server sends).
// "strict-styles" (4.8.4) is "strict" plus: on public pages <style> blocks need the page's nonce, so injected
// CSS cannot run (style="…" attributes in guide content still work; <style> blocks typed into a guide box do not).
$sp_csp = "baseline";

// Two-factor sign-in (4.8.4): staff who switched it on are asked for the code after single sign-on (OpenID Connect,
// SAML / Shibboleth through control/auth.php) as well (4.8.5). Set FALSE when the sign-in service already asks for a
// second factor; or add 'trust_mfa' => TRUE to one provider in $sp_auth_providers. Not used with $use_shibboleth.
$sp_2fa_after_sso = TRUE;

// The Databases page keeps the A–Z records this many seconds in assets/cache/ (4.8.5); saving a record clears it. 0 = off.
$sp_finder_cache_seconds = 60;
$sp_csp_allow = array( "https://fonts.googleapis.com", "https://fonts.gstatic.com" );

define("PATH_TO_SP", $BaseURL);

// Do you want to point to some other guide as the splash page?
// If yes, enter the short form
$guide_index_page = "";


$google_analytics_ua = "";
$google_tag_manager = "";

////////////////////////////////////////////////////////////////////////////////////////////////
// Pluslets Config
////////////////////////////////////////////////////////////////////////////////////////////////

////////////////////////
// Primo Pluslet Config
////////////////////////
$primo_flyout_icon_name = "Discovery Search";

//must be set to invidual institution's primo settings
//if action, institution_code, vid, and select_tags are not set correctly, primo search will not work
$primo_action           = "";
$primo_institution_code = "";
$primo_vid              = "";
$primo_select_tabs = array(

    'catalog' => array(
        'value'        => 'default_tab',
        'id'           => 'default_tab',
        'name'         => 'default_tab',
        'label'        => 'Library Catalog',
        'search_scope' => 'default_scope'
    ),

    'everything' => array(
        'value'        => 'everything',
        'id'           => 'everything_tab',
        'name'         => 'everything_tab',
        'label'        => 'Everything',
        'search_scope' => 'Everything'
    ),

);

//search options
$primo_mode = "Basic";
$primo_srt  = "rank";

//primo hidden fields
$primo_displayMode        = "full";
$primo_bulkSize           = "10";
$primo_highlight          = "true";
$primo_dum                = "true";
$primo_displayField    	  = "all";
$primo_pcAvailabilityMode = "false";


////////////////////////////////
// Catalog Primo Pluslet Config
////////////////////////////////
$catalog_primo_flyout_icon_name = "Library Catalog";
$catalog_primo_legend = "Find items in the library catalog";

$catalog_primo_action = "";
$catalog_primo_insitution_code = "";
$catalog_primo_vid             = "";
$catalog_primo_tab             = "default_tab";
$catalog_primo_mode            = "Basic";

$catalog_primo_displayMode  = "full";
$catalog_primo_bulkSize     = "10";
$catalog_primo_highlight    = "true";
$catalog_primo_dum          = "true";
$catalog_primo_displayField = "all";

$catalog_primo_target_fields = array(
    'any'     => 'Anywhere',
    'title'   => 'Title',
    'creator' => 'Author/Creator',
    'sub'     => 'Subject',
    'lsr06'   => 'Call Number',
    'isbn'    => 'ISBN',
    'lsr01'   => 'Course Reserve'
);

$catalog_primo_search_scope = array(
    'default_scope' => 'Library Catalog',
    // add your own Primo scopes, e.g. 'LAW' => 'Law Library', 'SC' => 'Special Collections'
);

$catalog_primo_advanced_search_link = "";



/////////////////////////////////////////////////
// ArticlesPlus Primo Config
/////////////////////////////////////////////////
$articlesplus_primo_flyout_icon_name = "Article Search";
$articlesplus_primo_legend = "Find articles";

$articlesplus_primo_action = "";
$articlesplus_primo_insitution_code = "";
$articlesplus_primo_vid             = "";
$articlesplus_primo_tab             = "everything";
$articlesplus_primo_mode            = "Basic";
$articlesplus_primo_search_scope    = "Everything";

$articlesplus_primo_displayMode  = "full";
$articlesplus_primo_bulkSize     = "10";
$articlesplus_primo_highlight    = "true";
$articlesplus_primo_dum          = "true";
$articlesplus_primo_displayField = "all";

$articlesplus_primo_ct     = "facet";
$articlesplus_primo_fctN   = "facet_rtype";
$articlesplus_primo_fctV   = "articles";
$articlesplus_primo_rfnGrp = "show_only";

///////////////////////////////////////////
// BookList Config
//////////////////////////////////////////
// api keys for retrieving book covers and metadata

$syndetics_client_code = "";

$google_books_api_key = "";

// LibGuides importer: address of the LibGuides site guides are imported from (links to its files)
$libguides_url = "https://libguides.example.edu";
// full path of the LibGuides XML export (keep it outside the web folder); empty = control/guides/lgimporter/libguides.xml
$libguides_xml_path = "";

$booklist_primo_domain = "";
$booklist_primo_vid = "";
$booklist_primo_institution_code = "";
$booklist_primo_api_key = "";

////////////////////////////////////////////
//Stats settings
////////////////////////////////////////////
$stats_enabled = FALSE;

////////////////////////////////////////////
//Blackboard LTI Settings
////////////////////////////////////////////
$lti_enabled = FALSE;
$lti_secret = '';
$lti_sftp_server_url = '';
$lti_instructors_dir_path = '';
$lti_courses_dir_path = '';
$lti_service_account_username = '';
$lti_service_account_password = '';

////////////////////////////////////////////
//Questionpoint Chat settings
////////////////////////////////////////////
// you can find your institution ID by logging into
// Questionpoint and looking in the top right corner
// e.g. 13969
$qp_inst_id = '';

// WebPAC III

$webpac_cat_action = "";

////////////////////////////////////////////
//Enforce https in uploads url
////////////////////////////////////////////
$enforce_https_upload_url = FALSE;

////////////////////////////////////////////
// Mapbox config vars: access token (API key) + home coordinates
////////////////////////////////////////////
$mapbox_access_token = "";
$mapbox_home_coords = "";

////////////////////////////////////////////
// Setting WorldCat Search default URL
////////////////////////////////////////////
$worldcat_search_url = 'https://worldcat.org/search';

////////////////////////////////////////////
// Chat config vars: LibraryH3lp
////////////////////////////////////////////
$chat_jid = "";
$chat_src = "";
$chat_height = "";
$chat_width = "";

////////////////////////////////////////////
// Ex Libris API Key
////////////////////////////////////////////
$exlibris_api_key = "";


////////////////////////////////////////////
// HTTPS: send every visitor to https:// (set by the installer when "Always use HTTPS" is ticked).
// Behind a TLS-terminating proxy on a private address, X-Forwarded-Proto is honoured.
////////////////////////////////////////////
$sp_force_https = FALSE;

// Guide version history: how many saved versions to keep per guide (minimum 5).
$sp_guide_versions_keep = 50;

////////////////////////////////////////////
// Secrets from the environment (optional).
// Any of these environment variables, or the same KEY=value lines in a .env file OUTSIDE the web
// root (path in SP_ENV_FILE, default: the folder above SubjectsPlus), override the values above,
// so the database password and keys need not be stored in this file:
//   SP_DB_HOST SP_DB_PORT SP_DB_NAME SP_DB_USER SP_DB_PASSWORD
//   SP_SALT SP_ENCRYPTION_KEY SP_API_KEY SP_SMTP_PASSWORD
////////////////////////////////////////////
$sp_env_map = array( 'SP_DB_HOST' => 'hname', 'SP_DB_PORT' => 'db_port', 'SP_DB_NAME' => 'dbName_SPlus', 'SP_DB_USER' => 'uname',
                     'SP_DB_PASSWORD' => 'pword', 'SP_SALT' => 'salt', 'SP_ENCRYPTION_KEY' => 'sp_encryption_key',
                     'SP_API_KEY' => 'api_key', 'SP_SMTP_PASSWORD' => 'email_password' );
$sp_env_file = getenv( 'SP_ENV_FILE' ) ?: dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . '.env';
$sp_env_vals = array();
if ( is_file( $sp_env_file ) && is_readable( $sp_env_file ) ) {
	foreach ( (array) @file( $sp_env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $sp_env_line ) {
		if ( preg_match( '/^\s*(?:export\s+)?([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/', $sp_env_line, $sp_env_m ) && isset( $sp_env_map[ $sp_env_m[1] ] ) ) {
			$sp_env_vals[ $sp_env_m[1] ] = trim( trim( $sp_env_m[2] ), "\"'" );
		}
	}
}
foreach ( $sp_env_map as $sp_env_key => $sp_env_var ) {
	$sp_env_val = getenv( $sp_env_key );
	if ( $sp_env_val === false && isset( $sp_env_vals[ $sp_env_key ] ) ) {
		$sp_env_val = $sp_env_vals[ $sp_env_key ];
	}
	if ( $sp_env_val !== false && $sp_env_val !== '' ) {
		$$sp_env_var = $sp_env_val;
	}
}
unset( $sp_env_map, $sp_env_file, $sp_env_vals, $sp_env_line, $sp_env_m, $sp_env_key, $sp_env_var, $sp_env_val );

?>