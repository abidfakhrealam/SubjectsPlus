<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Control\ReadingList\Http;
use SubjectsPlus\Control\ReadingList\Koha;
use SubjectsPlus\Core\Settings;

/**
 * Citation helper (4.8.8): finds the details of a work by DOI (Crossref) or ISBN (your Koha catalogue when reading
 * lists are connected, then Open Library), or takes them as typed, and writes the reference in APA 7, MLA 9,
 * Chicago (author-date, 17th ed.), Harvard (Cite Them Right) and IEEE, with RIS and BibTeX for reference managers.
 *
 * A work is an array: type (article, book, chapter, web), title, authors (list of [family, given]), year,
 * container (journal or book title), volume, issue, pages, publisher, place, edition, doi, isbn, url, accessed
 * (Y-m-d). Outside services are asked from the server only, at fixed addresses (tests: $sp_crossref_api and
 * $sp_openlibrary_api in config.php), and answers are kept 30 days.
 */
final class Citation {
	public const STYLES = array( 'apa' => 'APA 7', 'mla' => 'MLA 9', 'chicago' => 'Chicago (author-date)', 'harvard' => 'Harvard', 'ieee' => 'IEEE' );
	public const TYPES  = array( 'article' => 'Journal article', 'book' => 'Book', 'chapter' => 'Book chapter', 'web' => 'Web page' );

	public static function enabled(): bool {
		return (bool) Settings::get( 'cite.enabled', true );
	}

	// ------------------------------------------------------------------ finding a work

	/** What the visitor typed: ['doi', '10.…'], ['isbn', '978…'] or ['', '']. */
	public static function identify( string $q ): array {
		$q = trim( $q );
		if ( preg_match( '#(?:doi\.org/|doi:\s*)?(10\.\d{4,9}/[^\s"<>]+)#i', $q, $m ) ) {
			return array( 'doi', rtrim( $m[1], '.,;' ) );
		}
		$digits = strtoupper( preg_replace( '/[^0-9Xx]/', '', $q ) ?? '' );
		if ( ( strlen( $digits ) === 13 && preg_match( '/^97[89]\d{10}$/', $digits ) ) || preg_match( '/^\d{9}[\dX]$/', $digits ) ) {
			return array( 'isbn', $digits );
		}

		return array( '', '' );
	}

	/** Look a DOI or ISBN up; null when nothing was found. */
	public static function lookup( string $q ): ?array {
		list( $kind, $id ) = self::identify( $q );
		if ( $kind === '' ) {
			return null;
		}
		$key    = 'cite.' . sha1( $kind . ':' . strtolower( $id ) );
		$cached = SystemState::get( $key );
		if ( is_array( $cached ) && (int) ( $cached['exp'] ?? 0 ) > time() ) {
			return $cached['work'] ?: null;
		}
		$work = $kind === 'doi' ? self::crossref( $id ) : self::isbn( $id );
		SystemState::set( $key, array( 'exp' => time() + ( $work ? 30 * 86400 : 3600 ), 'work' => $work ) );

		return $work;
	}

