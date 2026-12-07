<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Control\ReadingList\Alma;
use SubjectsPlus\Control\ReadingList\Koha;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

/**
 * Course reading lists (4.8.8). A list belongs to a course (code, term, instructor) and holds titles imported from
 * Alma/Leganto, looked up in Koha by record number or ISBN, or uploaded as CSV. Availability ("2 of 3 available") is
 * kept with each title and asked again when older than readinglists.cache_minutes: by the visitor's page (a few
 * titles at a time, see subjects/reading-list.php) and by php tools/reading-lists.php refresh (cron).
 * Shown in guides with the "Reading List" box and on subjects/reading-list.php.
 */
final class ReadingList {
	public const SOURCES  = array( 'csv' => 'CSV / by hand', 'koha' => 'Koha', 'alma' => 'Alma / Leganto' );
	public const MAX_ITEMS = 500;
	public const CSV_COLUMNS = array( 'section', 'title', 'author', 'year', 'isbn', 'record_id', 'url', 'note', 'required' );

	public static function ready(): bool {
		return Schema::hasTable( 'sp_reading_list' ) && Schema::hasTable( 'sp_reading_item' );
	}

	public static function enabled(): bool {
		return (bool) Settings::get( 'readinglists.enabled', false ) && self::ready();
	}

	// ------------------------------------------------------------------ lists

	/** @return array<int, array<string, mixed>> */
	public static function lists( bool $visibleOnly = false, string $q = '' ): array {
		if ( ! self::ready() ) {
			return array();
		}
		$where = array();
		$args  = array();
		if ( $visibleOnly ) {
			$where[] = 'l.visible = 1';
		}
		if ( $q !== '' ) {
			$where[] = '(l.title LIKE ? OR l.course_code LIKE ? OR l.instructor LIKE ?)';
			$like    = '%' . addcslashes( $q, '%_\\' ) . '%';
			array_push( $args, $like, $like, $like );
		}
		$st = Schema::conn()->prepare( 'SELECT l.*, (SELECT COUNT(*) FROM sp_reading_item i WHERE i.list_id = l.list_id) AS items FROM sp_reading_list l'
			. ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . ' ORDER BY l.course_code, l.title' );
		$st->execute( $args );

		return $st->fetchAll( \PDO::FETCH_ASSOC );
	}

	public static function get( int $id ): ?array {
		if ( $id <= 0 || ! self::ready() ) {
			return null;
		}
		$st = Schema::conn()->prepare( 'SELECT * FROM sp_reading_list WHERE list_id = ?' );
		$st->execute( array( $id ) );
		$r = $st->fetch( \PDO::FETCH_ASSOC );

		return $r ?: null;
	}

	/** Create or update a list; returns its id. */
	public static function save( array $d, int $id = 0, int $staffId = 0 ): int {
		$f = array(
			'title'       => mb_substr( self::plain( $d['title'] ?? '' ), 0, 200 ),
			'course_code' => mb_substr( self::plain( $d['course_code'] ?? '' ), 0, 60 ),
			'term'        => mb_substr( self::plain( $d['term'] ?? '' ), 0, 60 ),
			'instructor'  => mb_substr( self::plain( $d['instructor'] ?? '' ), 0, 150 ),
			'source'      => isset( self::SOURCES[ $d['source'] ?? '' ] ) ? $d['source'] : 'csv',
			'external_id' => mb_substr( self::plain( $d['external_id'] ?? '' ), 0, 100 ),
			'visible'     => empty( $d['visible'] ) ? 0 : 1,
		);
		if ( $f['title'] === '' ) {
			$f['title'] = $f['course_code'] !== '' ? $f['course_code'] : 'Reading list';
		}
		$db = Schema::conn();
		if ( $id > 0 ) {
			$db->prepare( 'UPDATE sp_reading_list SET title = ?, course_code = ?, term = ?, instructor = ?, source = ?, external_id = ?, visible = ?, updated_at = NOW() WHERE list_id = ?' )
				->execute( array_merge( array_values( $f ), array( $id ) ) );

			return $id;
		}
		$db->prepare( 'INSERT INTO sp_reading_list (title, course_code, term, instructor, source, external_id, visible, created_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())' )
			->execute( array_merge( array_values( $f ), array( $staffId ) ) );

		return (int) $db->lastInsertId();
	}

