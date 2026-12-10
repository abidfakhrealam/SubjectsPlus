<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Homepage layouts (theme.json "layout": { "home": … }). Data comes from SubjectsPlus\Core\HomeData
 * and Admin → Institution Settings; every value is escaped here. Interactive parts (type tabs,
 * "Expand all", the guide filter) are progressive: without JavaScript every list is visible.
 */

use SubjectsPlus\Core\HomeData;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

if ( ! function_exists( 'sp_render_home' ) ) {

	function sp_home_e( string $s ): string {
		return Html::e( sp_lt( $s ) );
	}

	/** Site search form; $scopes adds the category chips of the "cards" layout. */
	function sp_home_search( string $publicPath, string $id, string $label, bool $scopes = false, string $class = '' ): string {
		$base = rtrim( $publicPath, '/' ) . '/';
		$out  = '<form class="sp-home-search pure-form ' . Html::e( $class ) . '" role="search" method="get" action="' . Html::e( $base . 'search.php' ) . '">'
		      . '<label class="sp-home-search__label" for="' . Html::e( $id ) . '">' . sp_home_e( $label ) . '</label>';
		if ( $scopes ) {
			$out .= '<div class="sp-scopes" role="radiogroup" aria-label="' . sp_home_e( 'Search in' ) . '">';
			foreach ( array( 'all' => 'Everything', 'guides' => 'Guides', 'records' => 'Databases', 'faq' => 'FAQs' ) as $v => $t ) {
				$out .= '<label class="sp-scope"><input type="radio" name="category" value="' . $v . '"' . ( $v === 'all' ? ' checked' : '' ) . '><span>' . sp_home_e( $t ) . '</span></label>';
			}
			$out .= '</div>';
		}

		return $out . '<span class="sp-home-search__row"><input type="search" name="searchterm" id="' . Html::e( $id ) . '" autocomplete="off" placeholder="' . sp_home_e( 'Guides, databases, FAQs…' ) . '">'
			. '<button type="submit" class="sp-button sp-button--accent">' . sp_home_e( 'Search' ) . '</button></span></form>';
	}

	/**
	 * One guide in a list. A guide with child guides (4.8.6): its name opens the guide; a separate "N guides" button
	 * shows or hides the child guides (closed by layouts.js; without JavaScript they stay visible).
	 */
	function sp_home_guide_item( array $g, bool $describe = false ): string {
		static $n = 0;
		$desc = $describe && $g['description'] !== '' ? '<p class="sp-guide-desc">' . Html::e( strip_tags( $g['description'] ) ) . '</p>' : '';
		if ( ! $g['children'] ) {
			return '<li><a href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a>' . $desc . '</li>';
		}
		$id  = 'sp-kids-' . (int) $g['id'] . '-' . ( ++$n );
		$c   = count( $g['children'] );
		$out = '<li class="sp-guide-group"><span class="sp-guide-group__head"><a class="sp-guide-group__title" href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a>'
			. ' <button type="button" class="sp-guide-group__toggle" data-sp-group-toggle aria-expanded="true" aria-controls="' . $id . '">'
			. Html::e( sprintf( $c === 1 ? sp_lt( '%d guide' ) : sp_lt( '%d guides' ), $c ) ) . '<span class="sp-visually-hidden"> ' . Html::e( sprintf( sp_lt( 'in %s' ), $g['title'] ) ) . '</span></button></span>'
			. $desc . '<ul class="sp-guide-group__kids" id="' . $id . '">';
		foreach ( $g['children'] as $k ) {
			$out .= '<li><a href="' . Html::e( $k['url'] ) . '">' . Html::e( $k['title'] ) . '</a></li>';
		}

		return $out . '</ul></li>';
	}

	function sp_home_guide_list( array $guides, bool $describe = false, string $class = 'sp-guide-list' ): string {
		if ( ! $guides ) {
			return '<p class="sp-empty">' . sp_home_e( 'No guides yet.' ) . '</p>';
		}
		$out = '<ul class="' . Html::e( $class ) . '">';
		foreach ( $guides as $g ) {
			$out .= sp_home_guide_item( $g, $describe );
		}

		return $out . '</ul>';
	}

	/**
	 * Guide types as tabs (ARIA tab pattern, keyboard: arrows, Home, End). $style: pills | tabs.
	 * $body: list | cards. Collections get the last tab.
	 */
	function sp_home_type_tabs( string $style = 'pills', string $body = 'list', string $heading = 'Research guides' ): string {
		$types = HomeData::guideTypes();
		$colls = HomeData::collections();
		$out   = '<section class="sp-typetabs sp-typetabs--' . Html::e( $style ) . '" data-sp-tabs aria-labelledby="sp-guides-h" id="guides">'
		       . '<div class="sp-typetabs__head"><h2 id="sp-guides-h">' . sp_home_e( $heading ) . '</h2>'
		       . '<button type="button" class="sp-button sp-button--secondary sp-expand-all" data-sp-expand-all aria-pressed="false" hidden>' . sp_home_e( 'Expand all' ) . '</button></div>';
		if ( ! $types && ! $colls ) {
			return $out . '<p class="sp-empty">' . sp_home_e( 'No guides yet.' ) . '</p></section>';
		}
		$out .= '<div class="sp-typetabs__list" role="tablist" aria-label="' . sp_home_e( 'Guide types' ) . '">';
		$i    = 0;
		foreach ( $types as $t ) {
			$out .= '<button type="button" role="tab" id="sp-tab-' . Html::e( $t['key'] ) . '" aria-controls="sp-guides-' . Html::e( $t['key'] ) . '" aria-selected="' . ( $i === 0 ? 'true' : 'false' ) . '" tabindex="' . ( $i === 0 ? '0' : '-1' ) . '">'
				. Html::e( sp_lt( $t['type'] ) ) . ' <span class="sp-count">' . (int) $t['count'] . '</span></button>';
			$i++;
		}
		if ( $colls ) {
			$out .= '<button type="button" role="tab" id="sp-tab-collections" aria-controls="sp-guides-collections" aria-selected="' . ( $i === 0 ? 'true' : 'false' ) . '" tabindex="' . ( $i === 0 ? '0' : '-1' ) . '">' . sp_home_e( 'Collections' ) . ' <span class="sp-count">' . count( $colls ) . '</span></button>';
		}
		$out .= '</div>';
		$i    = 0;
		foreach ( $types as $t ) {
			$guides = HomeData::guides( $t['type'] );
			$out   .= '<div class="sp-typetabs__panel' . ( $i === 0 ? ' is-active' : '' ) . '" role="tabpanel" id="sp-guides-' . Html::e( $t['key'] ) . '" aria-labelledby="sp-tab-' . Html::e( $t['key'] ) . '" tabindex="0">'
			        . '<h3 class="sp-typetabs__panel-title">' . Html::e( sp_lt( $t['type'] ) ) . '</h3>'
			        . ( $body === 'cards' ? sp_home_guide_cards( $guides ) : sp_home_guide_list( $guides, false, 'sp-guide-list sp-guide-list--cols' ) ) . '</div>';
			$i++;
		}
		if ( $colls ) {
			$out .= '<div class="sp-typetabs__panel' . ( $i === 0 ? ' is-active' : '' ) . '" role="tabpanel" id="sp-guides-collections" aria-labelledby="sp-tab-collections" tabindex="0"><h3 class="sp-typetabs__panel-title">' . sp_home_e( 'Collections' ) . '</h3><ul class="sp-guide-list sp-guide-list--cols">';
			foreach ( $colls as $c ) {
				$out .= '<li><a href="' . Html::e( $c['url'] ) . '">' . Html::e( $c['title'] ) . '</a> <span class="sp-count">' . (int) ( $c['count'] ?? 0 ) . '</span>' . ( $c['description'] !== '' ? '<p class="sp-guide-desc">' . Html::e( $c['description'] ) . '</p>' : '' ) . '</li>';
			}
			$out .= '</ul></div>';
		}

		return $out . '</section>';
	}

	/** "Guide collections" (4.8.5): featured published collections as cards, with a link to all of them. */
	function sp_home_collections( string $publicPath, int $limit = 4 ): string {
		$colls = \SubjectsPlus\Control\Collections::featured( $limit );
		if ( ! $colls ) {
			return '';
		}
		$base = rtrim( $publicPath, '/' ) . '/';
		$out  = '<section class="sp-home-colls" aria-labelledby="sp-colls-h"><div class="sp-home-colls__head"><h2 id="sp-colls-h">' . sp_home_e( 'Guide collections' ) . '</h2>'
			. '<a href="' . Html::e( $base . 'collection.php' ) . '">' . sp_home_e( 'All collections' ) . '</a></div><ul class="sp-coll-grid">';
		foreach ( $colls as $c ) {
			$out .= '<li class="sp-coll-card">' . ( $c['cover_url'] !== '' ? '<img class="sp-coll-card__cover" src="' . Html::e( $c['cover_url'] ) . '" alt="" loading="lazy">'
				: '<span class="sp-coll-card__cover sp-coll-card__cover--letter" aria-hidden="true">' . Html::e( mb_strtoupper( mb_substr( $c['title'], 0, 1 ) ) ) . '</span>' )
				. '<div class="sp-coll-card__text"><h3 class="sp-coll-card__title"><a href="' . Html::e( $base . $c['url'] ) . '">' . Html::e( $c['title'] ) . '</a></h3>'
				. ( $c['description'] !== '' ? '<p>' . Html::e( mb_strimwidth( $c['description'], 0, 120, '…' ) ) . '</p>' : '' )
				. '<p class="sp-meta">' . Html::e( sprintf( $c['count'] === 1 ? sp_lt( '%d guide' ) : sp_lt( '%d guides' ), $c['count'] ) ) . '</p></div></li>';
		}

		return $out . '</ul></section>';
	}

	/** Guides as cards (title, description, number of related guides). */
	function sp_home_guide_cards( array $guides ): string {
		if ( ! $guides ) {
			return '<p class="sp-empty">' . sp_home_e( 'No guides yet.' ) . '</p>';
		}
		$out = '<ul class="sp-guide-cards">';
		foreach ( $guides as $g ) {
			$desc = trim( strip_tags( $g['description'] ) );
			$out .= '<li class="sp-guide-card"><span class="sp-guide-card__mark" aria-hidden="true">' . Html::e( mb_strtoupper( mb_substr( $g['title'], 0, 1 ) ) ) . '</span>'
				. '<h4 class="sp-guide-card__title"><a href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a></h4>'
				. ( $desc !== '' ? '<p>' . Html::e( mb_strimwidth( $desc, 0, 140, '…' ) ) . '</p>' : '' )
				. sp_home_child_chips( $g ) . '</li>';
		}

		return $out . '</ul>';
	}

	/** The child guides of a guide as small links: the first $max, then "+N more" (to the parent guide). */
	function sp_home_child_chips( array $g, int $max = 3 ): string {
		if ( ! $g['children'] ) {
			return '';
		}
		$out = '<ul class="sp-kid-chips" aria-label="' . Html::e( sprintf( sp_lt( 'Guides in %s' ), $g['title'] ) ) . '">';
		foreach ( array_slice( $g['children'], 0, $max ) as $k ) {
			$out .= '<li><a href="' . Html::e( $k['url'] ) . '">' . Html::e( $k['title'] ) . '</a></li>';
		}
		$more = count( $g['children'] ) - $max;
		if ( $more > 0 ) {
			$out .= '<li><a class="sp-kid-chips__more" href="' . Html::e( $g['url'] ) . '">' . Html::e( sprintf( sp_lt( '+%d more' ), $more ) ) . '</a></li>';
		}

		return $out . '</ul>';
	}

	/** A titled box with a list of links ([title, url, extra]). */
	function sp_home_box( string $title, array $links, string $class = '', string $more = '', string $moreUrl = '' ): string {
		if ( ! $links ) {
			return '';
		}
		$id  = 'sp-box-' . substr( md5( $title . $class ), 0, 8 );
		$out = '<section class="sp-card sp-home-box ' . Html::e( $class ) . '" aria-labelledby="' . $id . '"><div class="sp-card__title"><h2 id="' . $id . '">' . sp_home_e( $title ) . '</h2></div><div class="sp-card__body"><ul class="sp-link-list">';
		foreach ( $links as $l ) {
			$out .= '<li><a href="' . Html::e( $l[1] ) . '">' . Html::e( $l[0] ) . '</a>' . ( ! empty( $l[2] ) ? ' <span class="sp-tag">' . Html::e( $l[2] ) . '</span>' : '' ) . '</li>';
		}
		$out .= '</ul>';
		if ( $more !== '' ) {
			$out .= '<p class="sp-home-box__more"><a class="sp-button sp-button--secondary" href="' . Html::e( $moreUrl ) . '">' . sp_home_e( $more ) . '</a></p>';
		}

		return $out . '</div></section>';
	}

	function sp_home_new_resources( string $publicPath, string $class = '', int $n = 5 ): string {
		$links = array();
		foreach ( HomeData::newResources( $n ) as $r ) {
			$links[] = array( $r['title'], $r['url'], sp_lt( 'New' ) );
		}

		return sp_home_box( 'New resources', $links, 'sp-home-new ' . $class, 'See all databases', rtrim( $publicPath, '/' ) . '/databases.php?letter=All' );
	}

	function sp_home_newest_guides( string $class = '' ): string {
		$links = array();
		foreach ( HomeData::newestGuides( 5 ) as $g ) {
			$links[] = array( $g['title'], $g['url'] );
		}

		return sp_home_box( 'Newest guides', $links, $class );
	}

	function sp_home_popular( string $class = '' ): string {
		$links = array();
		foreach ( HomeData::popularGuides( 5 ) ?: HomeData::recentlyUpdated( 5 ) as $g ) {
			$links[] = array( $g['title'], $g['url'] );
		}

		return sp_home_box( HomeData::popularGuides( 1 ) ? 'Popular guides' : 'Recently updated guides', $links, $class );
	}

	/** Subject experts: photo, name, main subject; title and subject count revealed on hover / focus. */
	function sp_home_experts( string $publicPath, string $style = 'grid' ): string {
		$list = HomeData::experts( $style === 'cards' ? 4 : 6 );
		if ( ! $list ) {
			return '';
		}
		$out = '<section class="sp-experts sp-experts--' . Html::e( $style ) . '" aria-labelledby="sp-experts-h"><h2 id="sp-experts-h">' . sp_home_e( $style === 'cards' ? 'Your librarians' : 'Ask a subject expert' ) . '</h2><ul>';
		foreach ( $list as $p ) {
			$img  = function_exists( 'getHeadshot' ) ? (string) getHeadshot( $p['email'], 'medium', 'sp-experts__photo', false, '' ) : '';
			if ( strpos( $img, '<img' ) === false ) { // no photo: initials
				$ini = '';
				foreach ( preg_split( '/\s+/u', $p['name'] ) ?: array() as $part ) {
					$ini .= mb_strtoupper( mb_substr( $part, 0, 1 ) );
				}
				$img = '<span class="sp-expert__initials" aria-hidden="true">' . Html::e( mb_substr( $ini, 0, 2 ) ) . '</span>';
			}
			$out .= '<li class="sp-expert"><div class="sp-expert__img">' . $img . '</div><a class="sp-expert__name" href="' . Html::e( $p['url'] ) . '">' . Html::e( $p['name'] ) . '</a>'
				. '<span class="sp-expert__subject">' . Html::e( $p['subject'] ) . '</span>'
				. ( $p['title'] !== '' ? '<span class="sp-expert__title">' . Html::e( $p['title'] ) . '</span>' : '' ) . '</li>';
		}

		return $out . '</ul><p><a class="sp-button sp-button--secondary" href="' . Html::e( rtrim( $publicPath, '/' ) . '/staff.php?letter=Subject%20Librarians%20A-Z' ) . '">' . sp_home_e( 'See all experts' ) . '</a></p></section>';
	}

	/** All public guides grouped by first letter, with a client-side filter. */
	function sp_home_az( string $publicPath ): string {
		$by = array();
		foreach ( HomeData::guideTypes() as $t ) {
			foreach ( HomeData::guides( $t['type'] ) as $g ) {
				$g['type'] = $t['type'];
				$l         = mb_strtoupper( mb_substr( $g['title'], 0, 1 ) );
				$l         = preg_match( '/^[A-Z]$/u', $l ) ? $l : '#';
				$by[ $l ][] = $g;
			}
		}
		ksort( $by );
		$out = '<section class="sp-az" aria-labelledby="sp-az-h" id="guides"><h2 id="sp-az-h">' . sp_home_e( 'Guides A–Z' ) . '</h2>'
		     . '<div class="sp-az__filter" hidden><label for="sp-az-filter">' . sp_home_e( 'Filter guides' ) . '</label><input type="search" id="sp-az-filter" data-sp-filter="#sp-az-groups" autocomplete="off"><span class="sp-az__count" role="status" aria-live="polite"></span></div>'
		     . '<nav class="sp-az__letters" aria-label="' . sp_home_e( 'Jump to letter' ) . '"><ul>';
		foreach ( array_merge( range( 'A', 'Z' ), array( '#' ) ) as $l ) {
			$out .= isset( $by[ $l ] ) ? '<li><a href="#sp-az-' . ( $l === '#' ? 'num' : $l ) . '">' . $l . '</a></li>' : '<li><span aria-hidden="true">' . $l . '</span></li>';
		}
		$out .= '</ul></nav><div class="sp-az__groups" id="sp-az-groups">';
		foreach ( $by as $l => $guides ) {
			$out .= '<section class="sp-az__group" id="sp-az-' . ( $l === '#' ? 'num' : Html::e( $l ) ) . '" aria-label="' . Html::e( $l ) . '"><h3>' . Html::e( $l ) . '</h3><ul class="sp-guide-list">';
			foreach ( $guides as $g ) {
				$item = sp_home_guide_item( $g );
				$out .= preg_replace( '/<\/li>$/', ' <span class="sp-tag">' . Html::e( sp_lt( $g['type'] ) ) . '</span></li>', $item, 1 );
			}
			$out .= '</ul></section>';
		}

		return $out . '</div></section>';
	}

	/** Shortcut cards, one per guide type with its count (4.8.4 layouts). */
	function sp_home_type_cards( string $class = 'sp-type-cards' ): string {
		$blurb = array( 'Subject' => 'Start here for a discipline', 'Course' => 'Made for your class', 'Topic' => 'Themes across subjects', 'How To' => 'Citing, searching, writing', 'How-to' => 'Citing, searching, writing' );
		$out   = '<ul class="' . Html::e( $class ) . '">';
		foreach ( HomeData::guideTypes() as $t ) {
			$out .= '<li><a href="#sp-guides-' . Html::e( $t['key'] ) . '" data-sp-tab-link="sp-tab-' . Html::e( $t['key'] ) . '"><strong>' . Html::e( sprintf( sp_lt( '%s guides' ), sp_lt( $t['type'] ) ) ) . '</strong>'
				. '<span>' . sp_home_e( $blurb[ $t['type'] ] ?? 'Browse the guides' ) . ' · ' . (int) $t['count'] . '</span></a></li>';
		}

		return $out . '<li><a href="databases.php"><strong>' . sp_home_e( 'Databases A–Z' ) . '</strong><span>' . sp_home_e( 'Filter by subject, type, access' ) . '</span></a></li></ul>';
	}

	/** Subject guides as tiles (4.8.6 "search-first"): the name, its child guides, then "All subjects". */
	function sp_home_subject_chips( int $max = 12 ): string {
		$guides = HomeData::guides( 'Subject' );
		if ( ! $guides ) {
			return '';
		}
		$all = count( HomeData::guides( 'Subject', true ) );
		$out = '<section class="sp-chips sp-subject-tiles" aria-labelledby="sp-chips-h"><div class="sp-subject-tiles__head"><h2 id="sp-chips-h">' . sp_home_e( 'Browse by subject' ) . '</h2>'
			. '<a href="#sp-guides-' . Html::e( HomeData::typeKey( 'Subject' ) ) . '" data-sp-tab-link="sp-tab-' . Html::e( HomeData::typeKey( 'Subject' ) ) . '">' . Html::e( sprintf( sp_lt( 'All %d subject guides' ), $all ) ) . ' →</a></div><ul>';
		// guides with child guides first: they are the big doors
		usort( $guides, fn( $a, $b ) => ( count( $b['children'] ) <=> count( $a['children'] ) ) ?: strcasecmp( $a['title'], $b['title'] ) );
		foreach ( array_slice( $guides, 0, $max ) as $g ) {
			$out .= '<li class="sp-subject-tile' . ( $g['children'] ? ' sp-subject-tile--group' : '' ) . '"><a class="sp-subject-tile__name" href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a>'
				. ( $g['children'] ? '<span class="sp-meta">' . Html::e( sprintf( count( $g['children'] ) === 1 ? sp_lt( '%d guide' ) : sp_lt( '%d guides' ), count( $g['children'] ) ) ) . '</span>' . sp_home_child_chips( $g, 4 ) : '' ) . '</li>';
		}

		return $out . '</ul></section>';
	}

	/** Recently updated guides as cards. */
	function sp_home_updated_cards( int $n = 4 ): string {
		$list = HomeData::recentlyUpdated( $n );
		if ( ! $list ) {
			return '';
		}
		$out = '<section class="sp-updated" aria-labelledby="sp-updated-h"><h2 id="sp-updated-h">' . sp_home_e( 'Recently updated guides' ) . '</h2><ul class="sp-updated__cards">';
		foreach ( $list as $g ) {
			$out .= '<li class="sp-card"><a href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a><span>' . Html::e( sprintf( sp_lt( 'Updated %s' ), substr( $g['updated'], 0, 10 ) ) ) . '</span></li>';
		}

		return $out . '</ul></section>';
	}

	/**
	 * "What do you need to do?" tiles (4.8.4 "tasks"): the Quick links from Institution Settings →
	 * Navigation when there are any, otherwise links to the pages every site has.
	 */
	function sp_home_tasks( string $publicPath ): string {
		$base  = rtrim( $publicPath, '/' ) . '/';
		$tasks = array();
		foreach ( sp_quick_links( $publicPath ) as $q ) {
			$tasks[] = array( $q['label'], $q['href'], '' );
		}
		if ( ! $tasks ) {
			$tasks = array(
				array( sp_lt( 'Find articles' ), $base . 'databases.php', sp_lt( 'Databases for your subject, with filters' ) ),
				array( sp_lt( 'Find a research guide' ), '#guides', sp_lt( 'Subject, course and how-to guides' ) ),
				array( sp_lt( 'Cite a source' ), $base . 'search.php?searchterm=' . rawurlencode( sp_lt( 'citation' ) ), sp_lt( 'Citation styles and tools' ) ),
				array( sp_lt( 'Quick answers' ), $base . 'faq.php', sp_lt( 'Frequently asked questions' ) ),
				array( sp_lt( 'Workshops and events' ), $base . 'events.php', sp_lt( 'Learn a tool or a method' ) ),
				array( sp_lt( 'Meet a librarian' ), $base . 'staff.php', sp_lt( 'Subject experts and contacts' ) ),
			);
		}
		$out = '<section class="sp-tasks" aria-labelledby="sp-tasks-h"><h2 id="sp-tasks-h">' . sp_home_e( 'What do you need to do?' ) . '</h2><ul>';
		foreach ( $tasks as $i => $t ) {
			$out .= '<li><a href="' . Html::e( $t[1] ) . '"' . ( $i === count( $tasks ) - 1 ? ' class="sp-tasks__last"' : '' ) . '><strong>' . Html::e( $t[0] ) . '</strong>' . ( $t[2] !== '' ? '<span>' . Html::e( $t[2] ) . '</span>' : '' ) . '</a></li>';
		}

		return $out . '</ul></section>';
	}

	/**
	 * Subject guides as a newspaper-style index in columns, grouped by letter (4.8.4 "index"). 4.8.6: child guides
	 * appear under their parent, indented ($kids = "indent", Ledger) or behind the "N guides" button ("toggle", Mosaic).
	 */
	function sp_home_index( string $publicPath, string $kids = 'indent' ): string {
		$by = array();
		foreach ( HomeData::guides( 'Subject' ) as $g ) {
			$l          = mb_strtoupper( mb_substr( $g['title'], 0, 1 ) );
			$by[ preg_match( '/^[A-Z]$/u', $l ) ? $l : '#' ][] = $g;
		}
		ksort( $by );
		if ( ! $by ) {
			return sp_home_type_tabs( 'tabs' );
		}
		$all = 0;
		foreach ( HomeData::guideTypes() as $t ) {
			$all += $t['all'];
		}
		$out = '<section class="sp-index" aria-labelledby="sp-index-h"><div class="sp-index__head"><h2 id="sp-index-h">' . sp_home_e( 'The index of subjects' ) . '</h2>'
			. '<a href="#guides">' . Html::e( sprintf( sp_lt( 'All %d guides' ), $all ) ) . ' →</a></div>'
			. '<nav class="sp-index__letters" aria-label="' . sp_home_e( 'Jump to letter' ) . '"><ul>';
		foreach ( array_keys( $by ) as $l ) {
			$out .= '<li><a href="#sp-ix-' . ( $l === '#' ? 'num' : Html::e( $l ) ) . '">' . Html::e( $l ) . '</a></li>';
		}
		$out .= '</ul></nav><div class="sp-index__cols">';
		foreach ( $by as $l => $guides ) {
			$out .= '<div class="sp-index__letter" id="sp-ix-' . ( $l === '#' ? 'num' : Html::e( $l ) ) . '"><h3>' . Html::e( $l ) . '</h3><ul>';
			foreach ( $guides as $g ) {
				if ( $kids === 'toggle' ) {
					$out .= sp_home_guide_item( $g );
					continue;
				}
				$out .= '<li><a href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a>';
				if ( $g['children'] ) {
					$out .= '<ul class="sp-index__kids" aria-label="' . Html::e( sprintf( sp_lt( 'Guides in %s' ), $g['title'] ) ) . '">';
					foreach ( $g['children'] as $k ) {
						$out .= '<li><a href="' . Html::e( $k['url'] ) . '">' . Html::e( $k['title'] ) . '</a></li>';
					}
					$out .= '</ul>';
				}
				$out .= '</li>';
			}
			$out .= '</ul></div>';
		}

		return $out . '</div></section>';
	}

	/**
	 * The band under the search (4.8.6): today's hours and an announcement, from Institution Settings → Homepage.
	 * Nothing is shown when both are empty.
	 */
	function sp_home_band(): string {
		$s     = Settings::all();
		$hours = trim( (string) ( $s['home.hours_today'] ?? '' ) );
		$news  = trim( (string) ( $s['home.announcement'] ?? '' ) );
		$url   = trim( (string) ( $s['home.news_url'] ?? '' ) );
		$now   = \SubjectsPlus\Core\Hours::status( null, $s ); // 4.8.7: weekly hours set → "Open now · until 22:00"
		if ( $hours === '' && $news === '' && $now === null ) {
			return '';
		}
		$out = '<section class="sp-home-band" aria-label="' . sp_home_e( 'Hours and news' ) . '">';
		if ( $now !== null ) {
			list( $open, $line, $today, $note ) = $now;
			$week = '';
			foreach ( \SubjectsPlus\Core\Hours::week( null, $s ) as $d ) {
				$week .= '<tr><th scope="row">' . Html::e( $d[0] ) . '</th><td>' . Html::e( $d[1] ) . ( $d[2] !== '' ? ' <span class="sp-meta">' . Html::e( $d[2] ) . '</span>' : '' ) . '</td></tr>';
			}
			$out .= '<div class="sp-home-band__hours"><p><span class="sp-home-band__dot' . ( $open ? '' : ' sp-home-band__dot--closed' ) . '" aria-hidden="true"></span><strong>' . Html::e( $line ) . '</strong>'
				. ' <span class="sp-meta">' . Html::e( sprintf( sp_lt( 'Today: %s' ), $today ) ) . ( $note !== '' ? ' · ' . Html::e( $note ) : '' ) . '</span>'
				. ( $hours !== '' ? ' <span class="sp-meta">' . Html::e( $hours ) . '</span>' : '' ) . '</p>'
				. '<details class="sp-home-band__week"><summary>' . sp_home_e( "This week's hours" ) . '</summary><table>' . $week . '</table></details></div>';
		} elseif ( $hours !== '' ) {
			$out .= '<p class="sp-home-band__hours"><span class="sp-home-band__dot" aria-hidden="true"></span><strong>' . sp_home_e( 'Open today' ) . '</strong> ' . Html::e( $hours ) . '</p>';
		}

		return $out . ( $news !== '' ? '<p class="sp-home-band__news">' . Html::e( $news ) . '</p>' : '' )
			. ( $url !== '' ? '<p class="sp-home-band__more"><a href="' . Html::e( $url ) . '">' . sp_home_e( 'Hours and news' ) . '</a></p>' : '' ) . '</section>';
	}

	/**
	 * "Continue where you left off" (4.8.6): the guides this visitor opened last, kept in the browser only
	 * (localStorage, filled by layouts.js). Empty and hidden for a first visit or without JavaScript.
	 */
	function sp_home_recent(): string {
		return '<section class="sp-recent" data-sp-recent hidden aria-labelledby="sp-recent-h"><h2 id="sp-recent-h">' . sp_home_e( 'Continue where you left off' ) . '</h2><ul></ul>'
			. '<p class="sp-meta">' . sp_home_e( 'Kept on this device only.' ) . ' <button type="button" class="sp-linkbutton" data-sp-recent-clear>' . sp_home_e( 'Clear' ) . '</button></p></section>';
	}

	/**
	 * Site search with a "Search in" menu (4.8.9 "discovery"): the same categories as the scope chips, as a <select>
	 * inside the search row. "/" jumps to the box (data-sp-slash, js/layouts.js).
	 */
	function sp_home_search_scoped( string $publicPath, string $id, string $label ): string {
		$base = rtrim( $publicPath, '/' ) . '/';
		$out  = '<form class="sp-home-search sp-home-search--scoped pure-form" role="search" method="get" action="' . Html::e( $base . 'search.php' ) . '">'
		      . '<label class="sp-home-search__label" for="' . Html::e( $id ) . '">' . sp_home_e( $label ) . '</label>'
		      . '<span class="sp-home-search__row"><input type="search" name="searchterm" id="' . Html::e( $id ) . '" data-sp-slash autocomplete="off" placeholder="' . sp_home_e( 'Course, subject, database or librarian…' ) . '">'
		      . '<label class="sp-visually-hidden" for="' . Html::e( $id ) . '-in">' . sp_home_e( 'Search in' ) . '</label><select name="category" id="' . Html::e( $id ) . '-in">';
		foreach ( array( 'all' => 'Everything', 'guides' => 'Guides', 'records' => 'Databases', 'faq' => 'FAQs' ) as $v => $t ) {
			$out .= '<option value="' . $v . '">' . sp_home_e( $t ) . '</option>';
		}

		return $out . '</select><button type="submit" class="sp-button sp-button--accent">' . sp_home_e( 'Search' ) . '</button></span>'
			. '<p class="sp-home-search__hint">' . Html::e( sprintf( sp_lt( 'Press %s anywhere to jump here.' ), '/' ) ) . '</p></form>';
	}

	/** Shortcut chips under the search (4.8.9): the most viewed guides, else the Quick links, else the newest guides. */
	function sp_home_shortcuts( string $publicPath ): string {
		$links = array();
		foreach ( HomeData::popularGuides( 5 ) as $g ) {
			$links[] = array( $g['title'], $g['url'] );
		}
		if ( ! $links ) {
			foreach ( array_slice( sp_quick_links( $publicPath ), 0, 5 ) as $q ) {
				$links[] = array( $q['label'], $q['href'] );
			}
		}
		if ( ! $links ) {
			foreach ( HomeData::newestGuides( 5 ) as $g ) {
				$links[] = array( $g['title'], $g['url'] );
			}
		}
		if ( ! $links ) {
			return '';
		}
		$out = '<nav class="sp-shortcuts" aria-label="' . sp_home_e( 'Popular' ) . '"><span class="sp-shortcuts__label" aria-hidden="true">' . sp_home_e( 'Popular' ) . '</span><ul>';
		foreach ( $links as $l ) {
			$out .= '<li><a href="' . Html::e( $l[1] ) . '">' . Html::e( $l[0] ) . '</a></li>';
		}

		return $out . '</ul></nav>';
	}

	/** Section tiles with totals (4.8.9): guides, databases, librarians, collections, FAQs (a tile without content is left out). */
	function sp_home_tiles( string $publicPath ): string {
		$base  = rtrim( $publicPath, '/' ) . '/';
		$n     = HomeData::counts();
		$tiles = array(
			array( $n['guides'], 'Research guides', 'Subject, course and how-to guides', '#guides' ),
			array( $n['databases'], 'Databases A–Z', 'Filter by subject, type and access', $base . 'databases.php' ),
			array( $n['librarians'], 'Librarians', 'Subject experts and consultations', $base . 'staff.php' ),
			array( $n['collections'], 'Collections', 'Guides gathered around a theme', $base . 'collection.php' ),
			array( $n['faqs'], 'Quick answers', 'Frequently asked questions', $base . 'faq.php' ),
		);
		$out = '<nav class="sp-tiles" aria-label="' . sp_home_e( 'Library sections' ) . '"><ul>';
		foreach ( $tiles as $t ) {
			if ( $t[0] < 1 ) {
				continue;
			}
			$out .= '<li><a href="' . Html::e( $t[3] ) . '"><span class="sp-tiles__n">' . (int) $t[0] . '</span><strong>' . sp_home_e( $t[1] ) . '</strong><span class="sp-tiles__note">' . sp_home_e( $t[2] ) . '</span></a></li>';
		}

		return $out . '</ul></nav>';
	}

	/** Opening hours as a tile (4.8.9): now, today and the week (Institution Settings → Hours); the announcement if set. */
	function sp_home_hours_tile(): string {
		$s    = Settings::all();
		$news = trim( (string) ( $s['home.announcement'] ?? '' ) );
		$url  = trim( (string) ( $s['home.news_url'] ?? '' ) );
		$now  = \SubjectsPlus\Core\Hours::status( null, $s );
		if ( $now === null && $news === '' ) {
			return '';
		}
		$out = '<section class="sp-hours-tile" aria-labelledby="sp-hours-h"><h2 id="sp-hours-h">' . sp_home_e( $now !== null ? 'Opening hours' : 'News' ) . '</h2>';
		if ( $now !== null ) {
			list( $open, $line, $today, $note ) = $now;
			$week = '';
			foreach ( \SubjectsPlus\Core\Hours::week( null, $s ) as $d ) {
				$week .= '<tr><th scope="row">' . Html::e( $d[0] ) . '</th><td>' . Html::e( $d[1] ) . ( $d[2] !== '' ? ' <span class="sp-meta">' . Html::e( $d[2] ) . '</span>' : '' ) . '</td></tr>';
			}
			$out .= '<p class="sp-hours-tile__now"><span class="sp-hours-tile__dot' . ( $open ? '' : ' sp-hours-tile__dot--closed' ) . '" aria-hidden="true"></span><strong>' . Html::e( $line ) . '</strong></p>'
				. '<p class="sp-meta">' . Html::e( sprintf( sp_lt( 'Today: %s' ), $today ) ) . ( $note !== '' ? ' · ' . Html::e( $note ) : '' ) . '</p>'
				. '<details><summary>' . sp_home_e( "This week's hours" ) . '</summary><table>' . $week . '</table></details>';
		}
		if ( $news !== '' ) {
			$out .= '<p class="sp-hours-tile__news">' . Html::e( $news ) . '</p>';
		}
		if ( $url !== '' && Settings::validUrl( $url, true ) ) {
			$out .= '<p><a href="' . Html::e( $url ) . '">' . sp_home_e( 'Hours and news' ) . '</a></p>';
		}

		return $out . '</section>';
	}

	/** Four large links to the main pages (4.8.9 "discovery"): databases, librarians, collections (when there are any), events. */
	function sp_home_portals( string $publicPath ): string {
		$base = rtrim( $publicPath, '/' ) . '/';
		$n    = HomeData::counts();
		$list = array(
			array( 'Databases A–Z', 'Search by discipline, vendor or type; off-campus links sign you in.', $base . 'databases.php', 'Browse the A–Z list' ),
			array( 'Librarians', 'Find the subject librarian for your department and book a consultation.', $base . 'staff.php', 'Meet your librarian' ),
		);
		if ( $n['collections'] > 0 ) {
			$list[] = array( 'Collections', 'Guides gathered around a theme, a programme or a course.', $base . 'collection.php', 'Explore collections' );
		}
		$list[] = array( 'Workshops and events', 'Learn a database, a citation tool or a research method.', $base . 'events.php', 'See what is coming up' );
		$out = '<section class="sp-portals" aria-labelledby="sp-portals-h"><h2 id="sp-portals-h">' . sp_home_e( 'Explore the library' ) . '</h2><ul>';
		foreach ( $list as $p ) {
			$out .= '<li class="sp-card"><h3><a href="' . Html::e( $p[2] ) . '">' . sp_home_e( $p[0] ) . '</a></h3><p>' . sp_home_e( $p[1] ) . '</p><span class="sp-portals__more" aria-hidden="true">' . sp_home_e( $p[3] ) . ' →</span></li>';
		}

		return $out . '</ul></section>';
	}

	/** Help band (4.8.9 "discovery"): recent FAQs, and asking a question with recent answers from TalkBack. */
	function sp_home_help( string $publicPath ): string {
		$base = rtrim( $publicPath, '/' ) . '/';
		$faqs = HomeData::faqs( 5 );
		$out  = '<section class="sp-help-band" aria-label="' . sp_home_e( 'Help' ) . '">';
		if ( $faqs ) {
			$out .= '<div class="sp-help-band__faq"><h2 id="sp-help-faq-h">' . sp_home_e( 'Quick answers' ) . '</h2><ul class="sp-link-list">';
			foreach ( $faqs as $f ) {
				$out .= '<li><a href="' . Html::e( $f['url'] ) . '">' . Html::e( $f['question'] ) . '</a></li>';
			}
			$out .= '</ul><p><a href="' . Html::e( $base . 'faq.php' ) . '">' . sp_home_e( 'All FAQs' ) . ' →</a></p></div>';
		}
		$out .= '<div class="sp-help-band__ask sp-card"><h2 id="sp-help-ask-h">' . sp_home_e( 'Ask a librarian' ) . '</h2><p>' . sp_home_e( 'Suggest a book or database, report a broken link, or ask a question. Librarians answer on TalkBack.' ) . '</p>'
			. '<p><a class="sp-button sp-button--accent" href="' . Html::e( $base . 'talkback.php' ) . '">' . sp_home_e( 'Ask a question' ) . '</a></p>';
		$tb = HomeData::answeredTalkback( 2 );
		if ( $tb ) {
			$out .= '<h3>' . sp_home_e( 'Recently answered' ) . '</h3><ul class="sp-help-band__answers">';
			foreach ( $tb as $t ) {
				$out .= '<li><p class="sp-help-band__q">' . Html::e( $t['question'] ) . '</p><p class="sp-meta">' . Html::e( $t['answer'] ) . '</p></li>';
			}
			$out .= '</ul><p><a href="' . Html::e( $base . 'talkback.php' ) . '">' . sp_home_e( 'All questions and answers' ) . ' →</a></p>';
		}

		return $out . '</div></section>';
	}

	/** Render the homepage body for $layout ("standard" is handled by index.php itself). */
	function sp_render_home( string $layout, string $publicPath ): string {
		$w    = sp_home_widgets( $publicPath ); // introduction and upcoming events (Institution Settings)
		$name = sp_site_name();
		switch ( $layout ) {
			case 'tabs-sidebar':
				return '<div class="sp-home sp-home--tabs-sidebar"><div class="sp-home-hero">' . sp_home_search( $publicPath, 'sp-home-q', 'Find a guide, database or FAQ' ) . '</div>' . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_type_tabs( 'pills' ) . '</div>'
					. '<aside class="sp-home__aside" aria-label="' . sp_home_e( 'New and updated' ) . '">' . sp_home_new_resources( $publicPath, 'sp-home-box--dark' ) . sp_home_newest_guides() . '</aside></div></div>';

			case 'tabs-tips':
				return '<div class="sp-home sp-home--tabs-tips"><div class="sp-letterhead">' . sp_home_search( $publicPath, 'sp-home-q', 'Search research guides' ) . '</div>' . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_type_tabs( 'tabs' ) . '</div>'
					. '<aside class="sp-home__aside sp-tips" aria-label="' . sp_home_e( 'Tips' ) . '">' . sp_home_new_resources( $publicPath ) . sp_home_newest_guides() . sp_home_popular() . '</aside></div></div>';

			case 'browse-experts':
				return '<div class="sp-home sp-home--browse-experts">' . sp_home_search( $publicPath, 'sp-home-q', 'Search guides and databases', false, 'sp-home-search--inline' ) . $w
					. sp_home_type_tabs( 'pills', 'list', 'Browse by' ) . sp_home_experts( $publicPath, 'grid' )
					. '<div class="sp-home__row">' . sp_home_new_resources( $publicPath ) . sp_home_newest_guides() . '</div></div>';

			case 'feature':
				return '<div class="sp-home sp-home--feature"><div class="sp-feature-band"><p class="sp-feature-band__title">' . sp_home_e( 'Find guides, databases and answers' ) . '</p>' . sp_home_search( $publicPath, 'sp-home-q', 'Search guides, databases and FAQs' )
					. '<p class="sp-feature-band__links"><a href="' . Html::e( rtrim( $publicPath, '/' ) . '/search.php' ) . '">' . sp_home_e( 'Advanced search' ) . '</a></p></div>' . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_type_tabs( 'pills' ) . '</div><aside class="sp-home__aside" aria-label="' . sp_home_e( 'Highlights' ) . '">'
					. sp_home_popular( 'sp-home-box--light' ) . sp_home_new_resources( $publicPath, 'sp-home-box--light' ) . '</aside></div>' . sp_home_experts( $publicPath, 'cards' ) . '</div>';

			case 'dashboard':
				$stats = '<ul class="sp-dash-stats">';
				foreach ( HomeData::guideTypes() as $t ) {
					$top    = array_slice( HomeData::guides( $t['type'] ), 0, 3 );
					$stats .= '<li class="sp-card sp-dash-stat"><a class="sp-dash-stat__n" href="#sp-guides-' . Html::e( $t['key'] ) . '" data-sp-tab-link="sp-tab-' . Html::e( $t['key'] ) . '"><span class="sp-dash-stat__count">' . (int) $t['count'] . '</span> <span>' . Html::e( sprintf( sp_lt( '%s guides' ), sp_lt( $t['type'] ) ) ) . '</span></a><ul>';
					foreach ( $top as $g ) {
						$stats .= '<li><a href="' . Html::e( $g['url'] ) . '">' . Html::e( $g['title'] ) . '</a></li>';
					}
					$stats .= '</ul></li>';
				}
				$stats  .= '</ul>';
				$updated = array();
				foreach ( HomeData::recentlyUpdated( 6 ) as $g ) {
					$updated[] = array( $g['title'], $g['url'], substr( $g['updated'], 0, 10 ) );
				}

				return '<div class="sp-home sp-home--dashboard"><div class="sp-card sp-dash-welcome">' . sp_home_search( $publicPath, 'sp-home-q', 'Search everything' ) . '</div>' . $stats
					. '<div class="sp-home__grid">' . sp_home_box( 'Recently updated guides', $updated ) . '<div>' . $w . sp_home_new_resources( $publicPath ) . '</div></div>' . sp_home_type_tabs( 'tabs' ) . '</div>';

			case 'cards':
				return '<div class="sp-home sp-home--cards"><div class="sp-search-hero"><p class="sp-search-hero__title">' . sp_home_e( 'What are you researching?' ) . '</p>' . sp_home_search( $publicPath, 'sp-home-q', 'Search', true ) . '</div>' . $w
					. sp_home_type_tabs( 'pills', 'cards', 'Browse guides' ) . '<div class="sp-home__row">' . sp_home_new_resources( $publicPath ) . sp_home_popular() . '</div></div>';

			case 'az-index':
				return '<div class="sp-home sp-home--az-index">' . $w . sp_home_az( $publicPath ) . '<div class="sp-home__row">' . sp_home_new_resources( $publicPath ) . sp_home_newest_guides() . '</div></div>';

			case 'search-first': // 4.8.4 (Atlas): a big search with scopes, shortcuts, subjects, recent guides
				return '<div class="sp-home sp-home--search-first"><div class="sp-search-hero sp-search-hero--big"><p class="sp-search-hero__title">' . sp_home_e( 'Find guides, databases and answers' ) . '</p>'
					. sp_home_search( $publicPath, 'sp-home-q', 'Search everything the library has put together', true ) . '</div>' . sp_home_band() . sp_home_type_cards() . sp_home_recent() . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_subject_chips() . sp_home_updated_cards() . '</div>'
					. '<aside class="sp-home__aside" aria-label="' . sp_home_e( 'Highlights' ) . '">' . ( HomeData::popularGuides( 1 ) ? sp_home_popular() : '' ) . sp_home_new_resources( $publicPath ) . sp_home_experts( $publicPath, 'cards' ) . '</aside></div>'
					. sp_home_collections( $publicPath ) . '<div id="guides">' . sp_home_type_tabs( 'pills' ) . '</div></div>';

			case 'index': // 4.8.4 (Ledger): an inline search, the index of subjects in columns, a side column
				return '<div class="sp-home sp-home--index">' . sp_home_search( $publicPath, 'sp-home-q', 'Search the guides', false, 'sp-home-search--inline' ) . sp_home_band() . sp_home_recent() . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_index( $publicPath ) . '</div>'
					. '<aside class="sp-home__aside" aria-label="' . sp_home_e( 'Highlights' ) . '">' . sp_home_newest_guides() . sp_home_new_resources( $publicPath ) . sp_home_popular() . '</aside></div>'
					. sp_home_collections( $publicPath ) . '<div id="guides">' . sp_home_type_tabs( 'tabs' ) . '</div></div>';

			case 'tasks': // 4.8.4 (Commons): task tiles first, then guides as cards and quick answers
				return '<div class="sp-home sp-home--tasks">' . sp_home_band() . sp_home_tasks( $publicPath ) . sp_home_recent() . $w
					. sp_home_collections( $publicPath ) . '<div id="guides">' . sp_home_type_tabs( 'pills', 'cards', 'Browse guides' ) . '</div>'
					. '<div class="sp-home__row">' . sp_home_new_resources( $publicPath ) . sp_home_popular() . '</div>'
					. '<section class="sp-ask" aria-labelledby="sp-ask-h"><h2 id="sp-ask-h">' . sp_home_e( 'Still stuck? Ask us' ) . '</h2><p>' . sp_home_e( 'Send a question; a librarian will reply.' ) . '</p>'
					. '<p><a class="sp-button sp-button--accent" href="' . Html::e( rtrim( $publicPath, '/' ) . '/talkback.php' ) . '">' . sp_home_e( 'Ask a question' ) . '</a></p></section></div>';

			case 'mosaic': // 4.8.4 (Mosaic): the search of Atlas, the tasks of Commons, the index of Ledger
				return '<div class="sp-home sp-home--mosaic"><div class="sp-search-hero sp-search-hero--big"><p class="sp-search-hero__title">' . sp_home_e( 'What are you researching?' ) . '</p>'
					. sp_home_search( $publicPath, 'sp-home-q', 'Search guides, databases, FAQs and staff', true ) . '</div>' . sp_home_band() . sp_home_tasks( $publicPath ) . sp_home_recent() . $w
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_index( $publicPath, 'toggle' ) . sp_home_updated_cards() . '</div>'
					. '<aside class="sp-home__aside" aria-label="' . sp_home_e( 'Highlights' ) . '">' . sp_home_new_resources( $publicPath ) . sp_home_experts( $publicPath, 'cards' ) . '</aside></div>'
					. sp_home_collections( $publicPath ) . '<div id="guides">' . sp_home_type_tabs( 'pills', 'cards', 'All guides' ) . '</div></div>';

			case 'discovery': // 4.8.9 (Verdigris): a hero with the search and section tiles, guides as cards, portals, help
				$n     = HomeData::counts();
				$parts = array();
				foreach ( array( 'guides' => array( '%d research guide', '%d research guides' ), 'databases' => array( '%d database', '%d databases' ), 'librarians' => array( '%d librarian', '%d librarians' ) ) as $k => $f ) {
					if ( $n[ $k ] > 0 ) {
						$parts[] = sprintf( sp_lt( $n[ $k ] === 1 ? $f[0] : $f[1] ), $n[ $k ] );
					}
				}
				$lede = $parts ? '<p class="sp-discovery__lede">' . Html::e( sprintf( sp_lt( 'Start with %s.' ), implode( ' · ', $parts ) ) ) . '</p>' : '';

				return '<div class="sp-home sp-home--discovery"><section class="sp-discovery" aria-labelledby="sp-disc-title"><div class="sp-discovery__main">'
					. '<p class="sp-discovery__kicker">' . Html::e( (string) Settings::get( 'institution.name', '' ) !== '' ? (string) Settings::get( 'institution.name', '' ) : $name ) . '</p><p class="sp-discovery__title" id="sp-disc-title">' . sp_home_e( 'Research guides, databases and librarian expertise' ) . '</p>' . $lede
					. sp_home_search_scoped( $publicPath, 'sp-home-q', 'Search guides, databases and FAQs' ) . sp_home_shortcuts( $publicPath ) . '</div>'
					. '<div class="sp-discovery__side">' . sp_home_tiles( $publicPath ) . sp_home_hours_tile() . '</div></section>' . sp_home_recent() . $w
					. sp_home_type_tabs( 'tabs', 'cards', 'Research guides' ) . sp_home_portals( $publicPath )
					. '<div class="sp-home__grid"><div class="sp-home__main">' . sp_home_new_resources( $publicPath ) . sp_home_updated_cards() . '</div>'
					. '<aside class="sp-home__aside" aria-label="' . sp_home_e( 'Librarians' ) . '">' . sp_home_experts( $publicPath, 'cards' ) . '</aside></div>'
					. sp_home_help( $publicPath ) . '</div>';

			case 'bento':
				$base  = rtrim( $publicPath, '/' ) . '/';
				$types = '<ul class="sp-bento-types">';
				foreach ( HomeData::guideTypes() as $t ) {
					$types .= '<li><a href="#sp-guides-' . Html::e( $t['key'] ) . '" data-sp-tab-link="sp-tab-' . Html::e( $t['key'] ) . '">' . Html::e( sp_lt( $t['type'] ) ) . ' <span class="sp-count">' . (int) $t['count'] . '</span></a></li>';
				}
				$types .= '</ul>';
				$contact = '';
				$s       = Settings::all();
				if ( $s['institution.contact_email'] !== '' ) {
					$contact .= '<p><a href="mailto:' . Html::e( $s['institution.contact_email'] ) . '">' . Html::e( $s['institution.contact_email'] ) . '</a></p>';
				}
				if ( $s['institution.phone'] !== '' ) {
					$contact .= '<p>' . Html::e( $s['institution.phone'] ) . '</p>';
				}

				return '<div class="sp-home sp-home--bento"><div class="sp-bento">'
					. '<div class="sp-bento__tile sp-bento__tile--search">' . sp_home_search( $publicPath, 'sp-home-q', 'Find resources' ) . '</div>'
					. '<section class="sp-bento__tile sp-bento__tile--ask" aria-labelledby="sp-bt-ask"><h2 id="sp-bt-ask">' . sp_home_e( 'Ask a librarian' ) . '</h2>' . $contact . '<p><a class="sp-button" href="' . Html::e( $base . 'talkback.php' ) . '">' . sp_home_e( 'Ask a question' ) . '</a></p></section>'
					. '<section class="sp-bento__tile sp-bento__tile--faq" aria-labelledby="sp-bt-faq"><h2 id="sp-bt-faq">' . sp_home_e( 'Quick answers' ) . '</h2><p><a href="' . Html::e( $base . 'faq.php' ) . '">' . sp_home_e( 'Browse the FAQs' ) . '</a></p><p><a href="' . Html::e( $base . 'events.php' ) . '">' . sp_home_e( 'Workshops and events' ) . '</a></p></section>'
					. '<div class="sp-bento__tile sp-bento__tile--wide">' . sp_home_popular() . '</div>'
					. '<div class="sp-bento__tile">' . sp_home_new_resources( $publicPath, '', 4 ) . '</div>'
					. '<div class="sp-bento__tile">' . sp_home_newest_guides() . '</div>'
					. '<section class="sp-bento__tile sp-bento__tile--wide" aria-labelledby="sp-bt-types"><h2 id="sp-bt-types">' . sp_home_e( 'Guide types' ) . '</h2>' . $types . '</section>'
					. '</div>' . $w . sp_home_type_tabs( 'pills' ) . '</div>';
		}

		return '';
	}
}