	private static function crossref( string $doi ): ?array {
		$base = rtrim( (string) ( $GLOBALS['sp_crossref_api'] ?? 'https://api.crossref.org' ), '/' );
		$mail = (string) ( $GLOBALS['administrator_email'] ?? '' );
		$j    = Http::json( $base . '/works/' . str_replace( '%2F', '/', rawurlencode( $doi ) ), array( 'User-Agent' => 'SubjectsPlus-CitationHelper' . ( $mail !== '' ? ' (mailto:' . $mail . ')' : '' ) ), 6 );
		$m    = is_array( $j['message'] ?? null ) ? $j['message'] : null;
		if ( ! $m || empty( $m['title'][0] ) ) {
			return null;
		}
		$authors = array();
		foreach ( (array) ( $m['author'] ?? $m['editor'] ?? array() ) as $a ) {
			if ( is_array( $a ) && ( ! empty( $a['family'] ) || ! empty( $a['name'] ) ) ) {
				$authors[] = array( (string) ( $a['family'] ?? $a['name'] ), (string) ( $a['given'] ?? '' ) );
			}
		}
		$date = $m['published-print']['date-parts'][0] ?? $m['published-online']['date-parts'][0] ?? $m['issued']['date-parts'][0] ?? array();
		$type = (string) ( $m['type'] ?? '' );

		return self::clean( array(
			'type'      => in_array( $type, array( 'book', 'monograph', 'edited-book', 'reference-book' ), true ) ? 'book' : ( in_array( $type, array( 'book-chapter', 'book-section', 'book-part' ), true ) ? 'chapter' : 'article' ),
			'title'     => (string) $m['title'][0] . ( ! empty( $m['subtitle'][0] ) ? ': ' . $m['subtitle'][0] : '' ),
			'authors'   => $authors,
			'year'      => isset( $date[0] ) ? (string) $date[0] : '',
			'container' => (string) ( $m['container-title'][0] ?? '' ),
			'volume'    => (string) ( $m['volume'] ?? '' ),
			'issue'     => (string) ( $m['issue'] ?? '' ),
			'pages'     => (string) ( $m['page'] ?? '' ),
			'publisher' => (string) ( $m['publisher'] ?? '' ),
			'place'     => (string) ( $m['publisher-location'] ?? '' ),
			'doi'       => (string) ( $m['DOI'] ?? $doi ),
			'isbn'      => (string) ( $m['ISBN'][0] ?? '' ),
		) );
	}

	private static function isbn( string $isbn ): ?array {
		// the library's own catalogue first, when reading lists are connected to Koha
		$koha = new Koha();
		if ( $koha->configured() ) {
			$id = $koha->findIsbn( $isbn );
			$b  = $id !== '' ? $koha->biblio( $id ) : null;
			if ( $b ) {
				$au = array();
				foreach ( preg_split( '/\s*;\s*/', $b['author'] ) ?: array() as $a ) {
					if ( $a !== '' ) {
						$p    = array_map( 'trim', explode( ',', $a, 2 ) );
						$au[] = array( $p[0], $p[1] ?? '' );
					}
				}

				return self::clean( array( 'type' => 'book', 'title' => $b['title'], 'authors' => $au, 'year' => $b['year'], 'isbn' => $isbn ) );
			}
		}
		$base = rtrim( (string) ( $GLOBALS['sp_openlibrary_api'] ?? 'https://openlibrary.org' ), '/' );
		$j    = Http::json( $base . '/api/books?' . http_build_query( array( 'bibkeys' => 'ISBN:' . $isbn, 'format' => 'json', 'jscmd' => 'data' ) ), array(), 6 );
		$b    = is_array( $j ) ? ( $j[ 'ISBN:' . $isbn ] ?? null ) : null;
		if ( ! is_array( $b ) || empty( $b['title'] ) ) {
			return null;
		}
		$authors = array();
		foreach ( (array) ( $b['authors'] ?? array() ) as $a ) {
			$n = trim( (string) ( $a['name'] ?? '' ) );
			if ( $n !== '' ) {
				$parts     = preg_split( '/\s+/', $n ) ?: array( $n );
				$family    = (string) array_pop( $parts );
				$authors[] = array( $family, implode( ' ', $parts ) );
			}
		}

		return self::clean( array(
			'type'      => 'book',
			'title'     => (string) $b['title'] . ( ! empty( $b['subtitle'] ) ? ': ' . $b['subtitle'] : '' ),
			'authors'   => $authors,
			'year'      => preg_match( '/\d{4}/', (string) ( $b['publish_date'] ?? '' ), $y ) ? $y[0] : '',
			'publisher' => (string) ( $b['publishers'][0]['name'] ?? '' ),
			'place'     => (string) ( $b['publish_places'][0]['name'] ?? '' ),
			'isbn'      => $isbn,
		) );
	}

