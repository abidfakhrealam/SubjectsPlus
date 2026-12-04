<?php
namespace SubjectsPlus\Control;

/**
 * Staff header (4.8): one navigation bar with mega menus.
 *
 * Each section menu holds everything about that section, including its administrator pages
 * (e.g. FAQ Collections under FAQs, Sources and Record Settings under Records). Every link carries the
 * permission it needs, so a person only sees what they can open; administrator pages of a section the
 * person cannot otherwise use are listed under Admin instead.
 *
 * The menus open on hover and on keyboard focus; a button next to each section opens it for touch and
 * screen-reader users (aria-expanded), Escape closes it (assets/js/admin/staff-nav.js). The display
 * preference (Standard / Dark / High contrast), search and the person's own menu are in the same bar.
 */
#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class BuildNav {

	/** @return array<string, array{label: string, url: string, perm: string, sub: string, groups: array<int, array{title: string, links: array<int, array{0: string, 1: string, 2: string, 3?: string}>}>}> */
	public static function menus(): array {
		global $CpanelPath, $stats_enabled, $lti_enabled, $is_um;
		$c = (string) $CpanelPath;
		$t = function ( $s ) { return function_exists( 'sp__' ) ? sp__( $s ) : $s; };

		// [label, url, permission, short description]; permission: records|faq|talkback|videos|admin
		$guides = array(
			array( $t( 'New Guide' ), $c . 'guides/metadata.php', 'records', $t( 'Start a guide' ) ),
			array( $t( 'Browse Guides' ), $c . 'guides/', 'records', $t( 'All guides you can edit' ) ),
			array( $t( 'Manage Files' ), $c . 'guides/manage.php', 'records', $t( 'Uploads used in guides' ) ),
		);
		$guideTools = array(
			array( $t( 'Link Checker' ), $c . 'guides/link_checker.php', 'records', $t( 'Find broken links in a guide' ) ),
			array( $t( 'Guide Health' ), $c . 'guides/guide_health.php', 'records', $t( 'Reviews and accessibility' ) ),
			array( $t( 'Reading Lists' ), $c . 'guides/reading_lists.php', 'records', $t( 'Course reading lists with availability' ) ),
			array( $t( 'Content Health' ), $c . 'guides/content_health.php', 'records', $t( 'What needs attention across the site' ) ),
		);
		if ( ! empty( $stats_enabled ) ) {
			$guideTools[] = array( $t( 'Guide Statistics' ), $c . 'guides/stats.php', 'records', $t( 'Views per guide and tab' ) );
		}
		if ( ! empty( $lti_enabled ) ) {
			$guideTools[] = array( $t( 'Course Integration Codes' ), $c . 'guides/sp_bb_codes.php', 'records', $t( 'Codes for the learning management system' ) );
		}
		$records = array(
			array( $t( 'New Record' ), $c . 'records/record.php', 'records', $t( 'Add a database or resource' ) ),
			array( $t( 'Browse Items' ), $c . 'records/index.php', 'records', $t( 'All records A–Z' ) ),
			array( $t( 'Find & Bulk Edit' ), $c . 'records/bulk.php', 'records', $t( 'Change many records at once' ) ),
			array( $t( 'Import & Export' ), $c . 'records/import_export.php', 'records', $t( 'CSV and other formats' ) ),
			array( $t( 'Databases by Subject' ), $c . 'records/subject_databases.php', 'records', $t( 'Ranking per subject' ) ),
			array( $t( 'Best for a Subject' ), $c . 'records/best_bets.php', 'records', $t( 'Databases shown first for a subject' ) ),
		);
		if ( ! empty( $is_um ) ) {
			$records[] = array( $t( 'Reference Statistics' ), $c . 'stats/', 'records', $t( 'Overview and new transactions' ) );
		}

		return array(
			'records'  => array( 'label' => $t( 'Records' ), 'url' => $c . 'records/', 'perm' => 'records', 'sub' => 'records', 'groups' => array(
				array( 'title' => $t( 'Records' ), 'links' => $records ),
				array( 'title' => $t( 'Settings' ), 'links' => array(
					array( $t( 'Sources' ), $c . 'admin/sources.php', 'admin', $t( 'Source types for records' ) ),
					array( $t( 'Record Settings' ), $c . 'admin/record_settings.php', 'admin', $t( 'Fields, formats and defaults' ) ),
					array( $t( 'Workflow' ), $c . 'admin/workflow.php', 'admin', $t( 'Statuses and who may change them' ) ),
					array( $t( 'Off-campus Access' ), $c . 'admin/access.php', 'admin', $t( 'Proxy for licensed resources' ) ),
				) ),
			) ),
			'guides'   => array( 'label' => $t( 'Guides' ), 'url' => $c . 'guides/', 'perm' => 'records', 'sub' => 'guides', 'groups' => array(
				array( 'title' => $t( 'Guides' ), 'links' => $guides ),
				array( 'title' => $t( 'Tools' ), 'links' => $guideTools ),
				array( 'title' => $t( 'Settings' ), 'links' => array(
					array( $t( 'Manage Guides' ), $c . 'admin/manage_guides.php', 'admin', $t( 'Owners, types and visibility' ) ),
					array( $t( 'Guide Collections' ), $c . 'admin/guide_collections.php', 'admin', $t( 'Groups of guides' ) ),
					array( $t( 'Reading List Setup' ), $c . 'admin/reading_lists.php', 'admin', $t( 'Koha and Alma connections' ) ),
				) ),
			) ),
			'faq'      => array( 'label' => $t( 'FAQs' ), 'url' => $c . 'faq/', 'perm' => 'faq', 'sub' => 'faq', 'groups' => array(
				array( 'title' => $t( 'FAQs' ), 'links' => array(
					array( $t( 'New FAQ' ), $c . 'faq/faq.php', 'faq', $t( 'Write a question and answer' ) ),
					array( $t( 'Browse by Subject' ), $c . 'faq/browse_faq.php?type=subject', 'faq', '' ),
					array( $t( 'Browse by Collection' ), $c . 'faq/browse_faq.php?type=holding', 'faq', '' ),
					array( $t( 'Feedback' ), $c . 'faq/feedback.php', 'faq', $t( 'Which answers visitors found helpful' ) ),
				) ),
				array( 'title' => $t( 'Settings' ), 'links' => array(
					array( $t( 'FAQ Collections' ), $c . 'admin/faq_collections.php', 'admin', $t( 'Groups of FAQs' ) ),
				) ),
			) ),
			'talkback' => array( 'label' => $t( 'TalkBack' ), 'url' => $c . 'talkback/', 'perm' => 'talkback', 'sub' => 'talkback', 'groups' => array() ),
			'chat'     => array( 'label' => $t( 'Chat' ), 'url' => $c . 'chat/', 'perm' => 'talkback', 'sub' => 'chat', 'groups' => array(
				array( 'title' => $t( 'Chat' ), 'links' => array(
					array( $t( 'Console' ), $c . 'chat/', 'talkback', $t( 'Answer visitors live' ) ),
					array( $t( 'History' ), $c . 'chat/index.php?view=history', 'talkback', $t( 'Finished chats' ) ),
				) ),
				array( 'title' => $t( 'Settings' ), 'links' => array(
					array( $t( 'Chat Setup' ), $c . 'admin/chat.php', 'admin', $t( 'Built-in chat, LibChat, WhatsApp, Teams' ) ),
				) ),
			) ),
			'videos'   => array( 'label' => $t( 'Videos' ), 'url' => $c . 'videos/', 'perm' => 'videos', 'sub' => 'videos', 'groups' => array(
				array( 'title' => $t( 'Videos' ), 'links' => array(
					array( $t( 'List Current' ), $c . 'videos/', 'videos', '' ),
					array( $t( 'Find/Ingest' ), $c . 'videos/ingest.php', 'videos', $t( 'From YouTube or Vimeo' ) ),
					array( $t( 'Manually Enter' ), $c . 'videos/video.php', 'videos', '' ),
				) ),
			) ),
			'admin'    => array( 'label' => $t( 'Admin' ), 'url' => $c . 'admin/', 'perm' => 'admin', 'sub' => 'admin', 'groups' => array(
				array( 'title' => $t( 'Site' ), 'links' => array(
					array( $t( 'Institution Settings' ), $c . 'admin/institution.php', 'admin', $t( 'Name, contact, logo' ) ),
					array( $t( 'Themes' ), $c . 'admin/themes.php', 'admin', $t( 'Look of the public site' ) ),
					array( $t( 'Plugins' ), $c . 'admin/plugins.php', 'admin', '' ),
					array( $t( 'Events' ), $c . 'admin/events.php', 'admin', $t( 'Workshops and sessions' ) ),
					array( $t( 'Chat Setup' ), $c . 'admin/chat.php', 'admin', $t( '“Ask a librarian” button' ) ),
					array( $t( 'Study Tools' ), $c . 'admin/study_tools.php', 'admin', $t( 'Citation helper, offline guides' ) ),
					array( $t( 'Config Site' ), $c . 'edit-config.php', 'admin', $t( 'Advanced settings' ) ),
				) ),
				array( 'title' => $t( 'People' ), 'links' => array(
					array( $t( 'Add New User' ), $c . 'admin/user.php', 'admin', '' ),
					array( $t( 'Manage Users' ), $c . 'admin/user.php?browse', 'admin', $t( 'Accounts and permissions' ) ),
					array( $t( 'Departments' ), $c . 'admin/departments.php', 'admin', $t( 'Staff directory groups' ) ),
					array( $t( 'Single Sign-On Roles' ), $c . 'admin/sso_roles.php', 'admin', $t( 'Groups to permissions' ) ),
				) ),
				array( 'title' => $t( 'Content' ), 'links' => array(
					array( $t( 'Recycle Bin' ), $c . 'admin/recycle_bin.php', 'admin', $t( 'Restore deleted items' ) ),
					array( $t( 'Usage Statistics' ), $c . 'admin/stats.php', 'admin', '' ),
				) ),
				array( 'title' => $t( 'System' ), 'links' => array(
					array( $t( 'System Health' ), $c . 'admin/health.php', 'admin', '' ),
					array( $t( 'Audit Log' ), $c . 'admin/audit_log.php', 'admin', '' ),
					array( $t( 'Alerts' ), $c . 'admin/alerts.php', 'admin', $t( 'Email and webhook alerts, broken database links' ) ),
					array( $t( 'Form Security' ), $c . 'admin/form_security.php', 'admin', $t( 'Spam protection of public forms' ) ),
					array( $t( 'Search Insights' ), $c . 'admin/search_insights.php', 'admin', $t( 'What visitors search for, and what finds nothing' ) ),
					array( $t( 'API Clients' ), $c . 'admin/api_clients.php', 'admin', '' ),
					array( $t( 'Database Updates' ), $c . 'admin/database_updates.php', 'admin', '' ),
					array( $t( 'Upgrade' ), $c . 'admin/upgrade.php', 'admin', '' ),
				) ),
			) ),
		);
	}

	private static function can( string $perm ): bool {
		return isset( $_SESSION[ $perm ] ) && (int) $_SESSION[ $perm ] === 1;
	}

	/**
	 * Menus this person may see. Administrator pages stay in their section when the person can use that
	 * section; otherwise they go to Admin (e.g. an administrator without the FAQ permission).
	 *
	 * @return array<string, array>
	 */
	public static function visibleMenus(): array {
		$menus    = self::menus();
		// the Chat section only while the built-in chat is used (4.8.8)
		try {
			if ( LiveChat::mode() !== 'builtin' ) {
				unset( $menus['chat'] );
			}
		} catch ( \Throwable $e ) {
			unset( $menus['chat'] );
		}
		$orphaned = array();
		foreach ( $menus as $key => &$m ) {
			if ( $key === 'admin' ) {
				continue;
			}
			$sectionOk = self::can( $m['perm'] );
			foreach ( $m['groups'] as $gi => $g ) {
				$keep = array();
				foreach ( $g['links'] as $l ) {
					if ( ! self::can( $l[2] ) ) {
						continue;
					}
					if ( $sectionOk ) {
						$keep[] = $l;
					} elseif ( $l[2] === 'admin' ) {
						$orphaned[] = $l;
					}
				}
				$m['groups'][ $gi ]['links'] = $keep;
			}
			$m['groups'] = array_values( array_filter( $m['groups'], function ( $g ) { return $g['links'] !== array(); } ) );
			if ( ! $sectionOk ) {
				unset( $menus[ $key ] );
			}
		}
		unset( $m );
		if ( ! self::can( 'admin' ) ) {
			unset( $menus['admin'] );
		} elseif ( $orphaned ) {
			$menus['admin']['groups'][] = array( 'title' => function_exists( 'sp__' ) ? sp__( 'Section settings' ) : 'Section settings', 'links' => $orphaned );
		}

		return $menus;
	}

	public function displayNav() {
		global $CpanelPath, $AssetPath, $PublicPath, $subcat;

		$h     = function ( $s ) { return function_exists( 'sp_h' ) ? sp_h( (string) $s ) : htmlspecialchars( (string) $s, ENT_QUOTES ); };
		$t     = function ( $s ) { return function_exists( 'sp__' ) ? sp__( $s ) : $s; };
		$name  = ! empty( $_SESSION['fname'] ) ? (string) $_SESSION['fname'] : (string) ( $_SESSION['email'] ?? '' );
		$photo = function_exists( 'getHeadshot' ) ? getHeadshot( (string) ( $_SESSION['email'] ?? '' ), 'smaller', 'sp-staff-nav__photo' ) : '';
		$site  = function_exists( 'sp_site_name' ) ? sp_site_name() : 'SubjectsPlus';

		$out  = '<nav class="sp-staff-nav" aria-label="' . $h( $t( 'Staff' ) ) . '">';
		$out .= '<a class="sp-staff-nav__brand" href="' . $h( $CpanelPath . 'index.php' ) . '"><img src="' . $h( $AssetPath . 'images/admin/logo_v3_full.png' )
		      . '" alt="' . $h( $site . ' — ' . $t( 'staff home' ) ) . '"></a>';
		$out .= '<button type="button" class="sp-staff-nav__menu-toggle" aria-expanded="false" aria-controls="sp-staff-menu">'
		      . '<span aria-hidden="true">☰</span> ' . $h( $t( 'Menu' ) ) . '</button>';
		$out .= '<ul id="sp-staff-menu" class="sp-staff-nav__list">';
		foreach ( self::visibleMenus() as $key => $m ) {
			$current = $subcat === $m['sub'];
			$panel   = 'sp-mega-' . $key;
			$out    .= '<li class="sp-staff-nav__item' . ( $current ? ' is-current' : '' ) . ( $m['groups'] ? ' has-mega' : '' ) . '">';
			$out    .= '<a class="sp-staff-nav__link" href="' . $h( $m['url'] ) . '"' . ( $current ? ' aria-current="true"' : '' ) . '>' . $h( $m['label'] ) . '</a>';
			if ( $m['groups'] ) {
				$out .= '<button type="button" class="sp-staff-nav__open" aria-expanded="false" aria-controls="' . $panel . '">'
				      . '<span class="sp-visually-hidden">' . $h( sprintf( $t( '%s menu' ), $m['label'] ) ) . '</span><span aria-hidden="true">▾</span></button>';
				$out .= '<div class="sp-mega" id="' . $panel . '"><div class="sp-mega__inner">';
				foreach ( $m['groups'] as $gi => $g ) {
					$gid  = $panel . '-g' . $gi;
					$out .= '<section class="sp-mega__group" aria-labelledby="' . $gid . '"><h2 class="sp-mega__title" id="' . $gid . '">' . $h( $g['title'] ) . '</h2><ul>';
					foreach ( $g['links'] as $l ) {
						$out .= '<li><a href="' . $h( $l[1] ) . '"><span class="sp-mega__label">' . $h( $l[0] ) . '</span>'
						      . ( ! empty( $l[3] ) ? '<span class="sp-mega__desc">' . $h( $l[3] ) . '</span>' : '' ) . '</a></li>';
					}
					$out .= '</ul></section>';
				}
				$out .= '</div></div>';
			}
			$out .= '</li>';
		}
		$out .= '</ul>';

		// search, display preference, the person's own menu
		$out .= '<div class="sp-staff-nav__tools">';
		$out .= '<div class="sp-staff-nav__search">' . $this->searchBox() . '</div>';
		if ( function_exists( 'sp_display_preferences' ) ) {
			$out .= sp_display_preferences();
		}
		$out .= '<div class="sp-staff-nav__item sp-staff-nav__user has-mega">'
		      . '<button type="button" class="sp-staff-nav__open sp-staff-nav__user-btn" aria-expanded="false" aria-controls="sp-mega-user">'
		      . $photo . '<span class="sp-staff-nav__user-name">' . $h( $name ) . '</span><span aria-hidden="true">▾</span></button>'
		      . '<div class="sp-mega sp-mega--small" id="sp-mega-user"><div class="sp-mega__inner"><ul>'
		      . '<li><a href="' . $h( $CpanelPath . 'admin/profile.php' ) . '">' . $h( $t( 'Edit Your Profile' ) ) . '</a></li>'
		      . '<li><a href="' . $h( $CpanelPath . 'two-factor.php' ) . '">' . $h( $t( 'Two-factor sign-in' ) ) . '</a></li>'
		      . '<li><a href="' . $h( $PublicPath ) . '" target="_blank" rel="noopener">' . $h( $t( 'View public site' ) ) . '<span class="sp-visually-hidden"> ' . $h( $t( '(opens in a new tab)' ) ) . '</span></a></li>'
		      . '<li><a href="' . $h( $CpanelPath . 'logout.php' ) . '">' . $h( $t( 'Log Out' ) ) . '</a></li>'
		      . '</ul></div></div></div>';
		$out .= '</div></nav>';

		print $out;
	}

	private function searchBox(): string {
		global $CpanelPath, $subcat;
		$map = array(
			'records'  => array( 'Search records', 'record.php?record_id=' ),
			'guides'   => array( 'Search guides', '../guides/guide.php?subject_id=' ),
			'faq'      => array( 'Search faqs', 'faq.php?faq_id=' ),
			'home'     => array( 'Search all', '../control/guides/guide.php?subject_id=' ),
			'talkback' => array( 'Search talkback', 'talkback.php?talkback_id=' ),
			'admin'    => array( 'Search users', 'user.php?staff_id=' ),
		);
		$m   = $map[ (string) $subcat ] ?? array( 'Search all', 'guide.php?subject_id=' );
		$box = new CompleteMe( 'sp_search', $CpanelPath . 'search.php', $m[1], function_exists( 'sp__' ) ? sp__( $m[0] ) : $m[0], (string) $subcat, '', 'private' );
		ob_start();
		$box->displayBox();

		return (string) ob_get_clean();
	}
}
