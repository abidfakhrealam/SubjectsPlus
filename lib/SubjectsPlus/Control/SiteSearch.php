<?php
namespace SubjectsPlus\Control;

use PDO;

/**
 * Public site search (4.8.4): guides, databases, FAQs and staff for one search, grouped, with counts per
 * group and a best match (a guide whose name matches, with its librarian). Built on Search, which runs
 * the queries; this class only shapes and escapes nothing (the page escapes everything it prints).
 */
final class SiteSearch {
	public const SORTS = array( 'relevance', 'alphabetical_ascending', 'alphabetical_descending' );

	/** Group key => label. */
	public static function types(): array {
		return array( 'guides' => sp__( 'Guides' ), 'collections' => sp__( 'Collections' ), 'databases' => sp__( 'Databases' ), 'faq' => sp__( 'FAQs' ), 'staff' => sp__( 'Staff' ) );
	}

	/** Old ?category= values (4.8 and before) to the group keys. */
	public static function type( string $in ): string {
		$map = array( 'records' => 'databases', 'all' => 'all', 'guides' => 'guides', 'faq' => 'faq', 'staff' => 'staff', 'databases' => 'databases', 'collections' => 'collections' );

		return $map[ $in ] ?? 'all';
	}

	public static function snippet( string $html, int $max = 180 ): string {
		$t = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		return mb_strlen( $t ) > $max ? rtrim( mb_substr( $t, 0, $max - 1 ) ) . '…' : $t;
	}

	/** @return array{groups: array<string, list<array>>, counts: array<string,int>, total: int, best: ?array} */
	public static function run( string $q, string $sort = 'relevance' ): array {
		$sort   = in_array( $sort, self::SORTS, true ) ? $sort : 'relevance';
		$search = new Search();
		$search->setSearch( $q );
		$groups = array( 'guides' => array(), 'collections' => array(), 'databases' => array(), 'faq' => array(), 'staff' => array() );

		$guides = $search->getSubjectGuideSearch( $sort, true );
		$types  = array();
		if ( $guides ) {
			$ids = array_map( fn( $r ) => (int) $r['id'], $guides );
			$db  = ( new Querier() )->getConnection();
			$st  = $db->query( 'SELECT subject_id, type FROM subject WHERE subject_id IN (' . implode( ',', $ids ) . ')' );
			foreach ( $st->fetchAll( PDO::FETCH_NUM ) as $r ) {
				$types[ (int) $r[0] ] = (string) $r[1];
			}
			// 4.8.6: "Subject · in Nursing" for a guide that belongs to a parent guide
			if ( Schema::hasTable( 'subject_subject' ) ) {
				$in = array();
				$st = $db->query( 'SELECT ss.subject_child, p.subject FROM subject_subject ss JOIN subject p ON p.subject_id = ss.subject_parent
					WHERE p.active = 1 AND ss.subject_child <> ss.subject_parent AND ss.subject_child IN (' . implode( ',', $ids ) . ') ORDER BY p.subject' );
				foreach ( $st->fetchAll( PDO::FETCH_NUM ) as $r ) {
					$in[ (int) $r[0] ][] = html_entity_decode( (string) $r[1], ENT_QUOTES, 'UTF-8' );
				}
				foreach ( $in as $id => $names ) {
					$types[ $id ] = trim( ( $types[ $id ] ?? '' ) . ' · ' . sprintf( sp__( 'in %s' ), implode( ', ', $names ) ), ' ·' );
				}
			}
		}
		foreach ( $guides as $r ) {
			$groups['guides'][] = array( 'id' => (int) $r['id'], 'title' => (string) $r['matching_text'], 'url' => 'guide.php?subject=' . rawurlencode( (string) $r['shortform'] ),
				'text' => self::snippet( (string) $r['additional_text'] ), 'meta' => $types[ (int) $r['id'] ] ?? '' );
		}
		foreach ( $search->getRecordSearch( $sort, true ) as $r ) {
			$groups['databases'][ (int) $r['id'] ] = array( 'id' => (int) $r['id'], 'title' => (string) $r['matching_text'], 'url' => 'record.php?id=' . (int) $r['id'],
				'text' => self::snippet( (string) $r['additional_text'] ), 'meta' => '' );
		}
		$groups['databases'] = array_values( $groups['databases'] );
		foreach ( $search->getFAQSearch( $sort ) as $r ) {
			$groups['faq'][] = array( 'id' => (int) $r['id'], 'title' => self::snippet( (string) $r['matching_text'], 200 ), 'url' => 'faq.php?faq_id=' . (int) $r['id'],
				'text' => self::snippet( (string) $r['additional_text'] ), 'meta' => '' );
		}
		$staff = $search->getStaffSearch( $sort, true );
		if ( $staff ) {
			$ids = array_map( fn( $r ) => (int) $r['id'], $staff );
			$db  = ( new Querier() )->getConnection();
			$st  = $db->query( 'SELECT staff_id, fname, lname, title, email FROM staff WHERE active = 1 AND staff_id IN (' . implode( ',', $ids ) . ')' );
			$by  = array();
			foreach ( $st->fetchAll( PDO::FETCH_ASSOC ) as $r ) {
				$by[ (int) $r['staff_id'] ] = $r;
			}
			foreach ( $ids as $id ) {
				if ( isset( $by[ $id ] ) ) {
					$r                 = $by[ $id ];
					$groups['staff'][] = array( 'id' => $id, 'title' => trim( $r['fname'] . ' ' . $r['lname'] ), 'url' => 'staff_details.php?name=' . rawurlencode( strstr( (string) $r['email'], '@', true ) ?: (string) $r['email'] ),
						'text' => (string) $r['title'], 'meta' => '' );
				}
			}
		}

		foreach ( Collections::search( $q ) as $c ) { // 4.8.5
			$groups['collections'][] = array( 'id' => $c['id'], 'title' => $c['title'], 'url' => $c['url'], 'text' => self::snippet( $c['description'] ),
				'meta' => sprintf( $c['count'] === 1 ? sp__( '%d guide' ) : sp__( '%d guides' ), $c['count'] ) );
		}
		if ( $sort === 'alphabetical_ascending' || $sort === 'alphabetical_descending' ) {
			usort( $groups['collections'], fn( $a, $b ) => strcasecmp( $a['title'], $b['title'] ) * ( $sort === 'alphabetical_descending' ? -1 : 1 ) );
		}

		$best = null;
		foreach ( $groups['guides'] as $g ) {
			if ( mb_stripos( $g['title'], $q ) !== false ) {
				$best = $g;
				$db   = ( new Querier() )->getConnection();
				$st   = $db->prepare( 'SELECT s.fname, s.lname, s.title, s.email FROM staff_subject ss JOIN staff s ON s.staff_id = ss.staff_id
					WHERE ss.subject_id = ? AND s.active = 1 ORDER BY ss.staff_guide_order LIMIT 1' );
				try {
					$st->execute( array( $g['id'] ) );
					$best['librarian'] = $st->fetch( PDO::FETCH_ASSOC ) ?: null;
				} catch ( \Throwable $e ) {
					$best['librarian'] = null;
				}
				break;
			}
		}
		$counts = array_map( 'count', $groups );

		return array( 'groups' => $groups, 'counts' => $counts, 'total' => array_sum( $counts ), 'best' => $best );
	}
}
