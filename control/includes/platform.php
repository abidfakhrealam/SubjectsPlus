<?php
/**
 * Template helpers for the 4.8 platform layer (settings, themes, hooks, plugins).
 * Loaded by functions.php; everything is lazy, so it is safe to include before config.php.
 */

use SubjectsPlus\Core\Hooks;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\PluginManager;
use SubjectsPlus\Core\Settings;
use SubjectsPlus\Core\ThemeManager;

if ( ! function_exists( 'sp_boot' ) ) {
	/** Load enabled plugins once (needs config.php); every hook helper calls this first. */
	function sp_boot(): void {
		static $done = false;
		if ( $done || empty( $GLOBALS['hname'] ) || ! class_exists( PluginManager::class ) ) {
			return;
		}
		$done = true;
		sp_apply_timezone();
		// the "Ask a librarian" chat button of public pages (4.8.8)
		Hooks::addAction( 'public.footer_scripts', function () { echo sp_chat_widget(); }, 20 );
		// guides readable offline (4.8.8)
		Hooks::addAction( 'public.footer_scripts', function () { echo sp_offline_script(); }, 21 );
		try {
			PluginManager::boot();
		} catch ( \Throwable $e ) {
			error_log( 'SubjectsPlus plugin boot failed: ' . get_class( $e ) );
		}
	}

	/** Use the time zone from Institution Settings (else config.php / php.ini) for dates and times. */
	function sp_apply_timezone(): void {
		static $done = false;
		if ( $done || empty( $GLOBALS['hname'] ) ) {
			return;
		}
		$done = true;
		$tz   = (string) Settings::get( 'institution.timezone', '' );
		if ( $tz !== '' && in_array( $tz, \DateTimeZone::listIdentifiers(), true ) ) {
			date_default_timezone_set( $tz );
			\SubjectsPlus\Core\Db::syncTimezone();
		}
	}

	function sp_setting( string $key, $default = null ) {
		return Settings::get( $key, $default );
	}

	function sp_do_action( string $hook, ...$args ): void {
		sp_boot();
		Hooks::doAction( $hook, ...$args );
	}

	/** Run an action and return what its callbacks printed (for string-building templates). */
	function sp_capture_action( string $hook, ...$args ): string {
		ob_start();
		sp_do_action( $hook, ...$args );

		return (string) ob_get_clean();
	}

	function sp_apply_filters( string $hook, $value, ...$args ) {
		sp_boot();

		return Hooks::applyFilters( $hook, $value, ...$args );
	}

	/** Base URL of the site ending in "/", from config.php. */
	function sp_base_url(): string {
		return rtrim( (string) ( $GLOBALS['BaseURL'] ?? '/' ), '/' ) . '/';
	}

	/** Display name for headers and titles: library name, else institution name, else "Research Guides". */
	function sp_site_name(): string {
		$n = (string) Settings::get( 'institution.library_name', '' );
		if ( $n === '' ) {
			$n = (string) Settings::get( 'institution.name', '' );
		}

		return $n !== '' ? $n : 'Research Guides';
	}

	/**
	 * <head> tags for the active theme: stylesheets (base → theme), the generated token stylesheet,
	 * favicon and the small display-preference script. $area = "public" or "admin".
	 */
	function sp_theme_head( string $assetPath, string $area = 'public' ): string {
		$theme  = ThemeManager::active();
		$assets = rtrim( $assetPath, '/' ) . '/';
		$site   = sp_base_url(); // theme files are under subjects/themes/ (ThemeManager::urlPath())
		$ver    = ThemeManager::version( $theme );
		$out    = '';
		foreach ( ThemeManager::stylesheets( $theme ) as $css ) {
			$out .= '<link rel="stylesheet" href="' . Html::e( $site . $css . '?v=' . \SubjectsPlus\Core\Version::current() ) . '">' . "\n";
		}
		if ( $area === 'admin' ) {
			$out .= '<link rel="stylesheet" href="' . Html::e( $site . ThemeManager::urlPath( 'base' ) . 'admin.css?v=' . \SubjectsPlus\Core\Version::current() ) . '">' . "\n";
			$out .= '<link rel="stylesheet" href="' . Html::e( $site . ThemeManager::urlPath( 'base' ) . 'admin-legacy-dark.css?v=' . \SubjectsPlus\Core\Version::current() ) . '">' . "\n";
		}
		$out .= '<link rel="stylesheet" href="' . Html::e( sp_base_url() . 'subjects/theme-css.php?t=' . rawurlencode( $theme ) . '&v=' . $ver ) . '">' . "\n";
		$fav  = (string) Settings::get( 'brand.favicon_url', '' );
		if ( $fav !== '' ) {
			$out .= '<link rel="icon" href="' . Html::e( $fav ) . '">' . "\n";
		}
		$out .= '<meta name="theme-color" content="' . Html::e( ThemeManager::effectiveTokens( $theme )['--sp-color-header-bg'] ?? '#1f4e79' ) . '">' . "\n";
		$v = \SubjectsPlus\Core\Version::current();
		if ( $area === 'public' && ( ThemeManager::scripts( $theme ) || ThemeManager::headScripts( $theme ) ) ) {
			// the theme's own copies (subjects/themes/<theme>/js/): head scripts run before the page is drawn
			foreach ( ThemeManager::headScripts( $theme ) as $js ) {
				$out .= '<script src="' . Html::e( $site . $js . '?v=' . $v ) . '"></script>' . "\n";
			}
			foreach ( ThemeManager::scripts( $theme ) as $js ) {
				$out .= '<script src="' . Html::e( $site . $js . '?v=' . $v ) . '" defer></script>' . "\n";
			}
		} else {
			$out .= '<script src="' . Html::e( $assets . 'js/public/display.js?v=' . $v ) . '"></script>' . "\n";
		}

		return $out;
	}

	/** Attributes for <html>: theme slug and colour scheme. */
	function sp_html_attributes(): string {
		$theme = ThemeManager::active();

		return ' data-sp-theme="' . Html::e( $theme ) . '" data-sp-scheme="' . Html::e( ThemeManager::scheme( $theme ) ) . '"'
			. ( function_exists( 'sp_layout_attributes' ) ? sp_layout_attributes() : '' );
	}

	/** Visitor display choice (default / dark / high contrast), remembered in the browser only. */
	function sp_display_preferences(): string {
		if ( ! Settings::get( 'theme.allow_visitor_switch', true ) ) {
			return '';
		}
		$l = function ( $s ) { return Html::e( function_exists( 'sp__' ) ? sp__( $s ) : $s ); };

		return '<div class="sp-display-pref"><label for="sp-display-select">' . $l( 'Display' ) . '</label>'
			. '<select id="sp-display-select" data-sp-display-select>'
			. '<option value="">' . $l( 'Standard' ) . '</option><option value="dark">' . $l( 'Dark' ) . '</option>'
			. '<option value="contrast">' . $l( 'High contrast' ) . '</option></select></div>';
	}

	/** Navigation from Institution Settings; marks the current page with aria-current. */
	function sp_site_navigation( string $publicPath, string $current = '' ): string {
		$items = sp_apply_filters( 'public.navigation', (array) Settings::get( 'nav.items', Settings::defaultNavigation() ) );
		$base  = rtrim( $publicPath, '/' ) . '/';
		$cur   = $current !== '' ? $current : basename( (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) );
		$l     = function ( $s ) { return function_exists( 'sp__' ) ? sp__( $s ) : $s; };
		$out   = '<nav class="sp-site-nav" aria-label="' . Html::e( $l( 'Main' ) ) . '">'
		       . '<button type="button" class="sp-nav-toggle" aria-expanded="false" aria-controls="sp-nav-list" hidden>'
		       . '<span aria-hidden="true">☰</span> ' . Html::e( $l( 'Menu' ) ) . '</button>'
		       . '<ul class="sp-site-nav__list" id="sp-nav-list">';
		foreach ( $items as $item ) {
			$url = (string) ( $item['url'] ?? '' );
			if ( ! Settings::validUrl( $url, true ) ) {
				continue;
			}
			$href    = preg_match( '#^(https?:|/|mailto:)#i', $url ) ? $url : $base . $url;
			$page    = basename( (string) parse_url( $url, PHP_URL_PATH ) );
			$isCur   = $page !== '' && $page === $cur && strpos( $url, '#' ) === false;
			$out    .= '<li><a href="' . Html::e( $href ) . '"' . ( $isCur ? ' aria-current="page"' : '' ) . '>' . Html::e( $l( (string) $item['label'] ) ) . '</a></li>';
		}

		return $out . '</ul></nav>';
	}

	/** Logo + names block used by every header layout. */
	function sp_brand_block( string $publicPath ): string {
		$logo    = (string) Settings::get( 'brand.logo_url', '' );
		$home    = (string) Settings::get( 'brand.home_url', '' );
		$inst    = (string) Settings::get( 'institution.name', '' );
		$library = (string) Settings::get( 'institution.library_name', '' );
		$href    = $home !== '' ? $home : rtrim( $publicPath, '/' ) . '/index.php';
		$alt     = (string) Settings::get( 'brand.logo_alt', '' );
		$out     = '<a class="sp-brand" href="' . Html::e( $href ) . '">';
		if ( $logo !== '' ) {
			$out .= '<img class="sp-brand__logo" src="' . Html::e( $logo ) . '" alt="' . Html::e( $alt !== '' ? $alt : trim( $inst . ' ' . $library ) ) . '">';
		}
		$out .= '<span class="sp-brand__text">';
		if ( $inst !== '' && $library !== '' ) {
			$out .= '<span class="sp-brand__institution">' . Html::e( $inst ) . '</span>';
		}
		$out .= '<span class="sp-brand__library">' . Html::e( $library !== '' ? $library : sp_site_name() ) . '</span></span></a>';

		return $out;
	}

	/** Homepage sections chosen in Institution Settings (introduction, upcoming events). */
	function sp_home_widgets( string $publicPath ): string {
		$out = '';
		$l   = fn( $t ) => Html::e( function_exists( 'sp__' ) ? sp__( $t ) : $t );
		foreach ( (array) Settings::get( 'home.widgets', array() ) as $w ) {
			if ( $w === 'intro' && ( $intro = (string) Settings::get( 'home.intro', '' ) ) !== '' ) {
				$out .= '<section class="sp-card sp-home-intro" aria-label="' . $l( 'Introduction' ) . '"><div class="sp-card__body">' . $intro . '</div></section>';
			} elseif ( $w === 'events' && \SubjectsPlus\Core\Events::ready() ) {
				$now  = new \DateTimeImmutable();
				$list = \SubjectsPlus\Core\Events::publicOccurrences( $now, $now->modify( '+1 year' ), array(), 3 );
				if ( $list ) {
					$out .= '<section class="sp-card sp-home-events" aria-labelledby="sp-home-events-h"><div class="sp-card__title"><h2 id="sp-home-events-h" class="titlebar_text" style="margin:0">' . $l( 'Upcoming events' ) . '</h2></div><div class="sp-card__body"><ul class="sp-event-list">';
					foreach ( $list as $o ) {
						$out .= '<li><a href="' . Html::e( rtrim( $publicPath, '/' ) . '/event.php?e=' . rawurlencode( $o['slug'] ) ) . '">' . Html::e( $o['title'] ) . '</a> <span class="sp-meta"><time datetime="'
							. Html::e( str_replace( ' ', 'T', $o['occurs_at'] ) ) . '">' . Html::e( ( new \DateTimeImmutable( $o['occurs_at'] ) )->format( $o['all_day'] ? 'j M Y' : 'j M Y, g:i a' ) ) . '</time></span></li>';
					}
					$out .= '</ul><p><a href="' . Html::e( rtrim( $publicPath, '/' ) . '/events.php' ) . '">' . $l( 'All events' ) . '</a></p></div></section>';
				}
			}
		}

		return $out;
	}

	/** Banner shown when an administrator previews a theme that visitors do not see yet. */
	function sp_preview_banner(): string {
		if ( ! ThemeManager::isPreviewing() ) {
			return '';
		}
		$name = ThemeManager::all()[ ThemeManager::active() ]['name'] ?? ThemeManager::active();

		return '<div class="sp-preview-banner" role="status">Previewing theme “' . Html::e( $name ) . '” — only you can see it. '
			. '<a href="' . Html::e( sp_base_url() . 'control/admin/themes.php?end_preview=1' ) . '">End preview</a></div>';
	}

	/** Footer columns from Institution Settings. */
	function sp_site_footer( string $publicPath ): string {
		$s       = Settings::all();
		$l       = function ( $t ) { return Html::e( function_exists( 'sp__' ) ? sp__( $t ) : $t ); };
		$name    = trim( $s['institution.library_name'] !== '' ? $s['institution.library_name'] : $s['institution.name'] );
		$contact = '';
		if ( $name !== '' ) {
			$contact .= '<p><strong>' . Html::e( $name ) . '</strong>' . ( $s['institution.library_name'] !== '' && $s['institution.name'] !== '' ? '<br>' . Html::e( $s['institution.name'] ) : '' ) . '</p>';
		}
		if ( $s['institution.address'] !== '' ) {
			$contact .= '<address>' . Html::e( $s['institution.address'] ) . '</address>';
		}
		$c = array();
		if ( $s['institution.contact_email'] !== '' ) {
			$c[] = '<a href="mailto:' . Html::e( $s['institution.contact_email'] ) . '">' . Html::e( $s['institution.contact_email'] ) . '</a>';
		}
		if ( $s['institution.phone'] !== '' ) {
			$c[] = '<a href="tel:' . Html::e( preg_replace( '/[^0-9+]/', '', $s['institution.phone'] ) ) . '">' . Html::e( $s['institution.phone'] ) . '</a>';
		}
		if ( $s['institution.website_url'] !== '' ) {
			$c[] = '<a href="' . Html::e( $s['institution.website_url'] ) . '">' . $l( 'Website' ) . '</a>';
		}
		if ( $c ) {
			$contact .= '<p>' . implode( '<br>', $c ) . '</p>';
		}
		$cols = array();
		if ( $contact !== '' ) {
			$cols[] = '<div><h2>' . $l( 'Contact' ) . '</h2>' . $contact . '</div>';
		}
		if ( $s['footer.text'] !== '' ) {
			$cols[] = '<div class="sp-site-footer__text">' . $s['footer.text'] . '</div>'; // sanitised when saved and when read
		}
		$links = array();
		foreach ( (array) $s['nav.footer_links'] as $fl ) {
			$u       = (string) $fl['url'];
			$links[] = '<li><a href="' . Html::e( preg_match( '#^(https?:|/|mailto:)#i', $u ) ? $u : rtrim( $publicPath, '/' ) . '/' . $u ) . '">' . Html::e( $fl['label'] ) . '</a></li>';
		}
		foreach ( array( 'policy.accessibility_url' => 'Accessibility', 'policy.privacy_url' => 'Privacy', 'policy.terms_url' => 'Terms of use' ) as $k => $label ) {
			if ( $s[ $k ] !== '' ) {
				$links[] = '<li><a href="' . Html::e( $s[ $k ] ) . '">' . $l( $label ) . '</a></li>';
			} elseif ( $k === 'policy.accessibility_url' && $s['policy.accessibility_text'] !== '' ) {
				$links[] = '<li><a href="' . Html::e( rtrim( $publicPath, '/' ) . '/accessibility.php' ) . '">' . $l( $label ) . '</a></li>';
			}
		}
		if ( $links ) {
			$cols[] = '<div><h2>' . $l( 'Links' ) . '</h2><ul>' . implode( '', $links ) . '</ul></div>';
		}
		$social = array();
		foreach ( (array) $s['social.links'] as $so ) {
			$social[] = '<li><a href="' . Html::e( $so['url'] ) . '" rel="me noopener">' . Html::e( Settings::SOCIAL[ $so['network'] ] ?? $so['network'] ) . '</a></li>';
		}
		if ( function_exists( 'sp_quick_links' ) && ( $quick = sp_quick_links( $publicPath ) ) ) {
			$ql = '';
			foreach ( $quick as $q ) {
				$ql .= '<li><a href="' . Html::e( $q['href'] ) . '">' . Html::e( $q['label'] ) . '</a></li>';
			}
			$cols[] = '<div><h2>' . $l( 'Quick links' ) . '</h2><ul>' . $ql . '</ul></div>';
		}
		if ( $social ) {
			$cols[] = '<div><h2>' . $l( 'Follow us' ) . '</h2><ul class="sp-social">' . implode( '', $social ) . '</ul></div>';
		}
		$bottom = array();
		$copy   = $s['footer.copyright'] !== '' ? $s['footer.copyright'] : ( $name !== '' ? '© ' . date( 'Y' ) . ' ' . $name : '' );
		if ( $copy !== '' ) {
			$bottom[] = '<span>' . Html::e( $copy ) . '</span>';
		}
		if ( ! empty( $GLOBALS['last_mod'] ) ) {
			$bottom[] = '<span>' . $l( 'Revised:' ) . ' ' . Html::e( $GLOBALS['last_mod'] ) . '</span>';
		}
		if ( $s['footer.show_powered_by'] ) {
			$bottom[] = '<span>' . $l( 'Powered by' ) . ' <a href="https://github.com/subjectsplus/SubjectsPlus">SubjectsPlus</a></span>';
		}
		$extra = sp_capture_action( 'public.footer' );

		return '<footer class="sp-site-footer" id="footer"><div class="sp-container">'
			. ( $cols ? '<div class="sp-site-footer__grid">' . implode( '', $cols ) . '</div>' : '' )
			. $extra
			. '<div class="sp-site-footer__bottom">' . implode( '', $bottom ) . '</div></div></footer>';
	}
}

