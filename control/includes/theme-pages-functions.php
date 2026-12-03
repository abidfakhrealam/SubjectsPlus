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
