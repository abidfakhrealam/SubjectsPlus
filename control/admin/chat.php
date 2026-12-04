<?php
/**
 * Admin → Chat setup (4.8.8): the "Ask a librarian" button of the public pages. Built-in chat (answered under Chat
 * by staff with the TalkBack permission), Springshare LibChat, or only WhatsApp / Teams links.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\LiveChat;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Hours;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Chat setup";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors = array();
$notice = '';
if ( ! \SubjectsPlus\Core\Db::hasTable( 'sp_setting' ) ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to save these settings.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$input = sp_admin_posted_settings( sp_admin_keys( array( 'chat' ) ) );
	$wa    = trim( (string) ( $input['chat.whatsapp'] ?? '' ) );
	if ( $wa !== '' && ( ! preg_match( '/^\+?[\d\s().-]+$/', $wa ) || strlen( (string) preg_replace( '/\D/', '', $wa ) ) < 8 || strlen( (string) preg_replace( '/\D/', '', $wa ) ) > 15 ) ) {
		$errors['chat.whatsapp'] = 'The full international number: country code and number, e.g. +91 98765 43210.';
	}
	$teams = trim( (string) ( $input['chat.teams'] ?? '' ) );
	if ( $teams !== '' && ! preg_match( '#^https://teams\.(microsoft|live)\.com/[^\s"\'<>]+$#i', $teams ) ) {
		$errors['chat.teams'] = 'A Teams link starting with https://teams.microsoft.com/ (for example https://teams.microsoft.com/l/chat/0/0?users=library@example.edu).';
	}
	$lc = trim( (string) ( $input['chat.libchat_script'] ?? '' ) );
	if ( $lc !== '' && ! preg_match( '#^https://[a-z0-9.-]+\.(libanswers\.com|libchat\.com|springshare\.com)(:\d+)?/[^\s"\'<>]*$#i', $lc ) ) {
		$errors['chat.libchat_script'] = 'The address of LibChat\'s script, from LibAnswers → LibChat → Widgets → Embed code: https://….libanswers.com/load_chat.php?hash=…';
	}
	if ( ( $input['chat.mode'] ?? '' ) === 'libchat' && $lc === '' && ! isset( $errors['chat.libchat_script'] ) ) {
		$errors['chat.libchat_script'] = 'Needed for LibChat.';
	}
	if ( ( $input['chat.mode'] ?? '' ) === 'links' && $wa === '' && $teams === '' ) {
		$errors['chat.whatsapp'] = 'Give a WhatsApp number or a Teams link (or both).';
	}
	if ( ! $errors ) {
		$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
	}
	if ( $errors ) {
		$notice = sp_admin_notice( 'Nothing was saved: ' . count( $errors ) . ' field(s) need attention (marked below).', 'error' );
	} else {
		AuditLog::add( 'settings.update', 'settings', 'chat', 'Updated chat setup', array( 'values' => $input ) );
		$notice = sp_admin_notice( 'Chat setup saved.' );
	}
}

$values = Settings::all();
if ( $errors && isset( $input ) ) {
	$values = array_merge( $values, $input );
}
$out = sp_admin_page_start( 'Chat setup', 'An “Ask a librarian” button on every public page. With the built-in chat, staff with the TalkBack permission answer under Chat; the button shows “online” while someone has marked themselves available there.' ) . $notice;
if ( ! LiveChat::ready() ) {
	$out .= sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to use the built-in chat.', 'error' );
}
if ( ( $values['chat.hours'] ?? '' ) === 'library' && ! Hours::configured() ) {
	$out .= sp_admin_notice( 'No opening hours are set (Admin → Institution Settings → Opening hours), so chat is offered whenever someone is available.', 'warning' );
}
$out .= '<form method="post" novalidate><input type="hidden" name="sp_csrf" value="' . Html::e( sp_csrf_token() ) . '">'
	. '<section class="sp-admin-section" aria-labelledby="h-chat-m"><h2 id="h-chat-m">Chat</h2><div class="sp-form-grid">'
	. sp_admin_field( 'chat.mode', $values['chat.mode'], $errors )
	. sp_admin_field( 'chat.hours', $values['chat.hours'], $errors, 'Built-in chat only. LibChat follows its own schedule.' )
	. sp_admin_field( 'chat.title', $values['chat.title'], $errors )
	. sp_admin_field( 'chat.welcome', $values['chat.welcome'], $errors )
	. sp_admin_field( 'chat.offline', $values['chat.offline'], $errors, 'Shown with today\'s opening hours and the other ways to reach you.' )
	. '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-chat-b"><h2 id="h-chat-b">Built-in chat</h2><div class="sp-form-grid">'
	. sp_admin_field( 'chat.ask_email', $values['chat.ask_email'], $errors )
	. sp_admin_field( 'chat.per_hour', $values['chat.per_hour'], $errors, 'Keeps automated or abusive use down. Every chat also has a limit of 40 messages per 10 minutes.' )
	. sp_admin_field( 'chat.keep_days', $values['chat.keep_days'], $errors, 'Older conversations are deleted. Chats store no addresses; only the name and email the visitor chose to give.' )
	. '</div><p><a href="../chat/">Open the chat console</a></p></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-chat-l"><h2 id="h-chat-l">LibChat</h2><p class="sp-help">In LibAnswers: LibChat → Widgets → choose an in-page widget → copy the address of the script (load_chat.php?hash=…). It is loaded into the chat panel, and its servers are allowed by the Content-Security-Policy on public pages.</p><div class="sp-form-grid">'
	. sp_admin_field( 'chat.libchat_script', $values['chat.libchat_script'], $errors )
	. '</div></section>'
	. '<section class="sp-admin-section" aria-labelledby="h-chat-o"><h2 id="h-chat-o">Other ways to reach you</h2><p class="sp-help">Shown in the chat panel in every mode (and alone with “Only the WhatsApp and Teams links”). They open the visitor\'s own WhatsApp or Teams; those conversations are not kept here.</p><div class="sp-form-grid">'
	. sp_admin_field( 'chat.whatsapp', $values['chat.whatsapp'], $errors )
	. sp_admin_field( 'chat.teams', $values['chat.teams'], $errors )
	. '</div></section>'
	. '<div class="sp-actions"><button type="submit" class="sp-btn" name="save" value="1">Save chat setup</button></div></form></div>';
$out .= '<script src="' . Html::e( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
