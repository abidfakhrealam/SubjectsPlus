<?php
namespace SubjectsPlus\Control\ReadingList;

use SubjectsPlus\Control\FormGuard;
use SubjectsPlus\Control\SystemState;
use SubjectsPlus\Core\Settings;

/**
 * Koha REST API (4.8.8): titles by record number (biblionumber) or ISBN, and how many copies can be borrowed.
 *
 * Koha's public API is often switched off (RESTPublicAPI); then sign in with an API client (system preference
 * RESTOAuth2ClientCredentials, a staff user with the "catalogue" permission, Patrons → More → Manage API keys) or
 * with that user's name and password (RESTBasicAuth). The access token is kept, encrypted, until it expires.
 */
final class Koha {
	private string $base;
	private string $opac;
	private string $auth;
	private string $user;
	private string $secret;

	public function __construct( ?array $s = null ) {
		$s            = $s ?? Settings::all();
		$this->base   = rtrim( (string) ( $s['readinglists.koha_url'] ?? '' ), '/' );
		$opac         = rtrim( (string) ( $s['readinglists.koha_opac_url'] ?? '' ), '/' );
		$this->opac   = $opac !== '' ? $opac : $this->base;
		$this->auth   = (string) ( $s['readinglists.koha_auth'] ?? 'oauth' );
		$this->user   = (string) ( $s['readinglists.koha_user'] ?? '' );
		$this->secret = FormGuard::decryptSecret( (string) ( $s['readinglists.koha_secret'] ?? '' ) );
	}

	public function configured(): bool {
		return (bool) preg_match( '#^https?://#i', $this->base ) && ( $this->auth === 'public' || ( $this->user !== '' && $this->secret !== '' ) );
	}

	/** Address of a title in the OPAC (record number, else an ISBN search). */
	public function link( string $recordId, string $isbn = '' ): string {
		if ( $this->opac === '' ) {
			return '';
		}
		if ( ctype_digit( $recordId ) ) {
			return $this->opac . '/cgi-bin/koha/opac-detail.pl?biblionumber=' . $recordId;
		}

		return $isbn !== '' ? $this->opac . '/cgi-bin/koha/opac-search.pl?idx=nb&q=' . rawurlencode( $isbn ) : '';
	}

	/** @return array<string, string> */
	private function headers( bool $retry = false ): array {
		if ( $this->auth === 'basic' ) {
			return array( 'Authorization' => 'Basic ' . base64_encode( $this->user . ':' . $this->secret ) );
		}
		if ( $this->auth !== 'oauth' ) {
			return array();
		}
		$key    = 'readinglists.koha_token';
		$cached = $retry ? null : SystemState::get( $key );
		if ( is_array( $cached ) && (int) ( $cached['exp'] ?? 0 ) > time() + 30 && ( $cached['for'] ?? '' ) === hash( 'sha256', $this->base . '|' . $this->user ) ) {
			$tok = FormGuard::decryptSecret( (string) ( $cached['t'] ?? '' ) );
			if ( $tok !== '' ) {
				return array( 'Authorization' => 'Bearer ' . $tok );
			}
		}
		list( $st, $body ) = Http::request( 'POST', $this->base . '/api/v1/oauth/token', array( 'Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json' ),
			http_build_query( array( 'grant_type' => 'client_credentials', 'client_id' => $this->user, 'client_secret' => $this->secret ) ) );
		$j = $st === 200 ? json_decode( $body, true ) : null;
		if ( ! is_array( $j ) || empty( $j['access_token'] ) ) {
			return array();
		}
		SystemState::set( $key, array( 't' => FormGuard::encryptSecret( (string) $j['access_token'] ), 'exp' => time() + max( 60, (int) ( $j['expires_in'] ?? 3600 ) ),
			'for' => hash( 'sha256', $this->base . '|' . $this->user ) ) );

		return array( 'Authorization' => 'Bearer ' . $j['access_token'] );
	}

