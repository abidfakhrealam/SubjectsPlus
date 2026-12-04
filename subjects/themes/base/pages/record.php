<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * record.php?id=N            opens the database (its main link, through the proxy when its access needs it).
 *                            Guide boxes and the "New resources" lists link here.
 * record.php?id=N&loc=M      opens another location of the record (4.8.6).
 * record.php?id=N&view=details  the record's page: description, subjects, every location with its access and note (4.8.6).
 *
 * The main link is the location chosen in the record editor ("Main link"), else the first location on the A–Z list,
 * else the first location of the record.
 */

use SubjectsPlus\Control\DatabaseFinder;
use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\RecordSettings;
use SubjectsPlus\Control\Schema;

$sp_id  = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? (int) $_GET['id'] : 0;
$sp_404 = function () use ( $PublicPath ) {
	header( 'Location: ' . $PublicPath . 'blank-404.php' );
	exit;
};
if ( $sp_id <= 0 ) {
	$sp_404();
}

// ---------------------------------------------------------------- the record's page
if ( ( $_GET['view'] ?? '' ) === 'details' ) {
	$r = DatabaseFinder::record( $sp_id );
	if ( ! $r ) {
		$sp_404();
	}
	$e           = fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
	$page_title  = trim( $r['pre'] . ' ' . $r['title'] );
	$description = trim( mb_strimwidth( trim( html_entity_decode( strip_tags( $r['description'] ), ENT_QUOTES, 'UTF-8' ) ), 0, 160, '…' ) );
	$sp_open     = 'record.php?id=' . $sp_id;
	$sp_main     = array( 'url' => $r['url'], 'access' => $r['access'], 'access_name' => $r['access_name'], 'note' => $r['note'], 'help' => $r['help'] );
	include( theme_file( 'includes/header.php', $subjects_theme ) );
	?>
<div class="sp-listing sp-record">
	<div class="sp-listing__main">
		<section class="sp-card">
			<div class="sp-card__body">
				<p class="sp-record__tags">
					<span class="sp-finder__tag <?php echo DatabaseFinder::accessLabel( $r['access'], $r['access_name'] ) === 'Open to everyone' ? 'sp-finder__tag--open' : 'sp-finder__tag--signin'; ?>"><?php echo $e( sp__( DatabaseFinder::accessLabel( $r['access'], $r['access_name'] ) ) ); ?></span>
					<?php if ( $r['trial'] ) : ?><span class="sp-finder__tag sp-finder__tag--trial"><?php echo $e( sp__( 'On trial' ) ); ?></span><?php endif; ?>
					<?php foreach ( $r['tags'] as $t ) : if ( isset( DatabaseFinder::features()[ $t ] ) ) : ?><span class="sp-finder__tag"><?php echo $e( sp__( DatabaseFinder::features()[ $t ] ) ); ?></span><?php endif; endforeach; ?>
				</p>
				<?php if ( $r['alt'] !== '' ) : ?><p class="sp-finder__alt"><?php echo $e( sp__( 'Also called' ) . ' ' . $r['alt'] ); ?></p><?php endif; ?>
				<?php if ( trim( strip_tags( $r['description'] ) ) !== '' ) : ?><div class="sp-record__desc"><?php echo sp_staff_purifier()->purify( (string) $r['description'] ); // staff HTML, cleaned for display ?></div><?php endif; ?>
				<?php if ( trim( strip_tags( $r['note'] ) ) !== '' ) : ?><div class="sp-record__note"><?php echo sp_staff_purifier()->purify( (string) $r['note'] ); ?></div><?php endif; ?>
				<p class="sp-finder__actions">
					<a class="pure-button pure-button-primary" href="<?php echo $e( $sp_open ); ?>"><?php echo $e( sp__( 'Open database' ) ); ?></a>
					<?php if ( preg_match( '#^https?://#i', $r['help'] ) ) : ?><a href="<?php echo $e( $r['help'] ); ?>"><?php echo $e( sp__( 'How to search it' ) ); ?></a><?php endif; ?>
				</p>
			</div>
		</section>
		<?php if ( ! empty( $r['locations'] ) ) : ?>
		<section class="sp-card" aria-labelledby="sp-rec-locs">
			<div class="sp-card__title"><h2 id="sp-rec-locs"><?php echo $e( sp__( 'Also available' ) ); ?></h2></div>
			<div class="sp-card__body">
				<ul class="sp-record__locs">
				<?php foreach ( $r['locations'] as $l ) :
					$lab = DatabaseFinder::locationLabel( $l ); ?>
					<li>
						<?php if ( preg_match( '#^https?://#i', html_entity_decode( $l['url'], ENT_QUOTES, 'UTF-8' ) ) ) : ?>
							<a href="<?php echo $e( 'record.php?id=' . $sp_id . '&loc=' . $l['id'] ); ?>"><?php echo $e( $lab !== '' ? $lab : sp__( 'Another link' ) ); ?></a>
						<?php else : ?><strong><?php echo $e( $lab ); ?></strong><?php endif; ?>
						<?php if ( $l['trial'] ) : ?><span class="sp-finder__tag sp-finder__tag--trial"><?php echo $e( sp__( 'On trial' ) ); ?></span><?php endif; ?>
						<?php if ( trim( strip_tags( $l['note'] ) ) !== '' ) : ?><div class="sp-record__note"><?php echo sp_staff_purifier()->purify( (string) $l['note'] ); ?></div><?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			</div>
		</section>
		<?php endif; ?>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo $e( sp__( 'About this database' ) ); ?>">
		<?php
		$sp_rows = '';
		if ( $r['vendor'] !== '' ) {
			$sp_rows .= '<dt>' . $e( sp__( 'Publisher' ) ) . '</dt><dd><a href="' . $e( DatabaseFinder::url( DatabaseFinder::filters( array() ), array( 'vendor' => $r['vendor'] ) ) ) . '">' . $e( $r['vendor'] ) . '</a></dd>';
		}
		if ( $r['types'] ) {
			$sp_rows .= '<dt>' . $e( sp__( 'Type' ) ) . '</dt><dd>' . $e( implode( ', ', $r['types'] ) ) . '</dd>';
		}
		if ( $r['subjects'] ) {
			$links = array();
			foreach ( $r['subjects'] as $sid => $sname ) {
				$links[] = '<a href="' . $e( DatabaseFinder::url( DatabaseFinder::filters( array() ), array( 'subject' => array( (int) $sid ) ) ) ) . '">' . $e( $sname ) . '</a>';
			}
			$sp_rows .= '<dt>' . $e( sp__( 'Subjects' ) ) . '</dt><dd>' . implode( ', ', $links ) . '</dd>';
		}
		if ( $sp_rows !== '' ) {
			echo sp_card( sp__( 'About this database' ), '<dl class="sp-record__facts">' . $sp_rows . '</dl>' );
		}
		echo sp_card( sp__( 'More databases' ), '<p><a href="databases.php">' . $e( sp__( 'Back to the database list' ) ) . '</a></p>' );
		?>
	</aside>
</div>
	<?php
	include( theme_file( 'includes/footer.php', $subjects_theme ) );
	return;
}

