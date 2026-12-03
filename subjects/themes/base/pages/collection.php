<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Guide collections (4.8.5). Without ?d=: every published collection, as cards with a cover, description,
 * guide count and the first guides. With ?d=<shortform>: one collection, its guides in the librarian's order,
 * filters by guide type (?type=), its librarian and the collections that share a guide.
 * The look follows the theme's "collection" layout (cards, tiles, list, index, facets; theme.json).
 * Works without JavaScript; js/public/sp-collections.js only adds the "filter these collections" box.
 */
use SubjectsPlus\Control\Collections;
use SubjectsPlus\Core\Html;

$e       = fn( $s ) => Html::e( (string) $s );
$sp_d    = is_string( $_GET['d'] ?? null ) ? mb_substr( trim( $_GET['d'] ), 0, 120 ) : '';
$sp_type = is_string( $_GET['type'] ?? null ) ? mb_substr( trim( $_GET['type'] ), 0, 60 ) : '';
$sp_c    = $sp_d !== '' ? Collections::find( $sp_d, true, $sp_type ) : null;
$sp_all  = $sp_c ? array() : Collections::all( true );
$sp_lay  = function_exists( 'sp_layout' ) ? sp_layout( 'collection' ) : 'cards';
$sp_home = rtrim( (string) $PublicPath, '/' ) . '/';

if ( $sp_d !== '' && ! $sp_c ) {
	http_response_code( 404 );
}
$page_title  = $sp_c ? $sp_c['title'] : sp__( 'Guide collections' );
$description = $sp_c ? mb_strimwidth( $sp_c['description'], 0, 160, '…' ) : sp__( 'Sets of research guides put together by librarians for a course, a program or a group of readers.' );

include( theme_file( 'includes/header.php', $subjects_theme ) );

/** A cover image or a letter, for a collection or a guide. */
$sp_mark = function ( string $img, string $title, string $class ) use ( $e ): string {
	return $img !== '' ? '<img class="' . $class . '" src="' . $e( $img ) . '" alt="" loading="lazy">'
		: '<span class="' . $class . ' ' . $class . '--letter" aria-hidden="true">' . $e( mb_strtoupper( mb_substr( $title, 0, 1 ) ) ) . '</span>';
};
$sp_count = fn( int $n ) => sprintf( $n === 1 ? sp__( '%d guide' ) : sp__( '%d guides' ), $n );
?>
<div class="sp-coll sp-coll--<?php echo $e( $sp_lay ); ?>">
<nav class="sp-crumbs" aria-label="<?php echo $e( sp__( 'You are here' ) ); ?>"><ol>
	<li><a href="<?php echo $e( $sp_home ); ?>"><?php echo $e( sp__( 'Home' ) ); ?></a></li>
	<?php if ( $sp_c ) : ?>
	<li><a href="collection.php"><?php echo $e( sp__( 'Guide collections' ) ); ?></a></li>
	<li><span aria-current="page"><?php echo $e( $sp_c['title'] ); ?></span></li>
	<?php else : ?>
	<li><span aria-current="page"><?php echo $e( sp__( 'Guide collections' ) ); ?></span></li>
	<?php endif; ?>
</ol></nav>

<?php if ( $sp_d !== '' && ! $sp_c ) : ?>
	<p class="sp-empty"><?php echo $e( sp__( 'There is no collection at this address. It may have been renamed or taken down.' ) ); ?></p>
	<p><a class="sp-button" href="collection.php"><?php echo $e( sp__( 'See all collections' ) ); ?></a></p>

