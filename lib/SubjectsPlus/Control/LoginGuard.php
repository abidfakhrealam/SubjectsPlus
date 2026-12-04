<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Settings;

/**
 * Spam and robot protection on the staff sign-in page (4.8.8), on top of the per-account throttle
 * (sp_login_is_throttled). Settings: Admin → Form Protection → Sign-in page.
 *
 * - A hidden field that people never fill in (signin.trap).
 * - A limit of sign-in attempts per address per hour (signin.per_hour).
 * - After signin.challenge_after failed attempts from the same address in the throttle window (0: always), the
 *   form also needs the check chosen in signin.challenge: the built-in proof of work (no puzzle) or the outside
 *   service set up for the public forms (Turnstile, hCaptcha, reCAPTCHA).
 * Refusals are counted with the form refusals (form "login") and written to the audit log.
 */
final class LoginGuard {

	public static function config(): array {
		$c = array(
			'trap'      => (bool) Settings::get( 'signin.trap', true ),
			'challenge' => (string) Settings::get( 'signin.challenge', 'builtin' ),
			'after'     => (int) Settings::get( 'signin.challenge_after', 3 ),
			'per_hour'  => (int) Settings::get( 'signin.per_hour', 60 ),
		);
		if ( ! in_array( $c['challenge'], FormGuard::CHALLENGES, true ) ) {
			$c['challenge'] = 'builtin';
		}
		if ( in_array( $c['challenge'], FormGuard::SERVICES, true ) && ( FormGuard::service() !== $c['challenge'] || FormGuard::siteKey() === '' || FormGuard::secret() === '' ) ) {
			$c['challenge'] = 'builtin';
		}

		return $c;
	}

	/** Failed sign-ins from this address in the throttle window. */
	public static function failures(): int {
		$window = (int) ( $GLOBALS['sp_login_window_minutes'] ?? 15 ) ?: 15;
		try {
			$st = Schema::conn()->prepare( "SELECT COUNT(*) FROM login_attempt WHERE success = 0 AND ip = ? AND attempted_at > (NOW() - INTERVAL $window MINUTE)" );
			$st->execute( array( function_exists( 'sp_client_ip' ) ? sp_client_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );

			return (int) $st->fetchColumn();
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	public static function challengeNeeded( ?array $c = null ): bool {
		$c = $c ?? self::config();

		return $c['challenge'] !== 'off' && ( $c['after'] <= 0 || self::failures() >= $c['after'] );
	}

	/** Fields to print inside the sign-in form (empty when nothing is needed). */
	public static function fields(): string {
		$c   = self::config();
		$out = '';
		if ( self::challengeNeeded( $c ) ) {
			$out .= FormGuard::fields( 'login', $c['challenge'] ); // includes the hidden trap field
			$out .= '<p class="sp-login-check">' . htmlspecialchars( sp__( 'After several failed attempts, this form checks that you are not a robot.' ), ENT_QUOTES, 'UTF-8' ) . '</p>';
		} elseif ( $c['trap'] ) {
			$out .= '<div class="sp-visually-hidden" aria-hidden="true" style="position:absolute;left:-9999px"><label>' . htmlspecialchars( sp__( 'Leave this empty' ), ENT_QUOTES, 'UTF-8' )
				. ' <input type="text" name="' . FormGuard::TRAP . '" value="" tabindex="-1" autocomplete="off"></label></div>';
		}

		return $out;
	}

	/**
	 * Check a sign-in submission before the password is.
	 * @return array{0: bool, 1: string} ok and a reason (trap, rate, challenge, no_pow)
	 */
	public static function check( array $post ): array {
		$c  = self::config();
		$ip = function_exists( 'sp_client_ip' ) ? (string) sp_client_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$r  = array( true, '' );
		if ( RateLimiter::ready() && $c['per_hour'] > 0 && ! RateLimiter::hit( 'signin:ip:' . $ip, $c['per_hour'], 3600 )[0] ) {
			$r = array( false, 'rate' );
		} elseif ( $c['trap'] && trim( (string) ( is_string( $post[ FormGuard::TRAP ] ?? null ) ? $post[ FormGuard::TRAP ] : '' ) ) !== '' ) {
			$r = array( false, 'trap' );
		} elseif ( self::challengeNeeded( $c ) ) {
			$nonce = FormGuard::tokenNonce( 'login', is_string( $post['sp_fg'] ?? null ) ? $post['sp_fg'] : '' );
			if ( $nonce === '' ) {
				$r = array( false, 'challenge' );
			} elseif ( RateLimiter::ready() && ! RateLimiter::hit( 'form:once:' . $nonce, 1, FormGuard::MAX_AGE )[0] ) {
				$r = array( false, 'challenge' );
			} elseif ( $c['challenge'] === 'builtin' ) {
				$pow = is_string( $post['sp_fg_pow'] ?? null ) ? $post['sp_fg_pow'] : '';
				$r   = $pow === '' ? array( false, 'no_pow' ) : ( ctype_digit( $pow ) && strlen( $pow ) <= 12 && FormGuard::powOk( $nonce, $pow ) ? array( true, '' ) : array( false, 'challenge' ) );
			} elseif ( ! FormGuard::serviceOk( $c['challenge'], $post, $ip, 'login' ) ) {
				$r = array( false, 'challenge' );
			}
		}
		if ( ! $r[0] ) {
			FormGuard::log( 'login', 'refuse', $r[1] );
			AuditLog::add( 'auth.login_blocked', 'staff', '', 'Sign-in refused by the sign-in protection (' . $r[1] . ')', array( 'ip' => $ip ) );
		}

		return $r;
	}

	public static function message( string $reason ): string {
		switch ( $reason ) {
			case 'rate':
				return sp__( 'Too many sign-in attempts from your network. Please wait an hour, or contact your SubjectsPlus administrator.' );
			case 'no_pow':
				return sp__( 'After several failed attempts this form needs JavaScript to check that you are not a robot. Please switch JavaScript on and try again.' );
			default:
				return sp__( 'The sign-in could not be checked. Please try again.' );
		}
	}

	/** Refusals in the last $days days, by reason. */
	public static function counts( int $days = 7 ): array {
		if ( ! Schema::hasTable( 'sp_form_event' ) ) {
			return array();
		}
		$st = Schema::conn()->prepare( "SELECT reason, COUNT(*) FROM sp_form_event WHERE form = 'login' AND created_at > NOW() - INTERVAL ? DAY GROUP BY reason" );
		$st->execute( array( $days ) );

		return $st->fetchAll( \PDO::FETCH_KEY_PAIR );
	}
}
