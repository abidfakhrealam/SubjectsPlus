<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Public page header of the Splux theme (the SubjectsPlus UX look of 4.7, rebuilt on base in 4.8.3):
 * the Splux site bar (splux-site-header.php) instead of the layout header; everything inside <main>
 * is the same as base. Name and logo come from Admin → Institution Settings.
 * Contract with the pages (do not change without updating footer.php): this file opens
 * #wrap > .wrapper-full > .pure-g > .pure-u-1 > main#sp-main-content > #body_inner_wrap,
 * and footer.php closes them in reverse order.
 */
use SubjectsPlus\Core\Html;

$sp_title_text = trim( (string) ( $page_title ?? '' ) );
$sp_doc_title  = $sp_title_text !== '' && $sp_title_text !== sp_site_name() ? $sp_title_text . ' | ' . sp_site_name() : sp_site_name();
?><!DOCTYPE html>
<html lang="<?php echo Html::e( function_exists( 'sp_public_lang' ) ? sp_public_lang() : 'en' ); ?>"<?php echo sp_html_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo Html::e( sp_apply_filters( 'public.title', $sp_doc_title ) ); ?></title>
<?php if ( ! empty( $description ) ) : ?><meta name="description" content="<?php echo Html::e( $description ); ?>">
<?php endif; ?>
<?php if ( ! empty( $keywords ) ) : ?><meta name="keywords" content="<?php echo Html::e( $keywords ); ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?php echo Html::e( $AssetPath ); ?>css/shared/pure-min.css">
<link rel="stylesheet" href="<?php echo Html::e( $AssetPath ); ?>css/shared/grids-responsive-min.css">
<link rel="stylesheet" href="<?php echo Html::e( $AssetPath ); ?>css/shared/font-awesome.min.css">
<?php
// Optional legacy stylesheet chosen in Admin → Config Site ($css_override); themes come after it.
if ( isset( $css_override ) && $css_override !== '' && preg_match( '/^[A-Za-z0-9_-]+(\.css)?$/', (string) $css_override ) ) {
	$sp_override = preg_replace( '/\.css$/', '', (string) $css_override ) . '.css';
	if ( is_file( dirname( __DIR__, 2 ) . '/assets/css/public/' . $sp_override ) ) {
		echo '<link rel="stylesheet" href="' . Html::e( $AssetPath . 'css/public/' . $sp_override ) . '">' . "\n";
	}
}
echo sp_theme_head( $AssetPath, 'public' );
?>
<link rel="stylesheet" href="<?php echo Html::e( $AssetPath ); ?>css/public/sp-lux-default.css?v=<?php echo Html::e( \SubjectsPlus\Core\Version::current() ); ?>">
<?php
print generatejQuery( $use_jquery ?? true ); // the Splux bar's scripts need jQuery on every page
sp_do_action( 'public.head' );

if ( ! isset( $noheadersearch ) ) {
	$search_form = '
		<form id="sp_admin_search" class="pure-form sp-search-form autoC" role="search" aria-label="' . Html::e( sp__( 'Search the site' ) ) . '" method="get" action="' . Html::e( getSubjectsURL() ) . 'search.php">
			<label class="sp-visually-hidden" for="sp_search">' . Html::e( sp__( 'Search' ) ) . '</label>
			<input type="text" placeholder="' . Html::e( sp__( 'Search guides, databases, FAQs…' ) ) . '" autocomplete="off" name="searchterm" id="sp_search" class="ui-autocomplete-input autoC">
			<span role="status" aria-live="polite" class="ui-helper-hidden-accessible"></span>
			<input type="submit" name="submitsearch" id="topsearch_button" class="pure-button pure-button-topsearch" value="' . Html::e( sp__( 'Search' ) ) . '">
		</form>';
} else {
	$search_form = '';
}
$v2styles = true; // pages use this to know the title is printed here
?>
</head>
<body class="sp-public sp-page-<?php echo Html::e( preg_replace( '/[^a-z0-9_-]/', '', strtolower( basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? 'page' ), '.php' ) ) ) ); ?>">
<?php echo sp_skip_link(); ?>
<?php echo sp_preview_banner(); ?>
<div id="wrap">
<div class="c-offcanvas-content-wrap">
<?php include sp_theme_page( 'includes/splux-site-header.php' ); ?>
<div class="container splux-utility"><?php echo sp_lang_switcher(); ?><?php if ( $search_form !== '' ) : ?><div class="splux-search"><?php echo $search_form; ?></div><?php endif; ?></div>
<?php sp_do_action( 'public.after_header' ); ?>
<div class="wrapper-full">
	<div class="pure-g">
		<div class="pure-u-1">
			<main id="sp-main-content" class="sp-main" tabindex="-1">
				<?php if ( $sp_title_text !== '' ) : ?><h1 class="sp-page-title"><?php echo Html::e( $sp_title_text ); ?></h1><?php endif; ?>
				<div id="body_inner_wrap">
