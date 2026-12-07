<?php
/**
 * Chat console (4.8.8): answer "Ask a librarian" chats. Staff with the TalkBack permission. Switch "Available" on
 * to be offered to visitors (while this page is open); the queue, the conversation and new messages update every
 * few seconds (assets/js/admin/sp-chat-console.js, data from api.php). ?view=history lists finished chats,
 * ?session=N shows one transcript.
 * @since 4.8.8
 */
use SubjectsPlus\Control\LiveChat;
use SubjectsPlus\Core\Html;

$subcat     = "chat";
$page_title = "Chat";
include( "../includes/header.php" );

$e    = fn( $s ) => Html::e( (string) $s );
$view = (string) ( $_GET['view'] ?? '' );
$sid  = isset( $_GET['session'] ) && is_scalar( $_GET['session'] ) ? (int) $_GET['session'] : 0;
$tabs = '<nav class="sp-chat-tabs" aria-label="Chat"><a href="index.php"' . ( $view === '' && ! $sid ? ' aria-current="page"' : '' ) . '>Console</a> '
	. '<a href="index.php?view=history"' . ( $view === 'history' || $sid ? ' aria-current="page"' : '' ) . '>History</a>'
	. ( sp_has_role() ? ' <a href="../admin/chat.php">Chat setup</a>' : '' ) . '</nav>';
$out  = '<div class="sp-page sp-section-page">' . sp_section_head( 'Chat', 'Ask a librarian', 'Answer visitors\' questions live. While “Available” is on and this page is open, visitors can start a chat' . ( \SubjectsPlus\Core\Settings::get( 'chat.hours', 'library' ) === 'library' ? ' (during opening hours).' : '.' ) ) . $tabs;

if ( ! LiveChat::ready() ) {
	$out .= '<div class="sp-notice sp-notice--error" role="alert">Apply the pending database updates (Admin → Database Updates) to use chat.</div>';
} elseif ( $sid > 0 ) {
	// ------------------------------------------------------------ one transcript
	$s = LiveChat::session( $sid );
	if ( ! $s ) {
		$out .= '<p>No such chat.</p>';
	} else {
		$out .= '<section class="sp-admin-section" aria-labelledby="h-chat-t"><h2 id="h-chat-t">Chat ' . (int) $sid . ' · ' . $e( substr( (string) $s['created_at'], 0, 16 ) ) . '</h2>'
			. '<p class="sp-help">' . $e( trim( ( $s['visitor_name'] !== '' ? $s['visitor_name'] : 'Visitor' ) . ( $s['visitor_email'] !== '' ? ' <' . $s['visitor_email'] . '>' : '' ) ) )
			. ( $s['page'] !== '' ? ' · from ' . $e( $s['page'] ) : '' ) . ( (int) $s['rating'] ? ' · rated ' . (int) $s['rating'] . '/5' : '' ) . '</p><ol class="sp-chat-log">';
		foreach ( LiveChat::messages( $sid ) as $m ) {
			$who  = $m['from'] === 'staff' ? ( $m['name'] !== '' ? $m['name'] : 'Librarian' ) : ( $m['from'] === 'visitor' ? 'Visitor' : '' );
			$out .= '<li class="sp-chat-msg sp-chat-msg--' . $e( $m['from'] ) . '"><span class="sp-chat-msg__meta">' . $e( trim( $who . ' ' . $m['at'] ) ) . '</span><span class="sp-chat-msg__body">' . nl2br( $e( $m['body'] ) ) . '</span></li>';
		}
		$out .= '</ol><p><a href="index.php?view=history">Back to the history</a></p></section>';
	}
} elseif ( $view === 'history' ) {
	// ------------------------------------------------------------ history
	$c    = LiveChat::counts();
	$out .= '<p>Last 30 days: ' . $c['total'] . ' chats, ' . $c['answered'] . ' answered' . ( $c['rating'] !== null ? ', average rating ' . $c['rating'] . '/5' : '' ) . '. Chats are kept for ' . (int) \SubjectsPlus\Core\Settings::get( 'chat.keep_days', 90 ) . ' days.</p>';
	$rows = LiveChat::history( 200 );
	if ( ! $rows ) {
		$out .= '<p>No finished chats yet.</p>';
	} else {
		$out .= '<table class="sp-table"><thead><tr><th scope="col">Started</th><th scope="col">Visitor</th><th scope="col">Answered by</th><th scope="col">Messages</th><th scope="col">Rating</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$out .= '<tr><th scope="row"><a href="index.php?session=' . (int) $r['session_id'] . '">' . $e( substr( (string) $r['created_at'], 0, 16 ) ) . '</a></th><td>' . $e( $r['visitor_name'] !== '' ? $r['visitor_name'] : 'Visitor' ) . '</td>'
				. '<td>' . $e( trim( ( $r['fname'] ?? '' ) . ' ' . ( $r['lname'] ?? '' ) ) ?: '—' ) . '</td><td>' . (int) $r['n'] . '</td><td>' . ( (int) $r['rating'] ? (int) $r['rating'] . '/5' : '—' ) . '</td></tr>';
		}
		$out .= '</tbody></table>';
	}
} else {
	// ------------------------------------------------------------ console
	if ( LiveChat::mode() !== 'builtin' ) {
		$out .= '<div class="sp-notice sp-notice--warning" role="status">The built-in chat is not switched on, so visitors cannot start a chat. ' . ( sp_has_role() ? '<a href="../admin/chat.php">Chat setup</a>' : 'Ask an administrator (Admin → Chat setup).' ) . '</div>';
	}
	$out .= '<div class="sp-chat-console" id="sp-chat-console" data-api="api.php">'
		. '<div class="sp-chat-console__bar"><span><input type="checkbox" id="sp-chat-available" role="switch"> <label for="sp-chat-available"><strong>Available for chat</strong></label></span>'
		. ' <span id="sp-chat-presence" class="sp-help" role="status"></span>'
		. ' <button type="button" class="sp-btn sp-btn--secondary" id="sp-chat-notify" hidden>Notify me of new chats</button></div>'
		. '<div class="sp-chat-console__cols"><section class="sp-chat-queue" aria-labelledby="h-chat-q"><h2 id="h-chat-q">Chats</h2><ul id="sp-chat-queue" class="sp-chat-queue__list"></ul><p id="sp-chat-empty" class="sp-help">No chats at the moment.</p></section>'
		. '<section class="sp-chat-room" aria-labelledby="h-chat-room"><h2 id="h-chat-room">Choose a chat</h2><p id="sp-chat-who" class="sp-help"></p>'
		. '<ol id="sp-chat-log" class="sp-chat-log" aria-live="polite"></ol>'
		. '<form id="sp-chat-reply" class="sp-chat-reply" hidden><label for="sp-chat-text">Your answer</label><textarea id="sp-chat-text" rows="3" maxlength="2000"></textarea>'
		. '<div class="sp-actions"><button type="submit" class="sp-btn">Send</button><button type="button" class="sp-btn sp-btn--secondary" id="sp-chat-end">End the chat</button></div>'
		. '<p class="sp-help">Enter sends; Shift+Enter makes a new line.</p></form></section></div></div>';
	$out .= '<script src="' . $e( $AssetPath ) . 'js/admin/sp-chat-console.js?v=' . $e( \SubjectsPlus\Core\Version::current() ) . '"></script>';
}
$out .= '</div>';
print $out;
include( "../includes/footer.php" );
