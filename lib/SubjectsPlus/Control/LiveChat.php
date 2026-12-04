<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Hours;
use SubjectsPlus\Core\Settings;

/**
 * "Ask a librarian" chat (4.8.8).
 *
 * Built-in mode: a visitor starts a conversation from the chat button (assets/js/public/sp-chat.js →
 * subjects/chat.php) and staff with the TalkBack permission answer under Chat (control/chat/). The visitor holds a
 * random token for their conversation (only its SHA-256 is stored); both sides poll every few seconds. Chat is
 * offered while someone has marked themselves available in the console in the last minute and, unless
 * chat.hours = staff, the library is open (Admin → Institution Settings → Opening hours).
 * Other modes: Springshare LibChat (its widget inside the same panel) or only WhatsApp / Teams links, which are
 * shown in every mode when set.
 * Messages are plain text. Conversations are deleted after chat.keep_days.
 */
final class LiveChat {
	public const MAX_MESSAGE  = 2000;
	public const AGENT_TTL    = 60;   // seconds an agent counts as present after the last heartbeat
	public const IDLE_CLOSE   = 1800; // a conversation closes after 30 minutes without the visitor
	public const VISITOR_GONE = 90;

	public static function ready(): bool {
		return Schema::hasTable( 'sp_chat_session' ) && Schema::hasTable( 'sp_chat_message' ) && Schema::hasTable( 'sp_chat_agent' );
	}

	public static function mode(): string {
		$m = (string) Settings::get( 'chat.mode', 'off' );
		if ( $m === 'builtin' && ! self::ready() ) {
			return 'off';
		}
		if ( $m === 'libchat' && self::libchatScript() === '' ) {
			return self::links() ? 'links' : 'off';
		}
		if ( $m === 'links' && ! self::links() ) {
			return 'off';
		}

		return in_array( $m, array( 'builtin', 'libchat', 'links' ), true ) ? $m : 'off';
	}

	/** The LibChat script address when it is a Springshare (libanswers.com / libchat) https address, else ''. */
	public static function libchatScript(): string {
		$u = trim( (string) Settings::get( 'chat.libchat_script', '' ) );

		return preg_match( '#^https://[a-z0-9.-]+\.(libanswers\.com|libchat\.com|springshare\.com)(:\d+)?/[^\s"\'<>]*$#i', $u ) ? $u : '';
	}

	/** The id LibChat's script looks for (libchat_<hash>). */
	public static function libchatHash(): string {
		parse_str( (string) parse_url( self::libchatScript(), PHP_URL_QUERY ), $q );

		return isset( $q['hash'] ) && is_string( $q['hash'] ) && preg_match( '/^[A-Za-z0-9]{4,64}$/', $q['hash'] ) ? $q['hash'] : '';
	}

	/** WhatsApp and Teams links: [label => address]. */
	public static function links(): array {
		$out = array();
		$wa  = preg_replace( '/\D/', '', (string) Settings::get( 'chat.whatsapp', '' ) ) ?? '';
		if ( strlen( $wa ) >= 8 && strlen( $wa ) <= 15 ) {
			$out['whatsapp'] = 'https://wa.me/' . $wa;
		}
		$teams = trim( (string) Settings::get( 'chat.teams', '' ) );
		if ( preg_match( '#^https://teams\.(microsoft|live)\.com/[^\s"\'<>]+$#i', $teams ) ) {
			$out['teams'] = $teams;
		}

		return $out;
	}

	/** Script, connection and style hosts the Content-Security-Policy must allow on public pages (LibChat only). */
	public static function cspHosts(): array {
		if ( (string) Settings::get( 'chat.mode', 'off' ) !== 'libchat' || self::libchatScript() === '' ) {
			return array( 'script' => array(), 'connect' => array(), 'style' => array() );
		}
		$host = 'https://' . parse_url( self::libchatScript(), PHP_URL_HOST );
		$all  = array( $host, 'https://*.libanswers.com', 'https://*.libchat.com', 'https://*.springshare.com', 'https://*.libapps.com' );

		return array( 'script' => $all, 'connect' => array_merge( $all, array( 'wss://*.libanswers.com', 'wss://*.libchat.com' ) ), 'style' => $all );
	}

	// ------------------------------------------------------------------ availability

	/** Is the library open now (true when no hours are set)? */
	public static function libraryOpen(): bool {
		$st = Hours::status();

		return $st === null || $st[0];
	}