<?php elseif ( $sp_c ) : // ------------------------------------------------ one collection ?>
	<header class="sp-coll__head">
		<?php echo $sp_c['cover_url'] !== '' ? $sp_mark( $sp_c['cover_url'], $sp_c['title'], 'sp-coll__cover' ) : ''; ?>
		<div class="sp-coll__intro">
			<?php if ( $sp_c['description'] !== '' ) : ?><p class="sp-coll__desc"><?php echo nl2br( $e( $sp_c['description'] ) ); ?></p><?php endif; ?>
			<p class="sp-meta"><?php echo $e( $sp_count( array_sum( $sp_c['types'] ) ) ); ?>
				<?php if ( $sp_c['librarian'] ) : ?> · <?php echo $e( sp__( 'Put together by' ) ); ?> <a href="<?php echo $e( $sp_c['librarian']['url'] ); ?>"><?php echo $e( $sp_c['librarian']['name'] ); ?></a><?php endif; ?></p>
		</div>
	</header>
	<div class="sp-coll__body">
		<div class="sp-coll__main">
			<?php if ( count( $sp_c['types'] ) > 1 && $sp_lay !== 'facets' ) : ?>
			<nav class="sp-coll__types" aria-label="<?php echo $e( sp__( 'Guide types' ) ); ?>"><ul>
				<li><a href="<?php echo $e( Collections::url( $sp_c['shortform'] ) ); ?>"<?php echo $sp_type === '' ? ' aria-current="page"' : ''; ?>><?php echo $e( sp__( 'All' ) ); ?> <span class="sp-count"><?php echo (int) array_sum( $sp_c['types'] ); ?></span></a></li>
				<?php foreach ( $sp_c['types'] as $t => $n ) : ?>
				<li><a href="<?php echo $e( Collections::url( $sp_c['shortform'] ) . '&type=' . rawurlencode( $t ) ); ?>"<?php echo $sp_type === $t ? ' aria-current="page"' : ''; ?>><?php echo $e( sp_lt( $t ) ); ?> <span class="sp-count"><?php echo (int) $n; ?></span></a></li>
				<?php endforeach; ?>
			</ul></nav>
			<?php endif; ?>
			<?php if ( ! $sp_c['guides'] ) : ?>
				<p class="sp-empty"><?php echo $e( sp__( 'No guides here yet.' ) ); ?></p>
			<?php else : ?>
			<ol class="sp-coll-guides">
				<?php foreach ( $sp_c['guides'] as $g ) : ?>
				<li class="sp-coll-guide">
					<?php echo $sp_mark( $g['thumb'], $g['title'], 'sp-coll-guide__img' ); ?>
					<div class="sp-coll-guide__text">
						<h2 class="sp-coll-guide__title"><a href="<?php echo $e( $g['url'] ); ?>"><?php echo $e( $g['title'] ); ?></a></h2>
						<?php if ( $g['description'] !== '' ) : ?><p><?php echo $e( mb_strimwidth( $g['description'], 0, 220, '…' ) ); ?></p><?php endif; ?>
						<p class="sp-meta"><span class="sp-tag"><?php echo $e( sp_lt( $g['type'] ) ); ?></span>
							<?php if ( $g['updated'] !== '' && strtotime( $g['updated'] ) ) : ?> <?php echo $e( sprintf( sp__( 'Updated %s' ), date( 'j M Y', (int) strtotime( $g['updated'] ) ) ) ); ?><?php endif; ?></p>
					</div>
				</li>
				<?php endforeach; ?>
			</ol>
			<?php endif; ?>
		</div>
		<aside class="sp-coll__aside" aria-label="<?php echo $e( sp__( 'More' ) ); ?>">
			<?php if ( $sp_lay === 'facets' && count( $sp_c['types'] ) > 1 ) : ?>
			<section class="sp-card"><div class="sp-card__title"><h2><?php echo $e( sp__( 'Guide type' ) ); ?></h2></div><div class="sp-card__body">
				<ul class="sp-link-list">
					<li><a href="<?php echo $e( Collections::url( $sp_c['shortform'] ) ); ?>"<?php echo $sp_type === '' ? ' aria-current="page"' : ''; ?>><?php echo $e( sp__( 'All' ) ); ?></a> <span class="sp-count"><?php echo (int) array_sum( $sp_c['types'] ); ?></span></li>
					<?php foreach ( $sp_c['types'] as $t => $n ) : ?>
					<li><a href="<?php echo $e( Collections::url( $sp_c['shortform'] ) . '&type=' . rawurlencode( $t ) ); ?>"<?php echo $sp_type === $t ? ' aria-current="page"' : ''; ?>><?php echo $e( sp_lt( $t ) ); ?></a> <span class="sp-count"><?php echo (int) $n; ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div></section>
			<?php endif; ?>
			<?php if ( $sp_c['related'] ) : ?>
			<section class="sp-card"><div class="sp-card__title"><h2><?php echo $e( sp__( 'Also in' ) ); ?></h2></div><div class="sp-card__body">
				<ul class="sp-link-list"><?php foreach ( $sp_c['related'] as $r ) : ?><li><a href="<?php echo $e( $r['url'] ); ?>"><?php echo $e( $r['title'] ); ?></a></li><?php endforeach; ?></ul>
			</div></section>
			<?php endif; ?>
			<section class="sp-card sp-coll__ask"><div class="sp-card__title"><h2><?php echo $e( sp__( 'Need help?' ) ); ?></h2></div><div class="sp-card__body">
				<p><?php echo $e( sp__( 'Ask a librarian about these guides or your research.' ) ); ?></p>
				<p><a class="sp-button" href="talkback.php"><?php echo $e( sp__( 'Ask a question' ) ); ?></a></p>
			</div></section>
		</aside>
	</div>