	public static function delete( int $id ): void {
		$db = Schema::conn();
		$db->prepare( 'DELETE FROM sp_reading_item WHERE list_id = ?' )->execute( array( $id ) );
		$db->prepare( 'DELETE FROM sp_reading_list WHERE list_id = ?' )->execute( array( $id ) );
	}

	// ------------------------------------------------------------------ items

	/** @return array<int, array<string, mixed>> */
	public static function items( int $listId ): array {
		if ( ! self::ready() ) {
			return array();
		}
		$st = Schema::conn()->prepare( 'SELECT * FROM sp_reading_item WHERE list_id = ? ORDER BY position, item_id' );
		$st->execute( array( $listId ) );

		return $st->fetchAll( \PDO::FETCH_ASSOC );
	}

	/** Clean one title as given by CSV, a form or a connector; null when it has no title. */
	public static function cleanItem( array $r ): ?array {
		$title = mb_substr( self::plain( $r['title'] ?? '' ), 0, 500 );
		if ( $title === '' ) {
			return null;
		}
		$url = trim( (string) ( $r['url'] ?? '' ) );
		$req = $r['required'] ?? '';

		return array(
			'section'   => mb_substr( self::plain( $r['section'] ?? '' ), 0, 150 ),
			'title'     => $title,
			'author'    => mb_substr( self::plain( $r['author'] ?? '' ), 0, 300 ),
			'year'      => mb_substr( self::plain( $r['year'] ?? '' ), 0, 20 ),
			'isbn'      => function_exists( 'sp_isbn' ) ? sp_isbn( $r['isbn'] ?? '' ) : Koha::firstIsbn( (string) ( $r['isbn'] ?? '' ) ),
			'record_id' => preg_match( '/^[A-Za-z0-9._:-]{1,40}$/', trim( (string) ( $r['record_id'] ?? '' ) ) ) ? trim( (string) $r['record_id'] ) : '',
			'url'       => preg_match( '#^https?://[^\s"\'<>]+$#i', $url ) && strlen( $url ) <= 1000 ? $url : '',
			'note'      => mb_substr( self::plain( $r['note'] ?? '' ), 0, 500 ),
			'required'  => is_bool( $req ) ? $req : in_array( strtolower( trim( (string) $req ) ), array( '1', 'yes', 'y', 'true', 'required', 'essential' ), true ),
		);
	}

	/** Replace (or add to) the titles of a list; returns how many were stored. Known availability is kept. */
	public static function putItems( int $listId, array $items, bool $append = false ): int {
		$db  = Schema::conn();
		$old = array();
		foreach ( self::items( $listId ) as $o ) {
			$old[ $o['record_id'] . '|' . $o['isbn'] ] = $o;
		}
		$pos = 0;
		if ( $append ) {
			$pos = (int) $db->query( 'SELECT COALESCE(MAX(position), 0) FROM sp_reading_item WHERE list_id = ' . (int) $listId )->fetchColumn();
			$pos = min( $pos, self::MAX_ITEMS );
		} else {
			$db->prepare( 'DELETE FROM sp_reading_item WHERE list_id = ?' )->execute( array( $listId ) );
		}
		$ins = $db->prepare( 'INSERT INTO sp_reading_item (list_id, position, section, title, author, year, isbn, record_id, url, note, required, avail_status, avail_text, avail_checked_at)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)' );
		$n = 0;
		$room = self::MAX_ITEMS - ( $append ? count( $old ) : 0 );
		foreach ( $items as $r ) {
			$c = is_array( $r ) ? self::cleanItem( $r ) : null;
			if ( ! $c || $n >= $room ) {
				continue;
			}
			$k = $c['record_id'] . '|' . $c['isbn'];
			$a = ( $c['record_id'] !== '' || $c['isbn'] !== '' ) && isset( $old[ $k ] ) && ! $append ? $old[ $k ] : null;
			$ins->execute( array( $listId, ++$pos, $c['section'], $c['title'], $c['author'], $c['year'], $c['isbn'], $c['record_id'], $c['url'], $c['note'], $c['required'] ? 1 : 0,
				$a['avail_status'] ?? '', $a['avail_text'] ?? '', $a['avail_checked_at'] ?? null ) );
			$n++;
		}
		$db->prepare( 'UPDATE sp_reading_list SET updated_at = NOW() WHERE list_id = ?' )->execute( array( $listId ) );

		return $n;
	}

