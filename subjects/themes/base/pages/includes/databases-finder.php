<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Databases A–Z with filters (4.8.4), included by pages/databases.php when Admin → Institution Settings →
 * "Databases page" is "filters" (the default) and the address has no ?letter= (old links keep the classic
 * list). Works without JavaScript: the filters are one GET form; js/public/sp-finder.js only applies a
 * filter as soon as it is ticked and folds the filters away on small screens.
 */
use SubjectsPlus\Control\DatabaseFinder;
use SubjectsPlus\Core\Html;

$sp_f   = DatabaseFinder::filters( $_GET );
$sp_res = DatabaseFinder::find( $sp_f );
$sp_fc  = $sp_res['facets'];
$e      = fn( $s ) => Html::e( (string) $s );
$sp_n   = fn( $n ) => number_format( (int) $n );

$page_title  = sp__( 'Databases A–Z' );
$description = sp__( 'Databases for articles, data, images and more, with filters by subject, type and access.' );
// 4.8.5: no jQuery (sp-finder.js is plain JavaScript)
$sp_active   = count( $sp_f['subject'] ) + count( $sp_f['type'] ) + count( $sp_f['access'] ) + count( $sp_f['feature'] )
	+ ( $sp_f['vendor'] !== '' ? 1 : 0 ) + ( $sp_f['az'] !== '' ? 1 : 0 ) + ( $sp_f['trial'] ? 1 : 0 );

include( theme_file( 'includes/header.php', $subjects_theme ) );

/** One group of checkboxes; $counts = [value => [label, count]]; values already chosen stay listed. */
$sp_group = function ( string $key, string $legend, array $counts, int $show = 8 ) use ( $sp_f, $e, $sp_n ): string {
	foreach ( $sp_f[ $key ] as $v ) {
		if ( ! isset( $counts[ $v ] ) ) {
			$counts[ $v ] = array( '…', 0 );
		}
	}
	if ( ! $counts ) {
		return '';
	}
	$out = '<fieldset class="sp-finder__group"><legend>' . $e( $legend ) . '</legend><ul>';
	$i   = 0;
	foreach ( $counts as $v => $c ) {
		$on   = in_array( $v, $sp_f[ $key ], true );
		$more = ++$i > $show && ! $on;
		$id   = 'f-' . $key . '-' . preg_replace( '/[^a-z0-9]+/i', '-', (string) $v );
		$out .= '<li' . ( $more ? ' class="sp-finder__more"' : '' ) . '><input type="checkbox" id="' . $e( $id ) . '" name="' . $e( $key ) . '[]" value="' . $e( $v ) . '"' . ( $on ? ' checked' : '' ) . '>'
			. '<label for="' . $e( $id ) . '">' . $e( $c[0] ) . '</label><span class="sp-finder__count" aria-label="' . $e( sprintf( sp__( '%s databases' ), $sp_n( $c[1] ) ) ) . '">' . $sp_n( $c[1] ) . '</span></li>';
	}
	$out .= '</ul>' . ( $i > $show ? '<button type="button" class="sp-finder__show-more" hidden>' . $e( sprintf( sp__( 'Show all %d' ), $i ) ) . '</button>' : '' ) . '</fieldset>';

	return $out;
};

