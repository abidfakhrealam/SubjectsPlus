<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Citation helper (4.8.8). Variables from subjects/cite.php: $sp_cite_q, $sp_cite_work, $sp_cite_error,
 * $sp_cite_manual. See SubjectsPlus\Control\Citation.
 */
use SubjectsPlus\Control\Citation;

$sp_cite_q      = $sp_cite_q ?? '';
$sp_cite_work   = $sp_cite_work ?? null;
$sp_cite_error  = $sp_cite_error ?? '';
$sp_cite_manual = $sp_cite_manual ?? false;

$page_title  = sp__( 'Citation helper' );
$description = sp__( 'Write a reference in APA, MLA, Chicago, Harvard or IEEE style from a DOI, an ISBN or the details of a work.' );
include theme_file( 'includes/header.php', $subjects_theme );

$sp_v = function ( string $k ) use ( $sp_cite_manual ): string {
	return $sp_cite_manual && isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sp_h( mb_substr( $_GET[ $k ], 0, 1000 ) ) : '';
};
if ( ! Citation::enabled() ) {
	echo '<p class="sp-empty">' . sp_h( sp__( 'The citation helper is not available.' ) ) . '</p>';
	include theme_file( 'includes/footer.php', $subjects_theme );
	return;
}
?>
<div class="sp-cite">
	<p class="sp-cite__intro"><?php echo sp_h( sp__( 'Paste a DOI or an ISBN and get the reference in five styles. Always check it against your style guide: titles may need capitals changed, and some details are not in the records.' ) ); ?></p>
	<form class="sp-cite__find" method="get" action="cite.php" role="search" aria-label="<?php echo sp_h( sp__( 'Find a work' ) ); ?>">
		<label for="sp_cite_q"><?php echo sp_h( sp__( 'DOI or ISBN' ) ); ?></label>
		<span class="sp-cite__row">
			<input type="text" id="sp_cite_q" name="q" value="<?php echo sp_h( $sp_cite_q ); ?>" maxlength="300" placeholder="10.1000/xyz123 · 978-0-…" autocomplete="off">
			<button type="submit" class="sp-button"><?php echo sp_h( sp__( 'Cite' ) ); ?></button>
		</span>
	</form>

	<details class="sp-cite__manual"<?php echo $sp_cite_manual ? ' open' : ''; ?>>
		<summary><?php echo sp_h( sp__( 'Enter the details yourself' ) ); ?></summary>
		<form method="get" action="cite.php" class="sp-cite__form">
			<input type="hidden" name="mode" value="manual">
			<div class="sp-cite__field"><label for="sp_cite_type"><?php echo sp_h( sp__( 'Type' ) ); ?></label>
				<select id="sp_cite_type" name="type"><?php foreach ( Citation::TYPES as $k => $l ) {
					echo '<option value="' . sp_h( $k ) . '"' . ( ( $_GET['type'] ?? '' ) === $k ? ' selected' : '' ) . '>' . sp_h( sp__( $l ) ) . '</option>';
				} ?></select></div>
			<div class="sp-cite__field sp-cite__field--wide"><label for="sp_cite_authors"><?php echo sp_h( sp__( 'Authors, one per line (Family, Given)' ) ); ?></label>
				<textarea id="sp_cite_authors" name="authors" rows="3"><?php echo $sp_v( 'authors' ); ?></textarea></div>
			<div class="sp-cite__field sp-cite__field--wide"><label for="sp_cite_title"><?php echo sp_h( sp__( 'Title' ) ); ?></label>
				<input type="text" id="sp_cite_title" name="title" value="<?php echo $sp_v( 'title' ); ?>" maxlength="500" required></div>
			<div class="sp-cite__field sp-cite__field--wide"><label for="sp_cite_container"><?php echo sp_h( sp__( 'Journal, book or website' ) ); ?></label>
				<input type="text" id="sp_cite_container" name="container" value="<?php echo $sp_v( 'container' ); ?>" maxlength="300"></div>
			<?php
			foreach ( array( 'year' => 'Year', 'volume' => 'Volume', 'issue' => 'Issue', 'pages' => 'Pages', 'edition' => 'Edition', 'publisher' => 'Publisher', 'place' => 'Place',
				'doi' => 'DOI', 'url' => 'Web address', 'accessed' => 'Date accessed' ) as $k => $l ) {
				echo '<div class="sp-cite__field"><label for="sp_cite_' . $k . '">' . sp_h( sp__( $l ) ) . '</label><input type="' . ( $k === 'accessed' ? 'date' : ( $k === 'url' ? 'url' : 'text' ) ) . '" id="sp_cite_' . $k . '" name="' . $k . '" value="' . $sp_v( $k ) . '" maxlength="' . ( $k === 'url' ? 1000 : 300 ) . '"></div>';
			}
			?>
			<div class="sp-cite__actions"><button type="submit" class="sp-button"><?php echo sp_h( sp__( 'Write the reference' ) ); ?></button></div>
		</form>
	</details>

	<?php if ( $sp_cite_error !== '' ) { ?>
		<p class="sp-cite__error" role="alert"><?php echo sp_h( $sp_cite_error ); ?></p>
	<?php } ?>

	<?php if ( $sp_cite_work ) {
		$sp_qs = http_build_query( $sp_cite_manual ? array_filter( array_map( fn( $v ) => is_string( $v ) ? $v : '', $_GET ), fn( $v ) => $v !== '' ) : array( 'q' => $sp_cite_q ) );
		?>
		<section class="sp-cite__results" aria-labelledby="sp-cite-results">
			<h2 id="sp-cite-results"><?php echo sp_h( sp__( 'Your reference' ) ); ?></h2>
			<p class="sp-cite__work"><?php echo sp_h( $sp_cite_work['title'] ); ?><?php echo $sp_cite_work['year'] !== '' ? ' (' . sp_h( $sp_cite_work['year'] ) . ')' : ''; ?></p>
			<?php foreach ( Citation::formatAll( $sp_cite_work ) as $sp_style => $sp_ref ) { ?>
				<div class="sp-cite__style">
					<h3 class="sp-cite__style-name"><?php echo sp_h( Citation::STYLES[ $sp_style ] ); ?></h3>
					<p class="sp-cite__ref" id="sp-cite-<?php echo sp_h( $sp_style ); ?>"><?php echo ( $sp_style === 'ieee' ? '[1] ' : '' ) . $sp_ref[0]; ?></p>
					<button type="button" class="sp-button sp-cite__copy" data-copy="sp-cite-<?php echo sp_h( $sp_style ); ?>" hidden><?php echo sp_h( sp__( 'Copy' ) ); ?><span class="sp-visually-hidden"> <?php echo sp_h( Citation::STYLES[ $sp_style ] ); ?></span></button>
				</div>
			<?php } ?>
			<p class="sp-cite__export"><?php echo sp_h( sp__( 'For a reference manager (Zotero, Mendeley, EndNote):' ) ); ?>
				<a href="cite.php?<?php echo sp_h( $sp_qs ); ?>&amp;export=ris">RIS</a> ·
				<a href="cite.php?<?php echo sp_h( $sp_qs ); ?>&amp;export=bibtex">BibTeX</a></p>
			<p class="sp-cite__status sp-visually-hidden" role="status" aria-live="polite" data-copied="<?php echo sp_h( sp__( 'Copied.' ) ); ?>"></p>
		</section>
	<?php } ?>
</div>
<script src="<?php echo sp_h( $AssetPath ); ?>js/public/sp-cite.js<?php echo function_exists( 'sp_asset_v' ) ? sp_asset_v() : ''; ?>" defer></script>
<?php
include theme_file( 'includes/footer.php', $subjects_theme );