	public static function deleteItems( int $listId, array $itemIds ): void {
		$ids = array_filter( array_map( 'intval', $itemIds ) );
		if ( $ids ) {
			$st = Schema::conn()->prepare( 'DELETE FROM sp_reading_item WHERE list_id = ? AND item_id IN (' . implode( ',', array_fill( 0, count( $ids ), '?' ) ) . ')' );
			$st->execute( array_merge( array( $listId ), array_values( $ids ) ) );
		}
	}

	/**
	 * CSV text → titles. The first row names the columns (title is required; also section, author, year, isbn,
	 * record_id (or biblionumber / mms_id), url, note, required); semicolon- or tab-separated files work too.
	 * @return array{0: array<int, array<string, mixed>>, 1: string[]} titles and problems
	 */
	public static function parseCsv( string $text ): array {
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', str_replace( "\r\n", "\n", $text ) ) ?? '';
		$first = strtok( $text, "\n" );
		if ( $first === false ) {
			return array( array(), array( 'The file is empty.' ) );
		}
		$sep = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ( substr_count( $first, "\t" ) > substr_count( $first, ',' ) ? "\t" : ',' );
		$fh  = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $text );
		rewind( $fh );
		$head = fgetcsv( $fh, 0, $sep, '"', '' );
		$alias = array( 'biblionumber' => 'record_id', 'mms_id' => 'record_id', 'mmsid' => 'record_id', 'id' => 'record_id', 'record' => 'record_id',
			'authors' => 'author', 'link' => 'url', 'notes' => 'note', 'week' => 'section', 'heading' => 'section', 'essential' => 'required', 'date' => 'year' );
		$cols = array();
		foreach ( (array) $head as $i => $h ) {
			$k = strtolower( trim( preg_replace( '/[^A-Za-z_ ]/', '', (string) $h ) ?? '' ) );
			$k = str_replace( ' ', '_', $k );
			$k = $alias[ $k ] ?? $k;
			if ( in_array( $k, self::CSV_COLUMNS, true ) ) {
				$cols[ $i ] = $k;
			}
		}
		if ( ! in_array( 'title', $cols, true ) ) {
			fclose( $fh );

			return array( array(), array( 'The first row must name the columns, with at least a "title" column.' ) );
		}
		$out  = array();
		$bad  = array();
		$line = 1;
		while ( ( $row = fgetcsv( $fh, 0, $sep, '"', '' ) ) !== false ) {
			$line++;
			if ( $row === array( null ) ) {
				continue;
			}
			$r = array();
			foreach ( $cols as $i => $k ) {
				$r[ $k ] = (string) ( $row[ $i ] ?? '' );
			}
			if ( self::cleanItem( $r ) === null ) {
				$bad[] = "Row $line has no title.";
				continue;
			}
			if ( count( $out ) >= self::MAX_ITEMS ) {
				$bad[] = 'Only the first ' . self::MAX_ITEMS . ' titles were read.';
				break;
			}
			$out[] = $r;
		}
		fclose( $fh );

