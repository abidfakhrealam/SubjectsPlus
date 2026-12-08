<?php
namespace SubjectsPlus\Core;

/**
 * Themes live in subjects/themes/<slug>/ with a theme.json manifest (assets/themes/<slug>/ before 4.8.3;
 * a theme a site still keeps there is read too, see dirs()):
 *
 *   {
 *     "name": "Mosaic", "slug": "mosaic", "version": "1.0.0",
 *     "description": "…", "extends": "base", "requires": { "subjectsplus": ">=4.8.0" },
 *     "scheme": "light" | "dark", "contrast": "normal" | "high",
 *     "tokens": { "--sp-color-primary": "#1f3a5f", … },
 *     "stylesheets": ["theme.css"],
 *     "layout": { "header": "logo-bar", "home": "tabs-sidebar", "listing": "sidebar", "guide": "tabs", "footer": "columns" }
 *   }
 *
 * A theme inherits every token and stylesheet of the theme it "extends" (any depth, no cycles);
 * "base" is the shared foundation every theme builds on. Token names must start with --sp- and
 * values must match a safe pattern (colours, lengths, numbers, font stacks, shadows), so a theme
 * or an imported settings file cannot inject CSS rules, url() requests or markup.
 *
 * Local themes go in subjects/themes/<slug>/ too; core updates never overwrite a folder they do not ship.
 */
final class ThemeManager {
	public const DEFAULT_THEME = 'mosaic';
	public const FALLBACK      = 'base';
	public const BUILTIN       = array( 'mosaic', 'atlas', 'ledger', 'commons', 'verdigris', 'jgu', 'splux' );
	/** Built-in themes removed in 4.8.5. A site whose active theme was one of them gets the default theme. */
	public const RETIRED       = array( 'modern-academic', 'minimal-professional', 'contemporary-library', 'dark', 'high-contrast',
		'campus-mega', 'health-sciences', 'feature-hero', 'navigator', 'discovery', 'directory', 'bento' );

	/**
	 * Page structures a theme can choose ("layout" in theme.json). The markup for each is in every
	 * theme's own copies (pages/includes/layout/home.php, css/layouts.css, js/layouts.js, made from
	 * base) and in control/includes/layout.php. The first value is the default.
	 */
	public const LAYOUTS = array(
		'header'  => array( 'standard', 'logo-bar', 'utility', 'split', 'slim', 'rail', 'masthead', 'compact', 'toolbar' ),
		'home'    => array( 'standard', 'tabs-sidebar', 'tabs-tips', 'browse-experts', 'feature', 'dashboard', 'cards', 'az-index', 'bento', 'search-first', 'index', 'tasks', 'mosaic', 'discovery' ),
		'listing' => array( 'standard', 'sidebar', 'tips', 'feature', 'rail', 'facets', 'index', 'tiles' ),
		'guide'   => array( 'standard', 'tabs', 'letterhead', 'minimal', 'toc', 'cards', 'accordion', 'masonry' ),
		'footer'  => array( 'standard', 'columns', 'wide', 'split', 'band', 'slim', 'line', 'tiles' ),
		// 4.8.5: guide collections (subjects/collection.php) – the list of collections and one collection
		'collection' => array( 'cards', 'tiles', 'list', 'index', 'facets' ),
	);

	/** @var array<string, array>|null */
	private static $themes = null;
	/** @var string|null */
	private static $preview = null;
	/** @var array<string, string> slug => folder, relative to the site root ("subjects/themes") */
	private static $where = array();

	/** Where themes live (and where new themes are made). */
	public static function dir(): string {
		return dirname( __DIR__, 3 ) . '/subjects/themes';
	}

	/**
	 * Folders searched for themes, relative to the site root, first match wins: subjects/themes, then
	 * the pre-4.8.3 assets/themes so a site's own theme keeps working until it is moved
	 * (php tools/theme-pages.php move-old). Old copies of the built-in themes there are ignored.
	 */
	public static function dirs(): array {
		return array( 'subjects/themes', 'assets/themes' );
	}

	/** Absolute folder of a theme, or '' when it is not installed. */
	public static function path( string $slug ): string {
		self::all();

		return isset( self::$where[ $slug ] ) ? dirname( __DIR__, 3 ) . '/' . self::$where[ $slug ] . '/' . $slug : '';
	}

