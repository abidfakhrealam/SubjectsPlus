<?php
/**
 * @file index.php
 * @brief Admin home: the same groups as the Admin menu, the settings of each section, recent activity.
 *
 * 4.8: was a column of separate boxes (users, staff map, guides, departments, sources, …) that did not
 * match the menu. Original: agdarby, Dec 2012.
 */
use SubjectsPlus\Control\BuildNav;

$subcat     = "admin";
$page_title = "Admin SubjectsPlus";

include( "../includes/header.php" );

$recent_activity = seeRecentChanges( "", 20 );
$menus           = BuildNav::menus();

// administrator pages kept in the section menus (Records, Guides, FAQs) are listed here too
$section_settings = array();
foreach ( array( 'records', 'guides', 'faq' ) as $k ) {
	foreach ( $menus[ $k ]['groups'] as $g ) {
		foreach ( $g['links'] as $l ) {
			if ( $l[2] === 'admin' ) {
				$section_settings[] = array( $l[0], $l[1], $menus[ $k ]['label'] . ( ! empty( $l[3] ) ? ' · ' . $l[3] : '' ) );
			}
		}
	}
}
$extra = array(
	array( sp__( 'Staff map' ), $CpanelPath . 'admin/staff_map.php', sp__( 'Addresses of staff (confidential)' ) ),
	array( sp__( "Check all records' links" ), $CpanelPath . 'guides/link_checker.php?type=records', sp__( 'Link checker for every record' ) ),
);
if ( ! empty( $use_disciplines ) ) {
	$extra[] = array( sp__( 'Manage Disciplines' ), $CpanelPath . 'admin/disciplines.php', '' );
}

/** One group of links as a panel. */
function sp_admin_group( $title, array $links, $id ) {
	$out = '<section class="sp-panel sp-admin-group" aria-labelledby="' . $id . '"><h2 class="sp-panel__title" id="' . $id . '">' . sp_h( $title ) . '</h2><ul class="sp-linklist sp-linklist--described">';
	foreach ( $links as $l ) {
		$desc = $l[3] ?? ( $l[2] ?? '' );
		$desc = in_array( $desc, array( 'admin', 'records', 'faq', 'videos', 'talkback' ), true ) ? '' : $desc;
		$out .= '<li><a href="' . sp_h( $l[1] ) . '"><span class="sp-mega__label">' . sp_h( $l[0] ) . '</span>'
		      . ( $desc !== '' ? '<span class="sp-mega__desc">' . sp_h( $desc ) . '</span>' : '' ) . '</a></li>';
	}

	return $out . '</ul></section>';
}
?>
<div class="sp-page sp-section-page">
  <?php echo sp_section_head( sp__( 'Admin' ), sp__( 'Administration' ), sp__( 'Site settings, people, content tools and the state of the system.' ),
	  array( array( sp__( 'Add new user' ), 'user.php', true ), array( sp__( 'System health' ), 'health.php' ), array( sp__( 'Recycle bin' ), 'recycle_bin.php' ) ) ); ?>

  <div class="sp-admin-groups">
    <?php
    foreach ( $menus['admin']['groups'] as $i => $g ) {
	    echo sp_admin_group( $g['title'], $g['links'], 'adm-g' . $i );
    }
    echo sp_admin_group( sp__( 'Section settings' ), array_merge( $section_settings, $extra ), 'adm-sections' );
    ?>
  </div>

  <section class="sp-panel sp-mt" aria-labelledby="adm-recent">
    <h2 class="sp-panel__title" id="adm-recent"><?php echo sp_h( sp__( 'Recent activity (all staff)' ) ); ?></h2>
    <div class="sp-workspace__recent"><?php echo $recent_activity; ?></div>
  </section>
</div>
<?php
include( "../includes/footer.php" );
