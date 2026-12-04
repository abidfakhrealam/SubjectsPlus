<?php
namespace SubjectsPlus\Control\ReadingList;

use SubjectsPlus\Control\FormGuard;
use SubjectsPlus\Core\Settings;

/**
 * Ex Libris Alma / Leganto (4.8.8): imports a course's reading lists (Courses API) and asks Alma for the availability
 * of many titles at once (Bibs API with expand=p_avail,e_avail). The API key needs read access to Courses and Bibs.
 */
final class Alma {
	public const HOSTS = array(
		'na'  => 'https://api-na.hosted.exlibrisgroup.com',
		'eu'  => 'https://api-eu.hosted.exlibrisgroup.com',
		'ap'  => 'https://api-ap.hosted.exlibrisgroup.com',
		'aps' => 'https://api-aps.hosted.exlibrisgroup.com',
		'ca'  => 'https://api-ca.hosted.exlibrisgroup.com',
		'cn'  => 'https://api-cn.hosted.exlibrisgroup.com.cn',
	);

	/** Test installations only: $sp_alma_api_host in config.php replaces the regional address. */
	private string $host;
	private string $key;
	private string $linkTpl;

	public function __construct( ?array $s = null ) {
		$s             = $s ?? Settings::all();
		$override      = (string) ( $GLOBALS['sp_alma_api_host'] ?? '' );
		$this->host    = $override !== '' ? rtrim( $override, '/' ) : ( self::HOSTS[ (string) ( $s['readinglists.alma_region'] ?? 'ap' ) ] ?? self::HOSTS['ap'] );
		$this->key     = FormGuard::decryptSecret( (string) ( $s['readinglists.alma_key'] ?? '' ) );
		$this->linkTpl = (string) ( $s['readinglists.alma_link'] ?? '' );
	}

	public function configured(): bool {
		return $this->key !== '';
	}

	public function link( string $mmsId ): string {
		return $this->linkTpl !== '' && preg_match( '/^\d{6,25}$/', $mmsId ) ? str_replace( '{mms_id}', $mmsId, $this->linkTpl ) : '';
	}

	private function get( string $path, array $query = array(), ?int &$status = null ): ?array {
		$query += array( 'format' => 'json' );

		return Http::json( $this->host . '/almaws/v1' . $path . '?' . http_build_query( $query ), array( 'Authorization' => 'apikey ' . $this->key ), 8, $status );
	}

	/**
	 * Courses whose code matches (at most 10).
	 * @return array<int, array{id: string, code: string, name: string, instructor: string, term: string}>
	 */
	public function courses( string $code ): array {
		if ( ! $this->configured() || trim( $code ) === '' ) {
			return array();
		}
		$j   = $this->get( '/courses', array( 'q' => 'code~' . trim( $code ), 'limit' => 10 ) );
		$out = array();
		foreach ( (array) ( $j['course'] ?? array() ) as $c ) {
			if ( ! is_array( $c ) || empty( $c['id'] ) ) {
				continue;
			}
			$names = array();
			foreach ( (array) ( $c['instructor'] ?? array() ) as $i ) {
				$names[] = trim( ( $i['first_name'] ?? '' ) . ' ' . ( $i['last_name'] ?? '' ) );
			}
			$terms = array();
			foreach ( (array) ( $c['term'] ?? array() ) as $t ) {
				$terms[] = (string) ( is_array( $t ) ? ( $t['desc'] ?? $t['value'] ?? '' ) : $t );
			}
			$out[] = array( 'id' => (string) $c['id'], 'code' => (string) ( $c['code'] ?? '' ), 'name' => (string) ( $c['name'] ?? '' ),
				'instructor' => implode( ', ', array_filter( $names ) ), 'term' => implode( ', ', array_filter( $terms ) ) );
		}

		return $out;
	}

