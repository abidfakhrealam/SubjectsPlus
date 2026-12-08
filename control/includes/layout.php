<?php
/**
 * Page structures chosen by the active theme ("layout" in theme.json, see ThemeManager::LAYOUTS).
 *
 * Shared helpers (header variants, mega menus, quick links) live here; each theme carries its own
 * copies of the page scripts (pages/, incl. pages/includes/layout/home.php for the homepages), the
 * styling (css/layouts.css) and the behaviour (js/layouts.js). All content still comes from
 * Admin → Institution Settings and from the guides, records and staff in the database.
 */

use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;
use SubjectsPlus\Core\ThemeManager;

if ( ! function_exists( 'sp_layout' ) ) {
	/**
	 * Layout of the active theme, or one part of it.
	 *
	 * @return array<string,string>|string
	 */
	function sp_layout( string $part = '' ) {
		static $cache = array();
		$theme = ThemeManager::active();
		if ( ! isset( $cache[ $theme ] ) ) {
			$cache[ $theme ] = ThemeManager::layout( $theme );
		}

		return $part === '' ? $cache[ $theme ] : (string) ( $cache[ $theme ][ $part ] ?? 'standard' );
	}

	/** data-sp-layout-* attributes for <html>; layouts.css keys off them. */
	function sp_layout_attributes(): string {
		$out = '';
		foreach ( sp_layout() as $part => $value ) {
			$out .= ' data-sp-layout-' . Html::e( $part ) . '="' . Html::e( $value ) . '"';
		}

		return $out;
	}

	/** Translate if the translation layer is loaded. */
	function sp_lt( string $s ): string {
		return function_exists( 'sp__' ) ? sp__( $s ) : $s;
	}

	/** Up to four "quick links" (Admin → Institution Settings → Navigation) for utility headers and footers. */
	function sp_quick_links( string $publicPath ): array {
		$out = array();
		foreach ( (array) Settings::get( 'nav.quick_links', array() ) as $l ) {
			$u = (string) ( $l['url'] ?? '' );
			if ( $u === '' || ! Settings::validUrl( $u, true ) ) {
				continue;
			}
			$out[] = array(
				'label' => (string) ( $l['label'] ?? '' ),
				'href'  => preg_match( '#^(https?:|/|mailto:|tel:)#i', $u ) ? $u : rtrim( $publicPath, '/' ) . '/' . $u,
			);
		}

		return $out;
	}

	/**
	 * Extra content for a navigation item in mega-menu headers, worked out from where the item points.
	 * Returns '' for items that stay plain links.
	 */
	function sp_mega_panel( string $url, string $publicPath, string $id ): string {
		$base = rtrim( $publicPath, '/' ) . '/';
		$page = basename( (string) parse_url( $url, PHP_URL_PATH ) );
		$frag = (string) parse_url( $url, PHP_URL_FRAGMENT );
		$cols = array();
		$search = function ( string $label, string $placeholder ) use ( $base, $id ) {
			return '<form class="sp-mega__search pure-form" role="search" method="get" action="' . Html::e( $base . 'search.php' ) . '">'
				. '<label for="' . Html::e( $id ) . '-q">' . Html::e( sp_lt( $label ) ) . '</label>'
				. '<span class="sp-mega__search-row"><input type="text" name="searchterm" id="' . Html::e( $id ) . '-q" placeholder="' . Html::e( sp_lt( $placeholder ) ) . '">'
				. '<button type="submit" class="sp-button">' . Html::e( sp_lt( 'Go' ) ) . '</button></span></form>';
		};
		$list = function ( string $title, array $links ) {
			if ( ! $links ) {
				return '';
			}
			$o = '<div class="sp-mega__col"><h2 class="sp-mega__title">' . Html::e( sp_lt( $title ) ) . '</h2><ul>';
			foreach ( $links as $l ) {
				$o .= '<li><a href="' . Html::e( $l[1] ) . '">' . Html::e( $l[0] ) . '</a></li>';
			}

			return $o . '</ul></div>';
		};
		if ( $page === 'databases.php' ) {
			$new = array();
			foreach ( \SubjectsPlus\Core\HomeData::newResources( 4 ) as $r ) {
				$new[] = array( $r['title'], $r['url'] );
			}
			$cols[] = '<div class="sp-mega__col sp-mega__col--search">' . $search( 'Search databases and guides', 'Database name…' ) . '</div>';
			$cols[] = $list( 'New resources', $new );
			$cols[] = $list( 'Browse', array(
				array( sp_lt( 'Databases A–Z' ), $base . 'databases.php?letter=All' ),
				array( sp_lt( 'Databases by subject' ), $base . 'databases.php?letter=bysub' ),
				array( sp_lt( 'Databases by type' ), $base . 'databases.php?letter=bytype' ),
			) );
		} elseif ( ( $page === 'index.php' && $frag === 'guides' ) || $page === 'collection.php' ) {
			$types = array();
			foreach ( \SubjectsPlus\Core\HomeData::guideTypes() as $t ) {
				$types[] = array( sp_lt( $t['type'] ) . ' (' . $t['count'] . ')', $base . 'index.php#sp-guides-' . $t['key'] );
			}
			$newest = array();
			foreach ( \SubjectsPlus\Core\HomeData::newestGuides( 4 ) as $g ) {
				$newest[] = array( $g['title'], $g['url'] );
			}
			$cols[] = '<div class="sp-mega__col sp-mega__col--search">' . $search( 'Search research guides', 'Subject or course…' ) . '</div>';
			$cols[] = $list( 'Guide types', $types );
			$cols[] = $list( 'Newest guides', $newest );
		} elseif ( $page === 'faq.php' ) {
			$cols[] = '<div class="sp-mega__col sp-mega__col--search">' . $search( 'Search the FAQs', 'Your question…' ) . '</div>';
			$cols[] = $list( 'More help', array( array( sp_lt( 'All FAQs' ), $base . 'faq.php' ), array( sp_lt( 'Ask a question' ), $base . 'talkback.php' ) ) );
		} else {
			return '';
		}

		return '<div class="sp-mega" id="' . Html::e( $id ) . '" hidden><div class="sp-mega__inner">' . implode( '', array_filter( $cols ) ) . '</div></div>';
	}

	/** Main navigation with mega-menu panels (disclosure pattern: a button next to each link). */
	function sp_site_navigation_mega( string $publicPath ): string {
		$items = sp_apply_filters( 'public.navigation', (array) Settings::get( 'nav.items', Settings::defaultNavigation() ) );
		$base  = rtrim( $publicPath, '/' ) . '/';
		$cur   = basename( (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) );
		$out   = '<nav class="sp-site-nav sp-site-nav--mega" aria-label="' . Html::e( sp_lt( 'Main' ) ) . '">'
		       . '<button type="button" class="sp-nav-toggle" aria-expanded="false" aria-controls="sp-nav-list" hidden><span aria-hidden="true">☰</span> ' . Html::e( sp_lt( 'Menu' ) ) . '</button>'
		       . '<ul class="sp-site-nav__list" id="sp-nav-list">';
		foreach ( array_values( $items ) as $i => $item ) {
			$url = (string) ( $item['url'] ?? '' );
			if ( ! Settings::validUrl( $url, true ) ) {
				continue;
			}
			$href  = preg_match( '#^(https?:|/|mailto:)#i', $url ) ? $url : $base . $url;
			$page  = basename( (string) parse_url( $url, PHP_URL_PATH ) );
			$isCur = $page !== '' && $page === $cur && strpos( $url, '#' ) === false;
			$label = sp_lt( (string) $item['label'] );
			$panel = preg_match( '#^(https?:|/)#i', $url ) ? '' : sp_mega_panel( $url, $publicPath, 'sp-mega-' . $i );
			$out  .= '<li' . ( $panel !== '' ? ' class="sp-has-mega"' : '' ) . '><a href="' . Html::e( $href ) . '"' . ( $isCur ? ' aria-current="page"' : '' ) . '>' . Html::e( $label ) . '</a>';
			if ( $panel !== '' ) {
				$out .= '<button type="button" class="sp-mega__open" aria-expanded="false" aria-controls="sp-mega-' . $i . '"><span class="sp-visually-hidden">' . Html::e( sprintf( sp_lt( 'More: %s' ), $label ) ) . '</span><span aria-hidden="true">▾</span></button>' . $panel;
			}
			$out .= '</li>';
		}

		return $out . '</ul></nav>';
	}

	/**
	 * The thin bar of the "toolbar" header (4.8.9): opening hours today (Admin → Institution Settings → Hours), a link to
	 * ask a librarian (opens the chat panel when chat is on, otherwise TalkBack), the language and display menus, and the
	 * staff sign-in. Hours are left out when none are set.
	 */
	function sp_toolbar( string $publicPath, string $tools ): string {
		$base  = rtrim( $publicPath, '/' ) . '/';
		$hours = '';
		try {
			$now = \SubjectsPlus\Core\Hours::status();
		} catch ( \Throwable $e ) {
			$now = null;
		}
		if ( $now !== null ) {
			$news  = (string) Settings::get( 'home.news_url', '' );
			$line  = '<span class="sp-toolbar__dot' . ( $now[0] ? '' : ' sp-toolbar__dot--closed' ) . '" aria-hidden="true"></span>' . Html::e( $now[1] );
			$hours = '<p class="sp-toolbar__hours">' . ( $news !== '' && Settings::validUrl( $news, true ) ? '<a href="' . Html::e( $news ) . '">' . $line . '</a>' : $line ) . '</p>';
		}
		$chat = false;
		if ( ! empty( $GLOBALS['hname'] ) && class_exists( \SubjectsPlus\Control\LiveChat::class ) ) {
			try {
				$chat = \SubjectsPlus\Control\LiveChat::mode() !== 'off';
			} catch ( \Throwable $e ) {
				$chat = false;
			}
		}
		$ask   = '<a class="sp-toolbar__link sp-toolbar__ask" href="' . Html::e( $base . 'talkback.php' ) . '"' . ( $chat ? ' data-sp-chat-open' : '' ) . '>' . Html::e( sp_lt( 'Ask a librarian' ) ) . '</a>';
		$staff = '<a class="sp-toolbar__link sp-toolbar__staff" href="' . Html::e( sp_base_url() . 'control/' ) . '">' . Html::e( sp_lt( 'Staff sign-in' ) ) . '</a>';

		return '<div class="sp-toolbar"><div class="sp-container sp-toolbar__inner">' . $hours
			. '<div class="sp-toolbar__tools">' . $ask . $tools . $staff . '</div></div></div>';
	}

	/**
	 * The <header> for the active layout. $searchForm is the site search form (may be '');
	 * $legacy is the older theme.header_layout setting (standard / centered / compact), still
	 * honoured by the standard header.
	 */
	function sp_layout_header( string $publicPath, string $searchForm, string $legacy ): string {
		$h     = sp_layout( 'header' );
		$tools = sp_lang_switcher() . sp_display_preferences();
		$brand = sp_brand_block( $publicPath );
		$nav   = $h === 'utility' ? sp_site_navigation_mega( $publicPath ) : sp_site_navigation( $publicPath );
		$cls   = 'sp-site-header sp-header--' . ( $h === 'standard' ? $legacy : $h );
		$c     = '<div class="sp-container sp-site-header__inner" id="header_inner_wrap">';

		switch ( $h ) {
			case 'logo-bar': // brand bar, then a coloured bar with the menu and the search form
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . $brand . '<div class="sp-header-tools">' . $tools . '</div></div>'
					. '<div class="sp-header-bar"><div class="sp-container sp-header-bar__inner">' . $nav . $searchForm . '</div></div></header>';

			case 'utility': // brand + up to four quick-link cells, then mega-menu navigation
				$cells = '';
				foreach ( array_slice( sp_quick_links( $publicPath ), 0, 4 ) as $q ) {
					$cells .= '<li><a href="' . Html::e( $q['href'] ) . '">' . Html::e( $q['label'] ) . '</a></li>';
				}
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . $brand
					. ( $cells !== '' ? '<nav class="sp-utility" aria-label="' . Html::e( sp_lt( 'Quick links' ) ) . '"><ul>' . $cells . '</ul></nav>' : '' )
					. '<div class="sp-header-tools">' . $searchForm . $tools . '</div></div>' . $nav . '</header>';

			case 'split': // brand on the left, partner / affiliate area (quick links) on the right
				$aff = '';
				foreach ( sp_quick_links( $publicPath ) as $q ) {
					$aff .= '<li><a href="' . Html::e( $q['href'] ) . '">' . Html::e( $q['label'] ) . '</a></li>';
				}
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . '<div class="sp-split__brand">' . $brand . '</div>'
					. '<div class="sp-split__aside">' . ( $aff !== '' ? '<nav class="sp-affiliates" aria-label="' . Html::e( sp_lt( 'Related sites' ) ) . '"><ul>' . $aff . '</ul></nav>' : '' )
					. '<div class="sp-header-tools">' . $searchForm . $tools . '</div></div></div>' . $nav . '</header>';

			case 'slim': // menu button that opens the navigation in an off-canvas drawer, on every screen size
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c
					. '<button type="button" class="sp-drawer-toggle" aria-expanded="false" aria-controls="sp-drawer"><span class="sp-drawer-toggle__icon" aria-hidden="true"></span><span class="sp-drawer-toggle__label">' . Html::e( sp_lt( 'Menu' ) ) . '</span></button>'
					. $brand . '<div class="sp-header-tools">' . $tools . '</div></div>'
					. '<div class="sp-drawer" id="sp-drawer" data-open="false"><div class="sp-drawer__panel">'
					. '<button type="button" class="sp-drawer__close">' . Html::e( sp_lt( 'Close menu' ) ) . '</button>' . $searchForm . $nav . '</div></div></header>';

			case 'rail': // sticky column on the left on wide screens; a normal header on small screens
				return '<header class="' . Html::e( $cls ) . '" id="header"><div class="sp-rail">' . $brand . $searchForm . $nav
					. '<div class="sp-header-tools">' . $tools . '</div></div></header>';

			case 'masthead': // centred name with a text menu underneath
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . $brand . '</div>' . $nav
					. '<div class="sp-container sp-masthead__tools"><div class="sp-header-tools">' . $searchForm . $tools . '</div></div></header>';

			case 'toolbar': // 4.8.9 (Verdigris): a thin bar (hours today, ask a librarian, display, staff sign-in), brand + search, menu
				$search = str_replace( 'id="sp_search"', 'id="sp_search" data-sp-slash', $searchForm );
				return '<header class="' . Html::e( $cls ) . '" id="header">' . sp_toolbar( $publicPath, $tools )
					. $c . $brand . ( $search !== '' ? '<div class="sp-header-tools">' . $search . '</div>' : '' ) . '</div>' . $nav . '</header>';

			case 'compact': // one row: brand, menu, tools
				return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . $brand . $nav . '<div class="sp-header-tools">' . $tools . '</div></div>'
					. ( $searchForm !== '' ? '<div class="sp-container sp-compact-bar">' . $searchForm . '</div>' : '' ) . '</header>';
		}

		// standard (4.8.0 default)
		return '<header class="' . Html::e( $cls ) . '" id="header">' . $c . $brand . '<div class="sp-header-tools">'
			. ( $legacy !== 'compact' ? $searchForm : '' ) . $tools . '</div></div>' . $nav . '</header>';
	}
}
