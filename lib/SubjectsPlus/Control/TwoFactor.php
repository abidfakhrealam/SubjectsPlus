<?php
namespace SubjectsPlus\Control;

use PDO;

/**
 * Two-factor sign-in for staff (4.8.4): time-based one-time codes (TOTP, RFC 6238: SHA-1, 30 seconds,
 * 6 digits, as every authenticator app uses) plus 10 single-use recovery codes.
 *
 * The shared secret is stored encrypted (AES-256-GCM, key derived from $salt and $sp_encryption_key);
 * changing $salt makes the secrets unreadable, so staff would set two-factor sign-in up again. Only
 * SHA-256 hashes of recovery codes are stored. A code is accepted once (the last used time step is kept).
 */
final class TwoFactor {
	public const DIGITS   = 6;
	public const PERIOD   = 30;
	public const RECOVERY = 10;

	public static function ready(): bool {
		return Schema::hasColumn( 'staff', 'totp_enabled' );
	}

	// ------------------------------------------------------------------ TOTP

	public static function newSecret(): string {
		return self::base32( random_bytes( 20 ) );
	}

	public static function code( string $secret, int $step ): string {
		$key  = self::base32decode( $secret );
		$hash = hash_hmac( 'sha1', pack( 'N2', $step >> 32, $step & 0xFFFFFFFF ), $key, true );
		$o    = ord( $hash[19] ) & 0xF;
		$n    = ( ( ord( $hash[ $o ] ) & 0x7F ) << 24 ) | ( ord( $hash[ $o + 1 ] ) << 16 ) | ( ord( $hash[ $o + 2 ] ) << 8 ) | ord( $hash[ $o + 3 ] );

		return str_pad( (string) ( $n % 10 ** self::DIGITS ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	/** The time step a code matches (one step either side allowed for clock drift), or null. */
	public static function match( string $secret, string $code, ?int $now = null ): ?int {
		$code = preg_replace( '/\s+/', '', $code );
		if ( ! preg_match( '/^\d{6}$/', (string) $code ) ) {
			return null;
		}
		$step = intdiv( $now ?? time(), self::PERIOD );
		foreach ( array( 0, -1, 1 ) as $d ) {
			if ( hash_equals( self::code( $secret, $step + $d ), $code ) ) {
				return $step + $d;
			}
		}

		return null;
	}

	public static function uri( string $secret, string $account, string $issuer ): string {
		return 'otpauth://totp/' . rawurlencode( $issuer ) . ':' . rawurlencode( $account ) . '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer )
			. '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
	}

	// ------------------------------------------------------------------ storage

	public static function enabled( int $staffId ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		$st = Schema::conn()->prepare( 'SELECT totp_enabled FROM staff WHERE staff_id = ?' );
		$st->execute( array( $staffId ) );

		return (int) $st->fetchColumn() === 1;
	}

	/** Check a code from the app (or a recovery code) for a staff member; a used code cannot be used again. */
	public static function verify( int $staffId, string $input ): bool {
		$db = Schema::conn();
		$st = $db->prepare( 'SELECT totp_secret, totp_last_step FROM staff WHERE staff_id = ? AND totp_enabled = 1' );
		$st->execute( array( $staffId ) );
		$row = $st->fetch( PDO::FETCH_ASSOC );
		if ( ! $row ) {
			return false;
		}
		$input = trim( $input );
		if ( preg_match( '/^\d[\d ]{5,7}$/', $input ) ) {
			$secret = self::decrypt( (string) $row['totp_secret'] );
			$step   = $secret !== '' ? self::match( $secret, $input ) : null;
			if ( $step === null || $step <= (int) $row['totp_last_step'] ) {
				return false;
			}
			$up = $db->prepare( 'UPDATE staff SET totp_last_step = ? WHERE staff_id = ? AND totp_last_step < ?' );
			$up->execute( array( $step, $staffId, $step ) );

			return $up->rowCount() === 1;
		}
		$hash = hash( 'sha256', strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $input ) ) );
		$up   = $db->prepare( 'UPDATE sp_recovery_code SET used_at = NOW() WHERE staff_id = ? AND code_hash = ? AND used_at IS NULL' );
		$up->execute( array( $staffId, $hash ) );

		return $up->rowCount() === 1;
	}

	/** Switch two-factor sign-in on with a secret the staff member has just confirmed; returns the recovery codes. */
	public static function enable( int $staffId, string $secret, int $step ): array {
		$db = Schema::conn();
		$db->prepare( 'UPDATE staff SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE staff_id = ?' )
			->execute( array( self::encrypt( $secret ), $step, $staffId ) );

		return self::newRecoveryCodes( $staffId );
	}

	public static function newRecoveryCodes( int $staffId ): array {
		$db = Schema::conn();
		$db->prepare( 'DELETE FROM sp_recovery_code WHERE staff_id = ?' )->execute( array( $staffId ) );
		$ins   = $db->prepare( 'INSERT INTO sp_recovery_code (staff_id, code_hash, created_at) VALUES (?, ?, NOW())' );
		$codes = array();
		for ( $i = 0; $i < self::RECOVERY; $i++ ) {
			$c       = substr( self::base32( random_bytes( 8 ) ), 0, 10 );
			$codes[] = substr( $c, 0, 5 ) . '-' . substr( $c, 5 );
			$ins->execute( array( $staffId, hash( 'sha256', $c ) ) );
		}

		return $codes;
	}

	public static function recoveryLeft( int $staffId ): int {
		$st = Schema::conn()->prepare( 'SELECT COUNT(*) FROM sp_recovery_code WHERE staff_id = ? AND used_at IS NULL' );
		$st->execute( array( $staffId ) );

		return (int) $st->fetchColumn();
	}

	public static function disable( int $staffId ): void {
		$db = Schema::conn();
		$db->prepare( 'UPDATE staff SET totp_secret = NULL, totp_enabled = 0, totp_last_step = 0 WHERE staff_id = ?' )->execute( array( $staffId ) );
		$db->prepare( 'DELETE FROM sp_recovery_code WHERE staff_id = ?' )->execute( array( $staffId ) );
	}

	/** Administrators without two-factor sign-in (System Health). */
	public static function adminsWithout(): int {
		if ( ! self::ready() ) {
			return 0;
		}

		return (int) Schema::conn()->query( "SELECT COUNT(*) FROM staff WHERE active = 1 AND ptags LIKE '%admin%' AND totp_enabled = 0" )->fetchColumn();
	}

	// ------------------------------------------------------------------ helpers

	private static function key(): string {
		return hash( 'sha256', 'sp-totp|' . (string) ( $GLOBALS['salt'] ?? '' ) . '|' . (string) ( $GLOBALS['sp_encryption_key'] ?? '' ), true );
	}

	private static function encrypt( string $s ): string {
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $s, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );

		return 'g1:' . base64_encode( $iv . $tag . $ct );
	}

	private static function decrypt( string $s ): string {
		if ( strncmp( $s, 'g1:', 3 ) !== 0 ) {
			return '';
		}
		$raw = base64_decode( substr( $s, 3 ), true );
		if ( $raw === false || strlen( $raw ) < 29 ) {
			return '';
		}
		$pt = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );

		return $pt === false ? '' : $pt;
	}

	public static function base32( string $bin ): string {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( $bin ) as $c ) {
			$bits .= str_pad( decbin( ord( $c ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= $alpha[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}

		return $out;
	}

	public static function base32decode( string $s ): string {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', $s ) ) ) as $c ) {
			$bits .= str_pad( decbin( strpos( $alpha, $c ) ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( strlen( $byte ) === 8 ) {
				$out .= chr( bindec( $byte ) );
			}
		}

		return $out;
	}
}
