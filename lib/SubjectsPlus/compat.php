<?php
/**
 * Backwards-compatibility layer (loaded by Composer's "files" autoload, so it is available on every
 * entry point). Release 4.8 removed institution-specific names from the code; sites and custom
 * code written for the 4.7.x-jgu builds keep working through the aliases below.
 */

if ( ! function_exists( 'sp_getenv' ) ) {
	/**
	 * getenv() for SubjectsPlus feature flags. SP_* is the current name; the legacy JGU_* name of
	 * the same flag is still honoured when SP_* is not set (e.g. SP_QUILL_BASIC_PILOT / JGU_QUILL_BASIC_PILOT).
	 * Flags can also be set in config.php: $sp_feature_flags = array('SP_QUILL_BASIC_PILOT' => '1');
	 */
	function sp_getenv( $name ) {
		$name = (string) $name;
		$v    = getenv( $name );
		if ( $v !== false ) {
			return $v;
		}
		if ( isset( $GLOBALS['sp_feature_flags'][ $name ] ) && is_scalar( $GLOBALS['sp_feature_flags'][ $name ] ) ) {
			return (string) $GLOBALS['sp_feature_flags'][ $name ];
		}
		if ( strncmp( $name, 'SP_', 3 ) === 0 ) {
			$legacy = getenv( 'JGU_' . substr( $name, 3 ) );
			if ( $legacy !== false ) {
				return $legacy;
			}
		}

		return false;
	}
}

// Legacy class names -> current class names (loaded lazily, only when old code asks for them).
spl_autoload_register( static function ( $class ) {
	static $map = array(
		'SubjectsPlus\\Control\\JguImageLifecycle'        => 'SubjectsPlus\\Control\\ImageLifecycle',
		'SubjectsPlus\\Control\\JguImageQuarantine'       => 'SubjectsPlus\\Control\\ImageQuarantine',
		'SubjectsPlus\\Control\\JguImageReviewPolicy'     => 'SubjectsPlus\\Control\\ImageReviewPolicy',
		'SubjectsPlus\\Control\\JguImageUploadPolicy'     => 'SubjectsPlus\\Control\\ImageUploadPolicy',
	);
	if ( isset( $map[ $class ] ) && class_exists( $map[ $class ] ) ) {
		class_alias( $map[ $class ], $class );
	}
} );
