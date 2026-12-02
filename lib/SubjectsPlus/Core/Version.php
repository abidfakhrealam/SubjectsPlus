<?php
namespace SubjectsPlus\Core;

/** Release version and simple version-constraint checks (">=4.8.0", "^4.8", "4.8.*", ">=4.8 <5"). */
final class Version {
	public const RELEASE = '4.8.0';

	public static function current(): string {
		return self::RELEASE;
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
