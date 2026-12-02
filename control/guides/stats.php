<?php
/**
 * @file stats.php
 * @brief Guide statistics for guide editors: views, tab clicks and link clicks of the last 30 days.
 *
 * 4.8: values come from the public tracking endpoint (subjects/track.php), which anyone can call, so
 * every value is escaped (they were printed as they were) and only http(s) links are linked. When the
 * guide statistics are switched off ($stats_enabled), the page explains how to switch them on instead
 * of stopping. Original: Jamie Little (little9), Aug 2016.
 */

use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\Stats;

$subcat     = "guides";
$page_title = "Guide Statistics";

include( "../includes/header.php" );

global $stats_enabled;

/** A link only for http(s) addresses; everything else is shown as text. */
function sp_stats_link( $url ) {
	$url = (string) $url;
	if ( preg_match( '~^https?://~i', $url ) ) {
		return '<a href="' . sp_h( $url ) . '" target="_blank" rel="noopener noreferrer">' . sp_h( $url ) . '</a>';
	}

	return sp_h( $url );
}
?>
<div class="sp-page sp-section-page">
  <header class="sp-section-head">
    <div>
      <p class="sp-eyebrow"><?php echo sp_h( sp__( 'Guides' ) ); ?></p>
      <h1><?php echo sp_h( sp__( 'Guide statistics' ) ); ?></h1>
      <p class="sp-section-head__lead"><?php echo sp_h( sp__( 'How often guides, their tabs and their links were used in the last 30 days.' ) ); ?></p>
    </div>
    <?php if ( ! empty( $_SESSION['admin'] ) ) { ?>
      <a class="sp-btn sp-btn--secondary" href="../admin/stats.php"><?php echo sp_h( sp__( 'Site usage statistics' ) ); ?></a>
    <?php } ?>
  </header>
<?php
if ( ! $stats_enabled ) {
	echo '<div class="sp-notice" role="status"><p><strong>' . sp_h( sp__( 'Guide statistics are switched off.' ) ) . '</strong></p><p>'
	     . ( ! empty( $_SESSION['admin'] )
			? sprintf( sp_h( sp__( 'Turn them on in %1$s (Guides → Enable Stats). Visits are already counted: %2$s shows them for the whole site.' ) ),
				'<a href="../edit-config.php">' . sp_h( sp__( 'Config Site' ) ) . '</a>', '<a href="../admin/stats.php">' . sp_h( sp__( 'Admin → Usage Statistics' ) ) . '</a>' )
			: sp_h( sp__( 'Ask an administrator to turn them on (Config Site → Guides → Enable Stats).' ) ) )
	     . '</p></div></div>';
	include( "../includes/footer.php" );
	exit;
}

