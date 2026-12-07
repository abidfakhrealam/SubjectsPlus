<?php
namespace SubjectsPlus\Control\ReadingList;

/**
 * Small HTTP client for the catalogue connectors (4.8.8): PHP streams, so it needs no extension; short time-outs, at
 * most 3 redirects, at most 4 MB per answer. Addresses come from Admin → Reading lists only (never from visitors).
 */
final class Http {
	public const MAX_BYTES = 4194304;

	/** @var array<int, array{0: string, 1: string, 2: int}> requests made in this run (method, address without secrets, status), for "Test connection" */
	public static array $log = array();

	/**
	 * @param array<string, string> $headers
	 * @return array{0: int, 1: string, 2: string} status (0 = no answer), body, content type
	 */
	public static function request( string $method, string $url, array $headers = array(), string $body = '', int $timeout = 6 ): array {
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return array( 0, '', '' );
		}
		$h = array( 'User-Agent: SubjectsPlus-ReadingLists', 'Connection: close' );
		foreach ( $headers as $k => $v ) {
			$h[] = $k . ': ' . str_replace( array( "\r", "\n" ), '', $v );
		}
		$ctx = stream_context_create( array(
			'http' => array(
				'method'           => $method,
				'header'           => implode( "\r\n", $h ),
				'content'          => $body,
				'timeout'          => $timeout,
				'ignore_errors'    => true,
				'follow_location'  => 1,
				'max_redirects'    => 3,
				'protocol_version' => 1.1,
			),
			'ssl'  => array( 'verify_peer' => true, 'verify_peer_name' => true ),
		) );
		$http_response_header = array();
		$data   = @file_get_contents( $url, false, $ctx, 0, self::MAX_BYTES );
		$lines  = function_exists( 'http_get_last_response_headers' ) ? ( http_get_last_response_headers() ?? array() ) : $http_response_header;
		$status = 0;
		$type   = '';
		foreach ( $lines as $line ) { // the last status line wins (after redirects)
			if ( preg_match( '#^HTTP/\S+\s+(\d{3})#', $line, $m ) ) {
				$status = (int) $m[1];
				$type   = '';
			} elseif ( stripos( $line, 'content-type:' ) === 0 ) {
				$type = strtolower( trim( substr( $line, 13 ) ) );
			}
		}
		self::$log[] = array( $method, preg_replace( '/([?&](apikey|client_secret|password)=)[^&]*/i', '$1…', $url ), $status );
		if ( count( self::$log ) > 50 ) {
			array_shift( self::$log );
		}

		return array( $status, is_string( $data ) ? $data : '', $type );
	}

	/** GET and decode JSON; null on any failure. */
	public static function json( string $url, array $headers = array(), int $timeout = 6, ?int &$status = null ): ?array {
		list( $status, $body ) = self::request( 'GET', $url, $headers + array( 'Accept' => 'application/json' ), '', $timeout );
		if ( $status < 200 || $status >= 300 ) {
			return null;
		}
		$j = json_decode( $body, true );

		return is_array( $j ) ? $j : null;
	}
}
