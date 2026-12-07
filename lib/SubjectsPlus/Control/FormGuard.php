<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

/**
 * Protection of the public forms against automated spam (4.8.6): TalkBack, the e-resource request form and the
 * search problem report. Admin → Security → Forms sets it per form.
 *
 * Always on: a signed form token (from this site, used once, at most 2 hours old), a hidden trap field, a
 * minimum time between showing the form and sending it, a limit per address per hour and a limit of links per
 * message. Optional challenge: "builtin" (the browser finds a small proof-of-work, assets/js/public/sp-form-guard.js;
 * nothing leaves the server) or Cloudflare Turnstile, hCaptcha or reCAPTCHA v3. A form with a challenge refuses
 * anything that does not pass it, including a missing answer or an unreachable service (fail closed).
 *
 * Public pages start no session, so the token carries its own data: "<form>.<issued>.<nonce>.<hmac>".
 */
final class FormGuard {
	public const FORMS      = array( 'talkback' => 'TalkBack (Ask a question)', 'request' => 'Suggest an e-resource', 'problem' => 'Search problem report' );
	public const CHALLENGES = array( 'off', 'builtin', 'turnstile', 'hcaptcha', 'recaptcha' );
	public const SERVICES   = array( 'turnstile', 'hcaptcha', 'recaptcha' );
	public const POW_BITS   = 14;     // about 16 000 tries on average: well under a second in a browser
	public const MAX_AGE    = 7200;   // a form may stay open two hours
	public const TRAP       = 'sp_website';

	/** Settings of one form, with defaults. */
	public static function config( string $form ): array {
		$def = array(
			'talkback' => array( 'open' => true, 'challenge' => 'builtin', 'per_hour' => 5, 'min_seconds' => 4, 'max_links' => 2 ),
			'request'  => array( 'open' => true, 'challenge' => 'off', 'per_hour' => 3, 'min_seconds' => 3, 'max_links' => 3 ),
			'problem'  => array( 'open' => false, 'challenge' => 'builtin', 'per_hour' => 5, 'min_seconds' => 3, 'max_links' => 1 ),
		)[ $form ] ?? array( 'open' => true, 'challenge' => 'off', 'per_hour' => 5, 'min_seconds' => 3, 'max_links' => 2 );
		$out = array();
		foreach ( $def as $k => $v ) {
			$out[ $k ] = Settings::get( 'forms.' . $form . '.' . $k, $v );
		}
		if ( ! in_array( $out['challenge'], self::CHALLENGES, true ) ) {
			$out['challenge'] = 'builtin';
		}
		if ( in_array( $out['challenge'], self::SERVICES, true ) && ( self::service() !== $out['challenge'] || self::siteKey() === '' || self::secret() === '' ) ) {
			$out['challenge'] = 'builtin'; // a service without its keys: never fall back to no check at all
		}

		return $out;
	}

	public static function service(): string {
		$s = (string) Settings::get( 'forms.captcha_service', 'turnstile' );

		return in_array( $s, self::SERVICES, true ) ? $s : 'turnstile';
	}

	public static function siteKey(): string {
		return trim( (string) Settings::get( 'forms.captcha_site_key', '' ) );
	}

	/** The service's secret key, stored encrypted ("e1:…"). */
	public static function secret(): string {
		return self::decryptSecret( (string) Settings::get( 'forms.captcha_secret', '' ) );
	}

	/** Read a value written by encryptSecret() (also used for the reading-list connector keys, 4.8.8). */
	public static function decryptSecret( string $v ): string {
		if ( strpos( $v, 'e1:' ) !== 0 ) {
			return $v;
		}
		$raw = base64_decode( substr( $v, 3 ), true );
		if ( $raw === false || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key( 'secret' ), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );

		return $plain === false ? '' : $plain;
	}

	public static function encryptSecret( string $plain ): string {
		if ( $plain === '' ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key( 'secret' ), OPENSSL_RAW_DATA, $iv, $tag );

		return 'e1:' . base64_encode( $iv . $tag . $ct );
	}