	public static function agentsOnline(): int {
		if ( ! self::ready() ) {
			return 0;
		}

		return (int) Schema::conn()->query( 'SELECT COUNT(*) FROM sp_chat_agent WHERE available = 1 AND seen_at > NOW() - INTERVAL ' . self::AGENT_TTL . ' SECOND' )->fetchColumn();
	}

	/** Can a visitor start a conversation now? */
	public static function online(): bool {
		if ( self::mode() !== 'builtin' ) {
			return false;
		}
		if ( Settings::get( 'chat.hours', 'library' ) === 'library' && ! self::libraryOpen() ) {
			return false;
		}

		return self::agentsOnline() > 0;
	}

	/** What the widget shows before a conversation. */
	public static function status(): array {
		$hours = Hours::status();

		return array(
			'mode'   => self::mode(),
			'online' => self::online(),
			'hours'  => $hours ? $hours[1] : '',
		);
	}

	// ------------------------------------------------------------------ visitor side

	/**
	 * Start a conversation. Returns [reason, session id, token]; reason "ok", "offline", "busy" (too many from this
	 * address), "invalid" (no question, too long, or the hidden field was filled in).
	 * @return array{0: string, 1: int, 2: string}
	 */
	public static function start( string $question, string $name, string $email, string $page, string $ip, string $trap = '' ): array {
		$question = self::clean( $question );
		$name     = mb_substr( self::clean( $name ), 0, 60 );
		$email    = strtolower( trim( $email ) );
		if ( $trap !== '' || $question === '' || FormGuard::links( $question ) > 3 || ( $email !== '' && ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) || strlen( $email ) > 254 ) {
			return array( 'invalid', 0, '' );
		}
		if ( ! self::online() ) {
			return array( 'offline', 0, '' );
		}
		if ( RateLimiter::ready() && ! RateLimiter::hit( 'chat:start:' . $ip, (int) Settings::get( 'chat.per_hour', 6 ), 3600 )[0] ) {
			return array( 'busy', 0, '' );
		}
		$token = bin2hex( random_bytes( 32 ) );
		$db    = Schema::conn();
		$db->prepare( "INSERT INTO sp_chat_session (token_hash, visitor_name, visitor_email, page, status, created_at, visitor_seen_at) VALUES (?, ?, ?, ?, 'waiting', NOW(), NOW())" )
			->execute( array( hash( 'sha256', $token ), $name, Settings::get( 'chat.ask_email', true ) ? $email : '', mb_substr( self::pagePath( $page ), 0, 300 ) ) );
		$id = (int) $db->lastInsertId();
		self::add( $id, 'visitor', 0, $question );
		if ( random_int( 1, 50 ) === 1 ) {
			self::purge();
		}

		return array( 'ok', $id, $token );
	}

	/** The conversation of a visitor's token, or null. */
	public static function bySession( int $id, string $token ): ?array {
		if ( $id <= 0 || ! preg_match( '/^[0-9a-f]{64}$/', $token ) || ! self::ready() ) {
			return null;
		}
		$st = Schema::conn()->prepare( 'SELECT * FROM sp_chat_session WHERE session_id = ?' );
		$st->execute( array( $id ) );
		$s = $st->fetch( \PDO::FETCH_ASSOC );

		return $s && hash_equals( (string) $s['token_hash'], hash( 'sha256', $token ) ) ? $s : null;
	}

	/** A visitor's message: "ok", "closed", "busy" or "invalid". */
	public static function visitorSays( array $s, string $body ): string {
		$body = self::clean( $body );
		if ( $body === '' ) {
			return 'invalid';
		}
		if ( $s['status'] === 'closed' ) {
			return 'closed';
		}
		if ( RateLimiter::ready() && ! RateLimiter::hit( 'chat:msg:' . $s['session_id'], 40, 600 )[0] ) {
			return 'busy';
		}
		self::add( (int) $s['session_id'], 'visitor', 0, $body );
		self::touchVisitor( (int) $s['session_id'] );

		return 'ok';
	}

	public static function touchVisitor( int $id ): void {
		Schema::conn()->prepare( 'UPDATE sp_chat_session SET visitor_seen_at = NOW() WHERE session_id = ?' )->execute( array( $id ) );
	}

