<?php
namespace SubjectsPlus\Control;

use SubjectsPlus\Core\Settings;

/**
 * Single sign-on group → permission mapping (4.8.8). The sign-in service sends the person's groups (OpenID Connect:
 * the "groups" or "roles" claim, or the claim named by 'groups_claim' in $sp_auth_providers; SAML / Shibboleth:
 * the server variable named by 'groups_attribute', e.g. isMemberOf or eduPersonEntitlement, values separated by ";").
 * Admin → Single Sign-On Roles maps group values to SubjectsPlus permissions (the ptags of Admin → Users).
 *
 * At each single sign-on:
 * - sso.sync = add:   the mapped permissions are added to the account (nothing is taken away);
 *   sso.sync = exact: the account gets exactly the mapped permissions (when the person is in at least one mapped
 *   group; others keep theirs). The last active administrator never loses "admin" this way.
 * - sso.provision: a person in a mapped group who has no account gets one (active, a random password).
 * - sso.require_group: only people in a mapped group may sign in through single sign-on.
 * Every change is written to the audit log (sso.roles, sso.provision) and can raise an alert.
 */
final class SsoRoles {

	public static function ready(): bool {
		return Schema::hasTable( 'sp_sso_group' );
	}

	/** @return array<int, array{map_id: int, provider: string, group_value: string, perms: string[], note: string}> */
	public static function maps(): array {
		if ( ! self::ready() ) {
			return array();
		}
		$out = array();
		foreach ( Schema::conn()->query( 'SELECT * FROM sp_sso_group ORDER BY provider, group_value' )->fetchAll( \PDO::FETCH_ASSOC ) as $r ) {
			$out[] = array( 'map_id' => (int) $r['map_id'], 'provider' => (string) $r['provider'], 'group_value' => (string) $r['group_value'],
				'perms' => array_values( array_filter( explode( '|', (string) $r['perms'] ) ) ), 'note' => (string) $r['note'] );
		}

		return $out;
	}

	/** The permissions SubjectsPlus knows. */
	public static function allPerms(): array {
		$all = (array) ( $GLOBALS['all_ptags'] ?? array( 'talkback', 'faq', 'records', 'eresource_mgr', 'approver', 'videos', 'admin', 'librarian', 'supervisor', 'view_map', 'allguides', 'events', 'raw_html' ) );

		return array_values( array_unique( array_merge( $all, array( 'talkback', 'faq', 'records', 'admin' ) ) ) );
	}

	public static function save( string $provider, string $group, array $perms, string $note = '', int $id = 0 ): int {
		$group    = mb_substr( trim( $group ), 0, 255 );
		$provider = preg_match( '/^[A-Za-z0-9_.-]{1,40}$/', $provider ) ? $provider : '*';
		$perms    = array_values( array_intersect( self::allPerms(), array_map( 'strval', $perms ) ) );
		if ( $group === '' ) {
			return 0;
		}
		$db = Schema::conn();
		if ( $id > 0 ) {
			$db->prepare( 'UPDATE sp_sso_group SET provider = ?, group_value = ?, perms = ?, note = ? WHERE map_id = ?' )->execute( array( $provider, $group, implode( '|', $perms ), mb_substr( $note, 0, 200 ), $id ) );
		} else {
			$db->prepare( 'INSERT INTO sp_sso_group (provider, group_value, perms, note, created_at) VALUES (?, ?, ?, ?, NOW())' )->execute( array( $provider, $group, implode( '|', $perms ), mb_substr( $note, 0, 200 ) ) );
			$id = (int) $db->lastInsertId();
		}
		AuditLog::add( 'sso.map', 'sso_group', (string) $id, 'Single sign-on group ' . $group . ' → ' . ( $perms ? implode( ', ', $perms ) : 'sign-in only' ) );

		return $id;
	}

	public static function delete( int $id ): void {
		Schema::conn()->prepare( 'DELETE FROM sp_sso_group WHERE map_id = ?' )->execute( array( $id ) );
		AuditLog::add( 'sso.map', 'sso_group', (string) $id, 'Single sign-on group mapping removed' );
	}

	/** Groups the sign-in service sent (lower case), from OpenID Connect claims or SAML server variables. */
	public static function groupsFromClaims( $claims, array $provider ): array {
		$names = array_filter( array( $provider['groups_claim'] ?? null, 'groups', 'roles' ) );
		$out   = array();
		foreach ( $names as $n ) {
			$v = is_object( $claims ) ? ( $claims->$n ?? null ) : ( is_array( $claims ) ? ( $claims[ $n ] ?? null ) : null );
			foreach ( is_array( $v ) ? $v : ( is_string( $v ) ? array( $v ) : array() ) as $g ) {
				if ( is_scalar( $g ) && (string) $g !== '' ) {
					$out[] = (string) $g;
				}
			}
		}

		return self::norm( $out );
	}

