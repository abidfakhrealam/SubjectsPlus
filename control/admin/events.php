<?php
/**
 * Admin → Events: list, search, filter, create, edit, publish / schedule, cancel and delete
 * (deleted events go to the Recycle Bin). Permission: administrators and staff with "events".
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Events;
use SubjectsPlus\Core\Html;

$subsubcat  = "";
$subcat     = "";
$page_title = "Events";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
if ( ! sp_has_role( 'events' ) ) {
	print '<div class="sp-admin-page">' . sp_admin_notice( 'You need the “events” permission to manage events (Admin → Users).', 'error' ) . '</div>';
	include( "../includes/footer.php" );
	exit;
}
if ( ! Events::ready() ) {
	print '<div class="sp-admin-page">' . sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to use events.', 'error' ) . '</div>';
	include( "../includes/footer.php" );
	exit;
}

$staff  = (int) ( $_SESSION['staff_id'] ?? 0 );
$notice = '';
$errors = array();
$mode   = isset( $_GET['edit'] ) || isset( $_GET['new'] ) ? 'form' : 'list';
$id     = (int) ( $_GET['edit'] ?? 0 );
$ev     = $id ? Events::get( $id ) : null;
if ( $id && ! $ev ) {
	$notice = sp_admin_notice( 'That event does not exist or is in the Recycle Bin.', 'error' );
	$mode   = 'list';
}

if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( isset( $_POST['delete'] ) ) {
		$did = (int) $_POST['delete'];
		if ( Events::softDelete( $did, $staff ) ) {
			AuditLog::add( 'event.delete', 'event', (string) $did, 'Moved an event to the recycle bin' );
			$notice = sp_admin_notice( 'Event moved to the Recycle Bin. You can restore it from Admin → Recycle Bin.' );
		}
		$mode = 'list';
	} elseif ( isset( $_POST['add_category'] ) ) {
		$err    = Events::addCategory( (string) ( $_POST['category_name'] ?? '' ) );
		$notice = $err ? sp_admin_notice( $err, 'error' ) : sp_admin_notice( 'Category added.' );
		$mode   = 'list';
	} elseif ( isset( $_POST['save'] ) ) {
		list( $clean, $errors ) = Events::validate( $_POST );
		if ( $errors ) {
			$notice = sp_admin_notice( 'The event was not saved: ' . count( $errors ) . ' field(s) need attention.', 'error' );
			$ev     = array_merge( (array) $ev, $_POST );
			$mode   = 'form';
		} else {
			$newId = Events::save( $clean, $id, $staff );
			AuditLog::add( $id ? 'event.update' : 'event.create', 'event', (string) $newId, ( $id ? 'Updated' : 'Created' ) . ' an event', array( 'status' => $clean['status'] ) );
			$notice = sp_admin_notice( 'Event saved.' . ( $clean['status'] === 'published' && $clean['publish_at'] && $clean['publish_at'] > date( 'Y-m-d H:i:s' ) ? ' It will appear on the public site on ' . $clean['publish_at'] . '.' : '' ) );
			$mode   = 'list';
		}
	}
}

$token = sp_h( sp_csrf_token() );
$cats  = Events::categories();
$val   = function ( $k, $d = '' ) use ( &$ev ) {
	$v = $ev[ $k ] ?? $d;
	if ( in_array( $k, array( 'starts_at', 'ends_at', 'publish_at' ), true ) && $v ) {
		$v = str_replace( ' ', 'T', substr( (string) $v, 0, 16 ) );
	}

	return (string) $v;
};
$field = function ( $name, $label, $control, $help = '' ) use ( &$errors ) {
	$err = $errors[ $name ] ?? '';
	$ids = trim( ( $help ? "h-$name " : '' ) . ( $err ? "e-$name" : '' ) );
	$control = str_replace( '%ARIA%', ( $ids ? ' aria-describedby="' . $ids . '"' : '' ) . ( $err ? ' aria-invalid="true"' : '' ), $control );

	return '<div class="sp-field' . ( $err ? ' sp-field--error' : '' ) . '"><label for="ev-' . $name . '">' . Html::e( $label ) . '</label>' . $control
		. ( $help ? '<span class="sp-help" id="h-' . $name . '">' . Html::e( $help ) . '</span>' : '' ) . ( $err ? '<span class="sp-field-error" id="e-' . $name . '">' . Html::e( $err ) . '</span>' : '' ) . '</div>';
};
$opts = function ( array $o, string $cur ) {
	$h = '';
	foreach ( $o as $k => $l ) {
		$h .= '<option value="' . Html::e( $k ) . '"' . ( (string) $k === $cur ? ' selected' : '' ) . '>' . Html::e( $l ) . '</option>';
	}

	return $h;
};

if ( $mode === 'form' ) {
	$out  = sp_admin_page_start( $id ? 'Edit event' : 'New event', 'Times use the site time zone (' . date_default_timezone_get() . ').', array( 'Events' => 'events.php' ) ) . $notice;
	$catOpts = array( '' => '(none)' );
	foreach ( $cats as $c ) {
		$catOpts[ $c['category_id'] ] = $c['name'];
	}
	$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . $token . '">'
	      . '<section class="sp-admin-section"><h2>About the event</h2><div class="sp-form-grid">'
	      . $field( 'title', 'Title', '<input type="text" id="ev-title" name="title" required maxlength="200" value="' . Html::e( $val( 'title' ) ) . '"%ARIA%>' )
	      . $field( 'category_id', 'Category', '<select id="ev-category_id" name="category_id"%ARIA%>' . $opts( $catOpts, $val( 'category_id' ) ) . '</select>' )
	      . $field( 'summary', 'Short summary', '<textarea id="ev-summary" name="summary" rows="2" maxlength="500"%ARIA%>' . Html::e( $val( 'summary' ) ) . '</textarea>', 'Shown in lists and calendar feeds.' )
	      . $field( 'speakers', 'Speakers / presenters', '<input type="text" id="ev-speakers" name="speakers" value="' . Html::e( $val( 'speakers' ) ) . '"%ARIA%>' )
	      . '</div>' . $field( 'description', 'Description', '<textarea id="ev-description" name="description" rows="8"%ARIA%>' . Html::e( $val( 'description' ) ) . '</textarea>', 'Paragraphs, bold, italic, lists, headings and links are kept; other markup is removed.' )
	      . '</section><section class="sp-admin-section"><h2>When</h2><div class="sp-form-grid">'
	      . $field( 'starts_at', 'Starts', '<input type="datetime-local" id="ev-starts_at" name="starts_at" required value="' . Html::e( $val( 'starts_at' ) ) . '"%ARIA%>' )
	      . $field( 'ends_at', 'Ends', '<input type="datetime-local" id="ev-ends_at" name="ends_at" value="' . Html::e( $val( 'ends_at' ) ) . '"%ARIA%>' )
	      . '<div class="sp-field"><span><input type="checkbox" id="ev-all_day" name="all_day" value="1"' . ( $val( 'all_day' ) ? ' checked' : '' ) . '> <label for="ev-all_day">All-day event</label></span></div>'
	      . $field( 'recurrence', 'Repeats', '<select id="ev-recurrence" name="recurrence"%ARIA%>' . $opts( Events::RECURRENCE, $val( 'recurrence', 'none' ) ) . '</select>' )
	      . $field( 'recurrence_until', 'Repeat until', '<input type="date" id="ev-recurrence_until" name="recurrence_until" value="' . Html::e( $val( 'recurrence_until' ) ) . '"%ARIA%>', 'Needed when the event repeats.' )
	      . '</div></section><section class="sp-admin-section"><h2>Where</h2><div class="sp-form-grid">'
	      . $field( 'location_type', 'Format', '<select id="ev-location_type" name="location_type"%ARIA%>' . $opts( Events::LOCATION_TYPES, $val( 'location_type', 'physical' ) ) . '</select>' )
	      . $field( 'location_name', 'Place (room, building)', '<input type="text" id="ev-location_name" name="location_name" value="' . Html::e( $val( 'location_name' ) ) . '"%ARIA%>' )
	      . $field( 'location_address', 'Address', '<input type="text" id="ev-location_address" name="location_address" value="' . Html::e( $val( 'location_address' ) ) . '"%ARIA%>' )
	      . $field( 'online_url', 'Online meeting address', '<input type="url" id="ev-online_url" name="online_url" value="' . Html::e( $val( 'online_url' ) ) . '" placeholder="https://…"%ARIA%>' )
	      . $field( 'registration_url', 'Registration link', '<input type="url" id="ev-registration_url" name="registration_url" value="' . Html::e( $val( 'registration_url' ) ) . '" placeholder="https://…"%ARIA%>' )
	      . $field( 'capacity', 'Places available', '<input type="number" min="0" id="ev-capacity" name="capacity" value="' . Html::e( $val( 'capacity' ) ) . '"%ARIA%>' )
	      . '</div></section><section class="sp-admin-section"><h2>Publication</h2><div class="sp-form-grid">'
	      . $field( 'status', 'Status', '<select id="ev-status" name="status"%ARIA%>' . $opts( Events::STATUSES, $val( 'status', 'draft' ) ) . '</select>', 'Drafts are never shown. Cancelled events stay visible with the note below.' )
	      . $field( 'publish_at', 'Publish on', '<input type="datetime-local" id="ev-publish_at" name="publish_at" value="' . Html::e( $val( 'publish_at' ) ) . '"%ARIA%>', 'Optional: a published event stays hidden until this time.' )
	      . $field( 'cancellation_note', 'Cancellation note', '<input type="text" id="ev-cancellation_note" name="cancellation_note" maxlength="500" value="' . Html::e( $val( 'cancellation_note' ) ) . '"%ARIA%>' )
	      . '</div></section><div class="sp-actions"><button class="sp-btn" name="save" value="1">Save event</button><a class="sp-btn sp-btn--secondary" href="events.php">Cancel</a>'
	      . ( $id && ! empty( $ev['slug'] ) ? '<a class="sp-btn sp-btn--secondary" href="' . Html::e( $PublicPath . 'event.php?e=' . rawurlencode( (string) $ev['slug'] ) ) . '" target="_blank" rel="noopener">View on site</a>' : '' )
	      . '</div></form></div><script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
	print $out;
	include( "../includes/footer.php" );
	exit;
}

// list
$f     = array( 'q' => trim( (string) ( $_GET['q'] ?? '' ) ), 'status' => (string) ( $_GET['status'] ?? '' ), 'when' => (string) ( $_GET['when'] ?? 'upcoming' ) );
$page  = max( 1, (int) ( $_GET['page'] ?? 1 ) );
list( $rows, $total ) = Events::adminList( $f, $page );
$pages = max( 1, (int) ceil( $total / 25 ) );
$out   = sp_admin_page_start( 'Events', 'Workshops, talks, classes and exhibitions shown on the public Events page and in the calendar feed.' ) . $notice;
$out  .= '<div class="sp-actions" style="margin-top:0"><a class="sp-btn" href="events.php?new=1">New event</a><a class="sp-btn sp-btn--secondary" href="' . Html::e( $PublicPath ) . 'events.php" target="_blank" rel="noopener">Public events page</a><a class="sp-btn sp-btn--secondary" href="recycle_bin.php">Recycle Bin</a></div>';
$out  .= '<form method="get" class="sp-admin-section sp-cluster" role="search" aria-label="Filter events"><div class="sp-field"><label for="q">Search</label><input type="text" id="q" name="q" value="' . Html::e( $f['q'] ) . '"></div>'
       . '<div class="sp-field"><label for="st">Status</label><select id="st" name="status">' . $opts( array( '' => 'Any' ) + Events::STATUSES, $f['status'] ) . '</select></div>'
       . '<div class="sp-field"><label for="wh">When</label><select id="wh" name="when">' . $opts( array( 'upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All' ), $f['when'] ) . '</select></div>'
       . '<button class="sp-btn">Filter</button></form>';
if ( ! $rows ) {
	$out .= '<div class="sp-empty">No events match. <a href="events.php?new=1">Create an event</a>.</div>';
} else {
	$out .= '<div class="sp-admin-section"><table class="sp-table"><caption class="sp-visually-hidden">Events, ' . $total . ' found</caption><thead><tr><th scope="col">Event</th><th scope="col">Starts</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$pending = $r['status'] === 'published' && $r['publish_at'] && $r['publish_at'] > date( 'Y-m-d H:i:s' );
		$out    .= '<tr><td><a href="events.php?edit=' . (int) $r['event_id'] . '">' . Html::e( $r['title'] ) . '</a>' . ( $r['recurrence'] !== 'none' ? ' <span class="sp-badge">repeats</span>' : '' )
		         . ( $r['category'] ? '<br><span class="sp-meta">' . Html::e( $r['category'] ) . '</span>' : '' ) . '</td><td>' . Html::e( substr( $r['starts_at'], 0, 16 ) ) . '</td>'
		         . '<td><span class="sp-badge' . ( $r['status'] === 'published' && ! $pending ? ' sp-badge--success' : ( $r['status'] === 'cancelled' ? ' sp-badge--danger' : '' ) ) . '">' . Html::e( $pending ? 'Scheduled' : Events::STATUSES[ $r['status'] ] ) . '</span></td>'
		         . '<td><form method="post" data-sp-confirm="Move “' . Html::e( $r['title'] ) . '” to the Recycle Bin?"><input type="hidden" name="sp_csrf" value="' . $token . '"><button class="sp-btn sp-btn--danger" name="delete" value="' . (int) $r['event_id'] . '">Delete<span class="sp-visually-hidden"> ' . Html::e( $r['title'] ) . '</span></button></form></td></tr>';
	}
	$out .= '</tbody></table>';
	if ( $pages > 1 ) {
		$out .= '<nav aria-label="Pages"><ul class="sp-pagination">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$out .= '<li>' . ( $i === $page ? '<span aria-current="page">' . $i . '</span>' : '<a href="?' . Html::e( http_build_query( $f + array( 'page' => $i ) ) ) . '">' . $i . '</a>' ) . '</li>';
		}
		$out .= '</ul></nav>';
	}
	$out .= '</div>';
}
$out .= '<section class="sp-admin-section"><h2>Categories</h2><p>' . ( $cats ? Html::e( implode( ', ', array_column( $cats, 'name' ) ) ) : 'None yet.' ) . '</p>'
      . '<form method="post" class="sp-cluster"><input type="hidden" name="sp_csrf" value="' . $token . '"><label for="cat">New category</label> <input type="text" id="cat" name="category_name" maxlength="100"> <button class="sp-btn" name="add_category" value="1">Add</button></form></section></div>';
$out .= '<script src="' . sp_h( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