	/**
	 * All citations of a course's reading lists, in order; each list name becomes a section when there are several.
	 * @return array<int, array<string, mixed>>|null null when Alma did not answer
	 */
	public function citations( string $courseId ): ?array {
		if ( ! $this->configured() || ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $courseId ) ) {
			return null;
		}
		$lists = $this->get( '/courses/' . $courseId . '/reading-lists' );
		if ( ! is_array( $lists ) ) {
			return null;
		}
		$rls   = (array) ( $lists['reading_list'] ?? array() );
		$items = array();
		foreach ( $rls as $rl ) {
			if ( ! is_array( $rl ) || empty( $rl['id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', (string) $rl['id'] ) ) {
				continue;
			}
			$j = $this->get( '/courses/' . $courseId . '/reading-lists/' . $rl['id'] . '/citations', array( 'limit' => 100 ) );
			foreach ( (array) ( $j['citation'] ?? array() ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$m       = (array) ( $c['metadata'] ?? array() );
				$title   = trim( (string) ( $m['title'] ?? '' ) );
				$article = trim( (string) ( $m['article_title'] ?? $m['chapter_title'] ?? '' ) );
				if ( $article !== '' ) {
					$title = $article . ( $title !== '' ? ' (' . $title . ')' : ( ! empty( $m['journal_title'] ) ? ' (' . $m['journal_title'] . ')' : '' ) );
				}
				if ( $title === '' ) {
					continue;
				}
				$section = (string) ( $c['section_info']['name'] ?? '' );
				if ( $section === '' && count( $rls ) > 1 ) {
					$section = (string) ( $rl['name'] ?? '' );
				}
				$url = (string) ( $m['source'] ?? $m['url'] ?? '' );
				$items[] = array(
					'section'   => $section,
					'title'     => $title,
					'author'    => (string) ( $m['author'] ?? '' ),
					'year'      => preg_match( '/\d{4}/', (string) ( $m['publication_date'] ?? $m['year'] ?? '' ), $y ) ? $y[0] : '',
					'isbn'      => Koha::firstIsbn( (string) ( $m['isbn'] ?? '' ) ),
					'record_id' => preg_match( '/^\d{6,25}$/', (string) ( $m['mms_id'] ?? '' ) ) ? (string) $m['mms_id'] : '',
					'url'       => preg_match( '#^https?://#i', $url ) ? $url : '',
					'note'      => (string) ( $c['public_note'] ?? '' ),
					'required'  => stripos( (string) ( $c['secondary_type']['value'] ?? $c['citation_tags'][0]['value']['value'] ?? '' ), 'ESSENTIAL' ) !== false,
				);
			}
		}

		return $items;
	}

	/**
	 * Availability of many titles: MMS ID → [status, text]; titles Alma did not answer for are missing.
	 * @param string[] $mmsIds
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function availability( array $mmsIds ): array {
		$ids = array_values( array_unique( array_filter( $mmsIds, fn( $m ) => (bool) preg_match( '/^\d{6,25}$/', (string) $m ) ) ) );
		if ( ! $ids || ! $this->configured() ) {
			return array();
		}
		$out = array();
		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			$j = $this->get( '/bibs', array( 'mms_id' => implode( ',', $chunk ), 'view' => 'full', 'expand' => 'p_avail,e_avail' ) );
			foreach ( (array) ( $j['bib'] ?? array() ) as $b ) {
				if ( is_array( $b ) && isset( $b['mms_id'] ) ) {
					$out[ (string) $b['mms_id'] ] = self::fromRecord( (string) ( $b['anies'][0] ?? '' ) );
				}
			}
		}

		return $out;
	}

	/** AVA (print) and AVE (online) fields of an Alma MARC record → [status, text]. */
	public static function fromRecord( string $xml ): array {
		$t = fn( $s ) => function_exists( 'sp__' ) ? sp__( $s ) : $s;
		if ( $xml === '' ) {
			return array( 'none', $t( 'No copies in the library' ) );
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		if ( ! $doc ) {
			return array( 'none', $t( 'No copies in the library' ) );
		}
		$total = 0;
		$free  = 0;
		$shelf = '';
		$online = false;
		foreach ( $doc->xpath( '//datafield[@tag="AVA"]' ) ?: array() as $f ) {
			$sf = array();
			foreach ( $f->subfield as $s ) {
				$sf[ (string) $s['code'] ] = (string) $s;
			}
			$n    = (int) ( $sf['f'] ?? 0 );
			$busy = (int) ( $sf['g'] ?? 0 );
			if ( $n === 0 && ( $sf['e'] ?? '' ) === 'available' ) {
				$n = 1;
			}
			$total += $n;
			$free  += max( 0, $n - $busy );
			if ( $shelf === '' && ( $sf['e'] ?? '' ) === 'available' ) {
				$shelf = trim( ( $sf['q'] ?? '' ) . ' ' . ( $sf['d'] ?? '' ) );
			}
		}
		foreach ( $doc->xpath( '//datafield[@tag="AVE"]' ) ?: array() as $f ) {
			foreach ( $f->subfield as $s ) {
				if ( (string) $s['code'] === 'e' && strcasecmp( (string) $s, 'Available' ) === 0 ) {
					$online = true;
				}
			}
		}
		if ( $free > 0 ) {
			return array( 'available', sprintf( $t( '%1$d of %2$d available' ), $free, $total ) . ( $shelf !== '' ? ' · ' . $shelf : '' ) );
		}
		if ( $online ) {
			return array( 'online', $t( 'Available online' ) );
		}

		return $total > 0 ? array( 'out', sprintf( $t( 'None available · %d on loan' ), $total ) ) : array( 'none', $t( 'No copies in the library' ) );
	}

	/** Connection check for Admin → Reading lists. */
	public function test(): array {
		if ( ! $this->configured() ) {
			return array( false, 'Enter the Alma API key.' );
		}
		$st = 0;
		$this->get( '/courses', array( 'limit' => 1 ), $st );
		if ( $st === 200 ) {
			return array( true, 'Connected to Alma.' );
		}

		return array( false, $st === 400 || $st === 401 || $st === 403 ? 'Alma refused the API key (it needs Courses and Bibs read access, and the right region).' : ( $st ? "Alma answered HTTP $st." : 'Alma could not be reached.' ) );
	}
}