	/** Folder of a theme relative to the site root, with a trailing slash ("subjects/themes/dark/"), for URLs. */
	public static function urlPath( string $slug ): string {
		self::all();

		return isset( self::$where[ $slug ] ) ? self::$where[ $slug ] . '/' . $slug . '/' : '';
	}

	/** Themes read from the old assets/themes/ folder (slug => folder): candidates for move-old. */
	public static function inOldFolder(): array {
		self::all();
		$out = array();
		foreach ( self::$where as $slug => $dir ) {
			if ( $dir === 'assets/themes' ) {
				$out[ $slug ] = dirname( __DIR__, 3 ) . '/assets/themes/' . $slug;
			}
		}

		return $out;
	}

	public static function reset(): void {
		self::$themes  = null;
		self::$preview = null;
		self::$where   = array();
	}

	/** All valid themes (slug => manifest). Invalid manifests are logged and skipped. */
	public static function all(): array {
		if ( self::$themes !== null ) {
			return self::$themes;
		}
		$out         = array();
		self::$where = array();
		$root        = dirname( __DIR__, 3 );
		foreach ( self::dirs() as $i => $rel ) {
			foreach ( glob( $root . '/' . $rel . '/*/theme.json' ) ?: array() as $file ) {
				$slug = basename( dirname( $file ) );
				if ( isset( self::$where[ $slug ] ) ) {
					continue; // already found in subjects/themes
				}
				if ( $i > 0 && ( in_array( $slug, self::BUILTIN, true ) || $slug === self::FALLBACK ) ) {
					continue; // a copy left behind by the move; the shipped one is in subjects/themes
				}
				if ( in_array( $slug, self::RETIRED, true ) ) {
					continue; // removed in 4.8.5; a folder left by unpacking over an older site (tools/theme-pages.php retired)
				}
				$m    = json_decode( (string) file_get_contents( $file ), true );
				$err  = is_array( $m ) ? self::validateManifest( $m, $slug, dirname( $file ) ) : array( 'theme.json is not valid JSON' );
				if ( $err ) {
					Log::warning( 'theme.invalid', array( 'theme' => $slug, 'errors' => $err ) );
					continue;
				}
				$out[ $slug ]          = $m;
				self::$where[ $slug ] = $rel;
			}
		}
		ksort( $out );

		return self::$themes = $out;
	}

	public static function exists( string $slug ): bool {
		return isset( self::all()[ $slug ] ) && $slug !== self::FALLBACK;
	}

	/** Themes an administrator can choose (everything except the shared base). */
	public static function choosable(): array {
		$all = self::all();
		unset( $all[ self::FALLBACK ] );
		uksort( $all, function ( $a, $b ) {
			$ia = array_search( $a, self::BUILTIN, true );
			$ib = array_search( $b, self::BUILTIN, true );

			return ( $ia === false ? 99 : $ia ) <=> ( $ib === false ? 99 : $ib ) ?: strcmp( $a, $b );
		} );

		return $all;
	}

	/**
	 * The theme to render: an administrator's preview (session) when one is active, otherwise the
	 * saved theme, otherwise the default; a missing or broken theme falls back safely.
	 */
	public static function active(): string {
		if ( self::$preview !== null ) {
			return self::$preview;
		}
		// Public pages do not start a session; read an existing one (read-only) so an administrator's
		// preview follows them there. Visitors without a session cookie never get one.
		if ( session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && ! headers_sent() && isset( $_COOKIE[ session_name() ] )
			&& preg_match( '/^[A-Za-z0-9,-]{16,128}$/', (string) $_COOKIE[ session_name() ] ) ) {
			@session_start( array( 'read_and_close' => true ) );
		}
		$p = $_SESSION['sp_theme_preview'] ?? null;
		if ( is_string( $p ) && self::exists( $p ) && ! empty( $_SESSION['admin'] ) ) {
			return self::$preview = $p;
		}
		$t = (string) Settings::get( 'theme.active', self::DEFAULT_THEME );
		if ( self::exists( $t ) ) {
			return $t;
		}

		return self::exists( self::DEFAULT_THEME ) ? self::DEFAULT_THEME : self::FALLBACK;
	}

	public static function isPreviewing(): bool {
		return self::active() !== (string) Settings::get( 'theme.active', self::DEFAULT_THEME ) && ! empty( $_SESSION['sp_theme_preview'] );
	}