	/** A work typed in the form (authors one per line, "Family, Given"). */
	public static function fromForm( array $in ): ?array {
		$authors = array();
		foreach ( preg_split( '/\r?\n|;/', (string) ( $in['authors'] ?? '' ) ) ?: array() as $line ) {
			$line = trim( $line );
			if ( $line === '' ) {
				continue;
			}
			if ( strpos( $line, ',' ) !== false ) {
				$p = array_map( 'trim', explode( ',', $line, 2 ) );
			} else { // "Given Family"
				$w = preg_split( '/\s+/', $line ) ?: array( $line );
				$p = array( (string) array_pop( $w ), implode( ' ', $w ) );
			}
			$authors[] = array( $p[0], $p[1] ?? '' );
		}
		$w = self::clean( array(
			'type' => (string) ( $in['type'] ?? 'article' ), 'title' => (string) ( $in['title'] ?? '' ), 'authors' => $authors,
			'year' => (string) ( $in['year'] ?? '' ), 'container' => (string) ( $in['container'] ?? '' ), 'volume' => (string) ( $in['volume'] ?? '' ),
			'issue' => (string) ( $in['issue'] ?? '' ), 'pages' => (string) ( $in['pages'] ?? '' ), 'publisher' => (string) ( $in['publisher'] ?? '' ),
			'place' => (string) ( $in['place'] ?? '' ), 'edition' => (string) ( $in['edition'] ?? '' ), 'doi' => (string) ( $in['doi'] ?? '' ),
			'url' => (string) ( $in['url'] ?? '' ), 'accessed' => (string) ( $in['accessed'] ?? '' ),
		) );

		return $w['title'] !== '' ? $w : null;
	}

	/** Every field present, plain text, sensible lengths. */
	public static function clean( array $w ): array {
		$t   = function ( $v, int $max = 300 ): string {
			$s = is_scalar( $v ) ? (string) $v : '';
			$s = strip_tags( html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

			return mb_substr( trim( preg_replace( '/\s+/u', ' ', $s ) ?? '' ), 0, $max );
		};
		$authors = array();
		foreach ( array_slice( (array) ( $w['authors'] ?? array() ), 0, 50 ) as $a ) {
			if ( is_array( $a ) && $t( $a[0] ?? '' ) !== '' ) {
				$authors[] = array( $t( $a[0], 100 ), $t( $a[1] ?? '', 100 ) );
			}
		}
		$url = $t( $w['url'] ?? '', 1000 );
		$doi = preg_replace( '#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', $t( $w['doi'] ?? '', 200 ) ) ?? '';
		$acc = $t( $w['accessed'] ?? '', 10 );

		return array(
			'type'      => isset( self::TYPES[ $w['type'] ?? '' ] ) ? $w['type'] : 'article',
			'title'     => $t( $w['title'] ?? '', 500 ),
			'authors'   => $authors,
			'year'      => preg_match( '/^\d{4}[a-z]?$/', $t( $w['year'] ?? '', 6 ) ) ? $t( $w['year'], 6 ) : '',
			'container' => $t( $w['container'] ?? '' ),
			'volume'    => $t( $w['volume'] ?? '', 20 ),
			'issue'     => $t( $w['issue'] ?? '', 20 ),
			'pages'     => str_replace( '-', '–', $t( $w['pages'] ?? '', 30 ) ),
			'publisher' => $t( $w['publisher'] ?? '', 200 ),
			'place'     => $t( $w['place'] ?? '', 100 ),
			'edition'   => $t( $w['edition'] ?? '', 20 ),
			'doi'       => preg_match( '#^10\.\d{4,9}/\S+$#', $doi ) ? $doi : '',
			'isbn'      => $t( $w['isbn'] ?? '', 20 ),
			'url'       => preg_match( '#^https?://[^\s"<>]+$#i', $url ) ? $url : '',
			'accessed'  => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $acc ) ? $acc : '',
		);
	}

	// ------------------------------------------------------------------ formatting