	private static function key( string $use ): string {
		$k = (string) ( $GLOBALS['sp_encryption_key'] ?? $GLOBALS['cryptKey'] ?? '' );

		// the database password adds a secret where $salt was left at the example value (form tokens only:
		// changing it just expires forms that are open)
		$extra = $use === 'token' ? (string) ( $GLOBALS['pword'] ?? '' ) : '';

		return hash( 'sha256', 'sp-formguard|' . $use . '|' . $k . '|' . (string) ( $GLOBALS['salt'] ?? '' ) . '|' . $extra, true );
	}

	// ------------------------------------------------------------------ the form side

	public static function token( string $form, ?int $issued = null ): string {
		$issued = $issued ?? time();
		$nonce  = rtrim( strtr( base64_encode( random_bytes( 12 ) ), '+/', '-_' ), '=' );
		$data   = $form . '.' . $issued . '.' . $nonce;

		return $data . '.' . substr( hash_hmac( 'sha256', $data, self::key( 'token' ) ), 0, 32 );
	}

	/** Hidden fields (and the challenge widget or script) to print inside a form. */
	public static function fields( string $form, ?string $challenge = null ): string {
		$c   = self::config( $form );
		if ( $challenge !== null ) { // the sign-in page (4.8.8) has its own settings
			$c['challenge'] = $challenge;
		}
		$tok = self::token( $form );
		$e   = fn( $s ) => Html::e( (string) $s );
		$out = '<input type="hidden" name="sp_fg" value="' . $e( $tok ) . '">'
			. '<div class="sp-visually-hidden" aria-hidden="true"><label>' . $e( sp__( 'Leave this empty' ) ) . ' <input type="text" name="' . self::TRAP . '" value="" tabindex="-1" autocomplete="off"></label></div>';
		$asset = (string) ( $GLOBALS['AssetPath'] ?? '' );
		if ( $c['challenge'] === 'builtin' ) {
			$out .= '<input type="hidden" name="sp_fg_pow" value="" data-sp-pow="' . $e( explode( '.', $tok )[2] ) . '" data-sp-pow-bits="' . self::POW_BITS . '">'
				. '<p class="sp-form-guard" role="status" data-sp-pow-status hidden></p>'
				. '<noscript><p class="sp-form-guard">' . $e( sp__( 'This form needs JavaScript to check that you are not a robot.' ) ) . '</p></noscript>'
				. '<script src="' . $e( $asset . 'js/public/sp-form-guard.js' . ( function_exists( 'sp_asset_v' ) ? sp_asset_v() : '' ) ) . '" defer></script>';
		} elseif ( $c['challenge'] === 'turnstile' ) {
			$out .= '<div class="cf-turnstile" data-sitekey="' . $e( self::siteKey() ) . '"></div><script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
		} elseif ( $c['challenge'] === 'hcaptcha' ) {
			$out .= '<div class="h-captcha" data-sitekey="' . $e( self::siteKey() ) . '"></div><script src="https://js.hcaptcha.com/1/api.js" async defer></script>';
		} elseif ( $c['challenge'] === 'recaptcha' ) {
			$out .= '<input type="hidden" name="g-recaptcha-response" value="" data-sp-recaptcha="' . $e( self::siteKey() ) . '" data-sp-recaptcha-action="' . $e( $form ) . '">'
				. '<script src="https://www.google.com/recaptcha/api.js?render=' . rawurlencode( self::siteKey() ) . '" async defer></script>'
				. '<script src="' . $e( $asset . 'js/public/sp-form-guard.js' . ( function_exists( 'sp_asset_v' ) ? sp_asset_v() : '' ) ) . '" defer></script>';
		}

		return $out;
	}

	/** Script and frame hosts the Content-Security-Policy must allow for the chosen service, if a form uses it. */
	public static function cspHosts(): array {
		$used = false;
		foreach ( array_keys( self::FORMS ) as $f ) {
			$used = $used || in_array( self::config( $f )['challenge'], self::SERVICES, true );
		}
		$used = $used || in_array( LoginGuard::config()['challenge'], self::SERVICES, true ); // 4.8.8: the sign-in page
		if ( ! $used ) {
			return array();
		}

		return array(
			'turnstile' => array( 'https://challenges.cloudflare.com' ),
			'hcaptcha'  => array( 'https://js.hcaptcha.com', 'https://hcaptcha.com', 'https://*.hcaptcha.com' ),
			'recaptcha' => array( 'https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/' ),
		)[ self::service() ];
	}

	// ------------------------------------------------------------------ the check