	/** Inheritance chain, base first: ["base", "mosaic"]. */
	public static function chain( string $slug ): array {
		$all   = self::all();
		$chain = array();
		$seen  = array();
		while ( $slug !== '' && isset( $all[ $slug ] ) && ! isset( $seen[ $slug ] ) ) {
			$seen[ $slug ] = true;
			array_unshift( $chain, $slug );
			$slug = (string) ( $all[ $slug ]['extends'] ?? '' );
		}
		if ( ! $chain || $chain[0] !== self::FALLBACK ) {
			array_unshift( $chain, self::FALLBACK );
		}

		return array_values( array_unique( $chain ) );
	}

	/** Final token map of a theme (inherited tokens overridden by children). */
	public static function tokens( string $slug ): array {
		$all    = self::all();
		$tokens = array();
		foreach ( self::chain( $slug ) as $s ) {
			$tokens = array_merge( $tokens, (array) ( $all[ $s ]['tokens'] ?? array() ) );
		}

		return $tokens;
	}

	/**
	 * Stylesheet URLs (relative to assets/) for a theme, base first. A theme marked "standalone"
	 * carries complete copies of what it needs (css/, js/, pages/), so the stylesheets of the themes
	 * it extends are not loaded; themes that extend it add theirs after it.
	 */
	public static function stylesheets( string $slug ): array {
		return self::files( $slug, 'stylesheets' );
	}

	/** Script URLs (relative to assets/) the public pages load for a theme ("scripts" in theme.json). */
	public static function scripts( string $slug ): array {
		return self::files( $slug, 'scripts' );
	}

	/** Scripts loaded in <head> without defer ("head_scripts"), e.g. the display-preference script. */
	public static function headScripts( string $slug ): array {
		return self::files( $slug, 'head_scripts' );
	}

	/** Preview image (path relative to the site root, for sp_base_url()) shown in Admin → Themes, or ''. */
	public static function preview( string $slug ): string {
		$m = self::all()[ $slug ] ?? array();

		return isset( $m['preview'] ) ? self::urlPath( $slug ) . $m['preview'] : '';
	}

	private static function files( string $slug, string $key ): array {
		$all = self::all();
		$out = array();
		foreach ( self::chain( $slug ) as $s ) {
			if ( ! empty( $all[ $s ]['standalone'] ) ) {
				$out = array();
			}
			foreach ( (array) ( $all[ $s ][ $key ] ?? array() ) as $f ) {
				$out[] = self::urlPath( $s ) . $f; // relative to the site root
			}
		}

		return $out;
	}

	/**
	 * Page structure of a theme: each part (header, home, listing, guide, footer) from the nearest
	 * theme in the chain that sets it, otherwise "standard".
	 *
	 * @return array{header:string,home:string,listing:string,guide:string,footer:string}
	 */
	public static function layout( string $slug ): array {
		$out = array();
		foreach ( self::LAYOUTS as $part => $values ) {
			$out[ $part ] = $values[0];
		}
		foreach ( self::chain( $slug ) as $s ) {
			foreach ( (array) ( self::all()[ $s ]['layout'] ?? array() ) as $part => $value ) {
				if ( isset( self::LAYOUTS[ $part ] ) && in_array( $value, self::LAYOUTS[ $part ], true ) ) {
					$out[ $part ] = $value;
				}
			}
		}

		return $out;
	}

	public static function scheme( string $slug ): string {
		$scheme = 'light';
		foreach ( self::chain( $slug ) as $s ) {
			$scheme = (string) ( self::all()[ $s ]['scheme'] ?? $scheme );
		}

		return $scheme;
	}