	/**
	 * All styles: style => [html, text]. The HTML is escaped here; only <i> is added.
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function formatAll( array $w ): array {
		$out = array();
		foreach ( array_keys( self::STYLES ) as $s ) {
			$html      = self::format( $s, $w );
			$out[ $s ] = array( $html, html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}

		return $out;
	}

	public static function format( string $style, array $w ): string {
		$e = fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
		$i = fn( string $s ): string => $s === '' ? '' : '<i>' . $e( $s ) . '</i>';
		$w = self::clean( $w );
		$link = $w['doi'] !== '' ? 'https://doi.org/' . $w['doi'] : $w['url'];
		$acc  = $w['accessed'] !== '' ? date( 'j F Y', (int) strtotime( $w['accessed'] ) ) : '';
		$dot  = fn( string $s ): string => $s === '' ? '' : ( preg_match( '/[.?!]$/u', $s ) ? $s : $s . '.' );
		$p    = array();
		switch ( $style ) {
			case 'apa':
				$p[] = $e( $dot( self::names( $w['authors'], 'apa' ) ) );
				$p[] = '(' . $e( $w['year'] !== '' ? $w['year'] : 'n.d.' ) . ').';
				if ( $w['type'] === 'article' ) {
					$p[] = $e( $dot( $w['title'] ) );
					$src = $i( $w['container'] ) . ( $w['volume'] !== '' ? ', ' . $i( $w['volume'] ) : '' ) . ( $w['issue'] !== '' ? '(' . $e( $w['issue'] ) . ')' : '' ) . ( $w['pages'] !== '' ? ', ' . $e( $w['pages'] ) : '' );
					$p[] = $src !== '' ? $src . '.' : '';
				} elseif ( $w['type'] === 'chapter' ) {
					$p[] = $e( $dot( $w['title'] ) );
					$p[] = 'In ' . $i( $w['container'] ) . ( $w['pages'] !== '' ? ' (pp. ' . $e( $w['pages'] ) . ')' : '' ) . '.';
					$p[] = $e( $dot( $w['publisher'] ) );
				} else {
					$p[] = $i( $w['title'] ) . ( $w['edition'] !== '' ? ' (' . $e( self::ordinal( $w['edition'] ) ) . ' ed.)' : '' ) . '.';
					$p[] = $e( $dot( $w['type'] === 'web' ? $w['container'] : $w['publisher'] ) );
				}
				$p[] = $e( $link );
				break;
			case 'mla':
				$p[] = $e( $dot( self::names( $w['authors'], 'mla' ) ) );
				if ( $w['type'] === 'book' ) {
					$p[] = $i( $w['title'] ) . '.';
					$p[] = $e( trim( ( $w['edition'] !== '' ? self::ordinal( $w['edition'] ) . ' ed., ' : '' ) . $w['publisher'] . ( $w['year'] !== '' ? ( $w['publisher'] !== '' ? ', ' : '' ) . $w['year'] : '' ) ) ) . '.';
				} else {
					$p[] = '“' . $e( $dot( $w['title'] ) ) . '”';
					$bits = array_filter( array( $w['container'] !== '' ? $i( $w['container'] ) : '', $w['volume'] !== '' ? 'vol. ' . $e( $w['volume'] ) : '',
						$w['issue'] !== '' ? 'no. ' . $e( $w['issue'] ) : '', $w['type'] === 'chapter' ? $e( $w['publisher'] ) : '', $e( $w['year'] ),
						$w['pages'] !== '' ? ( strpos( $w['pages'], '–' ) !== false ? 'pp. ' : 'p. ' ) . $e( $w['pages'] ) : '' ) );
					$p[] = $bits ? implode( ', ', $bits ) . '.' : '';
				}
				$p[] = $link !== '' ? $e( $w['doi'] !== '' ? $link : ( preg_replace( '#^https?://#', '', $link ) ?? $link ) ) . '.' : ''; // MLA 9: DOIs in full, other addresses without http(s)://
				if ( $w['type'] === 'web' && $acc !== '' ) {
					$p[] = 'Accessed ' . $e( $acc ) . '.';
				}
				break;
			case 'chicago':
				$p[] = $e( $dot( self::names( $w['authors'], 'chicago' ) ) );
				$p[] = $e( ( $w['year'] !== '' ? $w['year'] : 'n.d.' ) . '.' );
				if ( $w['type'] === 'article' ) {
					$p[] = '“' . $e( $dot( $w['title'] ) ) . '”';
					$p[] = $i( $w['container'] ) . ( $w['volume'] !== '' ? ' ' . $e( $w['volume'] ) : '' ) . ( $w['issue'] !== '' ? ' (' . $e( $w['issue'] ) . ')' : '' ) . ( $w['pages'] !== '' ? ': ' . $e( $w['pages'] ) : '' ) . '.';
				} elseif ( $w['type'] === 'chapter' ) {
					$p[] = '“' . $e( $dot( $w['title'] ) ) . '”';
					$p[] = 'In ' . $i( $w['container'] ) . ( $w['pages'] !== '' ? ', ' . $e( $w['pages'] ) : '' ) . '.';
					$p[] = $e( $dot( trim( $w['place'] . ( $w['place'] !== '' && $w['publisher'] !== '' ? ': ' : '' ) . $w['publisher'] ) ) );
				} else {
					$p[] = $i( $w['title'] ) . '.';
					$p[] = $e( $dot( trim( $w['place'] . ( $w['place'] !== '' && $w['publisher'] !== '' ? ': ' : '' ) . ( $w['type'] === 'web' ? $w['container'] : $w['publisher'] ) ) ) );
				}
				$p[] = $link !== '' ? $e( $link ) . '.' : '';
				break;
			case 'harvard':
				$p[] = $e( self::names( $w['authors'], 'harvard' ) ) . ' (' . $e( $w['year'] !== '' ? $w['year'] : 'no date' ) . ')';
				if ( $w['type'] === 'article' ) {
					$p[] = '‘' . $e( $w['title'] ) . '’,';
					$p[] = $i( $w['container'] ) . ( $w['volume'] !== '' ? ', ' . $e( $w['volume'] ) : '' ) . ( $w['issue'] !== '' ? '(' . $e( $w['issue'] ) . ')' : '' ) . ( $w['pages'] !== '' ? ', pp. ' . $e( $w['pages'] ) : '' ) . '.';
				} elseif ( $w['type'] === 'chapter' ) {
					$p[] = '‘' . $e( $w['title'] ) . '’, in';
					$p[] = $i( $w['container'] ) . '.';
					$p[] = $e( $dot( trim( $w['place'] . ( $w['place'] !== '' && $w['publisher'] !== '' ? ': ' : '' ) . $w['publisher'] ) ) ) . ( $w['pages'] !== '' ? ' pp. ' . $e( $w['pages'] ) . '.' : '' );
				} else {
					$p[] = $i( $w['title'] ) . '.' . ( $w['edition'] !== '' ? ' ' . $e( self::ordinal( $w['edition'] ) ) . ' edn.' : '' );
					$p[] = $e( $dot( trim( $w['place'] . ( $w['place'] !== '' && $w['publisher'] !== '' ? ': ' : '' ) . ( $w['type'] === 'web' ? $w['container'] : $w['publisher'] ) ) ) );
				}
				if ( $link !== '' ) {
					$p[] = 'Available at: ' . $e( $link ) . ( $acc !== '' ? ' (Accessed: ' . $e( $acc ) . ')' : '' ) . '.';
				}
				break;
			case 'ieee':
				$p[] = $e( self::names( $w['authors'], 'ieee' ) ) . ',';
				if ( $w['type'] === 'book' ) {
					$p[] = $i( $w['title'] ) . ( $w['edition'] !== '' ? ', ' . $e( self::ordinal( $w['edition'] ) ) . ' ed' : '' ) . '.';
					$p[] = $e( trim( $w['place'] . ( $w['place'] !== '' ? ': ' : '' ) . $w['publisher'] . ( $w['year'] !== '' ? ', ' . $w['year'] : '' ), ' ,' ) ) . '.';
				} else {
					$p[] = '“' . $e( $w['title'] ) . ',”';
					$bits = array_filter( array( ( $w['type'] === 'chapter' ? 'in ' : '' ) . $i( $w['container'] ), $w['volume'] !== '' ? 'vol. ' . $e( $w['volume'] ) : '',
						$w['issue'] !== '' ? 'no. ' . $e( $w['issue'] ) : '', $w['pages'] !== '' ? 'pp. ' . $e( $w['pages'] ) : '', $e( $w['year'] ) ), fn( $b ) => $b !== '' && $b !== 'in ' );
					$p[] = implode( ', ', $bits ) . ( $w['doi'] !== '' ? ', doi: ' . $e( $w['doi'] ) : '' ) . '.';
				}
				if ( $w['doi'] === '' && $w['url'] !== '' ) {
					$p[] = '[Online]. Available: ' . $e( $w['url'] );
				}
				break;
		}

		return trim( preg_replace( '/\s{2,}/', ' ', implode( ' ', array_filter( $p, fn( $x ) => $x !== '' && $x !== '.' ) ) ) ?? '' );
	}

	/** Authors written the way a style wants them. */
	public static function names( array $a, string $style ): string {
		$init = function ( string $given, bool $dots = true ): string {
			$out = array();
			foreach ( preg_split( '/[\s.]+/u', trim( $given ) ) ?: array() as $g ) {
				if ( $g === '' ) {
					continue;
				}
				$out[] = implode( '-', array_map( fn( $h ) => mb_substr( $h, 0, 1 ) . ( $dots ? '.' : '' ), explode( '-', $g ) ) );
			}

			return implode( $dots ? ' ' : '', $out );
		};
		$n = count( $a );
		if ( $n === 0 ) {
			return '';
		}
		switch ( $style ) {
			case 'apa':
				$l = array_map( fn( $x ) => $x[0] . ( $x[1] !== '' ? ', ' . $init( $x[1] ) : '' ), $a );
				if ( $n > 20 ) {
					return implode( ', ', array_slice( $l, 0, 19 ) ) . ', … ' . end( $l );
				}

				return $n === 1 ? $l[0] : implode( ', ', array_slice( $l, 0, -1 ) ) . ', & ' . end( $l );
			case 'mla':
				$first = $a[0][0] . ( $a[0][1] !== '' ? ', ' . $a[0][1] : '' );
				if ( $n === 1 ) {
					return $first;
				}

				return $n === 2 ? $first . ', and ' . trim( $a[1][1] . ' ' . $a[1][0] ) : $first . ', et al';
			case 'chicago':
				$first = $a[0][0] . ( $a[0][1] !== '' ? ', ' . $a[0][1] : '' );
				$rest  = array_map( fn( $x ) => trim( $x[1] . ' ' . $x[0] ), array_slice( $a, 1, $n > 10 ? 6 : 9 ) );
				if ( $n > 10 ) {
					return $first . ', ' . implode( ', ', $rest ) . ', et al';
				}

				return $n === 1 ? $first : $first . ', ' . ( $n > 2 ? implode( ', ', array_slice( $rest, 0, -1 ) ) . ', ' : '' ) . 'and ' . end( $rest );
			case 'harvard':
				$l = array_map( fn( $x ) => $x[0] . ( $x[1] !== '' ? ', ' . $init( $x[1] ) : '' ), $a );
				if ( $n >= 4 ) {
					return $l[0] . ' et al.';
				}

				return $n === 1 ? $l[0] : implode( ', ', array_slice( $l, 0, -1 ) ) . ' and ' . end( $l );
			case 'ieee':
				$l = array_map( fn( $x ) => trim( $init( $x[1] ) . ' ' . $x[0] ), $a );
				if ( $n > 6 ) {
					return $l[0] . ' et al.';
				}

				return $n === 1 ? $l[0] : ( $n === 2 ? $l[0] . ' and ' . $l[1] : implode( ', ', array_slice( $l, 0, -1 ) ) . ', and ' . end( $l ) );
		}

		return '';
	}

