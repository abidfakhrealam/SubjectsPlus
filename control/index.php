<?php
/**
 * @file index.php
 * @brief Splash page for admin (after successful login)
 *
 * @author adarby
 * @date May 2011
 */

use SubjectsPlus\Control\Staff;
use SubjectsPlus\Control\Stats;
use SubjectsPlus\Control\Querier;

$page_title = "SubjectsPlus";
$subcat     = "home";

include( __DIR__ . '/includes/header.php' );


$full_name = $_SESSION["fname"] . " " . $_SESSION["lname"];


$recent_activity = seeRecentChanges( $_SESSION["staff_id"] );



$user = new Staff( $_SESSION["staff_id"] );

$headshot = $user->getHeadshot( $_SESSION["email"], "medium" );

//////////////
//Permissions
//////////////
$mod_bio           = "";
$mod_photo         = "";
$view_contact_info = "";


if ( $_SESSION['user_type_id'] == '1' ) {
	// allow user to update their own bio?
	if ( isset( $user_bio_update ) && $user_bio_update == true ) {
		$mod_bio = "<p class=\"star-class\"><a href=\"includes/set_bio.php?staff_id=" . $_SESSION['staff_id'] . "\" class=\"showsmall\">" . _( "Update Your Biographical Details" ) . "</a></p>";
	}
	// allow user to update their own photo?
	if ( isset( $user_photo_update ) && $user_photo_update == true ) {
		$mod_photo = "<p class=\"star-class\"><a href=\"includes/set_picture.php?staff_id=" . $_SESSION['staff_id'] . "\" id=\"load_photo\">" . _( "Update Headshot" ) . "</a></p>";

	}
}

// administrators and supervisors can export staff contact information
if ( isset( $_SESSION["admin"] ) || isset( $_SESSION["supervisor"] ) ) {
	$view_contact_info = "<p class=\"star-class\"><a href=\"admin/contacts.php\">" . _( "View/Export Staff Contact Info" ) . "</a></p>";
}

// Unncessary if someone is using shibboleth authentication

$reset_password = "<p class=\"star-class\"><a href=\"includes/set_password.php?staff_id=" . $_SESSION["staff_id"] . "\" id=\"reset_password\">" . _( "Reset Password" ) . "</a></p>";

if ( isset( $use_shibboleth ) ) {
	// $use_shibboleth var exists, but is it set to true?
	if ( $use_shibboleth == true ) {
		$reset_password = "";
	}
}

// sections this person can open (same permissions as the staff menu)
$sp_can   = function ( $k ) { return isset( $_SESSION[ $k ] ) && (int) $_SESSION[ $k ] === 1; };
$sp_cards = array();
if ( $sp_can( 'records' ) ) {
	$sp_cards[] = array( 'guides/', 'fa-book', sp__( 'Guides' ), sp__( 'Browse and edit research guides' ) );
	$sp_cards[] = array( 'records/', 'fa-database', sp__( 'Records' ), sp__( 'Databases and other resources' ) );
}
if ( $sp_can( 'faq' ) ) {
	$sp_cards[] = array( 'faq/', 'fa-question-circle', sp__( 'FAQs' ), sp__( 'Questions and answers' ) );
}
if ( $sp_can( 'talkback' ) ) {
	$sp_cards[] = array( 'talkback/', 'fa-comments', sp__( 'TalkBack' ), sp__( 'Feedback from visitors' ) );
}
if ( $sp_can( 'videos' ) ) {
	$sp_cards[] = array( 'videos/', 'fa-play-circle', sp__( 'Videos' ), sp__( 'Tutorials and recordings' ) );
}
if ( $sp_can( 'admin' ) ) {
	$sp_cards[] = array( 'admin/', 'fa-cogs', sp__( 'Admin' ), sp__( 'Users, site settings, system' ) );
}
$sp_current_bg = (string) ( $_SESSION['css'] ?? '' );
?>