		return array( $out, array_slice( $bad, 0, 10 ) );
	}

	/** Koha record numbers or ISBNs (one per line) → titles from Koha. @return array{0: array, 1: string[]} */
	public static function fromKoha( string $lines ): array {
		$koha = new Koha();
		if ( ! $koha->configured() ) {
			return array( array(), array( 'Set up the Koha connection first (Admin → Reading lists).' ) );
		}
		$out = array();
		$bad = array();
		$t0  = microtime( true );
		foreach ( preg_split( '/[\s,;]+/', $lines ) ?: array() as $v ) {
			$v = trim( $v );
			if ( $v === '' ) {
				continue;
			}
			if ( count( $out ) >= 200 || microtime( true ) - $t0 > 40 ) {
				$bad[] = 'Stopped after ' . count( $out ) . ' titles; add the rest in another round.';
				break;
			}
			$isbn = '';
			$id   = ctype_digit( $v ) && strlen( $v ) < 10 ? $v : '';
			if ( $id === '' ) {
				$isbn = Koha::firstIsbn( $v );
				$id   = $isbn !== '' ? $koha->findIsbn( $isbn ) : '';
			}
			$b = $id !== '' ? $koha->biblio( $id ) : null;
			if ( $b ) {
				$out[] = $b;
			} else {
				$bad[] = "Not found in Koha: $v";
			}
		}

		return array( $out, array_slice( $bad, 0, 10 ) );
	}

	// ------------------------------------------------------------------ availability

	/** Where availability comes from for a list: koha, alma or ''. */
	public static function catalogue( array $list ): string {
		$src = (string) ( $list['source'] ?? 'csv' );
		if ( $src === 'csv' ) {
			$src = (string) Settings::get( 'readinglists.csv_catalogue', 'koha' );
		}

		return in_array( $src, array( 'koha', 'alma' ), true ) ? $src : '';
	}

	public static function isStale( array $item, ?int $minutes = null ): bool {
		if ( $item['record_id'] === '' && $item['isbn'] === '' ) {
			return false;
		}
		$minutes = $minutes ?? (int) Settings::get( 'readinglists.cache_minutes', 30 );
		$at      = $item['avail_checked_at'] ? strtotime( (string) $item['avail_checked_at'] ) : 0;

		return ! $at || time() - $at > $minutes * 60;
	}

	/**
	 * Ask the catalogue again for titles whose availability is older than the cache time (all of them with $force).
	 * At most $max titles and about $seconds seconds; returns the items that changed (item_id => [status, text]).
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function refresh( int $listId, int $max = 25, int $seconds = 8, bool $force = false ): array {
		$list = self::get( $listId );
		$cat  = $list ? self::catalogue( $list ) : '';
		if ( $cat === '' ) {
			return array();
		}
		$todo = array();
		foreach ( self::items( $listId ) as $it ) {
			if ( ( $force && ( $it['record_id'] !== '' || $it['isbn'] !== '' ) ) || self::isStale( $it ) ) {
				$todo[] = $it;
			}
			if ( count( $todo ) >= $max ) {
				break;
			}
		}
		if ( ! $todo ) {
			return array();
		}
		$found = array();
		if ( $cat === 'alma' ) {
			$res = ( new Alma() )->availability( array_column( $todo, 'record_id' ) );
			foreach ( $todo as $it ) {
				if ( isset( $res[ $it['record_id'] ] ) ) {
					$found[ (int) $it['item_id'] ] = $res[ $it['record_id'] ];
				}
			}
		} else {
			$koha = new Koha();
			$t0   = microtime( true );
			foreach ( $todo as $it ) {
				if ( microtime( true ) - $t0 > $seconds ) {
					break;
				}
				$id = $it['record_id'];
				if ( ! ctype_digit( $id ) && $it['isbn'] !== '' ) {
					$id = $koha->findIsbn( $it['isbn'] );
					if ( $id !== '' ) {
						Schema::conn()->prepare( 'UPDATE sp_reading_item SET record_id = ? WHERE item_id = ?' )->execute( array( $id, $it['item_id'] ) );
					}
				}
				$a = $id !== '' ? $koha->availability( $id ) : null;
				if ( $a ) {
					$found[ (int) $it['item_id'] ] = $a;
				}
			}
		}
		$up = Schema::conn()->prepare( 'UPDATE sp_reading_item SET avail_status = ?, avail_text = ?, avail_checked_at = NOW() WHERE item_id = ?' );
		foreach ( $found as $iid => $a ) {
			$up->execute( array( $a[0], mb_substr( $a[1], 0, 200 ), $iid ) );
		}
		if ( $found ) {
			Schema::conn()->prepare( 'UPDATE sp_reading_list SET synced_at = NOW() WHERE list_id = ?' )->execute( array( $listId ) );
		}

		return $found;
	}

	/** Catalogue address of a title (empty when there is none). */
	public static function link( array $list, array $it ): string {
		$cat = self::catalogue( $list );
		if ( $cat === 'koha' && ( $it['record_id'] !== '' || $it['isbn'] !== '' ) ) {
			$l = ( new Koha() )->link( (string) $it['record_id'], (string) $it['isbn'] );
			if ( $l !== '' ) {
				return $l;
			}
		}
		if ( $cat === 'alma' && $it['record_id'] !== '' ) {
			$l = ( new Alma() )->link( (string) $it['record_id'] );
			if ( $l !== '' ) {
				return $l;
			}
		}

		return (string) $it['url'];
	}

	// ------------------------------------------------------------------ display

	/**
	 * The list as HTML (escaped here). $compact: in a guide box (no course details, link to the full page).
	 */
	public static function render( int $listId, bool $compact = false, ?string $publicPath = null ): string {
		$publicPath = $publicPath ?? (string) ( $GLOBALS['PublicPath'] ?? '' );
		$list = self::get( $listId );
		$t    = fn( $s ) => Html::e( function_exists( 'sp__' ) ? sp__( $s ) : $s );
		if ( ! $list || ! (int) $list['visible'] ) {
			return '<p class="sp-empty">' . $t( 'This reading list is not available.' ) . '</p>';
		}
		$items  = self::items( $listId );
		$stale  = false;
		$hasCat = self::catalogue( $list ) !== '';
		$self   = $publicPath . 'reading-list.php?list=' . $listId;
		$api    = ( preg_match( '#^https?://[^/]+(/.*)$#i', $self, $m ) ? $m[1] : $self ) . '&format=json'; // same origin as the page
		$out    = '<div class="sp-reading-list" data-sp-reading-list="' . $listId . '"'
			. ( $hasCat ? ' data-refresh="' . Html::e( $api ) . '" data-updated-text="' . $t( 'Availability updated.' ) . '"' : '' ) . '>';
		if ( ! $compact ) {
			$meta = array_filter( array( $list['course_code'], $list['term'], $list['instructor'] ) );
			if ( $meta ) {
				$out .= '<p class="sp-reading-list__meta">' . Html::e( implode( ' · ', $meta ) ) . '</p>';
			}
		}
		if ( ! $items ) {
			return $out . '<p class="sp-empty">' . $t( 'No titles on this list yet.' ) . '</p></div>';
		}
		$section = null;
		$open    = false;
		foreach ( $items as $it ) {
			if ( $it['section'] !== $section ) {
				if ( $open ) {
					$out .= '</ol>';
				}
				$section = $it['section'];
				if ( $section !== '' ) {
					$out .= '<h3 class="sp-reading-list__section">' . Html::e( $section ) . '</h3>';
				}
				$out .= '<ol class="sp-reading-list__items">';
				$open = true;
			}
			$link  = self::link( $list, $it );
			$title = Html::e( $it['title'] );
			$out  .= '<li class="sp-reading-item">'
				. '<span class="sp-reading-item__title">' . ( $link !== '' ? '<a href="' . Html::e( $link ) . '">' . $title . '</a>' : $title ) . '</span>';
			if ( $it['author'] !== '' || $it['year'] !== '' ) {
				$out .= ' <span class="sp-reading-item__by">' . Html::e( trim( $it['author'] . ( $it['year'] !== '' ? ' (' . $it['year'] . ')' : '' ) ) ) . '</span>';
			}
			$tags = '';
			if ( (int) $it['required'] ) {
				$tags .= '<span class="sp-badge sp-badge--required">' . $t( 'Essential' ) . '</span>';
			}
			if ( $hasCat && ( $it['record_id'] !== '' || $it['isbn'] !== '' ) ) {
				$isStale = self::isStale( $it );
				$stale   = $stale || $isStale;
				$status  = $it['avail_status'] !== '' ? $it['avail_status'] : 'unknown';
				$text    = $it['avail_text'] !== '' ? $it['avail_text'] : ( function_exists( 'sp__' ) ? sp__( 'Checking availability…' ) : 'Checking availability…' );
				$tags   .= '<span class="sp-avail sp-avail--' . Html::e( $status ) . '" data-item="' . (int) $it['item_id'] . '">' . Html::e( $text ) . '</span>';
			}
			if ( $tags !== '' ) {
				$out .= '<span class="sp-reading-item__tags">' . $tags . '</span>';
			}
			if ( $it['note'] !== '' ) {
				$out .= '<span class="sp-reading-item__note">' . Html::e( $it['note'] ) . '</span>';
			}
			$out .= '</li>';
		}
		$out .= '</ol>';
		if ( $compact ) {
			$out .= '<p class="sp-reading-list__more"><a href="' . Html::e( $self ) . '">' . $t( 'Open the whole list' ) . '</a></p>';
		}
		$out .= '<p class="sp-reading-list__live sp-visually-hidden" aria-live="polite"></p>';

		return str_replace( 'data-sp-reading-list="' . $listId . '"', 'data-sp-reading-list="' . $listId . '"' . ( $stale ? ' data-stale="1"' : '' ), $out ) . '</div>' . self::script();
	}

	/** The script that brings availability up to date, once per page. */
	private static function script(): string {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		$v    = class_exists( '\\SubjectsPlus\\Core\\Version' ) ? \SubjectsPlus\Core\Version::current() : '';

		return '<script src="' . Html::e( (string) ( $GLOBALS['AssetPath'] ?? '../assets/' ) ) . 'js/public/sp-reading-list.js?v=' . Html::e( $v ) . '" defer></script>';
	}

	private static function plain( $v ): string {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = strip_tags( html_entity_decode( $s, ENT_QUOTES, 'UTF-8' ) );

		return trim( preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', $s ) ?? '' );
	}
}