	private static function ordinal( string $ed ): string {
		if ( ! ctype_digit( $ed ) ) {
			return $ed;
		}
		$n = (int) $ed;
		$s = ( $n % 100 >= 11 && $n % 100 <= 13 ) ? 'th' : ( array( 'th', 'st', 'nd', 'rd' )[ $n % 10 ] ?? 'th' );

		return $n . $s;
	}

	// ------------------------------------------------------------------ export

	public static function ris( array $w ): string {
		$w   = self::clean( $w );
		$ty  = array( 'article' => 'JOUR', 'book' => 'BOOK', 'chapter' => 'CHAP', 'web' => 'ELEC' )[ $w['type'] ];
		$out = array( 'TY  - ' . $ty );
		foreach ( $w['authors'] as $a ) {
			$out[] = 'AU  - ' . $a[0] . ( $a[1] !== '' ? ', ' . $a[1] : '' );
		}
		$map = array( 'title' => 'TI', 'container' => $w['type'] === 'chapter' ? 'BT' : 'T2', 'year' => 'PY', 'volume' => 'VL', 'issue' => 'IS', 'publisher' => 'PB', 'place' => 'CY',
			'edition' => 'ET', 'doi' => 'DO', 'isbn' => 'SN', 'url' => 'UR' );
		foreach ( $map as $k => $tag ) {
			if ( $w[ $k ] !== '' ) {
				$out[] = $tag . '  - ' . $w[ $k ];
			}
		}
		if ( $w['pages'] !== '' ) {
			$pp    = explode( '–', $w['pages'], 2 );
			$out[] = 'SP  - ' . $pp[0];
			if ( isset( $pp[1] ) ) {
				$out[] = 'EP  - ' . $pp[1];
			}
		}
		$out[] = 'ER  - ';

		return implode( "\r\n", $out ) . "\r\n";
	}