	private function api( string $path, ?int &$status = null, string $accept = 'application/json' ): ?array {
		$pub = $this->auth === 'public' ? '/public' : '';
		$url = $this->base . '/api/v1' . $pub . $path;
		$h   = $this->headers();
		if ( $this->auth === 'oauth' && ! $h ) {
			$status = 401;

			return null;
		}
		$j = Http::json( $url, $h + array( 'Accept' => $accept ), 6, $status );
		if ( $status === 401 && $this->auth === 'oauth' ) { // token revoked early: one new one
			$h = $this->headers( true );
			$j = $h ? Http::json( $url, $h + array( 'Accept' => $accept ), 6, $status ) : null;
		}

		return $j;
	}

	/**
	 * Title, author, year and ISBN of a record number, or null.
	 * @return array{title: string, author: string, year: string, isbn: string, record_id: string}|null
	 */
	public function biblio( string $id ): ?array {
		if ( ! ctype_digit( $id ) || ! $this->configured() ) {
			return null;
		}
		$st = 0;
		$j  = $this->auth === 'public' ? null : $this->api( '/biblios/' . $id, $st );
		if ( is_array( $j ) && isset( $j['title'] ) ) {
			$title = trim( (string) $j['title'] . ( ! empty( $j['subtitle'] ) ? ': ' . $j['subtitle'] : '' ), " /:;" );

			return array( 'title' => $title, 'author' => rtrim( trim( (string) ( $j['author'] ?? '' ) ), ' ,' ),
				'year' => (string) ( $j['copyright_date'] ?? $j['publication_year'] ?? '' ), 'isbn' => self::firstIsbn( (string) ( $j['isbn'] ?? '' ) ), 'record_id' => $id );
		}
		// the public API (and Koha before 22.05) gives the record as MARC only
		$m = $this->api( '/biblios/' . $id, $st, 'application/marc-in-json' );

		return is_array( $m ) ? self::fromMarc( $m, $id ) : null;
	}

	/** Record number of an ISBN (staff API only; empty when not found). */
	public function findIsbn( string $isbn ): string {
		if ( $isbn === '' || $this->auth === 'public' || ! $this->configured() ) {
			return '';
		}
		$q = json_encode( array( 'isbn' => array( '-like' => '%' . $isbn . '%' ) ) );
		$j = $this->api( '/biblios?_per_page=1&q=' . rawurlencode( (string) $q ) );

		return is_array( $j ) && isset( $j[0]['biblio_id'] ) ? (string) (int) $j[0]['biblio_id'] : '';
	}

	/**
	 * How many copies can be borrowed now.
	 * @return array{0: string, 1: string}|null [status, text] (status: available, out, library, none) or null when Koha did not answer
	 */
	public function availability( string $id ): ?array {
		if ( ! ctype_digit( $id ) || ! $this->configured() ) {
			return null;
		}
		$st    = 0;
		$items = $this->api( '/biblios/' . $id . '/items?_per_page=100', $st );
		if ( $st === 404 ) {
			return array( 'none', self::t( 'Not in the catalogue' ) );
		}
		if ( ! is_array( $items ) ) {
			return null;
		}

		return self::summarise( $items );
	}

