<?php
namespace SubjectsPlus\Core;

/** WCAG 2.x contrast calculations for colour tokens. */
final class Contrast {
	public static function rgb( string $hex ): array {
		$h = ltrim( strtolower( trim( $hex ) ), '#' );
		if ( strlen( $h ) === 3 ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/', $h ) ) {
			throw new \InvalidArgumentException( "Not a hex colour: $hex" );
		}

		return array( hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ) );
	}

	public static function luminance( string $hex ): float {
		$l       = 0.0;
		$weights = array( 0.2126, 0.7152, 0.0722 );
		foreach ( self::rgb( $hex ) as $i => $c ) {
			$c  /= 255;
			$l  += $weights[ $i ] * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
		}

		return $l;
	}

	public static function ratio( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );

		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/** #ffffff or a near-black, whichever reads better on $bg. */
	public static function bestText( string $bg ): string {
		return self::ratio( $bg, '#ffffff' ) >= self::ratio( $bg, '#111111' ) ? '#ffffff' : '#111111';
	}

	/** $fg darkened or lightened in small steps until it reaches $min contrast against $bg. */
	public static function ensure( string $fg, string $bg, float $min = 4.5 ): string {
		if ( self::ratio( $fg, $bg ) >= $min ) {
			return strtolower( $fg );
		}
		$darken = self::luminance( $bg ) > 0.5;
		list( $r, $g, $b ) = self::rgb( $fg );
		for ( $i = 0; $i < 40; $i++ ) {
			$f = $darken ? 0.9 : 1.1;
			$r = (int) max( 0, min( 255, $darken ? $r * $f : $r * $f + 8 ) );
			$g = (int) max( 0, min( 255, $darken ? $g * $f : $g * $f + 8 ) );
			$b = (int) max( 0, min( 255, $darken ? $b * $f : $b * $f + 8 ) );
			$hex = sprintf( '#%02x%02x%02x', $r, $g, $b );
			if ( self::ratio( $hex, $bg ) >= $min ) {
				return $hex;
			}
		}

		return $darken ? '#111111' : '#ffffff';
	}
}
