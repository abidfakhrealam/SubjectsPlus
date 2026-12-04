<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Search results (4.8.4): guides, databases, FAQs and staff for one search, grouped, with a count per
 * group (choose one to see all of it), a best match and a sort order. Accepts the older parameters
 * (?category=records|guides|faq|staff and a POSTed searchterm from older forms).
 */
use SubjectsPlus\Control\SiteSearch;
use SubjectsPlus\Core\Html;


// 4.8.5: no jQuery on the search page
$e          = fn( $s ) => Html::e( (string) $s );

$sp_q = '';
foreach ( array( $_GET['searchterm'] ?? null, $_GET['q'] ?? null, $_POST['searchterm'] ?? null ) as $v ) {
	if ( is_string( $v ) && trim( $v ) !== '' ) {
		$sp_q = mb_substr( trim( $v ), 0, 200 );
		break;
	}
}
$sp_type  = SiteSearch::type( is_string( $_GET['type'] ?? null ) ? $_GET['type'] : ( is_string( $_GET['category'] ?? null ) ? $_GET['category'] : 'all' ) );
$sp_sort  = is_string( $_GET['sortby'] ?? null ) && in_array( $_GET['sortby'], SiteSearch::SORTS, true ) ? $_GET['sortby'] : 'relevance';
$sp_types = SiteSearch::types();
$sp_res   = $sp_q !== '' ? SiteSearch::run( $sp_q, $sp_sort ) : null;
// 4.8.7: count the search (words only, see SearchInsights) and offer a corrected spelling when little was found
$sp_dym = '';
if ( $sp_res !== null && $sp_type === 'all' && $sp_sort === 'relevance' ) {
	\SubjectsPlus\Control\SearchInsights::log( $sp_q, (int) $sp_res['total'] );
	if ( $sp_res['total'] < 3 ) {
		$sp_try = \SubjectsPlus\Control\SearchInsights::suggest( $sp_q );
		if ( $sp_try !== '' && mb_strtolower( $sp_try ) !== mb_strtolower( $sp_q ) && SiteSearch::run( $sp_try )['total'] > $sp_res['total'] ) {
			$sp_dym = $sp_try;
		}
	}
}
$sp_link  = fn( $type, $sort = null ) => 'search.php?' . http_build_query( array_filter( array( 'searchterm' => $sp_q, 'type' => $type !== 'all' ? $type : '', 'sortby' => ( $sort ?? $sp_sort ) !== 'relevance' ? ( $sort ?? $sp_sort ) : '' ) ) );

$page_title = $sp_q !== '' ? sprintf( sp__( 'Search results for “%s”' ), $sp_q ) : sp__( 'Search' );
include( theme_file( 'includes/header.php', $subjects_theme ) );

// 4.8.6: the words searched for are marked in titles and snippets (escaped first, then wrapped in <mark>)
$sp_words = array_values( array_filter( preg_split( '/\s+/u', $sp_q ) ?: array(), fn( $w ) => mb_strlen( $w ) >= 2 ) );
$sp_mark  = function ( string $s ) use ( $e, $sp_words ): string {
	$h = $e( $s );
	if ( ! $sp_words ) {
		return $h;
	}
	$alts = implode( '|', array_map( fn( $w ) => preg_quote( $e( $w ), '/' ), $sp_words ) );

	// not inside an entity such as &amp; (the text is already escaped)
	return (string) preg_replace( '/(?<![&#\w])(' . $alts . ')(?![^&\s]*;)/iu', '<mark>$1</mark>', $h );
};
$sp_item = function ( array $it ) use ( $e, $sp_mark ): string {
	return '<li class="sp-results__item"><a href="' . $e( $it['url'] ) . '">' . $sp_mark( $it['title'] ) . '</a>'
		. ( $it['meta'] !== '' ? ' <span class="sp-results__meta">' . $e( $it['meta'] ) . '</span>' : '' )
		. ( $it['text'] !== '' ? '<p>' . $sp_mark( $it['text'] ) . '</p>' : '' ) . '</li>';
};
?>
<div class="sp-results" data-sp-finder>
	<form class="sp-results__form" role="search" method="get" action="search.php">
		<label for="sp-results-q"><?php echo $e( sp__( 'Search guides, databases, FAQs and staff' ) ); ?></label>
		<div class="sp-finder__searchrow">
			<input type="search" id="sp-results-q" name="searchterm" value="<?php echo $e( $sp_q ); ?>" autocomplete="off">
			<?php if ( $sp_type !== 'all' ) : ?><input type="hidden" name="type" value="<?php echo $e( $sp_type ); ?>"><?php endif; ?>
			<button type="submit" class="pure-button pure-button-primary"><?php echo $e( sp__( 'Search' ) ); ?></button>
		</div>
	</form>