// chips for the filters in use, each a link that removes it
$sp_chips = array();
foreach ( array( 'subject', 'type', 'access', 'feature' ) as $k ) {
	foreach ( $sp_f[ $k ] as $v ) {
		$label      = $sp_fc[ $k ][ $v ][0] ?? ( $k === 'feature' ? ( DatabaseFinder::features()[ $v ] ?? $v ) : '…' );
		$sp_chips[] = array( $label, DatabaseFinder::toggle( $sp_f, $k, $v ) );
	}
}
if ( $sp_f['vendor'] !== '' ) {
	$sp_chips[] = array( $sp_f['vendor'], DatabaseFinder::url( $sp_f, array( 'vendor' => '' ) ) );
}
if ( $sp_f['az'] !== '' ) {
	$sp_chips[] = array( sprintf( sp__( 'Starts with %s' ), $sp_f['az'] ), DatabaseFinder::url( $sp_f, array( 'az' => '' ) ) );
}
if ( $sp_f['trial'] ) {
	$sp_chips[] = array( sp__( 'On trial' ), DatabaseFinder::url( $sp_f, array( 'trial' => '' ) ) );
}
if ( $sp_f['q'] !== '' ) {
	$sp_chips[] = array( '“' . $sp_f['q'] . '”', DatabaseFinder::url( $sp_f, array( 'q' => '' ) ) );
}
?>
<div class="sp-finder" data-sp-finder>
	<form class="sp-finder__search" role="search" method="get" action="databases.php">
		<label for="sp-finder-q"><?php echo $e( sp__( 'Search databases' ) ); ?></label>
		<div class="sp-finder__searchrow">
			<input type="search" id="sp-finder-q" name="q" value="<?php echo $e( $sp_f['q'] ); ?>" placeholder="<?php echo $e( sp__( 'Name, topic or publisher' ) ); ?>">
			<?php foreach ( array( 'subject', 'type', 'access', 'feature' ) as $k ) : foreach ( $sp_f[ $k ] as $v ) : ?><input type="hidden" name="<?php echo $e( $k ); ?>[]" value="<?php echo $e( $v ); ?>"><?php endforeach; endforeach; ?>
			<button type="submit" class="pure-button pure-button-primary"><?php echo $e( sp__( 'Search' ) ); ?></button>
		</div>
	</form>

	<nav class="sp-finder__az" aria-label="<?php echo $e( sp__( 'Starts with' ) ); ?>">
		<a href="<?php echo $e( DatabaseFinder::url( $sp_f, array( 'az' => '' ) ) ); ?>"<?php echo $sp_f['az'] === '' ? ' aria-current="true"' : ''; ?>><?php echo $e( sp__( 'All' ) ); ?></a>
		<?php foreach ( array_merge( range( 'A', 'Z' ), array( '0-9' ) ) as $L ) : ?>
			<?php if ( ! empty( $sp_fc['az'][ $L ] ) ) : ?><a href="<?php echo $e( DatabaseFinder::url( $sp_f, array( 'az' => $L ) ) ); ?>"<?php echo $sp_f['az'] === $L ? ' aria-current="true"' : ''; ?>><?php echo $e( $L ); ?></a>
			<?php else : ?><span aria-disabled="true"><?php echo $e( $L ); ?></span><?php endif; ?>
		<?php endforeach; ?>
	</nav>

	<div class="sp-finder__body">
		<details class="sp-finder__filters" open>
			<summary><?php echo $e( sp__( 'Filters' ) ); ?><?php echo $sp_active ? ' <span class="sp-finder__badge">' . (int) $sp_active . '</span>' : ''; ?></summary>
			<form method="get" action="databases.php" class="sp-finder__form">
				<?php if ( $sp_f['q'] !== '' ) : ?><input type="hidden" name="q" value="<?php echo $e( $sp_f['q'] ); ?>"><?php endif; ?>
				<?php if ( $sp_f['az'] !== '' ) : ?><input type="hidden" name="az" value="<?php echo $e( $sp_f['az'] ); ?>"><?php endif; ?>
				<?php if ( $sp_f['sort'] !== 'title' ) : ?><input type="hidden" name="sort" value="<?php echo $e( $sp_f['sort'] ); ?>"><?php endif; ?>
				<?php
				echo $sp_group( 'subject', sp__( 'Subject' ), $sp_fc['subject'] );
				echo $sp_group( 'type', sp__( 'Type of content' ), $sp_fc['type'] );
				echo $sp_group( 'access', sp__( 'Access' ), $sp_fc['access'] );
				echo $sp_group( 'feature', sp__( 'Features' ), $sp_fc['feature'] );
				?>
				<?php if ( $sp_fc['vendor'] ) : ?>
				<div class="sp-finder__group">
					<label for="sp-finder-vendor"><?php echo $e( sp__( 'Publisher' ) ); ?></label>
					<select id="sp-finder-vendor" name="vendor">
						<option value=""><?php echo $e( sp__( 'All publishers' ) ); ?></option>
						<?php foreach ( $sp_fc['vendor'] as $v => $c ) : ?><option value="<?php echo $e( $v ); ?>"<?php echo strcasecmp( $v, $sp_f['vendor'] ) === 0 ? ' selected' : ''; ?>><?php echo $e( $c[0] ) . ' (' . $sp_n( $c[1] ) . ')'; ?></option><?php endforeach; ?>
					</select>
				</div>
				<?php endif; ?>
				<?php if ( $sp_fc['trial'] || $sp_f['trial'] ) : ?>
				<div class="sp-finder__group"><input type="checkbox" id="f-trial" name="trial" value="1"<?php echo $sp_f['trial'] ? ' checked' : ''; ?>><label for="f-trial"><?php echo $e( sp__( 'On trial now' ) ); ?></label> <span class="sp-finder__count"><?php echo $sp_n( $sp_fc['trial'] ); ?></span></div>
				<?php endif; ?>
				<div class="sp-finder__apply">
					<button type="submit" class="pure-button pure-button-primary"><?php echo $e( sp__( 'Show results' ) ); ?></button>
					<?php if ( $sp_active ) : ?><a href="<?php echo $e( DatabaseFinder::url( array_merge( $sp_f, array( 'subject' => array(), 'type' => array(), 'access' => array(), 'feature' => array(), 'vendor' => '', 'az' => '', 'trial' => false ) ) ) ); ?>"><?php echo $e( sp__( 'Clear filters' ) ); ?></a><?php endif; ?>
				</div>
			</form>
		</details>

		<section class="sp-finder__results" aria-labelledby="sp-finder-count">
			<div class="sp-finder__status">
				<h2 id="sp-finder-count" aria-live="polite"><?php echo $e( sprintf( $sp_res['total'] === 1 ? sp__( '%s database' ) : sp__( '%s databases' ), $sp_n( $sp_res['total'] ) ) ); ?></h2>
				<?php if ( $sp_chips ) : ?><ul class="sp-finder__chips" aria-label="<?php echo $e( sp__( 'Filters in use (select one to remove it)' ) ); ?>">
					<?php foreach ( $sp_chips as $c ) : ?><li><a href="<?php echo $e( $c[1] ); ?>"><?php echo $e( $c[0] ); ?> <span aria-hidden="true">×</span><span class="sp-visually-hidden"><?php echo $e( sp__( '(remove)' ) ); ?></span></a></li><?php endforeach; ?>
				</ul><?php endif; ?>
				<form method="get" action="databases.php" class="sp-finder__sort">
					<?php foreach ( array( 'subject', 'type', 'access', 'feature' ) as $k ) : foreach ( $sp_f[ $k ] as $v ) : ?><input type="hidden" name="<?php echo $e( $k ); ?>[]" value="<?php echo $e( $v ); ?>"><?php endforeach; endforeach; ?>
					<?php foreach ( array( 'q', 'vendor', 'az' ) as $k ) : if ( $sp_f[ $k ] !== '' ) : ?><input type="hidden" name="<?php echo $e( $k ); ?>" value="<?php echo $e( $sp_f[ $k ] ); ?>"><?php endif; endforeach; ?>
					<?php if ( $sp_f['trial'] ) : ?><input type="hidden" name="trial" value="1"><?php endif; ?>
					<label for="sp-finder-sort"><?php echo $e( sp__( 'Sort' ) ); ?></label>
					<select id="sp-finder-sort" name="sort"><option value="title"><?php echo $e( sp__( 'A–Z' ) ); ?></option><option value="new"<?php echo $sp_f['sort'] === 'new' ? ' selected' : ''; ?>><?php echo $e( sp__( 'Newest first' ) ); ?></option></select>
					<button type="submit" class="pure-button sp-finder__sort-go"><?php echo $e( sp__( 'Sort' ) ); ?></button>
				</form>
			</div>

			<?php if ( $sp_res['best'] ) : $sp_sub = $sp_fc['subject'][ $sp_f['subject'][0] ][0] ?? ''; ?>
			<section class="sp-finder__best" aria-labelledby="sp-finder-best">
				<h2 id="sp-finder-best"><?php echo $e( sprintf( sp__( 'Best for %s' ), $sp_sub ) ); ?> <span><?php echo $e( sp__( 'chosen by your librarian' ) ); ?></span></h2>
				<ul>
				<?php foreach ( $sp_res['best'] as $r ) : ?>
					<li><a href="<?php echo $e( sp_access_url( $r['url'], $r['access'] ) ); ?>"><?php echo $e( trim( $r['pre'] . ' ' . $r['title'] ) ); ?></a><span><?php echo $e( DatabaseFinder::accessLabel( $r['access'], $r['access_name'] ) ); ?></span></li>
				<?php endforeach; ?>
				</ul>
			</section>
			<?php endif; ?>

			<?php if ( ! $sp_res['items'] ) : ?>
				<p class="sp-finder__none"><?php echo $e( sp__( 'No databases match all of these filters.' ) ); ?> <a href="<?php echo $e( DatabaseFinder::url( array_merge( $sp_f, array( 'subject' => array(), 'type' => array(), 'access' => array(), 'feature' => array(), 'vendor' => '', 'az' => '', 'trial' => false ) ) ) ); ?>"><?php echo $e( sp__( 'Clear the filters' ) ); ?></a></p>
			<?php endif; ?>

			<ol class="sp-finder__list">
			<?php foreach ( $sp_res['items'] as $r ) :
				$open = DatabaseFinder::accessLabel( $r['access'], $r['access_name'] ) === 'Open to everyone'; ?>
				<li class="sp-finder__item">
					<div class="sp-finder__head">
						<h3><a href="<?php echo $e( sp_access_url( $r['url'], $r['access'] ) ); ?>"><?php echo $e( trim( $r['pre'] . ' ' . $r['title'] ) ); ?></a></h3>
						<span class="sp-finder__tag <?php echo $open ? 'sp-finder__tag--open' : 'sp-finder__tag--signin'; ?>"><?php echo $e( DatabaseFinder::accessLabel( $r['access'], $r['access_name'] ) ); ?></span>
						<?php if ( $r['trial'] ) : ?><span class="sp-finder__tag sp-finder__tag--trial"><?php echo $e( sp__( 'On trial' ) ); ?></span><?php endif; ?>
						<?php foreach ( $r['tags'] as $t ) : if ( isset( DatabaseFinder::features()[ $t ] ) ) : ?><span class="sp-finder__tag"><?php echo $e( DatabaseFinder::features()[ $t ] ); ?></span><?php endif; endforeach; ?>
					</div>
					<?php if ( $r['alt'] !== '' ) : ?><p class="sp-finder__alt"><?php echo $e( sp__( 'Also called' ) ) . ' ' . $e( $r['alt'] ); ?></p><?php endif; ?>
					<?php if ( trim( strip_tags( $r['description'] ) ) !== '' ) : ?><div class="sp-finder__desc"><?php echo sp_staff_purifier()->purify( (string) $r['description'] ); // staff HTML, cleaned for display ?></div><?php endif; ?>
					<p class="sp-finder__meta">
						<?php if ( $r['vendor'] !== '' ) : ?><span><?php echo $e( $r['vendor'] ); ?></span><?php endif; ?>
						<?php if ( $r['types'] ) : ?><span><?php echo $e( implode( ' · ', $r['types'] ) ); ?></span><?php endif; ?>
						<?php if ( $r['subjects'] ) : ?><span><?php echo $e( implode( ' · ', array_slice( $r['subjects'], 0, 4 ) ) ); ?></span><?php endif; ?>
					</p>
					<p class="sp-finder__actions">
						<a class="pure-button pure-button-primary" href="<?php echo $e( sp_access_url( $r['url'], $r['access'] ) ); ?>"><?php echo $e( sp__( 'Open database' ) ); ?><span class="sp-visually-hidden">: <?php echo $e( $r['title'] ); ?></span></a>
						<?php if ( preg_match( '#^https?://#i', $r['help'] ) ) : ?><a href="<?php echo $e( $r['help'] ); ?>"><?php echo $e( sp__( 'How to search it' ) ); ?><span class="sp-visually-hidden">: <?php echo $e( $r['title'] ); ?></span></a><?php endif; ?>
						<a href="record.php?id=<?php echo (int) $r['id']; ?>&amp;view=details"><?php echo $e( sp__( 'Details' ) ); ?><span class="sp-visually-hidden">: <?php echo $e( $r['title'] ); ?></span></a>
					</p>
					<?php if ( ! empty( $r['locations'] ) ) : // 4.8.6: the record's other locations ?>
					<div class="sp-finder__locs">
						<p class="sp-finder__locs-h"><?php echo $e( sp__( 'Also available' ) ); ?></p>
						<ul>
						<?php foreach ( $r['locations'] as $l ) :
							$sp_lab = DatabaseFinder::locationLabel( $l ); ?>
							<li><?php if ( preg_match( '#^https?://#i', html_entity_decode( $l['url'], ENT_QUOTES, 'UTF-8' ) ) ) : ?><a href="<?php echo $e( sp_access_url( $l['url'], $l['access'] ) ); ?>"><?php echo $e( $sp_lab !== '' ? $sp_lab : sp__( 'Another link' ) ); ?><span class="sp-visually-hidden">: <?php echo $e( $r['title'] ); ?></span></a><?php else : ?><span><?php echo $e( $sp_lab ); ?></span><?php endif; ?>
							<?php if ( trim( strip_tags( $l['note'] ) ) !== '' ) : ?><span class="sp-finder__locnote"><?php echo $e( trim( html_entity_decode( strip_tags( $l['note'] ), ENT_QUOTES, 'UTF-8' ) ) ); ?></span><?php endif; ?>
							<?php if ( $l['trial'] ) : ?><span class="sp-finder__tag sp-finder__tag--trial"><?php echo $e( sp__( 'On trial' ) ); ?></span><?php endif; ?></li>
						<?php endforeach; ?>
						</ul>
					</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			</ol>

			<?php if ( $sp_res['pages'] > 1 ) : ?>
			<nav class="sp-finder__pages" aria-label="<?php echo $e( sp__( 'Pages' ) ); ?>">
				<?php for ( $p = 1; $p <= $sp_res['pages']; $p++ ) : ?>
					<a href="<?php echo $e( DatabaseFinder::url( $sp_f, array( 'page' => $p > 1 ? $p : '' ) ) ); ?>"<?php echo $p === $sp_res['page'] ? ' aria-current="page"' : ''; ?>><?php echo (int) $p; ?></a>
				<?php endfor; ?>
			</nav>
			<?php endif; ?>
			<p class="sp-finder__classic"><a href="databases.php?letter=All"><?php echo $e( sp__( 'Classic A–Z list' ) ); ?></a></p>
		</section>
	</div>
</div>
<script src="<?php echo $e( $AssetPath ); ?>js/public/sp-finder.js?v=<?php echo $e( \SubjectsPlus\Core\Version::current() ); ?>" defer></script>
<?php
include( theme_file( 'includes/footer.php', $subjects_theme ) );