	/**
	 * Tokens with the administrator's customisations applied (colours, typefaces, size, corners).
	 * Text colours that would fail WCAG AA against a customised colour are corrected automatically.
	 */
	public static function effectiveTokens( string $slug, ?array $settings = null ): array {
		$s = $settings ?? Settings::all();
		$t = self::tokens( $slug );
		// defence in depth: only validated colours reach the calculations below
		foreach ( array( 'theme.primary', 'theme.secondary' ) as $ck ) {
			if ( ! empty( $s[ $ck ] ) && ! Settings::clean( $ck, $s[ $ck ] )[0] ) {
				$s[ $ck ] = '';
			}
		}
		// High-contrast and dark themes keep their own palette: brand colours would break them.
		$respectsBrand = ( self::all()[ $slug ]['contrast'] ?? 'normal' ) !== 'high' && self::scheme( $slug ) === 'light';
		if ( $respectsBrand && ! empty( $s['theme.primary'] ) ) {
			$t['--sp-color-primary']    = $s['theme.primary'];
			$t['--sp-color-on-primary'] = Contrast::bestText( $s['theme.primary'] );
			$t['--sp-color-link']       = Contrast::ensure( $s['theme.primary'], $t['--sp-color-surface'] ?? '#ffffff', 4.5 );
			$t['--sp-color-header-bg']  = $s['theme.primary'];
			$t['--sp-color-header-fg']  = Contrast::bestText( $s['theme.primary'] );
		}
		if ( $respectsBrand && ! empty( $s['theme.secondary'] ) ) {
			$t['--sp-color-accent']    = $s['theme.secondary'];
			$t['--sp-color-on-accent'] = Contrast::bestText( $s['theme.secondary'] );
		}
		if ( ! empty( $s['theme.font_body'] ) && isset( Settings::FONTS[ $s['theme.font_body'] ] ) ) {
			$t['--sp-font-body'] = Settings::FONTS[ $s['theme.font_body'] ][1];
		}
		if ( ! empty( $s['theme.font_heading'] ) && isset( Settings::FONTS[ $s['theme.font_heading'] ] ) ) {
			$t['--sp-font-heading'] = Settings::FONTS[ $s['theme.font_heading'] ][1];
		}
		if ( ! empty( $s['theme.base_size'] ) && ( self::all()[ $slug ]['contrast'] ?? 'normal' ) !== 'high' ) {
			$t['--sp-font-size-base'] = ( (int) $s['theme.base_size'] ) . 'px';
		}
		$radius = array( 'square' => '0px', 'soft' => '6px', 'round' => '14px' );
		if ( isset( $radius[ $s['theme.radius'] ?? '' ] ) && ( self::all()[ $slug ]['contrast'] ?? 'normal' ) !== 'high' ) {
			$t['--sp-radius'] = $radius[ $s['theme.radius'] ];
		}
		foreach ( $t as $k => $v ) {
			if ( ! self::validToken( $k, (string) $v ) ) {
				unset( $t[ $k ] );
			}
		}

		return $t;
	}

	/**
	 * Version of the generated stylesheet, for its URL: a hash of what the stylesheet is made from
	 * (theme slug, the theme.* settings, the theme manifests, the release) instead of the stylesheet
	 * itself, so a page view does not build the stylesheet just to name it.
	 */
	public static function version( string $slug, ?array $settings = null ): string {
		$s     = $settings ?? Settings::all();
		$parts = array( $slug, Version::current() );
		ksort( $s );
		foreach ( $s as $k => $v ) {
			if ( strncmp( (string) $k, 'theme.', 6 ) === 0 ) {
				$parts[] = $k . '=' . ( is_scalar( $v ) ? (string) $v : (string) json_encode( $v ) );
			}
		}
		foreach ( glob( self::dir() . '/*/theme.json' ) ?: array() as $file ) {
			$parts[] = basename( dirname( $file ) ) . ':' . (int) @filemtime( $file ) . ':' . (int) @filesize( $file );
		}

		return substr( hash( 'sha256', implode( "\n", $parts ) ), 0, 16 );
	}

	/**
	 * The generated stylesheet: tokens of the active theme on :root, plus the dark and high-contrast
	 * palettes for visitors who choose them (or whose system asks for dark mode).
	 */
	public static function css( string $slug, ?array $settings = null ): string {
		$s   = $settings ?? Settings::all();
		$out = "/* SubjectsPlus theme: $slug (generated) */\n:root{" . self::declarations( self::effectiveTokens( $slug, $s ) ) . "color-scheme:" . self::scheme( $slug ) . "}\n";
		if ( ! empty( $s['theme.allow_visitor_switch'] ) ) {
			foreach ( array( 'dark', 'contrast' ) as $mode ) {
				$p = self::displayPalette( $mode );
				if ( $p ) {
					$out .= ':root[data-sp-display="' . $mode . '"]{' . self::declarations( self::displayTokens( $mode, $s ) ) . 'color-scheme:' . $p['scheme'] . "}\n";
				}
			}
			if ( self::scheme( $slug ) === 'light' && self::displayPalette( 'dark' ) && ( self::all()[ $slug ]['contrast'] ?? 'normal' ) !== 'high' ) {
				$out .= '@media (prefers-color-scheme: dark){:root:not([data-sp-display]){' . self::declarations( self::displayTokens( 'dark', $s ) ) . "color-scheme:dark}}\n";
			}
		}

		return $out;
	}

