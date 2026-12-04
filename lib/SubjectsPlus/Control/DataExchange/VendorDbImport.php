<?php
namespace SubjectsPlus\Control\DataExchange;

use SubjectsPlus\Control\Spreadsheet;

/**
 * Bulk import of databases from vendor files (4.8.8). Turns the database lists that platforms and other systems
 * export into rows for RecordsExchange, so the normal check (preview) and import of records is used, matching
 * existing records by link.
 *
 * Recognised: LibGuides / LibApps A–Z exports (Name, URL, Description, Vendor, Subjects, Alt Names…), EBSCOadmin,
 * ProQuest, Gale and OCLC database lists, Alma electronic collection exports, any CSV / Excel file with a title
 * and a link column, and MARC records of databases (.mrc, MARCXML .xml: 245, 246, 856 $u, 520, 650, 260/264 $b, 710).
 */
class VendorDbImport {

	public static function columns() {
		return array(
			'title'       => array( 'Name', 'Database Name', 'Database', 'Title', 'Resource Name', 'Collection Name', 'Electronic Collection', 'Public Name', 'Product Name', 'Product' ),
			'url'         => array( 'URL', 'Link', 'Database URL', 'Access URL', 'Permalink', 'Direct URL', 'Persistent Link', 'Title URL', 'Url (proxied)', 'Public Access URL', 'Proxy URL' ),
			'description' => array( 'Description', 'Short Description', 'Database Description', 'Abstract', 'Public Note', 'Summary', 'Scope' ),
			'vendor'      => array( 'Vendor', 'Provider', 'Platform', 'Publisher', 'Interface', 'Vendor Name', 'Provider Name' ),
			'subjects'    => array( 'Subjects', 'Subject', 'Subject Areas', 'Categories', 'Disciplines' ),
			'alternate'   => array( 'Alt Names', 'Alternate Names', 'Alternate Title', 'Also known as', 'Keywords', 'Database Code', 'Short Name' ),
			'types'       => array( 'Types', 'Type', 'Content Type', 'Resource Type' ),
		);
	}

	/** MARC (ISO 2709 or MARCXML) → rows with a header (same layout as a spreadsheet), or null when it is not MARC. */
	public static function readMarc( string $path ): ?array {
		$raw = (string) file_get_contents( $path, false, null, 0, 50 * 1024 * 1024 );
		$recs = array();
		if ( preg_match( '/^\s*(<\?xml|<(marc:)?(collection|record))/i', $raw ) ) {
			$prev = libxml_use_internal_errors( true );
			$doc  = simplexml_load_string( $raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT );
			libxml_use_internal_errors( $prev );
			if ( ! $doc ) {
				return null;
			}
			// with or without the MARC21 namespace
			foreach ( $doc->xpath( '//*[local-name()="record"]' ) ?: array() as $r ) {
				$f = array();
				foreach ( $r->xpath( './*[local-name()="datafield"]' ) ?: array() as $df ) {
					$sub = array();
					foreach ( $df->xpath( './*[local-name()="subfield"]' ) ?: array() as $sf ) {
						$sub[] = array( (string) $sf['code'], (string) $sf );
					}
					$f[ (string) $df['tag'] ][] = $sub;
				}
				$recs[] = $f;
			}
		} elseif ( preg_match( '/^\d{5}[a-z ]{3}a/', $raw ) || strpos( $raw, "\x1D" ) !== false ) {
			foreach ( explode( "\x1D", $raw ) as $rec ) {
				if ( strlen( $rec ) < 25 ) {
					continue;
				}
				$base = (int) substr( $rec, 12, 5 );
				$dir  = substr( $rec, 24, max( 0, $base - 25 ) );
				$f    = array();
				for ( $i = 0; $i + 12 <= strlen( $dir ); $i += 12 ) {
					$tag  = substr( $dir, $i, 3 );
					$len  = (int) substr( $dir, $i + 3, 4 );
					$pos  = (int) substr( $dir, $i + 7, 5 );
					$data = substr( $rec, $base + $pos, max( 0, $len - 1 ) );
					if ( $tag < '010' ) {
						continue;
					}
					$sub = array();
					foreach ( array_slice( explode( "\x1F", $data ), 1 ) as $s ) {
						if ( $s !== '' ) {
							$sub[] = array( $s[0], substr( $s, 1 ) );
						}
					}
					$f[ $tag ][] = $sub;
				}
				$recs[] = $f;
			}
		} else {
			return null;
		}
		$get = function ( array $f, string $tag, string $codes, bool $all = false ) {
			$out = array();
			foreach ( $f[ $tag ] ?? array() as $occ ) {
				$parts = array();
				foreach ( $occ as $s ) {
					if ( strpos( $codes, $s[0] ) !== false ) {
						$parts[] = $tag === '856' ? trim( $s[1] ) : rtrim( trim( $s[1] ), ' /:;,=' );
					}
				}
				if ( $parts ) {
					$v     = implode( $tag === '245' ? ': ' : ' ', array_filter( $parts, 'strlen' ) );
					$out[] = in_array( $tag, array( '856', '520' ), true ) ? $v : rtrim( $v, '.' );
					if ( ! $all ) {
						break;
					}
				}
			}

			return $out;
		};
		$rows = array( array( 'Name', 'URL', 'Description', 'Vendor', 'Subjects', 'Alt Names' ) );
		foreach ( $recs as $f ) {
			$title = $get( $f, '245', 'abnp' );
			$urls  = $get( $f, '856', 'u', true );
			if ( ! $title || ! $urls ) {
				continue;
			}
			$vendor = $get( $f, '710', 'a' ) ?: ( $get( $f, '264', 'b' ) ?: $get( $f, '260', 'b' ) );
			$rows[] = array( $title[0], $urls[0], implode( ' ', $get( $f, '520', 'a', true ) ), $vendor[0] ?? '',
				implode( '; ', array_unique( $get( $f, '650', 'a', true ) ) ), implode( '; ', $get( $f, '246', 'a', true ) ) );
		}

		return $rows;
	}

