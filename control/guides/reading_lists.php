<?php
/**
 * Guides → Reading Lists (4.8.8): course reading lists shown with the "Reading List" box and on
 * subjects/reading-list.php. Titles come from Alma/Leganto (a course), from Koha (record numbers or ISBNs), from a CSV
 * file or are typed in. The connections are set up under Admin → Reading lists.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\ReadingList;
use SubjectsPlus\Control\ReadingList\Alma;
use SubjectsPlus\Control\Spreadsheet;
use SubjectsPlus\Core\Html;

$subsubcat  = "";
$subcat     = "guides";
$page_title = "Reading Lists";
if ( isset( $_GET['download'] ) ) {
	$header = "noshow";
}
ob_start(); // the staff header is printed before the form is handled; this keeps the redirect after a change possible
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role( 'records' );

function sp_rl_redirect( string $to ): void {
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	header( 'Location: ' . $to, true, 303 );
	exit;
}

$listId = isset( $_GET['list'] ) && is_scalar( $_GET['list'] ) ? (int) $_GET['list'] : 0;
$list   = $listId > 0 ? ReadingList::get( $listId ) : null;

if ( isset( $_GET['download'] ) && $list ) {
	$rows = array( ReadingList::CSV_COLUMNS );
	foreach ( ReadingList::items( $listId ) as $it ) {
		$rows[] = array( $it['section'], $it['title'], $it['author'], $it['year'], $it['isbn'], $it['record_id'], $it['url'], $it['note'], (int) $it['required'] ? 'yes' : '' );
	}
	Spreadsheet::send( 'reading-list-' . $listId, array( array( 'name' => 'Reading list', 'rows' => $rows ) ), 'csv' );
	exit;
}

$notice = '';
$errors = array();
$say    = function ( string $t, string $kind = 'success' ) use ( &$notice ) { $notice .= sp_admin_notice( $t, $kind ); };
$staff  = (int) ( $_SESSION['staff_id'] ?? 0 );
$alma   = new Alma();
$courses = array();

if ( ! ReadingList::ready() ) {
	$say( 'Apply the pending database updates (Admin → Database Updates) to use reading lists.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$a = (string) ( $_POST['action'] ?? '' );
	if ( $a === 'create' || ( $a === 'details' && $list ) ) {
		$id = ReadingList::save( $_POST, $a === 'details' ? $listId : 0, $staff );
		AuditLog::add( $a === 'create' ? 'readinglist.create' : 'readinglist.update', 'reading_list', (string) $id, 'Reading list: ' . mb_substr( (string) ( $_POST['title'] ?? '' ), 0, 80 ) );
		sp_rl_redirect( 'reading_lists.php?list=' . $id . '&done=' . ( $a === 'create' ? 'created' : 'saved' ) );
	} elseif ( $a === 'alma_find' ) {
		$courses = $alma->courses( (string) ( $_POST['code'] ?? '' ) );
		if ( ! $alma->configured() ) {
			$say( 'Set up the Alma connection first (Admin → Reading lists).', 'error' );
		} elseif ( ! $courses ) {
			$say( 'Alma found no course with that code.', 'error' );
		}
	} elseif ( $a === 'alma_import' || ( $a === 'alma_again' && $list ) ) {
		$course = $a === 'alma_again' ? array( 'id' => (string) $list['external_id'] ) : array(
			'id' => (string) ( $_POST['course_id'] ?? '' ), 'code' => (string) ( $_POST['course_code'] ?? '' ), 'name' => (string) ( $_POST['course_name'] ?? '' ),
			'term' => (string) ( $_POST['course_term'] ?? '' ), 'instructor' => (string) ( $_POST['course_instructor'] ?? '' ) );
		$items = $alma->citations( $course['id'] );
		if ( $items === null ) {
			$say( 'Alma did not return the reading lists of this course. Check the connection under Admin → Reading lists.', 'error' );
		} else {
			$id = $a === 'alma_again' ? $listId : ReadingList::save( array( 'title' => $course['name'] !== '' ? $course['name'] : $course['code'], 'course_code' => $course['code'],
				'term' => $course['term'], 'instructor' => $course['instructor'], 'source' => 'alma', 'external_id' => $course['id'], 'visible' => 1 ), 0, $staff );
			$n  = ReadingList::putItems( $id, $items );
			ReadingList::refresh( $id, 100, 10, true );
			AuditLog::add( 'readinglist.import', 'reading_list', (string) $id, "Imported $n titles from Alma" );
			sp_rl_redirect( 'reading_lists.php?list=' . $id . '&done=imported&n=' . $n );
		}
	} elseif ( $list && $a === 'csv' ) {
		$f = $_FILES['csv'] ?? null;
		if ( ! is_array( $f ) || ( $f['error'] ?? 1 ) !== UPLOAD_ERR_OK || ! is_uploaded_file( (string) $f['tmp_name'] ) || (int) $f['size'] > 2097152 ) {
			$say( 'Choose a CSV file of at most 2 MB.', 'error' );
		} else {
			list( $items, $bad ) = ReadingList::parseCsv( (string) file_get_contents( (string) $f['tmp_name'] ) );
			if ( ! $items ) {
				$say( $bad ? $bad[0] : 'No titles found in the file.', 'error' );
			} else {
				$n = ReadingList::putItems( $listId, $items, ( $_POST['mode'] ?? '' ) === 'append' );
				ReadingList::refresh( $listId, 60, 10, true );
				AuditLog::add( 'readinglist.import', 'reading_list', (string) $listId, "Imported $n titles from CSV" );
				$say( "$n titles imported." . ( $bad ? ' ' . implode( ' ', $bad ) : '' ), $bad ? 'warning' : 'success' );
			}
		}
	} elseif ( $list && $a === 'koha' ) {
		list( $items, $bad ) = ReadingList::fromKoha( (string) ( $_POST['koha_ids'] ?? '' ) );
		$section = (string) ( $_POST['section'] ?? '' );
		foreach ( $items as &$it ) {
			$it['section'] = $section;
		}
		unset( $it );
		$n = $items ? ReadingList::putItems( $listId, $items, true ) : 0;
		if ( $n ) {
			ReadingList::refresh( $listId, 60, 10, true );
			AuditLog::add( 'readinglist.import', 'reading_list', (string) $listId, "Added $n titles from Koha" );
		}
		$say( "$n titles added from Koha." . ( $bad ? ' ' . implode( ' ', $bad ) : '' ), $bad ? ( $n ? 'warning' : 'error' ) : 'success' );
	} elseif ( $list && $a === 'add' ) {
		$n = ReadingList::putItems( $listId, array( $_POST ), true );
		$n ? $say( 'Title added.' ) : $say( 'Give the title a name.', 'error' );
		if ( $n ) {
			ReadingList::refresh( $listId, 5, 5 );
		}
	} elseif ( $list && $a === 'remove' ) {
		ReadingList::deleteItems( $listId, (array) ( $_POST['item'] ?? array() ) );
		$say( 'The chosen titles were removed.' );
	} elseif ( $list && $a === 'check' ) {
		$n = count( ReadingList::refresh( $listId, 200, 25, true ) );
		$say( $n ? "Availability checked for $n titles." : 'The catalogue gave no availability (check the connection under Admin → Reading lists).', $n ? 'success' : 'warning' );
	} elseif ( $list && $a === 'delete' ) {
		ReadingList::delete( $listId );
		AuditLog::add( 'readinglist.delete', 'reading_list', (string) $listId, 'Deleted reading list ' . mb_substr( (string) $list['title'], 0, 80 ) );
		sp_rl_redirect( 'reading_lists.php?done=deleted' );
	}
	$list = $listId > 0 ? ReadingList::get( $listId ) : null;
}
$done = (string) ( $_GET['done'] ?? '' );
$msgs = array( 'created' => 'Reading list created. Add titles below.', 'saved' => 'Saved.', 'deleted' => 'Reading list deleted.', 'imported' => (int) ( $_GET['n'] ?? 0 ) . ' titles imported from Alma.' );
if ( isset( $msgs[ $done ] ) ) {
	$notice = sp_admin_notice( $msgs[ $done ] ) . $notice;
}

$e   = fn( $s ) => Html::e( (string) $s );
$on  = ReadingList::enabled();
$out = sp_admin_page_start( $list ? 'Reading list: ' . $list['title'] : 'Reading Lists', 'Course reading lists with the availability of each title. Show one in a guide with the “Reading List” box, or link to the public page.' ) . $notice;
if ( ReadingList::ready() && ! $on ) {
	$out .= sp_admin_notice( 'Reading lists are switched off: visitors do not see them and the guide box is not offered. ' . ( sp_has_role() ? 'Switch them on under Admin → Reading lists.' : 'Ask an administrator to switch them on.' ), 'warning' );
}

$field = function ( string $name, string $label, string $value = '', string $type = 'text', string $extra = '', string $prefix = 'rl-' ) use ( $e ): string {
	$id = $prefix . $name;

	return '<div class="sp-field"><label for="' . $id . '">' . $e( $label ) . '</label><input type="' . $type . '" id="' . $id . '" name="' . $e( $name ) . '" value="' . $e( $value ) . '"' . $extra . '></div>';
};
$tok = '<input type="hidden" name="sp_csrf" value="' . $e( sp_csrf_token() ) . '">';

if ( ! $list && ReadingList::ready() ) {
	// ---------------------------------------------------------------- all lists
	$all  = ReadingList::lists();
	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-all"><h2 id="h-rl-all">Lists</h2>';
	if ( ! $all ) {
		$out .= '<p>No reading lists yet.</p>';
	} else {
		$out .= '<table class="sp-table"><thead><tr><th scope="col">List</th><th scope="col">Course</th><th scope="col">Term</th><th scope="col">From</th><th scope="col">Titles</th><th scope="col">Shown</th><th scope="col">Availability checked</th></tr></thead><tbody>';
		foreach ( $all as $l ) {
			$out .= '<tr><th scope="row"><a href="reading_lists.php?list=' . (int) $l['list_id'] . '">' . $e( $l['title'] ) . '</a></th><td>' . $e( $l['course_code'] ) . '</td><td>' . $e( $l['term'] ) . '</td>'
				. '<td>' . $e( ReadingList::SOURCES[ $l['source'] ] ?? $l['source'] ) . '</td><td>' . (int) $l['items'] . '</td><td>' . ( (int) $l['visible'] ? 'Yes' : 'Hidden' ) . '</td><td>' . $e( $l['synced_at'] ?? '—' ) . '</td></tr>';
		}
		$out .= '</tbody></table>';
	}
	$out .= '<p><a href="' . $e( $PublicPath ) . 'reading-list.php" target="_blank" rel="noopener">Public page of all reading lists</a></p></section>';

	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-new"><h2 id="h-rl-new">New list</h2><p class="sp-help">Make an empty list, then add titles from Koha, a CSV file or by hand.</p>'
		. '<form method="post">' . $tok . '<input type="hidden" name="action" value="create"><input type="hidden" name="source" value="csv"><input type="hidden" name="visible" value="1"><div class="sp-form-grid">'
		. $field( 'title', 'Title', '', 'text', ' required maxlength="200"' ) . $field( 'course_code', 'Course code', '', 'text', ' maxlength="60"' )
		. $field( 'term', 'Term', '', 'text', ' maxlength="60"' ) . $field( 'instructor', 'Teacher', '', 'text', ' maxlength="150"' )
		. '</div><div class="sp-actions"><button class="sp-btn" type="submit">Create list</button></div></form></section>';

	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-alma"><h2 id="h-rl-alma">Import a course from Alma / Leganto</h2>';
	if ( ! $alma->configured() ) {
		$out .= '<p class="sp-help">Not set up: an administrator enters the Alma API key under Admin → Reading lists.</p>';
	} else {
		$out .= '<form method="post">' . $tok . '<input type="hidden" name="action" value="alma_find"><div class="sp-form-grid">' . $field( 'code', 'Course code', (string) ( $_POST['code'] ?? '' ), 'text', ' required maxlength="60"' )
			. '</div><div class="sp-actions"><button class="sp-btn" type="submit">Find the course</button></div></form>';
		foreach ( $courses as $c ) {
			$out .= '<form method="post" class="sp-cluster">' . $tok . '<input type="hidden" name="action" value="alma_import">';
			foreach ( array( 'id', 'code', 'name', 'term', 'instructor' ) as $k ) {
				$out .= '<input type="hidden" name="course_' . $k . '" value="' . $e( $c[ $k ] ) . '">';
			}
			$out .= '<span><strong>' . $e( $c['code'] ) . '</strong> ' . $e( $c['name'] ) . ' <span class="sp-help">' . $e( trim( $c['term'] . ' · ' . $c['instructor'], ' ·' ) ) . '</span></span>'
				. '<button class="sp-btn sp-btn--secondary" type="submit">Import<span class="sp-visually-hidden"> ' . $e( $c['code'] ) . '</span></button></form>';
		}
	}
	$out .= '</section>';
} elseif ( $list ) {
	// ---------------------------------------------------------------- one list
	$items = ReadingList::items( $listId );
	$cat   = ReadingList::catalogue( $list );
	$out  .= '<p><a href="reading_lists.php">All reading lists</a> · <a href="' . $e( $PublicPath ) . 'reading-list.php?list=' . $listId . '" target="_blank" rel="noopener">Public page</a> · <a href="reading_lists.php?list=' . $listId . '&amp;download=1">Download as CSV</a></p>';

	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-d"><h2 id="h-rl-d">Details</h2><form method="post">' . $tok . '<input type="hidden" name="action" value="details">'
		. '<input type="hidden" name="source" value="' . $e( $list['source'] ) . '"><input type="hidden" name="external_id" value="' . $e( $list['external_id'] ) . '"><div class="sp-form-grid">'
		. $field( 'title', 'Title', $list['title'], 'text', ' required maxlength="200"' ) . $field( 'course_code', 'Course code', $list['course_code'], 'text', ' maxlength="60"' )
		. $field( 'term', 'Term', $list['term'], 'text', ' maxlength="60"' ) . $field( 'instructor', 'Teacher', $list['instructor'], 'text', ' maxlength="150"' )
		. '<div class="sp-field"><span><input type="hidden" name="visible" value="0"><input type="checkbox" id="rl-visible" name="visible" value="1"' . ( (int) $list['visible'] ? ' checked' : '' ) . '> <label for="rl-visible">Shown to visitors</label></span></div>'
		. '</div><p class="sp-help">Titles come from: ' . $e( ReadingList::SOURCES[ $list['source'] ] ?? $list['source'] ) . '. Availability from: ' . $e( $cat !== '' ? ucfirst( $cat ) : 'nowhere (links only)' ) . '.</p>'
		. '<div class="sp-actions"><button class="sp-btn" type="submit">Save details</button></div></form></section>';

	// titles
	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-t"><h2 id="h-rl-t">Titles (' . count( $items ) . ')</h2>';
	if ( $items ) {
		$out .= '<form method="post">' . $tok . '<table class="sp-table"><thead><tr><th scope="col"><span class="sp-visually-hidden">Remove</span></th><th scope="col">Title</th><th scope="col">Section</th><th scope="col">Record / ISBN</th><th scope="col">Availability</th></tr></thead><tbody>';
		foreach ( $items as $it ) {
			$iid  = (int) $it['item_id'];
			$link = ReadingList::link( $list, $it );
			$out .= '<tr><td><input type="checkbox" id="rl-i' . $iid . '" name="item[]" value="' . $iid . '"><label class="sp-visually-hidden" for="rl-i' . $iid . '">Choose ' . $e( $it['title'] ) . '</label></td>'
				. '<td>' . ( $link !== '' ? '<a href="' . $e( $link ) . '" target="_blank" rel="noopener">' . $e( $it['title'] ) . '</a>' : $e( $it['title'] ) ) . ( (int) $it['required'] ? ' <strong>(essential)</strong>' : '' )
				. '<br><span class="sp-help">' . $e( trim( $it['author'] . ' ' . ( $it['year'] !== '' ? '(' . $it['year'] . ')' : '' ) ) ) . '</span></td>'
				. '<td>' . $e( $it['section'] ) . '</td><td>' . $e( trim( $it['record_id'] . ' ' . $it['isbn'] ) ) . '</td>'
				. '<td>' . $e( $it['avail_text'] !== '' ? $it['avail_text'] : '—' ) . ( $it['avail_checked_at'] ? '<br><span class="sp-help">' . $e( $it['avail_checked_at'] ) . '</span>' : '' ) . '</td></tr>';
		}
		$out .= '</tbody></table><div class="sp-actions"><button class="sp-btn sp-btn--secondary" name="action" value="remove" type="submit">Remove the chosen titles</button>'
			. ( $cat !== '' ? '<button class="sp-btn sp-btn--secondary" name="action" value="check" type="submit">Check availability now</button>' : '' ) . '</div></form>';
	} else {
		$out .= '<p>No titles yet.</p>';
	}
	$out .= '</section>';

	// add titles
	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-add"><h2 id="h-rl-add">Add titles</h2>';
	if ( $list['source'] === 'alma' && $list['external_id'] !== '' ) {
		$out .= '<form method="post">' . $tok . '<input type="hidden" name="action" value="alma_again"><p class="sp-help">This list was imported from Alma; importing again replaces its titles with the current reading lists of the course.</p>'
			. '<div class="sp-actions"><button class="sp-btn sp-btn--secondary" type="submit">Import again from Alma</button></div></form>';
	}
	$out .= '<h3>From Koha</h3><form method="post">' . $tok . '<input type="hidden" name="action" value="koha"><div class="sp-form-grid">'
		. '<div class="sp-field"><label for="rl-koha">Koha record numbers (biblionumber) or ISBNs, one per line</label><textarea id="rl-koha" name="koha_ids" rows="4"></textarea></div>'
		. $field( 'section', 'Section (optional, e.g. Week 1)', '', 'text', ' maxlength="150"', 'rl-koha-' )
		. '</div><div class="sp-actions"><button class="sp-btn sp-btn--secondary" type="submit">Look up and add</button></div></form>';
	$out .= '<h3>From a CSV file</h3><form method="post" enctype="multipart/form-data">' . $tok . '<input type="hidden" name="action" value="csv">'
		. '<p class="sp-help">The first row names the columns: title (required), author, year, isbn, record_id (Koha biblionumber or Alma MMS ID), url, section, note, required (yes for essential reading). Download a list as CSV to see the layout.</p><div class="sp-form-grid">'
		. '<div class="sp-field"><label for="rl-csv">CSV file</label><input type="file" id="rl-csv" name="csv" accept=".csv,text/csv,text/plain" required></div>'
		. '<div class="sp-field"><label for="rl-mode">The titles in the file</label><select id="rl-mode" name="mode"><option value="replace">replace the titles of this list</option><option value="append">are added at the end</option></select></div>'
		. '</div><div class="sp-actions"><button class="sp-btn sp-btn--secondary" type="submit">Upload</button></div></form>';
	$out .= '<h3>By hand</h3><form method="post">' . $tok . '<input type="hidden" name="action" value="add"><div class="sp-form-grid">'
		. $field( 'title', 'Title', '', 'text', ' required maxlength="500"', 'rl-add-' ) . $field( 'author', 'Author', '', 'text', ' maxlength="300"', 'rl-add-' ) . $field( 'year', 'Year', '', 'text', ' maxlength="20"', 'rl-add-' )
		. $field( 'isbn', 'ISBN', '', 'text', ' maxlength="20"', 'rl-add-' ) . $field( 'record_id', 'Record number (Koha) or MMS ID (Alma)', '', 'text', ' maxlength="40"', 'rl-add-' )
		. $field( 'url', 'Link (online copy)', '', 'url', ' maxlength="1000" placeholder="https://…"', 'rl-add-' ) . $field( 'section', 'Section', '', 'text', ' maxlength="150"', 'rl-add-' ) . $field( 'note', 'Note for students', '', 'text', ' maxlength="500"', 'rl-add-' )
		. '<div class="sp-field"><span><input type="checkbox" id="rl-add-required" name="required" value="1"> <label for="rl-add-required">Essential reading</label></span></div>'
		. '</div><div class="sp-actions"><button class="sp-btn sp-btn--secondary" type="submit">Add the title</button></div></form></section>';

	$out .= '<section class="sp-admin-section" aria-labelledby="h-rl-del"><h2 id="h-rl-del">Delete</h2><form method="post" data-sp-confirm="Delete this reading list and its titles? Guide boxes that show it will say it is not available.">' . $tok
		. '<input type="hidden" name="action" value="delete"><button class="sp-btn sp-btn--danger" type="submit">Delete this reading list</button></form></section>';
} elseif ( $listId > 0 && ReadingList::ready() ) {
	$out .= sp_admin_notice( 'No such reading list.', 'error' ) . '<p><a href="reading_lists.php">All reading lists</a></p>';
}
$out .= '</div>';
print $out;
include( "../includes/footer.php" );