if ( ! function_exists( 'sp_section_head' ) ) {
	/**
	 * Head of a staff section page (4.8): eyebrow, title (h1), short description and main actions.
	 * $actions: list of [label, url, primary(bool)].
	 */
	function sp_section_head( string $eyebrow, string $title, string $lead = '', array $actions = array() ): string {
		$out = '<header class="sp-section-head"><div>'
		     . ( $eyebrow !== '' ? '<p class="sp-eyebrow">' . Html::e( $eyebrow ) . '</p>' : '' )
		     . '<h1>' . Html::e( $title ) . '</h1>'
		     . ( $lead !== '' ? '<p class="sp-section-head__lead">' . Html::e( $lead ) . '</p>' : '' ) . '</div>';
		if ( $actions ) {
			$out .= '<div class="sp-section-head__actions">';
			foreach ( $actions as $a ) {
				$out .= '<a class="sp-btn' . ( empty( $a[2] ) ? ' sp-btn--secondary' : '' ) . '" href="' . Html::e( (string) $a[1] ) . '">' . Html::e( (string) $a[0] ) . '</a>';
			}
			$out .= '</div>';
		}

		return $out . '</header>';
	}
}

if ( ! function_exists( 'sp_chat_widget' ) ) {
	/**
	 * "Ask a librarian" button and panel on public pages (4.8.8), printed by the public.footer_scripts action of
	 * every theme footer. Empty when chat is off (Admin → Chat setup). The panel is filled by
	 * assets/js/public/sp-chat.js; texts and settings are in a JSON block (no inline script).
	 */
	function sp_chat_widget(): string {
		if ( empty( $GLOBALS['hname'] ) || ! class_exists( \SubjectsPlus\Control\LiveChat::class ) ) {
			return '';
		}
		try {
			$mode = \SubjectsPlus\Control\LiveChat::mode();
		} catch ( \Throwable $e ) {
			return '';
		}
		if ( $mode === 'off' ) {
			return '';
		}
		$t   = function ( string $s ): string { return function_exists( 'sp__' ) ? sp__( $s ) : $s; };
		$cfg = array(
			'mode'      => $mode,
			'endpoint'  => rtrim( (string) ( parse_url( sp_base_url(), PHP_URL_PATH ) ?: '/' ), '/' ) . '/subjects/chat.php', // a path: works behind proxies and other host names
			'title'     => (string) Settings::get( 'chat.title', 'Ask a librarian' ),
			'welcome'   => (string) Settings::get( 'chat.welcome', '' ),
			'offline'   => (string) Settings::get( 'chat.offline', '' ),
			'askEmail'  => (bool) Settings::get( 'chat.ask_email', true ),
			'links'     => \SubjectsPlus\Control\LiveChat::links(),
			'libchat'   => $mode === 'libchat' ? \SubjectsPlus\Control\LiveChat::libchatScript() : '',
			'libchatId' => $mode === 'libchat' ? 'libchat_' . \SubjectsPlus\Control\LiveChat::libchatHash() : '',
			'text'      => array(
				'close' => $t( 'Close' ), 'name' => $t( 'Your name (optional)' ), 'email' => $t( 'Email (optional, if we need to reply later)' ),
				'question' => $t( 'Your question' ), 'start' => $t( 'Start chat' ), 'send' => $t( 'Send' ), 'message' => $t( 'Your message' ),
				'end' => $t( 'End chat' ), 'endConfirm' => $t( 'End this chat?' ), 'waiting' => $t( 'Waiting for a librarian…' ),
				'connected' => $t( 'A librarian has joined.' ), 'ended' => $t( 'The chat has ended.' ), 'rate' => $t( 'How helpful was this chat?' ),
				'thanks' => $t( 'Thank you!' ), 'online' => $t( 'Librarians are online' ), 'offlineTitle' => $t( 'Offline' ),
				'other' => $t( 'Other ways to reach us' ), 'whatsapp' => $t( 'WhatsApp' ), 'teams' => $t( 'Microsoft Teams' ),
				'you' => $t( 'You' ), 'librarian' => $t( 'Librarian' ), 'busy' => $t( 'Too many chats from your connection. Please try again later.' ),
				'error' => $t( 'Something went wrong. Please try again.' ), 'newChat' => $t( 'Start a new chat' ), 'inProgress' => $t( 'Chat in progress' ),
				'stars' => $t( '%d of 5' ), 'loading' => $t( 'Loading…' ),
			),
		);

		return '<div id="sp-chat" class="sp-chat" hidden></div>'
			. '<script type="application/json" id="sp-chat-config">' . json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . '</script>'
			. '<script src="' . Html::e( (string) ( $GLOBALS['AssetPath'] ?? sp_base_url() . 'assets/' ) ) . 'js/public/sp-chat.js?v=' . Html::e( \SubjectsPlus\Core\Version::current() ) . '" defer></script>';
	}
}

