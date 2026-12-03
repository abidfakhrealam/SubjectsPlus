<?php
/** sp_theme_page() / sp_theme_page_path(): find a page script in the active theme (see theme-pages.php). */

use SubjectsPlus\Core\ThemeManager;

if ( ! function_exists( 'sp_theme_page' ) ) {
	/**
	 * Absolute path of the page file to run for $file ("databases.php"). Unknown or unsafe names
	 * and missing files end the request with 404.
	 */
	function sp_theme_page( string $file ): string {
		$path = sp_theme_page_path( $file );
		if ( $path === null ) {
			http_response_code( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Not found';
			exit;
		}

		return $path;
	}

	/** Like sp_theme_page() but returns null instead of ending the request. */
	function sp_theme_page_path( string $file, ?string $theme = null ): ?string {
		if ( ! preg_match( '#^(?:includes/(?:layout/|js/)?|views/[a-z0-9_-]+/)?[A-Za-z0-9][A-Za-z0-9_.-]*\.(?:php|js)$#', $file ) ) { // names hold no slash, so no ../
			return null;
		}
		$chain = array_reverse( ThemeManager::chain( $theme ?? ThemeManager::active() ) ); // active first, base last
		if ( ! in_array( 'base', $chain, true ) ) {
			$chain[] = 'base';
		}
		foreach ( $chain as $slug ) {
			$p = ThemeManager::path( $slug ) . '/pages/' . $file;
			if ( is_file( $p ) ) {
				return $p;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'sp_card' ) ) {
	/**
	 * Shared building blocks of the public pages (4.8.5). Pages are a main column and a side column:
	 *   <div class="sp-listing"><div class="sp-listing__main">…</div><aside class="sp-listing__aside">…</aside></div>
	 * and the theme's "listing" layout arranges them (layouts.css). Boxes are sp_card()s.
	 */
	function sp_card( string $title, string $body, string $class = '', int $level = 2 ): string {
		static $n = 0;
		$id = 'sp-card-' . ( ++$n );

		return '<section class="sp-card ' . \SubjectsPlus\Core\Html::e( $class ) . '"' . ( $title !== '' ? ' aria-labelledby="' . $id . '"' : '' ) . '>'
			. ( $title !== '' ? '<div class="sp-card__title"><h' . $level . ' id="' . $id . '">' . \SubjectsPlus\Core\Html::e( $title ) . '</h' . $level . '></div>' : '' )
			. '<div class="sp-card__body">' . $body . '</div></section>';
	}

	/**
	 * A search box for the side column. $suggest: "guides" or "azrecords" adds suggestions as you type
	 * (assets/js/public/sp-suggest.js, no jQuery); other searches are a plain form.
	 */
	function sp_side_search( string $action, string $label, string $name = 'searchterm', array $hidden = array(), string $suggest = '', string $value = '' ): string {
		static $n = 0;
		$e   = fn( $s ) => \SubjectsPlus\Core\Html::e( (string) $s );
		$id  = 'sp-side-q-' . ( ++$n );
		$out = '<form class="sp-side-search" role="search" method="get" action="' . $e( $action ) . '"><label for="' . $id . '">' . $e( $label ) . '</label>'
			. '<div class="sp-side-search__row"><input type="search" id="' . $id . '" name="' . $e( $name ) . '" value="' . $e( $value ) . '" autocomplete="off"'
			. ( $suggest !== '' ? ' data-sp-suggest="' . $e( $suggest ) . '" data-sp-suggest-url="' . $e( rtrim( (string) ( $GLOBALS['PublicPath'] ?? '' ), '/' ) . '/includes/autocomplete_data.php' ) . '"' : '' ) . '>';
		foreach ( $hidden as $k => $v ) {
			$out .= '<input type="hidden" name="' . $e( $k ) . '" value="' . $e( $v ) . '">';
		}
		$out .= '<button type="submit" class="sp-button">' . $e( function_exists( 'sp__' ) ? sp__( 'Search' ) : 'Search' ) . '</button></div></form>';
		if ( $suggest !== '' ) {
			$out .= sp_suggest_script();
		}

		return $out;
	}

	/** The script tag for sp-suggest.js, once per page. */
	function sp_suggest_script(): string {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;

		return '<script src="' . \SubjectsPlus\Core\Html::e( (string) ( $GLOBALS['AssetPath'] ?? '' ) . 'js/public/sp-suggest.js' . ( function_exists( 'sp_asset_v' ) ? sp_asset_v() : '' ) ) . '" defer></script>';
	}
}
