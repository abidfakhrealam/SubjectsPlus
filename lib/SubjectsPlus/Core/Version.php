<?php
namespace SubjectsPlus\Core;

/** Release version and simple version-constraint checks (">=4.8.0", "^4.8", "4.8.*", ">=4.8 <5"). */
final class Version {
	/** Fallback only: the release number lives in control/includes/version.php ($sp_version). */
	public const RELEASE = '4.8.8';

	/**
	 * The running release, read from control/includes/version.php so there is one place to change it
	 * (until 4.8.3 this returned RELEASE, which had stayed at 4.8.0: asset ?v= cache keys and
	 * "requires" checks of themes and plugins saw 4.8.0 on 4.8.1 and 4.8.2).
	 */
	public static function current(): string {
		static $v = null;
		if ( $v === null ) {
			$sp_version = null;
			$f          = dirname( __DIR__, 3 ) . '/control/includes/version.php';
			if ( is_file( $f ) ) {
				include $f;
			}
			$v = is_string( $sp_version ) && preg_match( '/^\d+\.\d+\.\d+/', $sp_version ) ? $sp_version : self::RELEASE;
		}

		return $v;
	}

	public static function satisfies( string $version, string $constraint ): bool {
		$constraint = trim( $constraint );
		if ( $constraint === '' || $constraint === '*' ) {
			return true;
		}
		foreach ( preg_split( '/\s*\|\|\s*/', $constraint ) as $alt ) {
			$ok = true;
			foreach ( preg_split( '/\s+/', trim( $alt ) ) as $part ) {
				if ( ! self::one( $version, $part ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				return true;
			}
		}

		return false;
	}

	private static function one( string $v, string $c ): bool {
		if ( preg_match( '/^\^(\d+)(?:\.(\d+))?(?:\.(\d+))?$/', $c, $m ) ) {
			$min = $m[1] . '.' . ( $m[2] ?? '0' ) . '.' . ( $m[3] ?? '0' );

			return version_compare( $v, $min, '>=' ) && version_compare( $v, ( (int) $m[1] + 1 ) . '.0.0', '<' );
		}
		if ( preg_match( '/^(\d+)\.(\d+)\.\*$/', $c, $m ) ) {
			return version_compare( $v, "{$m[1]}.{$m[2]}.0", '>=' ) && version_compare( $v, $m[1] . '.' . ( (int) $m[2] + 1 ) . '.0', '<' );
		}
		if ( preg_match( '/^(>=|<=|>|<|=|==)?\s*(\d+(?:\.\d+){0,2})$/', $c, $m ) ) {
			$op = $m[1] === '' || $m[1] === '=' ? '==' : $m[1];
			$t  = $m[2] . str_repeat( '.0', 2 - substr_count( $m[2], '.' ) );

			return version_compare( $v, $t, $op );
		}

		return false;
	}
}