	public static function bibtex( array $w ): string {
		$w    = self::clean( $w );
		$type = array( 'article' => 'article', 'book' => 'book', 'chapter' => 'incollection', 'web' => 'misc' )[ $w['type'] ];
		$key  = preg_replace( '/[^A-Za-z]/', '', (string) ( $w['authors'][0][0] ?? 'ref' ) ) . ( $w['year'] !== '' ? $w['year'] : 'nd' );
		$esc  = fn( string $s ): string => str_replace( array( '\\', '{', '}', '&', '%', '$', '#', '_' ), array( '\\textbackslash{}', '\\{', '\\}', '\\&', '\\%', '\\$', '\\#', '\\_' ), $s );
		$f    = array(
			'author'    => implode( ' and ', array_map( fn( $a ) => $a[0] . ( $a[1] !== '' ? ', ' . $a[1] : '' ), $w['authors'] ) ),
			'title'     => $w['title'],
			$w['type'] === 'chapter' ? 'booktitle' : 'journal' => $w['type'] === 'article' || $w['type'] === 'chapter' ? $w['container'] : '',
			'year'      => $w['year'], 'volume' => $w['volume'], 'number' => $w['issue'], 'pages' => str_replace( '–', '--', $w['pages'] ),
			'publisher' => $w['publisher'], 'address' => $w['place'], 'edition' => $w['edition'], 'doi' => $w['doi'], 'isbn' => $w['isbn'], 'url' => $w['url'],
		);
		$lines = array();
		foreach ( $f as $k => $v ) {
			if ( $v !== '' ) {
				$lines[] = '  ' . $k . ' = {' . ( $k === 'url' || $k === 'doi' ? $v : $esc( $v ) ) . '}';
			}
		}

		return '@' . $type . '{' . ( $key !== '' ? $key : 'ref' ) . ",\n" . implode( ",\n", $lines ) . "\n}\n";
	}
}
