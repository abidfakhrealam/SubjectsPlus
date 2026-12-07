<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Control\Guide\GuideA11y;
use SubjectsPlus\Control\Guide\GuideReviews;
use SubjectsPlus\Core\Settings;

/**
 * Content Health report (4.8.8): one list of what needs attention across public guides, A–Z records, FAQs,
 * TalkBack and reading lists, with a score per area. Shown in Guides → Content Health (CSV export) and by
 * php tools/content-health.php, which can also email each guide owner the problems of their own guides.
 *
 * Every issue: area (guides, records, faqs, talkback, readinglists), id, item, issue, severity (problem, warning,
 * tip), link (staff page, relative to control/), owners (emails, guides only).
 */
final class ContentHealth {
	public const AREAS      = array( 'guides' => 'Guides', 'records' => 'A–Z databases', 'faqs' => 'FAQs', 'talkback' => 'TalkBack', 'readinglists' => 'Reading lists' );
	public const SEVERITIES = array( 'problem' => 'Problem', 'warning' => 'Warning', 'tip' => 'Tip' );

	private static function txt( $s ): string {
		return trim( html_entity_decode( strip_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The whole report.
	 * @return array{issues: array<int, array<string, mixed>>, totals: array<string, int>, scores: array<string, int>, generated: string}
	 */
	public static function report( ?string $today = null ): array {
		$today  = $today ?: date( 'Y-m-d' );
		$c      = Schema::conn();
		$issues = array();
		$totals = array_fill_keys( array_keys( self::AREAS ), 0 );
		$add    = function ( string $area, int $id, string $item, string $issue, string $sev, string $link, array $owners = array() ) use ( &$issues ) {
			$issues[] = array( 'area' => $area, 'id' => $id, 'item' => $item, 'issue' => $issue, 'severity' => $sev, 'link' => $link, 'owners' => $owners );
		};

		// ------------------------------------------------------------ guides
		$stale  = max( 1, (int) Settings::get( 'health.stale_months', 12 ) );
		$guides = array();
		foreach ( $c->query( "SELECT subject_id, subject, shortform, last_modified, description FROM subject WHERE active = 1 ORDER BY subject" )->fetchAll( \PDO::FETCH_ASSOC ) as $g ) {
			$guides[ (int) $g['subject_id'] ] = $g;
		}
		$totals['guides'] = count( $guides );
		$owners           = array();
		foreach ( $c->query( "SELECT ss.subject_id, s.email FROM staff_subject ss JOIN staff s ON s.staff_id = ss.staff_id WHERE s.active = 1" )->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
			$owners[ (int) $r['subject_id'] ][] = (string) $r['email'];
		}
		$reviews = GuideReviews::all( $today );
		$broken  = array();
		foreach ( ScheduledLinkCheck::problems() as $p ) {
			$broken[ $p['source_type'] ][ (int) $p['source_id'] ][] = $p['url'];
		}
		$a11y = array();
		foreach ( GuideA11y::checkGuides() as $p ) {
			$a11y[ (int) $p['subject_id'] ] = ( $a11y[ (int) $p['subject_id'] ] ?? 0 ) + 1;
		}
		$empty = array();
		foreach ( $c->query( "SELECT t.subject_id, p.body, p.type, p.title FROM pluslet p JOIN pluslet_section ps ON ps.pluslet_id = p.pluslet_id
				JOIN section s ON s.section_id = ps.section_id JOIN tab t ON t.tab_id = s.tab_id WHERE p.type IN ('Basic', 'Heading', '')" )->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
			if ( $r['type'] === 'Basic' && self::txt( $r['body'] ) === '' && stripos( (string) $r['body'], '<img' ) === false && stripos( (string) $r['body'], '<iframe' ) === false ) {
				$empty[ (int) $r['subject_id'] ] = ( $empty[ (int) $r['subject_id'] ] ?? 0 ) + 1;
			}
		}
		$views  = array();
		$hasLog = false;
		if ( Schema::hasTable( 'stats' ) ) {
			$since  = strtotime( $today . ' -180 days' );
			$hasLog = (int) $c->query( 'SELECT COUNT(*) FROM stats WHERE date > ' . (int) $since )->fetchColumn() > 0;
			foreach ( $c->query( "SELECT subject_short_form, COUNT(*) FROM stats WHERE event_type = 'view' AND date > " . (int) $since . ' GROUP BY subject_short_form' )->fetchAll( \PDO::FETCH_KEY_PAIR ) as $sf => $n ) {
				$views[ (string) $sf ] = (int) $n;
			}
		}
		foreach ( $guides as $id => $g ) {
			$name = self::txt( $g['subject'] );
			$link = 'guides/guide.php?subject_id=' . $id;
			$own  = $owners[ $id ] ?? array();
			if ( ! $own ) {
				$add( 'guides', $id, $name, 'No active owner: nobody is responsible for this guide.', 'problem', 'guides/metadata.php?subject_id=' . $id );
			}
			if ( ! empty( $broken['guide'][ $id ] ) ) {
				$n = count( $broken['guide'][ $id ] );
				$add( 'guides', $id, $name, sprintf( '%d broken link%s (for example %s).', $n, $n === 1 ? '' : 's', $broken['guide'][ $id ][0] ), 'problem', 'guides/guide_health.php?tab=links', $own );
			}
			if ( ( $reviews[ $id ]['state'] ?? '' ) === 'overdue' ) {
				$add( 'guides', $id, $name, 'Review overdue since ' . $reviews[ $id ]['due'] . '.', 'warning', $link, $own );
			}
			$changed = substr( (string) $g['last_modified'], 0, 10 );
			if ( $changed !== '' && $changed < date( 'Y-m-d', strtotime( $today . " -$stale months" ) ) ) {
				$add( 'guides', $id, $name, sprintf( 'Not changed for more than %d months (last on %s).', $stale, $changed ), 'warning', $link, $own );
			}
			if ( ! empty( $a11y[ $id ] ) ) {
				$add( 'guides', $id, $name, sprintf( '%d accessibility problem%s (images without text, unclear links, contrast…).', $a11y[ $id ], $a11y[ $id ] === 1 ? '' : 's' ), 'warning', 'guides/guide_health.php?tab=a11y', $own );
			}
			if ( ! empty( $empty[ $id ] ) ) {
				$add( 'guides', $id, $name, sprintf( '%d empty box%s.', $empty[ $id ], $empty[ $id ] === 1 ? '' : 'es' ), 'tip', $link, $own );
			}
			if ( self::txt( $g['description'] ) === '' ) {
				$add( 'guides', $id, $name, 'No description (it is shown in search results and guide lists).', 'tip', 'guides/metadata.php?subject_id=' . $id, $own );
			}
			if ( $hasLog && empty( $views[ (string) $g['shortform'] ] ) ) {
				$add( 'guides', $id, $name, 'Not viewed in the last 180 days.', 'tip', $link, $own );
			}
		}

		// ------------------------------------------------------------ A–Z records
		$recs = $c->query( "SELECT t.title_id, t.title, t.description,
				(SELECT COUNT(*) FROM `rank` r WHERE r.title_id = t.title_id) AS subjects,
				(SELECT MAX(l.trial_end) FROM location_title lt JOIN location l ON l.location_id = lt.location_id WHERE lt.title_id = t.title_id AND l.eres_display = 'Y') AS trial_end,
				(SELECT COUNT(*) FROM location_title lt JOIN location l ON l.location_id = lt.location_id WHERE lt.title_id = t.title_id AND l.eres_display = 'Y') AS shown
			FROM title t ORDER BY t.title" )->fetchAll( \PDO::FETCH_ASSOC );
		foreach ( $recs as $r ) {
			if ( ! (int) $r['shown'] ) {
				continue; // only records shown in the A–Z list
			}
			$totals['records']++;
			$id   = (int) $r['title_id'];
			$name = self::txt( $r['title'] );
			$link = 'records/record.php?record_id=' . $id;
			if ( ! empty( $broken['record'][ $id ] ) ) {
				$add( 'records', $id, $name, 'Broken link: ' . $broken['record'][ $id ][0], 'problem', $link );
			}
			if ( $r['trial_end'] && $r['trial_end'] !== '0000-00-00' && (string) $r['trial_end'] < $today ) {
				$add( 'records', $id, $name, 'The trial ended on ' . $r['trial_end'] . ' but the record is still in the A–Z list.', 'warning', $link );
			}
			if ( ! (int) $r['subjects'] ) {
				$add( 'records', $id, $name, 'In no subject: it is not listed in any subject\'s databases.', 'warning', $link );
			}
			if ( self::txt( $r['description'] ) === '' ) {
				$add( 'records', $id, $name, 'No description.', 'tip', $link );
			}
		}

		// ------------------------------------------------------------ FAQs
		foreach ( $c->query( "SELECT f.faq_id, f.question, f.answer, (SELECT COUNT(*) FROM faq_subject fs WHERE fs.faq_id = f.faq_id) AS subjects FROM faq f ORDER BY f.question" )->fetchAll( \PDO::FETCH_ASSOC ) as $f ) {
			$totals['faqs']++;
			$id   = (int) $f['faq_id'];
			$name = mb_substr( self::txt( $f['question'] ), 0, 120 );
			if ( self::txt( $f['answer'] ) === '' ) {
				$add( 'faqs', $id, $name, 'No answer.', 'problem', 'faq/faq.php?faq_id=' . $id );
			} elseif ( ! (int) $f['subjects'] ) {
				$add( 'faqs', $id, $name, 'In no subject, so it is not shown with any guide.', 'tip', 'faq/faq.php?faq_id=' . $id );
			}
		}

		// ------------------------------------------------------------ TalkBack
		$week = date( 'Y-m-d', strtotime( $today . ' -7 days' ) );
		foreach ( $c->query( "SELECT talkback_id, question, date_submitted, answer, display FROM talkback ORDER BY date_submitted" )->fetchAll( \PDO::FETCH_ASSOC ) as $t ) {
			if ( ( $t['display'] ?? '' ) === 'Spam' ) {
				continue;
			}
			$totals['talkback']++;
			if ( self::txt( $t['answer'] ) === '' && substr( (string) $t['date_submitted'], 0, 10 ) < $week ) {
				$add( 'talkback', (int) $t['talkback_id'], mb_substr( self::txt( $t['question'] ), 0, 120 ), 'Unanswered for more than a week (asked ' . substr( (string) $t['date_submitted'], 0, 10 ) . ').', 'warning', 'talkback/index.php' );
			}
		}

		// ------------------------------------------------------------ reading lists
		if ( ReadingList::ready() ) {
			foreach ( ReadingList::lists( true ) as $l ) {
				$totals['readinglists']++;
				$id = (int) $l['list_id'];
				if ( ! (int) $l['items'] ) {
					$add( 'readinglists', $id, self::txt( $l['title'] ), 'Shown to visitors but has no titles.', 'warning', 'guides/reading_lists.php?list=' . $id );
				} elseif ( ReadingList::catalogue( $l ) !== '' && $l['synced_at'] === null ) {
					$add( 'readinglists', $id, self::txt( $l['title'] ), 'Availability was never checked (see Admin → Reading List Setup).', 'tip', 'guides/reading_lists.php?list=' . $id );
				}
			}
		}

		// scores: share of items in an area without a problem or warning
		$bad = array();
		foreach ( $issues as $i ) {
			if ( $i['severity'] !== 'tip' ) {
				$bad[ $i['area'] ][ $i['id'] ] = true;
			}
		}
		$scores = array();
		foreach ( $totals as $area => $n ) {
			$scores[ $area ] = $n ? (int) round( 100 * ( $n - count( $bad[ $area ] ?? array() ) ) / $n ) : 100;
		}
		$rank = array( 'problem' => 0, 'warning' => 1, 'tip' => 2 );
		usort( $issues, fn( $a, $b ) => array( array_search( $a['area'], array_keys( self::AREAS ), true ), $rank[ $a['severity'] ], $a['item'] ) <=> array( array_search( $b['area'], array_keys( self::AREAS ), true ), $rank[ $b['severity'] ], $b['item'] ) );

		return array( 'issues' => $issues, 'totals' => $totals, 'scores' => $scores, 'generated' => date( 'Y-m-d H:i' ) );
	}

	/** Rows for the CSV export. */
	public static function rows( array $issues ): array {
		$out = array( array( 'Area', 'Item', 'Severity', 'Issue', 'Owners', 'Staff page' ) );
		$base = rtrim( (string) ( $GLOBALS['BaseURL'] ?? '' ), '/' ) . '/control/';
		foreach ( $issues as $i ) {
			$out[] = array( self::AREAS[ $i['area'] ], $i['item'], self::SEVERITIES[ $i['severity'] ], $i['issue'], implode( '; ', $i['owners'] ), $base . $i['link'] );
		}

		return $out;
	}

	/**
	 * Email each guide owner the problems and warnings of their guides. Returns the number of emails sent.
	 */
	public static function emailOwners( ?array $report = null ): int {
		$report = $report ?? self::report();
		$per    = array();
		foreach ( $report['issues'] as $i ) {
			if ( $i['area'] === 'guides' && $i['severity'] !== 'tip' ) {
				foreach ( $i['owners'] as $o ) {
					$per[ strtolower( $o ) ][] = $i;
				}
			}
		}
		$base = rtrim( (string) ( $GLOBALS['BaseURL'] ?? '' ), '/' ) . '/control/';
		$from = (string) ( $GLOBALS['administrator_email'] ?? '' );
		$sent = 0;
		foreach ( $per as $to => $list ) {
			$html = '<p>Your guides need some attention:</p><ul>';
			foreach ( $list as $i ) {
				$html .= '<li><strong>' . htmlspecialchars( $i['item'], ENT_QUOTES ) . '</strong>: ' . htmlspecialchars( $i['issue'], ENT_QUOTES )
					. ' <a href="' . htmlspecialchars( $base . $i['link'], ENT_QUOTES ) . '">Open</a></li>';
			}
			$html .= '</ul><p>The full report is under Guides → Content Health.</p>';
			if ( function_exists( 'sp_send_mail' ) && sp_send_mail( $from, $to, 'Content Health: ' . count( $list ) . ' item(s) in your guides', $html ) ) {
				$sent++;
			}
		}

		return $sent;
	}
}