	/**
	 * $opt: format, access, status, category (names as in SubjectsPlus), subjects (extra, separated by ;),
	 * use_subjects (take the file's subjects when they match subject guides). Returns rows in the records-import layout.
	 */
	public static function toRecordRows( array $sheetRows, array $opt, &$problem = null, array $knownSubjects = array() ) {
		$map = Spreadsheet::mapHeader( $sheetRows, self::columns() );
		if ( ! in_array( 'title', $map['index'], true ) || ! in_array( 'url', $map['index'], true ) ) {
			$problem = _( "This file needs a column with the database name (Name, Database, Title…) and one with its link (URL, Link, Permalink…)." );

			return array();
		}
		$known = array();
		foreach ( $knownSubjects as $s ) {
			$known[ mb_strtolower( trim( $s ) ) ] = $s;
		}
		$out = array( array( 'Title', 'Alternate title', 'Vendor / Publisher', 'URL', 'Format', 'Access', 'Status', 'Subjects', 'Subject category', 'Description' ) );
		$seen = array();
		foreach ( $map['rows'] as $in ) {
			$title = trim( (string) ( $in['title'] ?? '' ) );
			$url   = trim( (string) ( $in['url'] ?? '' ) );
			if ( $title === '' && $url === '' ) {
				continue;
			}
			// EZproxy-style links: keep the target address (the access proxy is added by SubjectsPlus)
			if ( preg_match( '#[?&]url=(https?(%3A|:)[^&]+)#i', $url, $m ) && preg_match( '#/login\b#i', $url ) ) {
				$url = urldecode( $m[1] );
			}
			$k = mb_strtolower( $url );
			if ( $url !== '' && isset( $seen[ $k ] ) ) {
				continue; // the same database twice in one file
			}
			$seen[ $k ] = true;
			$subjects   = array_filter( array_map( 'trim', explode( ';', (string) ( $opt['subjects'] ?? '' ) ) ) );
			if ( ! empty( $opt['use_subjects'] ) ) {
				foreach ( preg_split( '/\s*[;|,]\s*/', (string) ( $in['subjects'] ?? '' ) ) ?: array() as $s ) {
					if ( isset( $known[ mb_strtolower( $s ) ] ) ) {
						$subjects[] = $known[ mb_strtolower( $s ) ];
					}
				}
			}
			$desc = trim( strip_tags( (string) ( $in['description'] ?? '' ) ) );
			$out[] = array(
				$title, mb_substr( trim( str_replace( '|', ';', (string) ( $in['alternate'] ?? '' ) ) ), 0, 255 ), mb_substr( trim( (string) ( $in['vendor'] ?? '' ) ), 0, 255 ), $url,
				$opt['format'] ?? '', $opt['access'] ?? '', $opt['status'] ?? '', implode( '; ', array_unique( $subjects ) ), $opt['category'] ?? '',
				htmlspecialchars( $desc, ENT_QUOTES ),
			);
		}

		return $out;
	}
}
