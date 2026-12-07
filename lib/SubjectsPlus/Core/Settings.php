<?php
namespace SubjectsPlus\Core;

/**
 * Institution and appearance settings, stored in the `sp_setting` table and edited in
 * Admin → Institution Settings and Admin → Themes.
 *
 * Every value is validated against the schema below before it is stored, and validated again
 * when it is imported, so a settings file cannot smuggle markup or script into the pages:
 *   - text: tags removed, control characters removed, length limited
 *   - rich: HTMLPurifier with a small allow-list (p, br, strong, em, a[href], ul/ol/li)
 *   - url: http(s) or a path on this site ("/…"); javascript:, data:, //host are refused
 *   - color: #rrggbb only; enum: one of the listed values; list: bounded list of validated items
 *
 * Precedence when reading: saved setting → config.php ($sp_brand, $resource_name …) → default.
 */
final class Settings {
	/** @var array<string, mixed>|null */
	private static $cache = null;
	/** @var bool */
	private static $storeAvailable = true;

	public const ORG_TYPES = array( 'academic' => 'Academic library', 'public' => 'Public library', 'special' => 'Special library',
		'school' => 'School library', 'research' => 'Research institute', 'government' => 'Government library', 'other' => 'Other organization' );
	public const FONTS = array(
		'system'   => array( 'System sans-serif', 'system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", "Helvetica Neue", Arial, sans-serif' ),
		'humanist' => array( 'Humanist sans-serif', 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif' ),
		'serif'    => array( 'Book serif', 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif' ),
		'classic'  => array( 'Classic serif', '"Iowan Old Style", "Palatino Linotype", "URW Palladio L", P052, Palatino, serif' ),
		'readable' => array( 'High-legibility sans-serif', 'Atkinson Hyperlegible, Verdana, "DejaVu Sans", Tahoma, sans-serif' ),
		'mono'     => array( 'Monospace', 'ui-monospace, "Cascadia Code", "Source Code Pro", Menlo, Consolas, monospace' ),
	);
	public const SOCIAL = array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X (Twitter)', 'mastodon' => 'Mastodon',
		'bluesky' => 'Bluesky', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'threads' => 'Threads', 'other' => 'Other' );

	/** key => [type, label, group, options/limit, default] */
	public static function schema(): array {
		return array(
			// identity
			'institution.name'          => array( 'text', 'Institution name', 'identity', 150, '' ),
			'institution.library_name'  => array( 'text', 'Library name', 'identity', 150, '' ),
			'institution.org_type'      => array( 'enum', 'Organization type', 'identity', array_keys( self::ORG_TYPES ), 'academic' ),
			'institution.website_url'   => array( 'url', 'Website address', 'identity', 500, '' ),
			'institution.contact_email' => array( 'email', 'Contact email', 'identity', 254, '' ),
			'institution.phone'         => array( 'text', 'Telephone', 'identity', 60, '' ),
			'institution.address'       => array( 'textarea', 'Address', 'identity', 500, '' ),
			'institution.timezone'      => array( 'timezone', 'Time zone', 'identity', null, '' ),
			'institution.language'      => array( 'language', 'Default language', 'identity', null, 'en' ),
			// branding
			'brand.logo_url'            => array( 'url', 'Logo (image address)', 'branding', 500, '' ),
			'brand.logo_alt'            => array( 'text', 'Logo text alternative', 'branding', 150, '' ),
			'brand.favicon_url'         => array( 'url', 'Favicon (image address)', 'branding', 500, '' ),
			'brand.home_url'            => array( 'url', 'Logo links to', 'branding', 500, '' ),
			// footer and statements
			'footer.text'               => array( 'rich', 'Footer text', 'footer', 2000, '' ),
			'footer.copyright'          => array( 'text', 'Copyright statement', 'footer', 200, '' ),
			'footer.show_powered_by'    => array( 'bool', 'Show "Powered by SubjectsPlus"', 'footer', null, true ),
			'policy.accessibility_url'  => array( 'url', 'Accessibility statement (link)', 'policies', 500, '' ),
			'policy.accessibility_text' => array( 'rich', 'Accessibility statement (text shown on /subjects/accessibility.php)', 'policies', 8000, '' ),
			'policy.privacy_url'        => array( 'url', 'Privacy policy (link)', 'policies', 500, '' ),
			'policy.terms_url'          => array( 'url', 'Terms of use (link)', 'policies', 500, '' ),
			// navigation
			'nav.items'                 => array( 'links', 'Main navigation', 'navigation', 12, null ),
			'nav.footer_links'          => array( 'links', 'Footer links', 'navigation', 12, array() ),
			'nav.quick_links'           => array( 'links', 'Quick links (utility and split headers, footer)', 'navigation', 6, array() ),
			'social.links'              => array( 'social', 'Social media links', 'navigation', 10, array() ),
			// homepage
			'home.intro'                => array( 'rich', 'Homepage introduction', 'homepage', 2000, '' ),
			'home.widgets'              => array( 'widgets', 'Extra homepage sections', 'homepage', null, array( 'intro', 'events' ) ),
			'home.hours_today'          => array( 'text', 'Opening hours shown on the homepage (e.g. "8:00–22:00")', 'homepage', 120, '' ),
			'home.announcement'         => array( 'text', 'Announcement shown on the homepage', 'homepage', 300, '' ),
			'home.news_url'             => array( 'url', 'Link to all hours and news', 'homepage', 500, '' ),
			// opening hours (4.8.7), see SubjectsPlus\Core\Hours
			'hours.mon'                 => array( 'hours', 'Monday', 'hours', 60, '' ),
			'hours.tue'                 => array( 'hours', 'Tuesday', 'hours', 60, '' ),
			'hours.wed'                 => array( 'hours', 'Wednesday', 'hours', 60, '' ),
			'hours.thu'                 => array( 'hours', 'Thursday', 'hours', 60, '' ),
			'hours.fri'                 => array( 'hours', 'Friday', 'hours', 60, '' ),
			'hours.sat'                 => array( 'hours', 'Saturday', 'hours', 60, '' ),
			'hours.sun'                 => array( 'hours', 'Sunday', 'hours', 60, '' ),
			'hours.exceptions'          => array( 'hours_exceptions', 'Holidays and other days', 'hours', 3000, '' ),
			// appearance (Theme Manager)
			'theme.active'              => array( 'theme', 'Active theme', 'appearance', null, 'mosaic' ),
			'theme.primary'             => array( 'color', 'Primary colour', 'appearance', null, '' ),
			'theme.secondary'           => array( 'color', 'Secondary colour', 'appearance', null, '' ),
			'theme.font_body'           => array( 'font', 'Body typeface', 'appearance', null, '' ),
			'theme.font_heading'        => array( 'font', 'Heading typeface', 'appearance', null, '' ),
			'theme.base_size'           => array( 'int', 'Base text size (px)', 'appearance', array( 14, 22 ), 16 ),
			'theme.header_layout'       => array( 'enum', 'Header layout', 'appearance', array( 'standard', 'centered', 'compact' ), 'standard' ),
			'theme.radius'              => array( 'enum', 'Corner style', 'appearance', array( 'square', 'soft', 'round' ), 'soft' ),
			'theme.allow_visitor_switch' => array( 'bool', 'Let visitors choose dark / high-contrast display', 'appearance', null, true ),
			'databases.view'            => array( 'enum', 'Databases page: "filters" (subject, type, access … with counts) or "classic" (A–Z letters)', 'appearance', array( 'filters', 'classic' ), 'filters' ),
			// public forms (Admin → Security → Forms, 4.8.6); see SubjectsPlus\Control\FormGuard
			'forms.talkback.open'        => array( 'bool', 'TalkBack form is open', 'forms', null, true ),
			'forms.talkback.challenge'   => array( 'enum', 'TalkBack check', 'forms', array( 'off', 'builtin', 'turnstile', 'hcaptcha', 'recaptcha' ), 'builtin' ),
			'forms.talkback.per_hour'    => array( 'int', 'TalkBack: messages per address per hour', 'forms', array( 1, 100 ), 5 ),
			'forms.talkback.min_seconds' => array( 'int', 'TalkBack: minimum seconds before sending', 'forms', array( 0, 60 ), 4 ),
			'forms.talkback.max_links'   => array( 'int', 'TalkBack: links allowed in a message', 'forms', array( 0, 20 ), 2 ),
			'forms.request.open'         => array( 'bool', 'E-resource request form is open', 'forms', null, true ),
			'forms.request.challenge'    => array( 'enum', 'E-resource request check', 'forms', array( 'off', 'builtin', 'turnstile', 'hcaptcha', 'recaptcha' ), 'off' ),
			'forms.request.per_hour'     => array( 'int', 'E-resource request: requests per address per hour', 'forms', array( 1, 100 ), 3 ),
			'forms.request.min_seconds'  => array( 'int', 'E-resource request: minimum seconds before sending', 'forms', array( 0, 60 ), 3 ),
			'forms.request.max_links'    => array( 'int', 'E-resource request: links allowed', 'forms', array( 0, 20 ), 3 ),
			'forms.problem.open'         => array( 'bool', 'Search problem report form is open', 'forms', null, false ),
			'forms.problem.challenge'    => array( 'enum', 'Search problem report check', 'forms', array( 'off', 'builtin', 'turnstile', 'hcaptcha', 'recaptcha' ), 'builtin' ),
			'forms.problem.per_hour'     => array( 'int', 'Search problem report: reports per address per hour', 'forms', array( 1, 100 ), 5 ),
			'forms.problem.min_seconds'  => array( 'int', 'Search problem report: minimum seconds before sending', 'forms', array( 0, 60 ), 3 ),
			'forms.problem.max_links'    => array( 'int', 'Search problem report: links allowed', 'forms', array( 0, 20 ), 1 ),
			'forms.doubtful'             => array( 'enum', 'Doubtful TalkBack questions', 'forms', array( 'hold', 'refuse' ), 'hold' ),
			'forms.captcha_service'      => array( 'enum', 'Outside check service', 'forms', array( 'turnstile', 'hcaptcha', 'recaptcha' ), 'turnstile' ),
			'forms.captcha_site_key'     => array( 'text', 'Site key', 'forms', 200, '' ),
			'forms.captcha_secret'       => array( 'text', 'Secret key (stored encrypted)', 'forms', 600, '' ),
			// course reading lists (4.8.8), see SubjectsPlus\Control\ReadingList
			'readinglists.enabled'       => array( 'bool', 'Use reading lists (guide box and public page)', 'readinglists', null, false ),
			'readinglists.koha_url'      => array( 'url', 'Koha address (staff or OPAC address with the REST API)', 'readinglists', 300, '' ),
			'readinglists.koha_opac_url' => array( 'url', 'Koha OPAC address for links (empty: same as above)', 'readinglists', 300, '' ),
			'readinglists.koha_auth'     => array( 'enum', 'How to sign in to Koha', 'readinglists', array( 'oauth', 'basic', 'public' ), 'oauth' ),
			'readinglists.koha_user'     => array( 'text', 'Koha client ID (or user name)', 'readinglists', 200, '' ),
			'readinglists.koha_secret'   => array( 'text', 'Koha client secret (or password), stored encrypted', 'readinglists', 600, '' ),
			'readinglists.alma_region'   => array( 'enum', 'Alma API region', 'readinglists', array( 'na', 'eu', 'ap', 'aps', 'ca', 'cn' ), 'ap' ),
			'readinglists.alma_key'      => array( 'text', 'Alma API key (courses read, bibs read), stored encrypted', 'readinglists', 600, '' ),
			'readinglists.alma_link'     => array( 'text', 'Link for an Alma title ({mms_id} is replaced), e.g. your Primo full display', 'readinglists', 500, '' ),
			'readinglists.csv_catalogue' => array( 'enum', 'Availability of CSV items comes from', 'readinglists', array( 'koha', 'alma', 'none' ), 'koha' ),
			'readinglists.cache_minutes' => array( 'int', 'Check availability again after (minutes)', 'readinglists', array( 5, 1440 ), 30 ),
			// "Ask a librarian" chat (4.8.8), see SubjectsPlus\Control\LiveChat
			'chat.mode'                  => array( 'enum', 'Chat', 'chat', array( 'off', 'builtin', 'libchat', 'links' ), 'off' ),
			'chat.hours'                 => array( 'enum', 'When chat is offered', 'chat', array( 'library', 'staff' ), 'library' ),
			'chat.title'                 => array( 'text', 'Button and window title', 'chat', 60, 'Ask a librarian' ),
			'chat.welcome'               => array( 'text', 'Welcome text', 'chat', 300, 'Type your question and a librarian will answer here.' ),
			'chat.offline'               => array( 'text', 'Text when nobody is available', 'chat', 300, 'Nobody is available to chat right now.' ),
			'chat.ask_email'             => array( 'bool', 'Ask for an email address (optional, for a follow-up)', 'chat', null, true ),
			'chat.per_hour'              => array( 'int', 'Conversations per visitor address per hour', 'chat', array( 1, 50 ), 6 ),
			'chat.keep_days'             => array( 'int', 'Keep conversations for (days)', 'chat', array( 7, 730 ), 90 ),
			'chat.libchat_script'        => array( 'url', 'LibChat widget script (https://….libanswers.com/load_chat.php?hash=…)', 'chat', 300, '' ),
			'chat.whatsapp'              => array( 'text', 'WhatsApp number (international, e.g. +91 98765 43210)', 'chat', 25, '' ),
			'chat.teams'                 => array( 'url', 'Microsoft Teams chat link (https://teams.microsoft.com/l/chat/…)', 'chat', 500, '' ),
			// study tools (4.8.8): citation helper, guides readable offline, Content Health
			'cite.enabled'               => array( 'bool', 'Citation helper (subjects/cite.php and the Citation Helper box)', 'studytools', null, true ),
			'offline.enabled'            => array( 'bool', 'Guides readable offline ("Save for offline" on guide pages)', 'studytools', null, true ),
			'offline.recent'             => array( 'int', 'Also keep the last guides opened on each device (0: only saved guides)', 'studytools', array( 0, 50 ), 10 ),
			'health.stale_months'        => array( 'int', 'Content Health: a guide is out of date after (months without changes)', 'studytools', array( 3, 60 ), 12 ),
			// sign-in page protection (4.8.8), see SubjectsPlus\Control\LoginGuard
			'signin.trap'                => array( 'bool', 'Hidden field that robots fill in', 'signin', null, true ),
			'signin.challenge'           => array( 'enum', 'Check after repeated failures', 'signin', array( 'off', 'builtin', 'turnstile', 'hcaptcha', 'recaptcha' ), 'builtin' ),
			'signin.challenge_after'     => array( 'int', 'Failed attempts from one address before the check (0: always)', 'signin', array( 0, 20 ), 3 ),
			'signin.per_hour'            => array( 'int', 'Sign-in attempts per address per hour', 'signin', array( 5, 1000 ), 60 ),
			// alerts (4.8.8), see SubjectsPlus\Control\AuditAlerts and LinkAlerts
			'alerts.audit_to'            => array( 'text', 'Send alerts to (email addresses, separated by commas)', 'alerts', 500, '' ),
			'alerts.webhook'             => array( 'url', 'Also post alerts to a webhook (Slack, Teams, Google Chat…; https)', 'alerts', 500, '' ),
			'alerts.permissions'         => array( 'bool', 'Permissions and accounts changed (users created or deleted, admin rights, two-factor switched off, API clients)', 'alerts', null, true ),
			'alerts.signin'              => array( 'bool', 'Many failed or blocked sign-ins', 'alerts', null, true ),
			'alerts.failed_threshold'    => array( 'int', 'Failed sign-ins in 15 minutes that raise an alert', 'alerts', array( 3, 500 ), 10 ),
			'alerts.settings'            => array( 'bool', 'Settings, themes, plugins and upgrades changed', 'alerts', null, false ),
			'alerts.deletions'           => array( 'bool', 'Things deleted for good (recycle bin emptied, files, lists, events)', 'alerts', null, false ),
			'alerts.links'               => array( 'bool', 'A–Z database links broken or working again (after each link check)', 'alerts', null, true ),
			'alerts.links_to'            => array( 'text', 'Send database link alerts to (empty: the addresses above)', 'alerts', 500, '' ),
			// single sign-on roles (4.8.8), see SubjectsPlus\Control\SsoRoles
			'sso.sync'                   => array( 'enum', 'Mapped permissions at each single sign-on', 'sso', array( 'add', 'exact' ), 'add' ),
			'sso.provision'              => array( 'bool', 'Create an account for people in a mapped group who have none', 'sso', null, false ),
			'sso.require_group'          => array( 'bool', 'Only people in a mapped group may sign in through single sign-on', 'sso', null, false ),
			// editing
			'editor.html_source'        => array( 'enum', 'Who may use the editor\'s HTML mode', 'editing', array( 'everyone', 'admins', 'nobody' ), 'everyone' ),
		);
	}

	public const CHALLENGE_LABELS = array( 'off' => 'No challenge (token, trap, time and rate limits only)', 'builtin' => 'Built-in check (no outside service, no puzzle)', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v3' );

	/** Labels of enum options that are not just the capitalised value. */
	public const ENUM_LABELS = array(
		'editor.html_source' => array( 'everyone' => 'Everyone who can edit the content', 'admins' => 'Administrators only', 'nobody' => 'Nobody (visual editor only)' ),
		'forms.talkback.challenge' => self::CHALLENGE_LABELS,
		'forms.request.challenge'  => self::CHALLENGE_LABELS,
		'forms.problem.challenge'  => self::CHALLENGE_LABELS,
		'forms.doubtful'           => array( 'hold' => 'Hold for review (staff see them under “Possible spam”)', 'refuse' => 'Refuse them' ),
		'forms.captcha_service'    => array( 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v3' ),
		'readinglists.koha_auth'   => array( 'oauth' => 'API client (OAuth2 client ID and secret)', 'basic' => 'User name and password (RESTBasicAuth)', 'public' => 'No sign-in (RESTPublicAPI is on)' ),
		'readinglists.alma_region' => array( 'na' => 'North America', 'eu' => 'Europe', 'ap' => 'Asia Pacific', 'aps' => 'Asia Pacific (Singapore)', 'ca' => 'Canada', 'cn' => 'China' ),
		'readinglists.csv_catalogue' => array( 'koha' => 'Koha (record number or ISBN)', 'alma' => 'Alma (MMS ID)', 'none' => 'Nowhere (links only)' ),
		'signin.challenge'         => array( 'off' => 'No check', 'builtin' => 'Built-in check (no puzzle; needs JavaScript)', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v3' ),
		'sso.sync'                 => array( 'add' => 'Add them (never take permissions away)', 'exact' => 'Set exactly the mapped permissions (for people in a mapped group)' ),
		'chat.mode'                => array( 'off' => 'Off', 'builtin' => 'Built-in chat (staff answer under Chat)', 'libchat' => 'Springshare LibChat', 'links' => 'Only the WhatsApp and Teams links' ),
		'chat.hours'               => array( 'library' => 'During opening hours, when someone is available', 'staff' => 'Whenever someone is available' ),
	);

	/** Extra homepage sections shown above the guide list (the guide list itself is always shown). */
	public const WIDGETS = array( 'intro' => 'Introduction text', 'events' => 'Upcoming events (next 3)' );

	public static function get( string $key, $fallback = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/** Every setting with precedence applied. */
	public static function all(): array {
		if ( self::$cache !== null ) {
			return self::$cache;
		}
		$out = array();
		foreach ( self::schema() as $k => $def ) {
			$out[ $k ] = $def[4];
		}
		foreach ( self::legacyConfig() as $k => $v ) {
			if ( $v !== '' && $v !== null ) {
				$out[ $k ] = $v;
			}
		}
		foreach ( self::stored() as $k => $v ) {
			if ( array_key_exists( $k, $out ) ) {
				$out[ $k ] = $v;
			}
		}
		if ( $out['nav.items'] === null ) {
			$out['nav.items'] = self::defaultNavigation();
		}

		return self::$cache = $out;
	}

	public static function reset(): void {
		self::$cache          = null;
		self::$storeAvailable = true;
	}

	public static function defaultNavigation(): array {
		return array(
			array( 'label' => 'Home', 'url' => 'index.php' ),
			array( 'label' => 'Research Guides', 'url' => 'index.php#guides' ),
			array( 'label' => 'Databases', 'url' => 'databases.php' ),
			array( 'label' => 'Events', 'url' => 'events.php' ),
			array( 'label' => 'FAQs', 'url' => 'faq.php' ),
			array( 'label' => 'Staff', 'url' => 'staff.php' ),
			array( 'label' => 'Search', 'url' => 'search.php' ),
		);
	}

	/** Values from config.php that predate this module, so existing sites look the same after upgrading. */
	private static function legacyConfig(): array {
		$b = is_array( $GLOBALS['sp_brand'] ?? null ) ? $GLOBALS['sp_brand'] : array();
		$o = array(
			'institution.name'          => (string) ( $b['name'] ?? '' ),
			'brand.logo_url'            => (string) ( $b['logo'] ?? '' ),
			'brand.home_url'            => (string) ( $b['home_url'] ?? '' ),
			'brand.favicon_url'         => (string) ( $b['favicon'] ?? '' ),
			'theme.primary'             => (string) ( $b['primary'] ?? '' ),
			'theme.secondary'           => (string) ( $b['accent'] ?? '' ),
			'institution.contact_email' => (string) ( $GLOBALS['administrator_email'] ?? '' ),
			'institution.language'      => (string) ( $GLOBALS['sp_public_language'] ?? '' ),
			'institution.timezone'      => (string) ( $GLOBALS['sp_timezone'] ?? '' ),
		);
		if ( isset( $GLOBALS['resource_name'] ) && $GLOBALS['resource_name'] !== 'SubjectsPlus' ) {
			$o['institution.library_name'] = (string) $GLOBALS['resource_name'];
		}
		// forms set up in config.php before 4.8.6
		if ( ( $GLOBALS['problem_report_use'] ?? null ) === true ) {
			$o['forms.problem.open'] = true;
		}
		if ( ( $GLOBALS['talkback_use_recaptcha'] ?? null ) === true && ! empty( $GLOBALS['talkback_recaptcha_site_key'] ) && ! empty( $GLOBALS['talkback_recaptcha_secret_key'] ) ) {
			$o['forms.talkback.challenge'] = 'recaptcha';
			$o['forms.captcha_service']    = 'recaptcha';
			$o['forms.captcha_site_key']   = (string) $GLOBALS['talkback_recaptcha_site_key'];
			$o['forms.captcha_secret']     = (string) $GLOBALS['talkback_recaptcha_secret_key'];
		}
		foreach ( $o as $k => $v ) {
			list( $ok, $clean ) = self::clean( $k, $v );
			$o[ $k ] = $ok ? $clean : '';
		}

		return $o;
	}

	private static function stored(): array {
		if ( ! self::$storeAvailable ) {
			return array();
		}
		try {
			$pdo = Db::pdo();
			if ( ! $pdo ) {
				return array();
			}
			$out = array();
			foreach ( $pdo->query( 'SELECT setting_key, setting_value FROM sp_setting' )->fetchAll( \PDO::FETCH_NUM ) as $r ) {
				$v = json_decode( (string) $r[1], true );
				if ( json_last_error() === JSON_ERROR_NONE ) {
					// re-validate on read: a value written to the table by other means is still cleaned
					list( $ok, $clean ) = self::clean( $r[0], $v );
					if ( $ok ) {
						$out[ $r[0] ] = $clean;
					}
				}
			}

			return $out;
		} catch ( \Throwable $e ) {
			self::$storeAvailable = false; // table missing until the database update runs

			return array();
		}
	}

	/**
	 * Validate input for the given keys. Returns [clean values, errors by key].
	 * Keys not in the schema are reported as errors and never stored.
	 */
	public static function validate( array $input ): array {
		$schema = self::schema();
		$clean  = array();
		$errors = array();
		foreach ( $input as $k => $v ) {
			if ( ! isset( $schema[ $k ] ) ) {
				$errors[ $k ] = 'Unknown setting.';
				continue;
			}
			list( $ok, $val ) = self::clean( $k, $v );
			if ( $ok ) {
				$clean[ $k ] = $val;
			} else {
				$errors[ $k ] = $val;
			}
		}

		return array( $clean, $errors );
	}

	/** @return array{0: bool, 1: mixed} [ok, clean value or error message] */
	public static function clean( string $key, $v ): array {
		$schema = self::schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return array( false, 'Unknown setting.' );
		}
		list( $type, , , $opt, $default ) = $schema[ $key ];
		switch ( $type ) {
			case 'hours':
				$n = Hours::normaliseDay( is_string( $v ) ? $v : '' );

				return $n === null ? array( false, 'Write the hours as 08:00-22:00 (several: 08:00-12:00, 13:00-17:00), or "closed", or leave empty.' ) : array( true, $n );
			case 'hours_exceptions':
				$bad = array();
				$txt = trim( str_replace( "\r", '', is_string( $v ) ? $v : '' ) );
				Hours::parseExceptions( $txt, $bad );
				if ( $bad ) {
					return array( false, 'Not understood: “' . $bad[0] . '”. Write one day per line: 2026-12-25 closed Christmas, or 2026-12-24 09:00-13:00 Christmas Eve.' );
				}

				return mb_strlen( $txt ) > (int) $opt ? array( false, "At most $opt characters." ) : array( true, $txt );
			case 'text':
			case 'textarea':
				if ( ! is_scalar( $v ) && $v !== null ) {
					return array( false, 'Must be text.' );
				}
				$s = self::plain( (string) $v, $type === 'textarea' );
				if ( mb_strlen( $s ) > $opt ) {
					return array( false, "At most $opt characters." );
				}

				return array( true, $s );
			case 'rich':
				if ( ! is_scalar( $v ) && $v !== null ) {
					return array( false, 'Must be text.' );
				}
				$s = trim( (string) $v );
				if ( mb_strlen( $s ) > $opt * 2 ) {
					return array( false, "At most $opt characters." );
				}

				return array( true, Html::sanitizeLimited( $s ) );
			case 'url':
				$s = trim( (string) ( is_scalar( $v ) ? $v : '' ) );
				if ( $s === '' ) {
					return array( true, '' );
				}

				return self::validUrl( $s ) && strlen( $s ) <= $opt ? array( true, $s ) : array( false, 'Use an address starting with https:// (or a path on this site starting with /).' );
			case 'email':
				$s = strtolower( trim( (string) ( is_scalar( $v ) ? $v : '' ) ) );

				return $s === '' || filter_var( $s, FILTER_VALIDATE_EMAIL ) ? array( true, $s ) : array( false, 'Enter a valid email address.' );
			case 'color':
				$s = strtolower( trim( (string) ( is_scalar( $v ) ? $v : '' ) ) );
				if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $s, $m ) ) {
					$s = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
				}

				return $s === '' || preg_match( '/^#[0-9a-f]{6}$/', $s ) ? array( true, $s ) : array( false, 'Use a colour like #1f4e79.' );
			case 'enum':
				return in_array( $v, $opt, true ) ? array( true, $v ) : array( false, 'Choose one of the listed options.' );
			case 'font':
				return $v === '' || ( is_string( $v ) && isset( self::FONTS[ $v ] ) ) ? array( true, (string) $v ) : array( false, 'Choose one of the listed typefaces.' );
			case 'theme':
				return is_string( $v ) && ThemeManager::exists( $v ) ? array( true, $v ) : array( false, 'Unknown theme.' );
			case 'bool':
				return array( true, filter_var( $v, FILTER_VALIDATE_BOOLEAN ) );
			case 'int':
				if ( ! is_numeric( $v ) ) {
					return array( false, 'Enter a number.' );
				}
				$n = (int) $v;

				return $n >= $opt[0] && $n <= $opt[1] ? array( true, $n ) : array( false, "Between {$opt[0]} and {$opt[1]}." );
			case 'timezone':
				$s = (string) ( is_scalar( $v ) ? $v : '' );

				return $s === '' || in_array( $s, \DateTimeZone::listIdentifiers(), true ) ? array( true, $s ) : array( false, 'Choose a time zone from the list.' );
			case 'language':
				$s = (string) ( is_scalar( $v ) ? $v : '' );

				return preg_match( '/^[a-z]{2,3}([_-][A-Za-z]{2,4})?$/', $s ) ? array( true, $s ) : array( false, 'Use a language code such as en or es.' );
			case 'links':
				if ( $v === null && $default === null ) {
					return array( true, null );
				}
				if ( ! is_array( $v ) || count( $v ) > $opt ) {
					return array( false, "A list of at most $opt links." );
				}
				$out = array();
				foreach ( array_values( $v ) as $i => $item ) {
					$label = self::plain( (string) ( is_array( $item ) ? ( $item['label'] ?? '' ) : '' ) );
					$url   = trim( (string) ( is_array( $item ) ? ( $item['url'] ?? '' ) : '' ) );
					if ( $label === '' && $url === '' ) {
						continue;
					}
					if ( $label === '' || mb_strlen( $label ) > 60 || ! self::validUrl( $url, true ) ) {
						return array( false, 'Link ' . ( $i + 1 ) . ': give a label (max 60 characters) and an https:// address or a page of this site.' );
					}
					$out[] = array( 'label' => $label, 'url' => $url );
				}

				return array( true, $out );
			case 'social':
				if ( ! is_array( $v ) || count( $v ) > $opt ) {
					return array( false, "At most $opt links." );
				}
				$out = array();
				foreach ( array_values( $v ) as $i => $item ) {
					$net = is_array( $item ) ? (string) ( $item['network'] ?? '' ) : '';
					$url = is_array( $item ) ? trim( (string) ( $item['url'] ?? '' ) ) : '';
					if ( $url === '' ) {
						continue;
					}
					if ( ! isset( self::SOCIAL[ $net ] ) || ! preg_match( '#^https://#i', $url ) || ! self::validUrl( $url ) ) {
						return array( false, 'Social link ' . ( $i + 1 ) . ': choose a network and an https:// address.' );
					}
					$out[] = array( 'network' => $net, 'url' => $url );
				}

				return array( true, $out );
			case 'widgets':
				if ( ! is_array( $v ) ) {
					return array( false, 'Choose the homepage sections.' );
				}
				$out = array();
				foreach ( $v as $w ) {
					if ( is_string( $w ) && isset( self::WIDGETS[ $w ] ) && ! in_array( $w, $out, true ) ) {
						$out[] = $w;
					}
				}

				return array( true, $out );
		}

		return array( false, 'Unsupported setting.' );
	}

	public static function validUrl( string $s, bool $allowRelativePage = false ): bool {
		if ( preg_match( '/[\x00-\x20\x7F"\'<>\\\\`]/', $s ) ) {
			return false;
		}
		if ( preg_match( '#^https?://[^/?\#]+#i', $s ) ) {
			return (bool) filter_var( $s, FILTER_VALIDATE_URL );
		}
		if ( preg_match( '#^/(?![/\\\\])#', $s ) ) {
			return true;
		}
		if ( preg_match( '#^mailto:[^@\s]+@[^@\s]+$#i', $s ) ) {
			return true;
		}

		// "databases.php", "index.php#guides": a page of the public site
		return $allowRelativePage && (bool) preg_match( '#^[A-Za-z0-9_-]+\.php([?\#][A-Za-z0-9_=&\#%.-]*)?$#', $s );
	}

	private static function plain( string $s, bool $multiline = false ): string {
		$s = strip_tags( $s );
		$s = $multiline ? preg_replace( '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', $s ) : preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $s );

		return trim( (string) $s );
	}

	/** Save validated values. Returns errors (empty on success). */
	public static function save( array $input, int $staffId = 0 ): array {
		list( $clean, $errors ) = self::validate( $input );
		if ( $errors ) {
			return $errors;
		}
		$pdo = Db::pdo();
		$st  = $pdo->prepare( 'INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES (?, ?, ?, NOW())
			ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)' );
		foreach ( $clean as $k => $v ) {
			$st->execute( array( $k, json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $staffId ?: null ) );
		}
		self::reset();

		return array();
	}

	/** Remove stored values so defaults / config.php apply again. */
	public static function restoreDefaults( array $keys ): void {
		$schema = self::schema();
		$st     = Db::pdo()->prepare( 'DELETE FROM sp_setting WHERE setting_key = ?' );
		foreach ( $keys as $k ) {
			if ( isset( $schema[ $k ] ) ) {
				$st->execute( array( $k ) );
			}
		}
		self::reset();
	}

	/** Settings of the given groups, as a portable array (for export). */
	public static function export( array $groups ): array {
		$out = array();
		$all = self::all();
		foreach ( self::schema() as $k => $def ) {
			if ( in_array( $def[2], $groups, true ) ) {
				$out[ $k ] = $all[ $k ];
			}
		}

		return $out;
	}
}