	/**
	 * Copies → [status, text]: available ("2 of 3 available · call number"), out (all on loan), library (only copies
	 * that cannot be borrowed), none. Withdrawn and lost copies are not counted.
	 * @param array<int, mixed> $items
	 * @return array{0: string, 1: string}
	 */
	public static function summarise( array $items ): array {
		$total = 0;
		$avail = 0;
		$onLoan = 0;
		$shelf = '';
		$ref   = '';
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) || ! empty( $it['withdrawn'] ) || ! empty( $it['lost_status'] ) ) {
				continue;
			}
			$total++;
			if ( ! empty( $it['checked_out_date'] ) || ! empty( $it['onloan'] ) ) {
				$onLoan++;
			} elseif ( (int) ( $it['effective_not_for_loan_status'] ?? $it['not_for_loan_status'] ?? 0 ) !== 0 ) {
				$ref = $ref !== '' ? $ref : trim( (string) ( $it['callnumber'] ?? '' ) );
			} else {
				$avail++;
				$shelf = $shelf !== '' ? $shelf : trim( (string) ( $it['callnumber'] ?? '' ) );
			}
		}
		if ( $total === 0 ) {
			return array( 'none', self::t( 'No copies in the library' ) );
		}
		if ( $avail > 0 ) {
			return array( 'available', sprintf( self::t( '%1$d of %2$d available' ), $avail, $total ) . ( $shelf !== '' ? ' · ' . $shelf : '' ) );
		}
		if ( $onLoan === 0 ) {
			return array( 'library', self::t( 'Library use only' ) . ( $ref !== '' ? ' · ' . $ref : '' ) );
		}

		return array( 'out', sprintf( self::t( 'None available · %d on loan' ), $onLoan ) );
	}

	/** Connection check for Admin → Reading lists: [ok, message]. */
	public function test( string $id = '' ): array {
		if ( ! $this->configured() ) {
			return array( false, 'Enter the Koha address and, unless the public API is on, the client ID and secret.' );
		}
		if ( $this->auth === 'oauth' && ! $this->headers( true ) ) {
			return array( false, 'Koha refused the client ID and secret (or RESTOAuth2ClientCredentials is off).' );
		}
		$st = 0;
		$this->api( '/biblios/' . ( ctype_digit( $id ) ? $id : '1' ) . '/items?_per_page=1', $st );
		if ( $st === 200 || $st === 404 ) {
			return array( true, 'Connected to Koha.' );
		}
		if ( $st === 403 ) {
			return array( false, 'Koha answered 403: ' . ( $this->auth === 'public' ? 'the public API is switched off (RESTPublicAPI); use an API client.' : 'the user needs the "catalogue" permission.' ) );
		}

		return array( false, $st ? "Koha answered HTTP $st." : 'Koha could not be reached.' );
	}

	/** marc-in-json → title, author, year, ISBN. */
	public static function fromMarc( array $m, string $id ): ?array {
		$get = function ( string $tag, string $code ) use ( $m ): string {
			foreach ( (array) ( $m['fields'] ?? array() ) as $f ) {
				if ( is_array( $f ) && isset( $f[ $tag ]['subfields'] ) ) {
					foreach ( (array) $f[ $tag ]['subfields'] as $sf ) {
						if ( is_array( $sf ) && isset( $sf[ $code ] ) ) {
							return trim( (string) $sf[ $code ], " /:;,." );
						}
					}
				}
			}

			return '';
		};
		$title = $get( '245', 'a' );
		if ( $title === '' ) {
			return null;
		}
		$sub  = $get( '245', 'b' );
		$year = $get( '264', 'c' ) !== '' ? $get( '264', 'c' ) : $get( '260', 'c' );

		$author = $get( '100', 'a' ) !== '' ? $get( '100', 'a' ) : $get( '110', 'a' );

		return array( 'title' => $title . ( $sub !== '' ? ': ' . $sub : '' ), 'author' => preg_match( '/\b[A-Z]$/', $author ) ? $author . '.' : $author,
			'year' => preg_match( '/\d{4}/', $year, $y ) ? $y[0] : '', 'isbn' => self::firstIsbn( $get( '020', 'a' ) ), 'record_id' => $id );
	}

	public static function firstIsbn( string $s ): string {
		return preg_match( '/\b(97[89][\d-]{10,14}|\d{9}[\dXx])\b/', $s, $m ) ? strtoupper( str_replace( '-', '', $m[1] ) ) : '';
	}

	private static function t( string $s ): string {
		return function_exists( 'sp__' ) ? sp__( $s ) : $s;
	}
}
