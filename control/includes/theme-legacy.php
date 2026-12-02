<?php
/**
 * Compatibility functions from the 4.7.x design-system builds. They now delegate to the theme
 * system (control/includes/platform.php, lib/SubjectsPlus/Core/ThemeManager.php) so custom
 * templates that call them keep working. New code should use the platform helpers directly.
 */
if ( ! function_exists( 'sp_safe_asset_base' ) ) {
	/**
	 * Asset prefix for URLs: an http(s) base URL or a path. Refuses other schemes, protocol-relative
	 * "//host" prefixes, quotes and control characters. (SP-DEF-001: absolute http(s) base URLs were
	 * refused before, so the stylesheet and navigation links pointed at the server root and 404ed.)
	 */
	function sp_safe_asset_base( string $path ): string {
		$path = rtrim( $path, '/' );
		if ( preg_match( '/[\x00-\x1F\x7F\\\\"\'<>`\s]/', $path ) || str_starts_with( $path, '//' ) ) {
			return '';
		}
		if ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $path ) && ! preg_match( '~^https?://[^/]+~i', $path ) ) {
			return '';
		}

		return $path;
	}
	function sp_theme(): string {
		return \SubjectsPlus\Core\ThemeManager::active();
	}
	function sp_theme_stylesheet( string $assetPath ): string {
		$base = sp_safe_asset_base( $assetPath );

		return $base === '' && $assetPath !== '' ? '' : sp_theme_head( $base . '/' );
	}
	function sp_theme_controls( string $assetPath = '' ): string {
		return sp_display_preferences();
	}
	function sp_public_navigation( string $subjectsPath ): string {
		$base = sp_safe_asset_base( $subjectsPath );

		return sp_site_navigation( $base === '' ? '' : $base . '/' );
	}
	/** Page introduction. The small heading above the title is the library name (Institution Settings). */
	function sp_page_banner( string $title, string $subtitle = '', string $kind = 'public' ): string {
		$e       = fn( $s ) => htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$tr      = fn( $s ) => function_exists( 'sp__' ) ? sp__( $s ) : $s;
		$eyebrow = function_exists( 'sp_setting' ) ? (string) ( sp_setting( 'institution.library_name', '' ) ?: sp_setting( 'institution.name', '' ) ) : '';
		$k       = $kind === 'admin' ? 'admin' : 'public';

		return '<section class="sp-page-banner sp-page-banner--' . $k . '" aria-label="' . $e( $tr( 'Page introduction' ) ) . '"><div class="sp-page-banner__inner">'
			. ( $eyebrow !== '' ? '<p class="sp-eyebrow">' . $e( $eyebrow ) . '</p>' : '' )
			. '<h2>' . $e( $tr( $title ) ) . '</h2>' . ( $subtitle !== '' ? '<p>' . $e( $tr( $subtitle ) ) . '</p>' : '' ) . '</div></section>';
	}
	function sp_theme_script( string $assetPath ): string {
		$base = sp_safe_asset_base( $assetPath );

		return $base === '' && $assetPath !== '' ? '' : '<script src="' . htmlspecialchars( $base . '/js/public/display.js', ENT_QUOTES, 'UTF-8' ) . '"></script>';
	}
	function sp_skip_link(): string {
		return '<a class="sp-skip-link" href="#sp-main-content">' . htmlspecialchars( function_exists( 'sp__' ) ? sp__( 'Skip to main content' ) : 'Skip to main content', ENT_QUOTES, 'UTF-8' ) . '</a>';
	}
}