<div class="sp-workspace">
  <header class="sp-workspace__head">
    <div>
      <p class="sp-eyebrow"><?php echo sp_h( sp__( 'Workspace' ) ); ?></p>
      <h1><?php printf( sp_h( sp__( 'Hello, %s' ) ), sp_h( (string) ( $_SESSION['fname'] ?: $full_name ) ) ); ?></h1>
      <p class="sp-workspace__lead"><?php echo sp_h( sprintf( sp__( 'Manage research guides, resources, FAQs and learning media for %s.' ), sp_site_name() ) ); ?></p>
    </div>
    <a class="sp-btn sp-btn--secondary sp-workspace__public" href="<?php echo sp_h( $PublicPath ); ?>" target="_blank" rel="noopener">
      <i class="fa fa-external-link" aria-hidden="true"></i> <?php echo sp_h( sp__( 'View public site' ) ); ?><span class="sp-visually-hidden"> <?php echo sp_h( sp__( '(opens in a new tab)' ) ); ?></span>
    </a>
  </header>

  <?php if ( $sp_cards ) { ?>
  <nav class="sp-workspace__cards" aria-label="<?php echo sp_h( sp__( 'Sections' ) ); ?>">
    <?php foreach ( $sp_cards as $c ) { ?>
      <a class="sp-workspace__card" href="<?php echo sp_h( $c[0] ); ?>">
        <i class="fa <?php echo sp_h( $c[1] ); ?>" aria-hidden="true"></i>
        <span class="sp-workspace__card-title"><?php echo sp_h( $c[2] ); ?></span>
        <span class="sp-workspace__card-desc"><?php echo sp_h( $c[3] ); ?></span>
      </a>
    <?php } ?>
  </nav>
  <?php } ?>

  <div class="sp-workspace__grid">
    <div class="sp-workspace__col">
      <section class="sp-panel" aria-labelledby="ws-me">
        <h2 id="ws-me" class="sp-panel__title"><?php echo sp_h( sp__( 'Your account' ) ); ?></h2>
        <div class="sp-workspace__me">
          <div class="sp-workspace__photo"><?php print $headshot; ?></div>
          <div>
            <p class="sp-workspace__name"><?php echo sp_h( $full_name ); ?></p>
            <p class="sp-meta"><?php echo sp_h( (string) $_SESSION['email'] ); ?></p>
          </div>
        </div>
        <ul class="sp-linklist">
          <li><a href="admin/profile.php"><?php echo sp_h( sp__( 'Edit your profile' ) ); ?></a></li>
          <li><a href="two-factor.php"><?php echo sp_h( sp__( 'Two-factor sign-in' ) ); ?></a></li>
          <?php
          // the older links (password, biography, photo, staff contacts) keep their own pop-up pages
          foreach ( array( $reset_password, $mod_bio, $mod_photo, $view_contact_info ) as $sp_l ) {
              if ( $sp_l !== '' ) {
                  echo '<li>' . strip_tags( $sp_l, '<a>' ) . '</li>';
              }
          }
          ?>
        </ul>
      </section>

      <?php
      $sp_quick = array();
      if ( $user->userCan( 'records' ) ) { $sp_quick[] = array( 'records/record.php', sp__( 'New record' ) ); }
      if ( $user->userCan( 'allguides' ) || $user->userCan( 'records' ) ) { $sp_quick[] = array( 'guides/metadata.php', sp__( 'New guide' ) ); }
      if ( $user->userCan( 'faq' ) ) { $sp_quick[] = array( 'faq/faq.php', sp__( 'New FAQ' ) ); }
      if ( $sp_quick ) { ?>
      <section class="sp-panel" aria-labelledby="ws-quick">
        <h2 id="ws-quick" class="sp-panel__title"><?php echo sp_h( sp__( 'Create' ) ); ?></h2>
        <div class="sp-workspace__quick">
          <?php foreach ( $sp_quick as $q ) { ?>
            <a class="sp-btn sp-btn--secondary" href="<?php echo sp_h( $q[0] ); ?>"><i class="fa fa-plus" aria-hidden="true"></i> <?php echo sp_h( $q[1] ); ?></a>
          <?php } ?>
        </div>
      </section>
      <?php } ?>

      <section class="sp-panel" aria-labelledby="ws-bg">
        <h2 id="ws-bg" class="sp-panel__title"><?php echo sp_h( sp__( 'Page background' ) ); ?></h2>
        <form id="sp-bg-form" class="sp-workspace__bg" action="includes/config_bits.php" method="post">
          <fieldset>
            <legend class="sp-visually-hidden"><?php echo sp_h( sp__( 'Background of the staff pages' ) ); ?></legend>
            <?php foreach ( (array) $all_bgs as $value ) { $value = (string) $value; ?>
              <label class="sp-workspace__bg-option sp-bg-swatch--<?php echo sp_h( $value ); ?>">
                <input type="radio" name="css_file" value="<?php echo sp_h( $value ); ?>"<?php echo ( $sp_current_bg === $value || ( $sp_current_bg === '' && $value === 'basic' ) ) ? ' checked' : ''; ?>>
                <span class="sp-workspace__bg-sample" aria-hidden="true"></span>
                <span><?php echo sp_h( ucfirst( $value ) ); ?></span>
              </label>
            <?php } ?>
          </fieldset>
          <input type="hidden" name="type" value="set_css">
          <input type="hidden" name="sp_csrf" value="<?php echo sp_h( sp_csrf_token() ); ?>">
          <p id="bg_feedback" class="sp-meta" role="status"></p>
          <noscript><button type="submit" class="sp-btn"><?php echo sp_h( sp__( 'Save' ) ); ?></button></noscript>
        </form>
      </section>
    </div>

    <div class="sp-workspace__col sp-workspace__col--wide">
      <?php
      global $stats_enabled;
      $staff_short_forms = null;
      if ( $stats_enabled ) {
          $db                = new Querier;
          $stats             = new Stats( $db );
          $staff_short_forms = $stats->getStaffShortForms( $_SESSION['staff_id'] );
      }
      if ( $stats_enabled && $staff_short_forms ) { ?>
      <section class="sp-panel" aria-labelledby="ws-views">
        <h2 id="ws-views" class="sp-panel__title"><?php echo sp_h( sp__( 'Your guide views last month' ) ); ?></h2>
        <table class="stats-table sp-table">
          <thead><tr><th scope="col"><?php echo sp_h( sp__( 'Guide' ) ); ?></th><th scope="col"><?php echo sp_h( sp__( 'Views' ) ); ?></th></tr></thead>
          <tbody>
          <?php foreach ( $staff_short_forms as $staff_short_form ) {
              $view_count = $stats->getShortFormCount( $staff_short_form['shortform'] ); ?>
            <tr>
              <td><a href="./guides/guide.php?subject_id=<?php echo (int) $staff_short_form[0]; ?>"><?php echo sp_h( (string) $staff_short_form['subject'] ); ?></a></td>
              <td><?php echo (int) ( $view_count[0]['view_count'] ?? 0 ); ?></td>
            </tr>
          <?php } ?>
          </tbody>
        </table>
      </section>
      <?php } ?>

      <section class="sp-panel" aria-labelledby="ws-recent">
        <h2 id="ws-recent" class="sp-panel__title"><?php echo sp_h( sp__( 'Recent activity' ) ); ?></h2>
        <p class="sp-meta"><?php echo sp_h( sp__( 'You have recently added or edited:' ) ); ?></p>
        <div class="sp-workspace__recent"><?php echo $recent_activity; ?></div>
      </section>
    </div>
  </div>
