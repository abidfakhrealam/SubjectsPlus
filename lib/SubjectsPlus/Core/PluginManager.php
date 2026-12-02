<?php
namespace SubjectsPlus\Core;

/**
 * Plugins and institution packs live in plugins/<slug>/ with a plugin.json manifest:
 *
 *   {
 *     "slug": "example-analytics", "name": "Example analytics", "version": "1.2.0",
 *     "type": "integration" | "institution" | "authentication" | "search" | "content" | "notification" | "analytics" | "ai",
 *     "description": "…", "author": "…", "license": "GPL-2.0-or-later",
 *     "requires": { "subjectsplus": "^4.8", "php": ">=8.2", "plugins": { "other-plugin": "^1.0" } },
 *     "entry": "plugin.php",
 *     "permissions": ["hooks:public", "hooks:admin", "admin-page", "database", "outbound-http", "authentication"],
 *     "settings": { "site_id": { "type": "text", "label": "Site ID", "max": 64 } }
 *   }
 *
 * Security model (see docs/PLUGIN-DEVELOPER-GUIDE.md):
 *  - Nothing in plugins/ ever runs on its own. An administrator enables a plugin in Admin → Plugins
 *    after reviewing its manifest and requested permissions, or the site's config.php lists it in
 *    $sp_enabled_plugins (both are decisions of someone who controls the server).
 *  - When a plugin is enabled, a SHA-256 checksum of all its files is recorded. If the files change
 *    afterwards (an update copied over it, or tampering) the plugin is not loaded until an
 *    administrator reviews and re-enables it.
 *  - Version, PHP and dependency requirements are checked before anything is loaded.
 *  - A plugin that throws while loading is skipped and logged; the site keeps working.
 *  - Plugins run with the same rights as SubjectsPlus itself: the declared permissions are shown to
 *    the administrator and documented, but PHP cannot sandbox code. Install only trusted plugins.
 */
final class PluginManager {
	public const TYPES       = array( 'integration', 'institution', 'authentication', 'search', 'discovery', 'content', 'notification', 'analytics', 'metadata', 'ai' );
	public const PERMISSIONS = array(
		'hooks:public'   => 'Change or add to public pages',
		'hooks:admin'    => 'Change or add to staff pages',
		'admin-page'     => 'Add its own staff page',
		'database'       => 'Read and write the SubjectsPlus database',
		'outbound-http'  => 'Contact other web services',
		'authentication' => 'Take part in staff sign-in',
		'files'          => 'Read or write uploaded files',
	);

	/** @var array<string, array>|null */
	private static $manifests = null;
	/** @var array<string, string> slug => status message for the loaded/skipped plugins */
	private static $status = array();
	private static bool $booted = false;

	public static function dir(): string {
		return dirname( __DIR__, 3 ) . '/plugins';
	}

	public static function reset(): void {
		self::$manifests = null;
		self::$status    = array();
		self::$booted    = false;
	}

	/** Every plugin folder with its manifest and validation problems: slug => [manifest, errors]. */
	public static function discover(): array {
		if ( self::$manifests !== null ) {
			return self::$manifests;
		}
		$out = array();
		foreach ( glob( self::dir() . '/*/plugin.json' ) ?: array() as $file ) {
			$slug = basename( dirname( $file ) );
			$m    = json_decode( (string) file_get_contents( $file ), true );
			$out[ $slug ] = is_array( $m ) ? array( $m, self::validate( $m, $slug ) ) : array( array( 'slug' => $slug, 'name' => $slug ), array( 'plugin.json is not valid JSON' ) );
		}
		ksort( $out );

		return self::$manifests = $out;
	}

	public static function validate( array $m, string $folder ): array {
		$e = array();
		if ( ( $m['slug'] ?? '' ) !== $folder || ! preg_match( '/^[a-z0-9][a-z0-9-]{1,63}$/', $folder ) ) {
			$e[] = 'slug must equal the folder name (lowercase letters, digits, dashes)';
		}
		if ( ! is_string( $m['name'] ?? null ) || $m['name'] === '' || mb_strlen( $m['name'] ) > 80 ) {
			$e[] = 'name is required (max 80 characters)';
		}
		if ( ! preg_match( '/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', (string) ( $m['version'] ?? '' ) ) ) {
			$e[] = 'version must be semantic (1.2.3)';
		}
		if ( ! in_array( $m['type'] ?? '', self::TYPES, true ) ) {
			$e[] = 'type must be one of: ' . implode( ', ', self::TYPES );
		}
		$entry = (string) ( $m['entry'] ?? '' );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*\.php$/', $entry ) || ! is_file( self::dir() . "/$folder/$entry" ) ) {
			$e[] = 'entry must name a PHP file in the plugin folder';
		}
		$req = (array) ( $m['requires'] ?? array() );
		if ( empty( $req['subjectsplus'] ) ) {
			$e[] = 'requires.subjectsplus is required (e.g. "^4.8")';
		} elseif ( ! Version::satisfies( Version::current(), (string) $req['subjectsplus'] ) ) {
			$e[] = 'needs SubjectsPlus ' . $req['subjectsplus'] . ' (this is ' . Version::current() . ')';
		}
		if ( ! empty( $req['php'] ) && ! Version::satisfies( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION, (string) $req['php'] ) ) {
			$e[] = 'needs PHP ' . $req['php'];
		}
		foreach ( (array) ( $m['permissions'] ?? array() ) as $p ) {
			if ( ! isset( self::PERMISSIONS[ $p ] ) ) {
				$e[] = 'unknown permission ' . substr( (string) $p, 0, 40 );
			}
		}
		foreach ( (array) ( $m['settings'] ?? array() ) as $k => $def ) {
			if ( ! preg_match( '/^[a-z][a-z0-9_]{0,40}$/', (string) $k ) || ! in_array( $def['type'] ?? '', array( 'text', 'url', 'bool', 'int', 'secret' ), true ) ) {
				$e[] = 'setting ' . substr( (string) $k, 0, 40 ) . ' needs a valid name and type (text, url, bool, int, secret)';
			}
		}