$db         = new Querier;
$stats      = new Stats( $db );
$last_month = (int) $stats->getTotalViewsFromLastMonth();
$total      = (int) $stats->getAllTotalViews();
$since      = $stats->emptyStats() ? '' : $stats->getFirstRecordMonthAndYear();
$per_guide  = (array) $stats->getTotalViewsPerGuide();
$tabs       = (array) $stats->getTopTabsPerGuide();
$links      = (array) $stats->getTopExternalLinks();
$top        = $per_guide ? max( 1, (int) $per_guide[0]['num'] ) : 1;
?>
  <div class="sp-kpis">
    <div class="sp-kpi"><span class="sp-kpi__value"><?php echo number_format( $last_month ); ?></span><span class="sp-kpi__label"><?php echo sp_h( sp__( 'Guide views, last 30 days' ) ); ?></span></div>
    <div class="sp-kpi"><span class="sp-kpi__value"><?php echo number_format( $total ); ?></span><span class="sp-kpi__label"><?php echo sp_h( $since !== '' ? sprintf( sp__( 'Guide views since %s' ), $since ) : sp__( 'Guide views in total' ) ); ?></span></div>
    <div class="sp-kpi"><span class="sp-kpi__value"><?php echo number_format( count( $per_guide ) ); ?></span><span class="sp-kpi__label"><?php echo sp_h( sp__( 'Guides viewed, last 30 days' ) ); ?></span></div>
    <div class="sp-kpi"><span class="sp-kpi__value"><?php echo number_format( array_sum( array_map( function ( $r ) { return (int) $r['num']; }, $links ) ) ); ?></span><span class="sp-kpi__label"><?php echo sp_h( sp__( 'Link clicks, last 30 days' ) ); ?></span></div>
  </div>

  <section class="sp-panel" aria-labelledby="st-guides">
    <h2 class="sp-panel__title" id="st-guides"><?php echo sp_h( sp__( 'Views per guide' ) ); ?></h2>
    <?php if ( ! $per_guide ) { ?>
      <p class="sp-meta"><?php echo sp_h( sp__( 'No guide views in the last 30 days.' ) ); ?></p>
    <?php } else { ?>
    <table class="stats-table sp-table">
      <thead><tr><th scope="col"><?php echo sp_h( sp__( 'Guide' ) ); ?></th><th scope="col" class="sp-num"><?php echo sp_h( sp__( 'Views' ) ); ?></th><th scope="col"><span class="sp-visually-hidden"><?php echo sp_h( sp__( 'Share of the most viewed guide' ) ); ?></span></th></tr></thead>
      <tbody>
      <?php foreach ( $per_guide as $r ) { $n = (int) $r['num']; ?>
        <tr>
          <td><?php echo sp_h( (string) $r['page_title'] ); ?></td>
          <td class="sp-num" data-order="<?php echo $n; ?>"><?php echo number_format( $n ); ?></td>
          <td class="sp-bar-cell" aria-hidden="true"><span class="sp-bar" style="--sp-bar: <?php echo round( 100 * $n / $top, 1 ); ?>%"></span></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <?php } ?>
  </section>

  <div class="sp-two-col">
    <section class="sp-panel" aria-labelledby="st-tabs">
      <h2 class="sp-panel__title" id="st-tabs"><?php echo sp_h( sp__( 'Tab clicks' ) ); ?></h2>
      <?php if ( ! $tabs ) { ?>
        <p class="sp-meta"><?php echo sp_h( sp__( 'No tab clicks in the last 30 days.' ) ); ?></p>
      <?php } else { ?>
      <table class="stats-table sp-table">
        <thead><tr><th scope="col"><?php echo sp_h( sp__( 'Tab' ) ); ?></th><th scope="col"><?php echo sp_h( sp__( 'Guide' ) ); ?></th><th scope="col" class="sp-num"><?php echo sp_h( sp__( 'Clicks' ) ); ?></th></tr></thead>
        <tbody>
        <?php foreach ( $tabs as $r ) { ?>
          <tr><td><?php echo sp_h( (string) $r['tab_name'] ); ?></td><td><?php echo sp_h( (string) $r['subject_short_form'] ); ?></td><td class="sp-num"><?php echo number_format( (int) $r['num'] ); ?></td></tr>
        <?php } ?>
        </tbody>
      </table>
      <?php } ?>
    </section>

    <section class="sp-panel" aria-labelledby="st-links">
      <h2 class="sp-panel__title" id="st-links"><?php echo sp_h( sp__( 'Link clicks' ) ); ?></h2>
      <?php if ( ! $links ) { ?>
        <p class="sp-meta"><?php echo sp_h( sp__( 'No link clicks in the last 30 days.' ) ); ?></p>
      <?php } else { ?>
      <table class="stats-table sp-table">
        <thead><tr><th scope="col"><?php echo sp_h( sp__( 'Guide' ) ); ?></th><th scope="col"><?php echo sp_h( sp__( 'Link' ) ); ?></th><th scope="col" class="sp-num"><?php echo sp_h( sp__( 'Clicks' ) ); ?></th></tr></thead>
        <tbody>
        <?php foreach ( $links as $r ) { ?>
          <tr><td><?php echo sp_h( (string) $r['guide_name'] ); ?></td><td class="sp-break"><?php echo sp_stats_link( $r['link_url'] ); ?></td><td class="sp-num"><?php echo number_format( (int) $r['num'] ); ?></td></tr>
        <?php } ?>
        </tbody>
      </table>
      <?php } ?>
    </section>
  </div>
</div>

<script src="<?php echo sp_h( $AssetPath ); ?>jquery/datatables-1.13.11/jquery.dataTables.min.js"></script>
<link rel="stylesheet" type="text/css" href="<?php echo sp_h( $AssetPath ); ?>jquery/datatables-1.13.11/jquery.dataTables.min.css">
<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>">
  $(function () {
    $('.stats-table').each(function () {
      if ($(this).find('tbody tr').length > 10) { $(this).DataTable({ order: [] }); }
    });
  });
</script>
<?php
include( "../includes/footer.php" );