</div>

<?php
//first time pop up after installation
if ( isset( $_SESSION['firstInstall'] ) && $_SESSION['firstInstall'] == 1 ) {
	?>
    <a id="add" style="display:none;"></a>
    <script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript">
        jQuery(document).ready(function ($) {
            $('#add').colorbox(
                {
                    iframe: true,
                    innerWidth: 800,
                    innerHeight: 600,
                    open: true,
                    href: 'includes/firstTimeInstall.php'
                });
        });
    </script>
	<?php
	unset( $_SESSION['firstInstall'] );
}
//first time pop up after update
if ( isset( $_SESSION['firstUpdate'] ) && $_SESSION['firstUpdate'] == 1 ) {
	?>
    <a id="add"></a>
    <script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>" type="text/javascript">
        jQuery(document).ready(function ($) {
            $('#add').colorbox(
                {
                    iframe: true,
                    innerWidth: 800,
                    innerHeight: 600,
                    open: true,
                    href: 'includes/firstTimeUpdate.php'
                });
        });
    </script>
	<?php
	unset( $_SESSION['firstUpdate'] );
}

include( "includes/footer.php" );
?>


<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>">
    // page background: saved for this person and applied straight away
    $(function () {
        var form = document.getElementById('sp-bg-form');
        if (!form) return;
        form.addEventListener('change', function (e) {
            if (!e.target || e.target.name !== 'css_file') return;
            var choice = e.target.value, out = document.getElementById('bg_feedback');
            $.ajax({ url: form.action, method: 'POST', dataType: 'json', data: $(form).serialize() })
                .done(function (r) {
                    var link = document.getElementById('css_choice');
                    if (!link) {
                        link = document.createElement('link');
                        link.id = 'css_choice';
                        link.rel = 'stylesheet';
                        document.head.appendChild(link);
                    }
                    link.href = <?php echo json_encode( $AssetPath . 'css/theme/' ); ?> + encodeURIComponent(r.css) + '.css';
                    out.textContent = r.message;
                })
                .fail(function (x) {
                    out.textContent = (x.responseJSON && x.responseJSON.message) || <?php echo json_encode( sp__( 'The background could not be saved.' ) ); ?>;
                });
        });
    });
</script>

<script src="<?php print $AssetPath; ?>jquery/datatables-1.13.11/jquery.dataTables.min.js"></script>
<link rel="stylesheet" type="text/css" href="<?php print $AssetPath; ?>jquery/datatables-1.13.11/jquery.dataTables.min.css">
<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>">
    $(document).ready(function () {
        if ($('.stats-table tbody tr').length > 10) { $('.stats-table').DataTable(); }
    });
</script>