	/**
	 * Check a submission. $text: the visitor's own text (for the link count).
	 * @return array{0: string, 1: string} verdict ("ok", "hold" or "refuse") and a reason code
	 */
	public static function check( string $form, array $post, string $text = '', ?int $now = null ): array {
		$now = $now ?? time();
		$c   = self::config( $form );
		$r   = self::decide( $form, $c, $post, $text, $now );
		self::log( $form, $r[0], $r[1] );

		return $r;
	}

	private static function decide( string $form, array $c, array $post, string $text, int $now ): array {
		if ( ! $c['open'] ) {
			return array( 'refuse', 'closed' );
		}
		// the form must come from this site, unchanged, recently, and only once
		$tok   = is_string( $post['sp_fg'] ?? null ) ? $post['sp_fg'] : '';
		$parts = explode( '.', $tok );
		if ( count( $parts ) !== 4 || $parts[0] !== $form || ! ctype_digit( $parts[1] )
			|| ! hash_equals( substr( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1] . '.' . $parts[2], self::key( 'token' ) ), 0, 32 ), $parts[3] ) ) {
			return array( 'refuse', 'token' );
		}
		$age = $now - (int) $parts[1];
		if ( $age > self::MAX_AGE || $age < -60 ) {
			return array( 'refuse', 'expired' );
		}
		if ( trim( (string) ( $post[ self::TRAP ] ?? '' ) ) !== '' ) {
			return array( 'refuse', 'trap' );
		}
		if ( $age < (int) $c['min_seconds'] ) {
			return array( 'refuse', 'too_fast' );
		}
		$ip = function_exists( 'sp_client_ip' ) ? (string) sp_client_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		if ( RateLimiter::ready() ) {
			list( $ok ) = RateLimiter::hit( 'form:' . $form . ':ip:' . $ip, max( 1, (int) $c['per_hour'] ), 3600 );
			if ( ! $ok ) {
				return array( 'refuse', 'rate' );
			}
			list( $fresh ) = RateLimiter::hit( 'form:once:' . $parts[2], 1, self::MAX_AGE );
			if ( ! $fresh ) {
				return array( 'refuse', 'reused' );
			}
		}
		// the challenge
		switch ( $c['challenge'] ) {
			case 'builtin':
				$pow = is_string( $post['sp_fg_pow'] ?? null ) ? $post['sp_fg_pow'] : '';
				if ( $pow === '' ) {
					return array( self::doubtful( $form ), 'no_pow' ); // JavaScript off: a person, most likely
				}
				if ( ! ctype_digit( $pow ) || strlen( $pow ) > 12 || ! self::powOk( $parts[2], $pow ) ) {
					return array( 'refuse', 'pow' );
				}
				break;
			case 'turnstile':
			case 'hcaptcha':
			case 'recaptcha':
				if ( ! self::serviceOk( $c['challenge'], $post, $ip, $form ) ) {
					return array( 'refuse', 'challenge' );
				}
				break;
		}
		// many links: doubtful
		if ( self::links( $text ) > (int) $c['max_links'] ) {
			return array( self::doubtful( $form ), 'links' );
		}

		return array( 'ok', '' );
	}

	/** Held for review where the form can hold (TalkBack), refused elsewhere or when the setting says so. */
	private static function doubtful( string $form ): string {
		return $form === 'talkback' && Settings::get( 'forms.doubtful', 'hold' ) === 'hold' ? 'hold' : 'refuse';
	}

	/** Is this a valid, unexpired token of the form? Returns its nonce, or '' (4.8.8, used by LoginGuard). */
	public static function tokenNonce( string $form, string $tok, ?int $now = null ): string {
		$parts = explode( '.', $tok );
		if ( count( $parts ) !== 4 || $parts[0] !== $form || ! ctype_digit( $parts[1] )
			|| ! hash_equals( substr( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1] . '.' . $parts[2], self::key( 'token' ) ), 0, 32 ), $parts[3] ) ) {
			return '';
		}
		$age = ( $now ?? time() ) - (int) $parts[1];

		return $age > self::MAX_AGE || $age < -60 ? '' : $parts[2];
	}

	public static function links( string $text ): int {
		return (int) preg_match_all( '~(https?://|www\.|\[url|<a\s)~i', $text );
	}

	public static function powOk( string $nonce, string $counter, int $bits = self::POW_BITS ): bool {
		$h = hash( 'sha256', $nonce . ':' . $counter, true );
		for ( $i = 0; $i < $bits; $i++ ) {
			if ( ( ord( $h[ intdiv( $i, 8 ) ] ) >> ( 7 - $i % 8 ) ) & 1 ) {
				return false;
			}
		}

		return true;
	}

	/** Ask the service whether the answer is valid. Any error counts as "no". */
	public static function serviceOk( string $service, array $post, string $ip, string $form ): bool {
		$field = array( 'turnstile' => 'cf-turnstile-response', 'hcaptcha' => 'h-captcha-response', 'recaptcha' => 'g-recaptcha-response' )[ $service ];
		$resp  = is_string( $post[ $field ] ?? null ) ? $post[ $field ] : '';
		if ( $resp === '' || strlen( $resp ) > 4096 ) {
			return false;
		}
		$url = array( 'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'hcaptcha' => 'https://api.hcaptcha.com/siteverify', 'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify' )[ $service ];
		$ctx = stream_context_create( array( 'http' => array( 'method' => 'POST', 'timeout' => 8, 'ignore_errors' => true,
			'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
			'content' => http_build_query( array( 'secret' => self::secret(), 'response' => $resp, 'remoteip' => $ip ) ) ) ) );
		$body = @file_get_contents( $url, false, $ctx, 0, 65536 );
		$j    = is_string( $body ) ? json_decode( $body, true ) : null;
		if ( ! is_array( $j ) || empty( $j['success'] ) ) {
			return false;
		}
		if ( $service === 'recaptcha' ) {
			return (float) ( $j['score'] ?? 0 ) >= 0.5 && ( $j['action'] ?? '' ) === $form;
		}

		return true;
	}

	// ------------------------------------------------------------------ counts for Admin → Security → Forms

	public static function log( string $form, string $verdict, string $reason ): void {
		if ( $verdict === 'ok' || ! Schema::hasTable( 'sp_form_event' ) ) {
			return;
		}
		try {
			$db = Schema::conn();
			$db->prepare( 'INSERT INTO sp_form_event (form, verdict, reason, created_at) VALUES (?, ?, ?, NOW())' )->execute( array( $form, $verdict, $reason ) );
			if ( random_int( 1, 50 ) === 1 ) {
				$db->exec( 'DELETE FROM sp_form_event WHERE created_at < NOW() - INTERVAL 90 DAY' );
			}
		} catch ( \Throwable $e ) {
			// counting must never stop a form
		}
	}

	/** Refused and held submissions per form in the last $days days: [form => [refuse => n, hold => n]]. */
	public static function counts( int $days = 7 ): array {
		$out = array();
		foreach ( array_keys( self::FORMS ) as $f ) {
			$out[ $f ] = array( 'refuse' => 0, 'hold' => 0 );
		}
		if ( ! Schema::hasTable( 'sp_form_event' ) ) {
			return $out;
		}
		$st = Schema::conn()->prepare( 'SELECT form, verdict, COUNT(*) FROM sp_form_event WHERE created_at > NOW() - INTERVAL ? DAY GROUP BY form, verdict' );
		$st->execute( array( $days ) );
		foreach ( $st->fetchAll( \PDO::FETCH_NUM ) as $r ) {
			if ( isset( $out[ $r[0] ][ $r[1] ] ) ) {
				$out[ $r[0] ][ $r[1] ] = (int) $r[2];
			}
		}

		return $out;
	}

	/** A message for the visitor. */
	public static function message( string $reason ): string {
		switch ( $reason ) {
			case 'too_fast':
				return sp__( 'That was very quick. Please check your message and send it again.' );
			case 'rate':
				return sp__( 'You have sent several messages in the last hour. Please try again later, or contact the library directly.' );
			case 'expired':
			case 'token':
			case 'reused':
				return sp__( 'The form has expired. Please send it again.' );
			case 'closed':
				return sp__( 'This form is not available at the moment.' );
			case 'no_pow':
				return sp__( 'This form needs JavaScript switched on to check that you are not a robot. Please switch it on, or contact the library directly.' );
			default:
				return sp__( 'Your message could not be accepted. Please try again.' );
		}
	}
}