if ( ! function_exists( 'sp_offline_script' ) ) {
	/**
	 * Guides readable offline (4.8.8): the script that registers the service worker (subjects/sp-sw.js) and adds
	 * "Save for offline" to guide pages. When the feature is switched off it is still printed, with data-off, so
	 * browsers that registered the worker earlier remove it and what it stored.
	 */
	function sp_offline_script(): string {
		if ( empty( $GLOBALS['hname'] ) ) {
			return '';
		}
		try {
			$on     = (bool) Settings::get( 'offline.enabled', true );
			$recent = (int) Settings::get( 'offline.recent', 10 );
		} catch ( \Throwable $e ) {
			return '';
		}
		$t     = function ( string $s ): string { return function_exists( 'sp__' ) ? sp__( $s ) : $s; };
		$scope = rtrim( (string) ( parse_url( sp_base_url(), PHP_URL_PATH ) ?: '/' ), '/' ) . '/subjects/';
		$text  = array(
			'save' => $t( 'Save for offline' ), 'remove' => $t( 'Remove offline copy' ), 'saving' => $t( 'Saving…' ),
			'saved' => $t( 'Saved: this guide can be read without a connection on this device.' ), 'removed' => $t( 'Removed from this device.' ),
			'failed' => $t( 'Could not save. Please try again.' ), 'offline' => $t( 'You are offline. Saved guides can still be read.' ), 'onDevice' => $t( 'Guides on this device' ),
			'removeShort' => $t( 'Remove' ), 'recent' => $t( 'recently opened' ),
		);

		return '<script src="' . Html::e( (string) ( $GLOBALS['AssetPath'] ?? sp_base_url() . 'assets/' ) ) . 'js/public/sp-offline.js?v=' . Html::e( \SubjectsPlus\Core\Version::current() ) . '" defer data-sp-offline'
			. ' data-sw="' . Html::e( $scope . 'sp-sw.js?recent=' . max( 0, min( 50, $recent ) ) ) . '" data-scope="' . Html::e( $scope ) . '"'
			. ( $on ? '' : ' data-off="1"' ) . ' data-text="' . Html::e( (string) json_encode( $text, JSON_UNESCAPED_UNICODE ) ) . '"></script>';
	}
}