	public static function close( int $id, string $by, int $rating = 0 ): void {
		$s = self::session( $id );
		if ( ! $s ) {
			return;
		}
		if ( $s['status'] !== 'closed' ) {
			Schema::conn()->prepare( "UPDATE sp_chat_session SET status = 'closed', closed_at = NOW() WHERE session_id = ?" )->execute( array( $id ) );
			self::add( $id, 'system', 0, $by === 'visitor' ? 'The visitor ended the chat.' : ( $by === 'idle' ? 'The chat was closed after a long pause.' : 'The librarian ended the chat.' ) );
		}
		if ( $rating >= 1 && $rating <= 5 ) {
			Schema::conn()->prepare( 'UPDATE sp_chat_session SET rating = ? WHERE session_id = ?' )->execute( array( $rating, $id ) );
		}
	}

	// ------------------------------------------------------------------ messages

	public static function add( int $session, string $sender, int $staffId, string $body ): int {
		$db = Schema::conn();
		$db->prepare( 'INSERT INTO sp_chat_message (session_id, sender, staff_id, body, created_at) VALUES (?, ?, ?, ?, NOW())' )
			->execute( array( $session, $sender, $staffId, mb_substr( $body, 0, self::MAX_MESSAGE ) ) );

		return (int) $db->lastInsertId();
	}