// ---------------------------------------------------------------- open the database
$db      = ( new Querier() )->getConnection();
$primary = Schema::hasColumn( 'title', 'primary_location_id' ) ? 't.primary_location_id' : '0';
$st      = $db->prepare( "SELECT l.location_id, l.location, l.access_restrictions, l.eres_display, $primary AS primary_location
	FROM title t JOIN location_title lt ON lt.title_id = t.title_id JOIN location l ON l.location_id = lt.location_id
	WHERE t.title_id = :id ORDER BY l.location_id" );
$st->execute( array( ':id' => $sp_id ) );
$rows = $st->fetchAll( \PDO::FETCH_ASSOC );
$pick = null;
$loc  = isset( $_GET['loc'] ) && is_scalar( $_GET['loc'] ) ? (int) $_GET['loc'] : 0;
foreach ( $rows as $row ) {
	if ( $loc > 0 ) {
		if ( (int) $row['location_id'] === $loc ) {
			$pick = $row;
		}
		continue;
	}
	if ( (int) $row['location_id'] === (int) $row['primary_location'] ) {
		$pick = $row; // the main link
		break;
	}
	if ( $pick === null || ( $pick['eres_display'] !== 'Y' && $row['eres_display'] === 'Y' ) ) {
		$pick = $row; // else the first one on the A–Z list, else the first one
	}
}
if ( ! $pick ) {
	$sp_404();
}
$link = html_entity_decode( (string) $pick['location'], ENT_QUOTES, 'UTF-8' ); // stored HTML-escaped (&amp;)
if ( ! preg_match( '#^https?://#i', $link ) ) {
	header( 'Location: ' . $PublicPath . 'record.php?id=' . $sp_id . '&view=details' ); // a call number: nothing to open
	exit;
}
if ( RecordSettings::usesProxy( $pick['access_restrictions'] ) ) {
	$link = sp_access_url( $link, $pick['access_restrictions'] );
}
header( 'Location: ' . $link );
