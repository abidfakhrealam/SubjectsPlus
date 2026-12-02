<?php
namespace SubjectsPlus\Core;

/**
 * Passed to a plugin's entry file as $plugin. Gives access to the plugin's own settings, folder
 * and public asset URL, and registers hooks on its behalf.
 */
final class PluginContext {
	public function __construct( public readonly string $slug, private readonly array $manifest ) {
	}

	public function manifest(): array {
		return $this->manifest;
	}

	public function path( string $rel = '' ): string {
		return PluginManager::dir() . '/' . $this->slug . ( $rel !== '' ? '/' . ltrim( $rel, '/' ) : '' );
	}

	/** Public URL of a file in the plugin's assets/ folder (the only folder served to browsers). */
	public function assetUrl( string $rel ): string {
		$rel = ltrim( str_replace( '\\', '/', $rel ), '/' );
		if ( str_contains( $rel, '..' ) ) {
			throw new \InvalidArgumentException( 'Invalid asset path' );
		}

		return rtrim( (string) ( $GLOBALS['BaseURL'] ?? '/' ), '/' ) . '/plugins/' . $this->slug . '/assets/' . $rel;
	}

	public function setting( string $key, $default = null ) {
		$row = PluginManager::registry()[ $this->slug ] ?? null;
		$s   = $row ? (array) json_decode( (string) $row['settings'], true ) : array();
		$cfg = $GLOBALS['sp_plugin_settings'][ $this->slug ] ?? array(); // config.php overrides (e.g. secrets kept out of the database)

		return $cfg[ $key ] ?? $s[ $key ] ?? $default;
	}

	public function on( string $hook, callable $cb, int $priority = 10, int $args = 1 ): void {
		Hooks::addAction( $hook, $cb, $priority, $args );
	}

	public function filter( string $hook, callable $cb, int $priority = 10, int $args = 1 ): void {
		Hooks::addFilter( $hook, $cb, $priority, $args );
	}
}