	/**
	 * Messages after $after, for the visitor (staff shown by first name) or staff.
	 * @return array<int, array{id: int, from: string, name: string, body: string, at: string}>
	 */
	public static function messages( int $session, int $after = 0 ): array {
		$st = Schema::conn()->prepare( 'SELECT m.message_id, m.sender, m.body, m.created_at, s.fname FROM sp_chat_message m LEFT JOIN staff s ON s.staff_id = m.staff_id
			WHERE m.session_id = ? AND m.message_id > ? ORDER BY m.message_id LIMIT 200' );
		$st->execute( array( $session, $after ) );
		$out = array();
		foreach ( $st->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
			$out[] = array( 'id' => (int) $r['message_id'], 'from' => (string) $r['sender'], 'name' => $r['sender'] === 'staff' ? (string) ( $r['fname'] ?? '' ) : '',
				'body' => (string) $r['body'], 'at' => substr( (string) $r['created_at'], 11, 5 ) );
		}

		return $out;
	}

	// ------------------------------------------------------------------ staff side

	public static function session( int $id ): ?array {
		$st = Schema::conn()->prepare( 'SELECT * FROM sp_chat_session WHERE session_id = ?' );
		$st->execute( array( $id ) );
		$s = $st->fetch( \PDO::FETCH_ASSOC );

		return $s ?: null;
	}

	/** Heartbeat from the console; $available null keeps the current choice. Returns the choice. */
	public static function heartbeat( int $staffId, ?bool $available = null ): bool {
		$db = Schema::conn();
		if ( $available === null ) {
			$st = $db->prepare( 'SELECT available FROM sp_chat_agent WHERE staff_id = ?' );
			$st->execute( array( $staffId ) );
			$available = (bool) $st->fetchColumn();
		}
		$db->prepare( 'INSERT INTO sp_chat_agent (staff_id, available, seen_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE available = VALUES(available), seen_at = VALUES(seen_at)' )
			->execute( array( $staffId, $available ? 1 : 0 ) );

		return $available;
	}

	/**
	 * Open conversations (waiting first) and those closed in the last hour, with the last message.
	 * Conversations whose visitor left more than 30 minutes ago are closed here.
	 */
	public static function queue(): array {
		$db = Schema::conn();
		foreach ( $db->query( "SELECT session_id FROM sp_chat_session WHERE status <> 'closed' AND visitor_seen_at < NOW() - INTERVAL " . self::IDLE_CLOSE . ' SECOND' )->fetchAll( \PDO::FETCH_COLUMN ) as $id ) {
			self::close( (int) $id, 'idle' );
		}
		$rows = $db->query( "SELECT s.session_id, s.visitor_name, s.visitor_email, s.page, s.status, s.staff_id, s.created_at, s.closed_at, st.fname,
				(s.visitor_seen_at > NOW() - INTERVAL " . self::VISITOR_GONE . " SECOND) AS here,
				(SELECT MAX(message_id) FROM sp_chat_message m WHERE m.session_id = s.session_id) AS last_id,
				(SELECT body FROM sp_chat_message m WHERE m.session_id = s.session_id AND m.sender = 'visitor' ORDER BY message_id DESC LIMIT 1) AS last_visitor
			FROM sp_chat_session s LEFT JOIN staff st ON st.staff_id = s.staff_id
			WHERE s.status <> 'closed' OR s.closed_at > NOW() - INTERVAL 1 HOUR
			ORDER BY (s.status = 'waiting') DESC, (s.status = 'closed'), s.created_at DESC LIMIT 50" )->fetchAll( \PDO::FETCH_ASSOC );
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array( 'id' => (int) $r['session_id'], 'name' => (string) $r['visitor_name'], 'email' => (string) $r['visitor_email'], 'page' => (string) $r['page'],
				'status' => (string) $r['status'], 'staff' => (string) ( $r['fname'] ?? '' ), 'staff_id' => (int) $r['staff_id'], 'started' => substr( (string) $r['created_at'], 11, 5 ),
				'here' => (bool) $r['here'], 'last' => (int) $r['last_id'], 'preview' => mb_substr( (string) $r['last_visitor'], 0, 90 ) );
		}

		return $out;
	}

	/** A librarian's reply: "ok", "closed" or "invalid". The first reply takes the conversation. */
	public static function staffSays( int $id, int $staffId, string $body ): string {
		$s    = self::session( $id );
		$body = self::clean( $body );
		if ( ! $s || $body === '' ) {
			return 'invalid';
		}
		if ( $s['status'] === 'closed' ) {
			return 'closed';
		}
		if ( $s['status'] === 'waiting' ) {
			Schema::conn()->prepare( "UPDATE sp_chat_session SET status = 'active', staff_id = ? WHERE session_id = ?" )->execute( array( $staffId, $id ) );
		}
		self::add( $id, 'staff', $staffId, $body );

		return 'ok';
	}

	/** Closed conversations, newest first (History). */
	public static function history( int $limit = 100, int $offset = 0 ): array {
		$st = Schema::conn()->prepare( "SELECT s.*, st.fname, st.lname, (SELECT COUNT(*) FROM sp_chat_message m WHERE m.session_id = s.session_id AND m.sender <> 'system') AS n
			FROM sp_chat_session s LEFT JOIN staff st ON st.staff_id = s.staff_id WHERE s.status = 'closed' ORDER BY s.created_at DESC LIMIT " . max( 1, min( 500, $limit ) ) . ' OFFSET ' . max( 0, $offset ) );
		$st->execute();

		return $st->fetchAll( \PDO::FETCH_ASSOC );
	}

	/** Counts for the console: conversations in the last 30 days, answered, average rating. */
	public static function counts(): array {
		$r = Schema::conn()->query( "SELECT COUNT(*) AS total, SUM(staff_id > 0) AS answered, AVG(NULLIF(rating, 0)) AS rating FROM sp_chat_session WHERE created_at > NOW() - INTERVAL 30 DAY" )->fetch( \PDO::FETCH_ASSOC );

		return array( 'total' => (int) ( $r['total'] ?? 0 ), 'answered' => (int) ( $r['answered'] ?? 0 ), 'rating' => $r['rating'] !== null ? round( (float) $r['rating'], 1 ) : null );
	}

	public static function purge(): int {
		$days = max( 7, (int) Settings::get( 'chat.keep_days', 90 ) );
		$db   = Schema::conn();
		$ids  = $db->query( 'SELECT session_id FROM sp_chat_session WHERE created_at < NOW() - INTERVAL ' . $days . ' DAY' )->fetchAll( \PDO::FETCH_COLUMN );
		foreach ( array_chunk( array_map( 'intval', $ids ), 200 ) as $chunk ) {
			$in = implode( ',', $chunk );
			$db->exec( "DELETE FROM sp_chat_message WHERE session_id IN ($in)" );
			$db->exec( "DELETE FROM sp_chat_session WHERE session_id IN ($in)" );
		}

		return count( $ids );
	}

	// ------------------------------------------------------------------ helpers

	/** Plain text: no markup, no control characters except new lines, at most 2000 characters. */
	public static function clean( string $s ): string {
		$s = str_replace( "\r", '', $s );
		$s = preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/u', '', $s ) ?? '';
		$s = preg_replace( "/\n{3,}/", "\n\n", $s ) ?? '';

		return mb_substr( trim( $s ), 0, self::MAX_MESSAGE );
	}

	/** Only the path and query of the page the visitor was on (no other site). */
	public static function pagePath( string $url ): string {
		$p = parse_url( $url );
		if ( ! is_array( $p ) || ( isset( $p['host'] ) && strcasecmp( $p['host'], (string) preg_replace( '/:\d+$/', '', (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ) ) !== 0 && strcasecmp( $p['host'], (string) parse_url( (string) ( $GLOBALS['BaseURL'] ?? '' ), PHP_URL_HOST ) ) !== 0 ) ) {
			return '';
		}

		return ( $p['path'] ?? '' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
	}
}