	/**
	 * A visitor display palette ("dark" or "contrast") from subjects/themes/base/display.json:
	 * array( 'scheme' => 'dark'|'light', 'tokens' => array ), or null. Tokens are validated like a theme's.
	 */
	public static function displayPalette( string $mode ): ?array {
		static $cache = array();
		if ( ! array_key_exists( $mode, $cache ) ) {
			$cache[ $mode ] = null;
			$j = json_decode( (string) @file_get_contents( self::path( self::FALLBACK ) . '/display.json' ), true );
			$p = is_array( $j ) ? ( $j[ $mode ] ?? null ) : null;
			if ( is_array( $p ) && is_array( $p['tokens'] ?? null ) ) {
				$t = array();
				foreach ( $p['tokens'] as $k => $v ) {
					if ( is_string( $k ) && is_string( $v ) && self::validToken( $k, $v ) ) {
						$t[ $k ] = $v;
					}
				}
				$cache[ $mode ] = array( 'scheme' => ( $p['scheme'] ?? 'light' ) === 'dark' ? 'dark' : 'light', 'tokens' => $t );
			}
		}

		return $cache[ $mode ];
	}

	/** Tokens for a visitor display mode: base, then the palette; administrator fonts (and, in dark mode, text size) still apply. */
	public static function displayTokens( string $mode, ?array $settings = null ): array {
		$s = $settings ?? Settings::all();
		$p = self::displayPalette( $mode );
		$t = array_merge( self::tokens( self::FALLBACK ), $p['tokens'] ?? array() );
		if ( $mode === 'dark' ) {
			foreach ( array( 'theme.font_body' => '--sp-font-body', 'theme.font_heading' => '--sp-font-heading' ) as $k => $tok ) {
				if ( ! empty( $s[ $k ] ) && isset( Settings::FONTS[ $s[ $k ] ] ) ) {
					$t[ $tok ] = Settings::FONTS[ $s[ $k ] ][1];
				}
			}
			if ( ! empty( $s['theme.base_size'] ) ) {
				$t['--sp-font-size-base'] = ( (int) $s['theme.base_size'] ) . 'px';
			}
		}

		return $t;
	}

	private static function declarations( array $tokens ): string {
		$d = '';
		foreach ( $tokens as $k => $v ) {
			$d .= $k . ':' . $v . ';';
		}

		return $d;
	}

	public static function validToken( string $name, string $value ): bool {
		if ( ! preg_match( '/^--sp-[a-z0-9-]{1,60}$/', $name ) ) {
			return false;
		}
		if ( strlen( $value ) > 300 || preg_match( '/[;{}<>\\\\@]|url\s*\(|expression|javascript:|\/\*/i', $value ) ) {
			return false;
		}

		// colours, lengths, numbers, keywords, font stacks, shadows, transitions, calc()
		return (bool) preg_match( '/^[A-Za-z0-9#%.,()\s"\'+\-*\/]+$/', $value );
	}