<?php if ( $sp_res === null ) : ?>
	<p><?php echo $e( sp__( 'Type what you are looking for: a subject, a course code, a database, a question or a name.' ) ); ?></p>
<?php else : ?>
	<div class="sp-finder__body">
		<nav class="sp-results__types" aria-label="<?php echo $e( sp__( 'Show' ) ); ?>">
			<ul>
				<li><a href="<?php echo $e( $sp_link( 'all' ) ); ?>"<?php echo $sp_type === 'all' ? ' aria-current="page"' : ''; ?>><?php echo $e( sp__( 'Everything' ) ); ?> <span class="sp-finder__count"><?php echo (int) $sp_res['total']; ?></span></a></li>
				<?php foreach ( $sp_types as $k => $label ) : ?>
				<li><?php if ( $sp_res['counts'][ $k ] ) : ?><a href="<?php echo $e( $sp_link( $k ) ); ?>"<?php echo $sp_type === $k ? ' aria-current="page"' : ''; ?>><?php echo $e( $label ); ?> <span class="sp-finder__count"><?php echo (int) $sp_res['counts'][ $k ]; ?></span></a>
				<?php else : ?><span class="sp-results__empty"><?php echo $e( $label ); ?> <span class="sp-finder__count">0</span></span><?php endif; ?></li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<section class="sp-finder__results" aria-labelledby="sp-results-h">
			<div class="sp-finder__status">
				<h2 id="sp-results-h"><?php
					$n = $sp_type === 'all' ? $sp_res['total'] : $sp_res['counts'][ $sp_type ];
					echo $e( sprintf( $n === 1 ? sp__( '%1$d result for “%2$s”' ) : sp__( '%1$d results for “%2$s”' ), $n, $sp_q ) ); ?></h2>
				<form method="get" action="search.php" class="sp-finder__sort">
					<input type="hidden" name="searchterm" value="<?php echo $e( $sp_q ); ?>">
					<?php if ( $sp_type !== 'all' ) : ?><input type="hidden" name="type" value="<?php echo $e( $sp_type ); ?>"><?php endif; ?>
					<label for="sp-results-sort"><?php echo $e( sp__( 'Sort' ) ); ?></label>
					<select id="sp-results-sort" name="sortby">
						<option value="relevance"><?php echo $e( sp__( 'Best match' ) ); ?></option>
						<option value="alphabetical_ascending"<?php echo $sp_sort === 'alphabetical_ascending' ? ' selected' : ''; ?>><?php echo $e( sp__( 'A–Z' ) ); ?></option>
						<option value="alphabetical_descending"<?php echo $sp_sort === 'alphabetical_descending' ? ' selected' : ''; ?>><?php echo $e( sp__( 'Z–A' ) ); ?></option>
					</select>
					<button type="submit" class="pure-button sp-finder__sort-go"><?php echo $e( sp__( 'Sort' ) ); ?></button>
				</form>
			</div>

			<?php if ( $sp_dym !== '' ) : ?>
				<p class="sp-results__dym"><?php echo $e( sp__( 'Did you mean' ) ); ?> <a href="search.php?searchterm=<?php echo $e( rawurlencode( $sp_dym ) ); ?>"><strong><?php echo $e( $sp_dym ); ?></strong></a>?</p>
			<?php endif; ?>
			<?php if ( $sp_res['total'] === 0 ) : ?>
				<p class="sp-finder__none"><?php echo $e( sp__( 'Nothing found. Try fewer or different words, or ask a librarian.' ) ); ?></p>
			<?php endif; ?>

			<?php if ( $sp_type === 'all' && $sp_res['best'] ) : $b = $sp_res['best']; ?>
			<section class="sp-results__best" aria-label="<?php echo $e( sp__( 'Best match' ) ); ?>">
				<div>
					<p class="sp-results__kicker"><?php echo $e( sp__( 'Best match' ) ); ?></p>
					<h3><a href="<?php echo $e( $b['url'] ); ?>"><?php echo $e( $b['title'] ); ?></a></h3>
					<?php if ( $b['text'] !== '' ) : ?><p><?php echo $e( $b['text'] ); ?></p><?php endif; ?>
				</div>
				<?php if ( ! empty( $b['librarian'] ) ) : $l = $b['librarian']; ?>
				<div class="sp-results__librarian">
					<strong><?php echo $e( trim( $l['fname'] . ' ' . $l['lname'] ) ); ?></strong>
					<?php if ( $l['title'] ) : ?><span><?php echo $e( $l['title'] ); ?></span><?php endif; ?>
					<a href="staff_details.php?name=<?php echo $e( rawurlencode( strstr( (string) $l['email'], '@', true ) ?: (string) $l['email'] ) ); ?>"><?php echo $e( sp__( 'Contact' ) ); ?></a>
				</div>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<?php foreach ( $sp_types as $k => $label ) :
				if ( ( $sp_type !== 'all' && $sp_type !== $k ) || ! $sp_res['groups'][ $k ] ) {
					continue;
				}
				$items = $sp_type === 'all' ? array_slice( $sp_res['groups'][ $k ], 0, 5 ) : $sp_res['groups'][ $k ]; ?>
			<section class="sp-results__group" aria-labelledby="sp-results-<?php echo $e( $k ); ?>">
				<div class="sp-results__grouphead">
					<h3 id="sp-results-<?php echo $e( $k ); ?>"><?php echo $e( $label ); ?> <span class="sp-finder__count"><?php echo (int) $sp_res['counts'][ $k ]; ?></span></h3>
					<?php if ( $sp_type === 'all' && $sp_res['counts'][ $k ] > count( $items ) ) : ?><a href="<?php echo $e( $sp_link( $k ) ); ?>"><?php echo $e( sprintf( sp__( 'See all %d' ), $sp_res['counts'][ $k ] ) ); ?><span class="sp-visually-hidden"> <?php echo $e( $label ); ?></span></a><?php endif; ?>
				</div>
				<ol class="sp-results__list"><?php foreach ( $items as $it ) { echo $sp_item( $it ); } ?></ol>
			</section>
			<?php endforeach; ?>
			<?php if ( $sp_type === 'databases' || ( $sp_type === 'all' && $sp_res['counts']['databases'] ) ) : ?>
			<p><a href="databases.php?q=<?php echo $e( rawurlencode( $sp_q ) ); ?>"><?php echo $e( sp__( 'Filter these databases by subject, type and access' ) ); ?></a></p>
			<?php endif; ?>
		</section>
	</div>
<?php endif; ?>
</div>
<script src="<?php echo $e( $AssetPath ); ?>js/public/sp-finder.js?v=<?php echo $e( \SubjectsPlus\Core\Version::current() ); ?>" defer></script>
<?php
include( theme_file( 'includes/footer.php', $subjects_theme ) );
