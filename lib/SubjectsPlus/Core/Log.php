<?php
namespace SubjectsPlus\Core;

/**
 * Structured application log: one JSON object per line, written to the PHP error log by default
 * or to $sp_log_file (outside the web root) when configured. Values whose key looks like a secret
 * (password, token, secret, key, cookie, authorization) are replaced by "[redacted]" before
 * anything is written, and long values are truncated.
 */
final class Log {
	private const SECRET = '/pass(word)?|pwd|secret|token|api[_-]?key|authorization|cookie|session|csrf|private|credential/i';

	public static function error( string $event, array $context = array() ): void {
		self::write( 'error', $event, $context );
	}

	public static function warning( string $event, array $context = array() ): void {
		self::write( 'warning', $event, $context );
	}

	public static function info( string $event, array $context = array() ): void {
		self::write( 'info', $event, $context );
	}

	/** Redact secrets recursively; exposed for tests. */
	public static function scrub( array $context ): array {
		$out = array();
		foreach ( $context as $k => $v ) {
			if ( is_string( $k ) && preg_match( self::SECRET, $k ) ) {
				$out[ $k ] = '[redacted]';
			} elseif ( is_array( $v ) ) {
				$out[ $k ] = self::scrub( $v );
			} elseif ( is_scalar( $v ) || $v === null ) {
				$s         = is_string( $v ) ? $v : $v;
				$out[ $k ] = is_string( $s ) && strlen( $s ) > 500 ? substr( $s, 0, 500 ) . '…' : $s;
			} else {
				$out[ $k ] = '(' . get_debug_type( $v ) . ')';
			}
		}

		return $out;
	}

	private static function write( string $level, string $event, array $context ): void {
		$line = json_encode( array(
			'ts'      => gmdate( 'c' ),
			'level'   => $level,
			'event'   => $event,
			'request' => PHP_SAPI === 'cli' ? 'cli' : substr( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) . ' ' . strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '?' ), 0, 200 ),
			'context' => self::scrub( $context ),
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		$file = $GLOBALS['sp_log_file'] ?? '';
		if ( is_string( $file ) && $file !== '' && ( is_writable( $file ) || ( ! file_exists( $file ) && is_writable( dirname( $file ) ) ) ) ) {
			@file_put_contents( $file, $line . "\n", FILE_APPEND | LOCK_EX );
		} else {
			error_log( 'SubjectsPlus ' . $line );
		}
	}
}