	/** Problems with a manifest (empty when valid). */
	public static function validateManifest( array $m, string $folder, ?string $path = null ): array {
		$e    = array();
		$path = $path ?? self::dir() . '/' . $folder;
		if ( ( $m['slug'] ?? '' ) !== $folder || ! preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', $folder ) ) {
			$e[] = 'slug must match the folder name (lowercase letters, digits, dashes)';
		}
		if ( ! is_string( $m['name'] ?? null ) || $m['name'] === '' || mb_strlen( $m['name'] ) > 60 ) {
			$e[] = 'name is required (max 60 characters)';
		}
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', (string) ( $m['version'] ?? '' ) ) ) {
			$e[] = 'version must look like 1.0.0';
		}
		if ( isset( $m['extends'] ) && ! preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', (string) $m['extends'] ) ) {
			$e[] = 'extends must name a theme folder';
		}
		if ( isset( $m['requires']['subjectsplus'] ) && ! Version::satisfies( Version::current(), (string) $m['requires']['subjectsplus'] ) ) {
			$e[] = 'requires SubjectsPlus ' . $m['requires']['subjectsplus'];
		}
		if ( isset( $m['scheme'] ) && ! in_array( $m['scheme'], array( 'light', 'dark' ), true ) ) {
			$e[] = 'scheme must be light or dark';
		}
		foreach ( (array) ( $m['tokens'] ?? array() ) as $k => $v ) {
			if ( ! is_string( $k ) || ! is_scalar( $v ) || ! self::validToken( $k, (string) $v ) ) {
				$e[] = 'unsafe or invalid token ' . substr( (string) $k, 0, 60 );
			}
		}
		if ( isset( $m['layout'] ) ) {
			if ( ! is_array( $m['layout'] ) ) {
				$e[] = 'layout must be an object';
			} else {
				foreach ( $m['layout'] as $part => $value ) {
					if ( ! isset( self::LAYOUTS[ $part ] ) || ! in_array( $value, self::LAYOUTS[ $part ], true ) ) {
						$e[] = 'unknown layout ' . substr( (string) $part, 0, 20 ) . ': ' . substr( is_scalar( $value ) ? (string) $value : '?', 0, 30 );
					}
				}
			}
		}
		foreach ( (array) ( $m['stylesheets'] ?? array() ) as $css ) {
			if ( ! is_string( $css ) || ! preg_match( '#^(?:css/)?[a-z0-9][a-z0-9_-]*\.css$#', $css ) || ! is_file( "$path/$css" ) ) {
				$e[] = 'stylesheet ' . substr( (string) $css, 0, 60 ) . ' is missing or has an invalid name';
			}
		}
		foreach ( array_merge( (array) ( $m['scripts'] ?? array() ), (array) ( $m['head_scripts'] ?? array() ) ) as $js ) {
			if ( ! is_string( $js ) || ! preg_match( '#^js/[a-z0-9][a-z0-9_-]*\.js$#', $js ) || ! is_file( "$path/$js" ) ) {
				$e[] = 'script ' . substr( (string) $js, 0, 60 ) . ' is missing or has an invalid name (js/<name>.js)';
			}
		}
		if ( isset( $m['preview'] ) && ( ! is_string( $m['preview'] ) || ! preg_match( '#^images/[a-z0-9][a-z0-9_-]*\.(?:png|jpe?g|webp)$#', $m['preview'] ) || ! is_file( "$path/" . $m['preview'] ) ) ) {
			$e[] = 'preview must be an image in images/';
		}
		if ( isset( $m['standalone'] ) && ! is_bool( $m['standalone'] ) ) {
			$e[] = 'standalone must be true or false';
		}

		return $e;
	}

	/** Begin / end an administrator-only preview (stored in the session; visitors are unaffected). */
	public static function startPreview( string $slug ): bool {
		if ( ! self::exists( $slug ) || empty( $_SESSION['admin'] ) ) {
			return false;
		}
		$_SESSION['sp_theme_preview'] = $slug;
		self::$preview                = null;

		return true;
	}

	public static function endPreview(): void {
		unset( $_SESSION['sp_theme_preview'] );
		self::$preview = null;
	}

	/** Portable theme settings (Theme Manager → Export). */
	public static function export(): array {
		return array(
			'format'       => 'subjectsplus-theme-settings',
			'format_version' => 1,
			'exported_at'  => gmdate( 'c' ),
			'subjectsplus' => Version::current(),
			'settings'     => Settings::export( array( 'appearance', 'branding', 'navigation', 'footer', 'homepage' ) ),
		);
	}

	/**
	 * Validate an exported file. Returns [settings to save, errors]. Nothing is saved here.
	 * Unknown keys and values that fail validation are refused; the whole import is refused if any
	 * value is invalid, so a partly applied import cannot happen.
	 */
	public static function parseImport( string $json ): array {
		if ( strlen( $json ) > 200000 ) {
			return array( array(), array( 'file' => 'The file is too large (200 KB maximum).' ) );
		}
		$d = json_decode( $json, true );
		if ( ! is_array( $d ) || ( $d['format'] ?? '' ) !== 'subjectsplus-theme-settings' || ! is_array( $d['settings'] ?? null ) ) {
			return array( array(), array( 'file' => 'This is not a SubjectsPlus theme settings file.' ) );
		}
		$allowed = array();
		foreach ( Settings::schema() as $k => $def ) {
			if ( in_array( $def[2], array( 'appearance', 'branding', 'navigation', 'footer', 'homepage' ), true ) ) {
				$allowed[ $k ] = true;
			}
		}
		$input  = array();
		$errors = array();
		foreach ( $d['settings'] as $k => $v ) {
			if ( ! isset( $allowed[ $k ] ) ) {
				$errors[ (string) $k ] = 'Not a theme setting.';
				continue;
			}
			$input[ $k ] = $v;
		}
		list( $clean, $verr ) = Settings::validate( $input );

		return array( $clean, $errors + $verr );
	}
}
