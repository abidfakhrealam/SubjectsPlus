<?php
namespace SubjectsPlus\Core;

/**
 * Actions and filters: the documented extension points for plugins and institution packs.
 *
 *   Hooks::addAction('public.head', function () { echo '<meta …>'; });
 *   Hooks::addFilter('staff.headshot', function ($html, $email) { return $html; }, 10, 2);
 *
 * The list of hooks the core fires is in docs/PLUGIN-DEVELOPER-GUIDE.md. A callback that throws
 * is logged and skipped; it never breaks the page for visitors.
 */
final class Hooks {
	/** @var array<string, array<int, array<int, array{0: callable, 1: int, 2: string}>>> */
	private static $hooks = array();
	/** @var string plugin slug while its bootstrap runs (for diagnostics) */
	private static $owner = 'core';

	public static function setOwner( string $owner ): void {
		self::$owner = $owner;
	}

	public static function addAction( string $hook, callable $cb, int $priority = 10, int $args = 1 ): void {
		self::add( $hook, $cb, $priority, $args );
	}

	public static function addFilter( string $hook, callable $cb, int $priority = 10, int $args = 1 ): void {
		self::add( $hook, $cb, $priority, $args );
	}

	private static function add( string $hook, callable $cb, int $priority, int $args ): void {
		if ( ! preg_match( '/^[a-z][a-z0-9_.-]{1,99}$/', $hook ) ) {
			throw new \InvalidArgumentException( "Invalid hook name: $hook" );
		}
		self::$hooks[ $hook ][ $priority ][] = array( $cb, max( 0, $args ), self::$owner );
	}

	public static function has( string $hook ): bool {
		return ! empty( self::$hooks[ $hook ] );
	}

	/** Run every callback for $hook; return values are ignored. */
	public static function doAction( string $hook, ...$params ): void {
		foreach ( self::ordered( $hook ) as list( $cb, $n, $owner ) ) {
			try {
				$cb( ...array_slice( $params, 0, $n ) );
			} catch ( \Throwable $e ) {
				self::report( $hook, $owner, $e );
			}
		}
	}

	/** Pass $value through every callback for $hook and return the result. */
	public static function applyFilters( string $hook, $value, ...$params ) {
		foreach ( self::ordered( $hook ) as list( $cb, $n, $owner ) ) {
			try {
				$value = $cb( ...array_slice( array_merge( array( $value ), $params ), 0, max( 1, $n ) ) );
			} catch ( \Throwable $e ) {
				self::report( $hook, $owner, $e );
			}
		}

		return $value;
	}

	/** For tests. */
	public static function reset(): void {
		self::$hooks = array();
		self::$owner = 'core';
	}

	private static function ordered( string $hook ): array {
		if ( empty( self::$hooks[ $hook ] ) ) {
			return array();
		}
		$by = self::$hooks[ $hook ];
		ksort( $by );
		$out = array();
		foreach ( $by as $list ) {
			foreach ( $list as $item ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	private static function report( string $hook, string $owner, \Throwable $e ): void {
		Log::error( 'hook.failed', array( 'hook' => $hook, 'plugin' => $owner, 'error' => get_class( $e ) . ': ' . $e->getMessage() ) );
	}
}