	public static function groupsFromServer( array $provider, array $server ): array {
		$attr = (string) ( $provider['groups_attribute'] ?? '' );
		if ( $attr === '' || stripos( $attr, 'HTTP_' ) === 0 || ! preg_match( '/^[A-Za-z0-9_.:-]+$/', $attr ) ) {
			return array();
		}
		$raw = (string) ( $server[ $attr ] ?? ( $server[ 'REDIRECT_' . $attr ] ?? '' ) );

		return self::norm( explode( ';', $raw ) );
	}

	private static function norm( array $g ): array {
		return array_values( array_unique( array_filter( array_map( fn( $x ) => mb_strtolower( trim( (string) $x ) ), $g ), fn( $x ) => $x !== '' && strlen( $x ) <= 255 ) ) );
	}

	/**
	 * Matching mappings for these groups and provider: [matched (bool), permissions].
	 * @return array{0: bool, 1: string[]}
	 */
	public static function resolve( array $groups, string $providerId ): array {
		$matched = false;
		$perms   = array();
		foreach ( self::maps() as $m ) {
			if ( ( $m['provider'] === '*' || $m['provider'] === $providerId ) && in_array( mb_strtolower( $m['group_value'] ), $groups, true ) ) {
				$matched = true;
				$perms   = array_merge( $perms, $m['perms'] );
			}
		}

		return array( $matched, array_values( array_unique( $perms ) ) );
	}

	/**
	 * Apply the mapping before the account is checked. Returns '' to go on, or a message for the person.
	 * @param array{groups?: string[], given?: string, family?: string} $attrs
	 */
	public static function apply( string $email, array $provider, array $attrs ): string {
		if ( ! self::ready() || ! self::maps() ) {
			return '';
		}
		$groups              = self::norm( (array) ( $attrs['groups'] ?? array() ) );
		list( $matched, $perms ) = self::resolve( $groups, (string) ( $provider['id'] ?? '' ) );
		$db                  = Schema::conn();
		$st                  = $db->prepare( 'SELECT staff_id, ptags, active FROM staff WHERE LOWER(email) = ?' );
		$st->execute( array( strtolower( $email ) ) );
		$acct = $st->fetch( \PDO::FETCH_ASSOC );

		if ( ! $matched ) {
			return Settings::get( 'sso.require_group', false ) ? sp__( 'Your account is not in a group that may use SubjectsPlus. Ask your SubjectsPlus administrator.' ) : '';
		}
		if ( ! $acct ) {
			if ( ! Settings::get( 'sso.provision', false ) ) {
				return '';
			}
			$given  = mb_substr( trim( (string) ( $attrs['given'] ?? '' ) ), 0, 100 );
			$family = mb_substr( trim( (string) ( $attrs['family'] ?? '' ) ), 0, 100 );
			if ( $given === '' && $family === '' ) {
				$family = (string) strstr( $email, '@', true );
			}
			$db->prepare( "INSERT INTO staff (fname, lname, title, tel, email, user_type_id, password, ptags, active, bio, staff_sort, social_media)
				VALUES (?, ?, '', '', ?, 1, ?, ?, 1, '', 0, '')" )->execute( array( $given, $family, strtolower( $email ), password_hash( bin2hex( random_bytes( 24 ) ), PASSWORD_DEFAULT ), implode( '|', $perms ) ) );
			AuditLog::add( 'sso.provision', 'staff', (string) $db->lastInsertId(), 'Account created at single sign-on for ' . $email, array( 'groups' => $groups, 'ptags' => $perms ) );

			return '';
		}
		$old = array_values( array_filter( explode( '|', (string) $acct['ptags'] ) ) );
		$new = Settings::get( 'sso.sync', 'add' ) === 'exact' ? $perms : array_values( array_unique( array_merge( $old, $perms ) ) );
		if ( in_array( 'admin', $old, true ) && ! in_array( 'admin', $new, true ) ) {
			$admins = (int) $db->query( "SELECT COUNT(*) FROM staff WHERE active = 1 AND CONCAT('|', ptags, '|') LIKE '%|admin|%'" )->fetchColumn();
			if ( $admins <= 1 ) {
				$new[] = 'admin'; // never lock the site out
			}
		}
		sort( $old );
		sort( $new );
		if ( $old !== $new ) {
			$db->prepare( 'UPDATE staff SET ptags = ? WHERE staff_id = ?' )->execute( array( implode( '|', $new ), $acct['staff_id'] ) );
			AuditLog::add( 'sso.roles', 'staff', (string) $acct['staff_id'], 'Permissions set at single sign-on for ' . $email . ': ' . ( $new ? implode( ', ', $new ) : 'none' ),
				array( 'from' => $old, 'to' => $new, 'groups' => $groups ) );
		}

		return '';
	}
}