		return $e;
	}

	/** SHA-256 over every file of the plugin (path + content), in a stable order. */
	public static function checksum( string $slug ): string {
		$base  = self::dir() . '/' . $slug;
		$files = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() ) {
				$files[] = substr( $f->getPathname(), strlen( $base ) + 1 );
			}
		}
		sort( $files );
		$h = hash_init( 'sha256' );
		foreach ( $files as $rel ) {
			hash_update( $h, $rel . "\0" . hash_file( 'sha256', "$base/$rel" ) . "\n" );
		}

		return hash_final( $h );
	}

	/** Registry rows: slug => [enabled, checksum, version, settings]. */
	public static function registry(): array {
		if ( ! Db::hasTable( 'sp_plugin' ) ) {
			return array();
		}
		$out = array();
		foreach ( Db::pdo()->query( 'SELECT slug, version, enabled, checksum, settings FROM sp_plugin' )->fetchAll() as $r ) {
			$out[ $r['slug'] ] = $r;
		}

		return $out;
	}

	/** Plugins enabled in config.php (trusted: the file is controlled by the server administrator). */
	private static function configEnabled(): array {
		$l = $GLOBALS['sp_enabled_plugins'] ?? array();

		return is_array( $l ) ? array_values( array_filter( $l, 'is_string' ) ) : array();
	}

	/**
	 * Why a plugin can or cannot be loaded right now: [ok, reason].
	 * Checks: valid manifest, enabled, unchanged files, dependencies enabled and compatible.
	 */
	public static function loadable( string $slug, ?array $registry = null, array $stack = array() ): array {
		$all = self::discover();
		if ( ! isset( $all[ $slug ] ) ) {
			return array( false, 'not installed' );
		}
		list( $m, $errors ) = $all[ $slug ];
		if ( $errors ) {
			return array( false, 'invalid: ' . implode( '; ', $errors ) );
		}
		$registry = $registry ?? self::registry();
		$byConfig = in_array( $slug, self::configEnabled(), true );
		$row      = $registry[ $slug ] ?? null;
		if ( ! $byConfig && ( ! $row || ! (int) $row['enabled'] ) ) {
			return array( false, 'disabled' );
		}
		if ( ! $byConfig && ! hash_equals( (string) $row['checksum'], self::checksum( $slug ) ) ) {
			return array( false, 'files changed since it was enabled — review and enable it again' );
		}
		foreach ( (array) ( $m['requires']['plugins'] ?? array() ) as $dep => $constraint ) {
			if ( in_array( $dep, $stack, true ) ) {
				return array( false, "circular dependency on $dep" );
			}
			list( $ok, $why ) = self::loadable( (string) $dep, $registry, array_merge( $stack, array( $slug ) ) );
			if ( ! $ok ) {
				return array( false, "needs plugin $dep ($why)" );
			}
			if ( ! Version::satisfies( (string) $all[ $dep ][0]['version'], (string) $constraint ) ) {
				return array( false, "needs plugin $dep $constraint" );
			}
		}

		return array( true, $byConfig ? 'enabled in config.php' : 'enabled' );
	}

	/** Load every loadable plugin once per request (dependencies first). */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		try {
			$registry = self::registry();
		} catch ( \Throwable $e ) {
			$registry = array();
		}
		$loaded = array();
		$load   = function ( string $slug ) use ( &$load, &$loaded, $registry ) {
			if ( isset( $loaded[ $slug ] ) ) {
				return;
			}
			$loaded[ $slug ] = true;
			list( $ok, $why ) = self::loadable( $slug, $registry );
			if ( ! $ok ) {
				self::$status[ $slug ] = $why;
				return;
			}
			$m = self::discover()[ $slug ][0];
			foreach ( array_keys( (array) ( $m['requires']['plugins'] ?? array() ) ) as $dep ) {
				$load( (string) $dep );
			}
			Hooks::setOwner( $slug );
			try {
				$entry = self::dir() . "/$slug/" . $m['entry'];
				( static function ( $__file, $plugin ) {
					require_once $__file;
				} )( $entry, new PluginContext( $slug, $m ) );
				self::$status[ $slug ] = 'loaded';
			} catch ( \Throwable $e ) {
				self::$status[ $slug ] = 'failed to load';
				Log::error( 'plugin.load_failed', array( 'plugin' => $slug, 'error' => get_class( $e ) . ': ' . $e->getMessage() ) );
			} finally {
				Hooks::setOwner( 'core' );
			}
		};
		$candidates = array_unique( array_merge( array_keys( array_filter( $registry, fn( $r ) => (int) $r['enabled'] === 1 ) ), self::configEnabled() ) );
		foreach ( $candidates as $slug ) {
			$load( (string) $slug );
		}
		Hooks::doAction( 'plugins.loaded' );
	}

	public static function status(): array {
		return self::$status;
	}

	/** Enable after review: records version and checksum. Returns an error message or ''. */
	public static function enable( string $slug, int $staffId ): string {
		$all = self::discover();
		if ( ! isset( $all[ $slug ] ) ) {
			return 'Plugin not found.';
		}
		if ( $all[ $slug ][1] ) {
			return 'This plugin cannot be enabled: ' . implode( '; ', $all[ $slug ][1] );
		}
		$m = $all[ $slug ][0];
		foreach ( (array) ( $m['requires']['plugins'] ?? array() ) as $dep => $c ) {
			list( $ok, $why ) = self::loadable( (string) $dep );
			if ( ! $ok ) {
				return "Enable the plugin it depends on first: $dep ($why).";
			}
		}
		$st = Db::pdo()->prepare( 'INSERT INTO sp_plugin (slug, version, enabled, checksum, enabled_by, enabled_at, updated_at) VALUES (?, ?, 1, ?, ?, NOW(), NOW())
			ON DUPLICATE KEY UPDATE version = VALUES(version), enabled = 1, checksum = VALUES(checksum), enabled_by = VALUES(enabled_by), enabled_at = NOW(), updated_at = NOW()' );
		$st->execute( array( $slug, (string) $m['version'], self::checksum( $slug ), $staffId ?: null ) );

		return '';
	}

	/** Disable; refused while an enabled plugin depends on it. Returns an error message or ''. */
	public static function disable( string $slug ): string {
		foreach ( self::discover() as $other => list( $m, $err ) ) {
			if ( $other !== $slug && isset( $m['requires']['plugins'][ $slug ] ) && self::loadable( $other )[0] ) {
				return "Disable $other first: it depends on this plugin.";
			}
		}
		Db::pdo()->prepare( 'UPDATE sp_plugin SET enabled = 0, updated_at = NOW() WHERE slug = ?' )->execute( array( $slug ) );

		return '';
	}

	/** Validated plugin settings (secrets are stored but never shown again). */
	public static function saveSettings( string $slug, array $input ): array {
		$m      = self::discover()[ $slug ][0] ?? array();
		$defs   = (array) ( $m['settings'] ?? array() );
		$row    = self::registry()[ $slug ] ?? null;
		$cur    = $row ? (array) json_decode( (string) $row['settings'], true ) : array();
		$errors = array();
		foreach ( $defs as $k => $d ) {
			if ( ! array_key_exists( $k, $input ) ) {
				continue;
			}
			$v = $input[ $k ];
			switch ( $d['type'] ) {
				case 'bool':
					$cur[ $k ] = (bool) $v;
					break;
				case 'int':
					if ( ! is_numeric( $v ) ) {
						$errors[ $k ] = 'Enter a number.';
					} else {
						$cur[ $k ] = (int) $v;
					}
					break;
				case 'url':
					$v = trim( (string) $v );
					if ( $v !== '' && ! preg_match( '#^https://#i', $v ) ) {
						$errors[ $k ] = 'Use an https:// address.';
					} else {
						$cur[ $k ] = $v;
					}
					break;
				case 'secret':
					if ( (string) $v !== '' ) {
						$cur[ $k ] = (string) $v; // empty = keep the stored secret
					}
					break;
				default:
					$v = trim( strip_tags( (string) $v ) );
					if ( mb_strlen( $v ) > (int) ( $d['max'] ?? 255 ) ) {
						$errors[ $k ] = 'Too long.';
					} else {
						$cur[ $k ] = $v;
					}
			}
		}
		if ( ! $errors ) {
			Db::pdo()->prepare( 'UPDATE sp_plugin SET settings = ?, updated_at = NOW() WHERE slug = ?' )->execute( array( json_encode( $cur ), $slug ) );
		}

		return $errors;
	}
}