<?php else : // ------------------------------------------------ every collection ?>
	<p class="sp-coll__lead"><?php echo $e( sp__( 'Sets of research guides put together by librarians for a course, a program or a group of readers.' ) ); ?></p>
	<?php if ( ! $sp_all ) : ?>
		<p class="sp-empty"><?php echo $e( sp__( 'No collections yet.' ) ); ?></p>
	<?php else : ?>
	<?php if ( count( $sp_all ) > 4 ) : ?>
	<div class="sp-coll__filter" data-sp-coll-filter hidden>
		<label for="sp-coll-q"><?php echo $e( sp__( 'Filter these collections' ) ); ?></label>
		<input type="search" id="sp-coll-q" autocomplete="off">
		<p class="sp-coll__shown" role="status" aria-live="polite"></p>
	</div>
	<?php endif; ?>
	<?php if ( $sp_lay === 'index' ) : // a compact index: letter, title, count ?>
	<ul class="sp-coll-index">
		<?php foreach ( $sp_all as $c ) : ?>
		<li data-sp-coll-item><a href="<?php echo $e( $c['url'] ); ?>"><?php echo $e( $c['title'] ); ?></a> <span class="sp-count"><?php echo (int) $c['count']; ?></span>
			<?php if ( $c['description'] !== '' ) : ?><p><?php echo $e( mb_strimwidth( $c['description'], 0, 140, '…' ) ); ?></p><?php endif; ?></li>
		<?php endforeach; ?>
	</ul>
	<?php else : ?>
	<ul class="sp-coll-grid">
		<?php foreach ( $sp_all as $c ) : ?>
		<li class="sp-coll-card" data-sp-coll-item>
			<?php echo $sp_mark( $c['cover_url'], $c['title'], 'sp-coll-card__cover' ); ?>
			<div class="sp-coll-card__text">
				<h2 class="sp-coll-card__title"><a href="<?php echo $e( $c['url'] ); ?>"><?php echo $e( $c['title'] ); ?></a></h2>
				<?php if ( $c['description'] !== '' ) : ?><p><?php echo $e( mb_strimwidth( $c['description'], 0, 180, '…' ) ); ?></p><?php endif; ?>
				<p class="sp-meta"><?php echo $e( $sp_count( $c['count'] ) ); ?><?php echo $c['librarian'] ? ' · ' . $e( $c['librarian']['name'] ) : ''; ?></p>
				<?php if ( $c['preview'] && $sp_lay !== 'tiles' ) : ?>
				<ul class="sp-coll-card__preview"><?php foreach ( $c['preview'] as $g ) : ?><li><?php echo $e( $g['title'] ); ?></li><?php endforeach; ?></ul>
				<?php endif; ?>
			</div>
		</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
	<?php endif; ?>
<?php endif; ?>
</div>
<script src="<?php echo $e( $AssetPath ); ?>js/public/sp-collections.js<?php echo function_exists( 'sp_asset_v' ) ? $e( sp_asset_v() ) : ''; ?>" defer></script>
<?php
include( theme_file( 'includes/footer.php', $subjects_theme ) );
