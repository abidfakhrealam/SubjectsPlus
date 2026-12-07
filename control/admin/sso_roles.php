<?php
/**
 * Admin → Single Sign-On Roles (4.8.8): groups sent by the sign-in service → SubjectsPlus permissions, and whether
 * accounts are created at sign-on. See SubjectsPlus\Control\SsoRoles and docs/ADMIN-GUIDE.md.
 * @since 4.8.8
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\SsoRoles;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Single sign-on roles";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$errors   = array();
$notice   = '';
$tryOut   = null;
$provider = array( '*' => 'Every sign-in service' );
foreach ( sp_auth_providers() as $pid => $p ) {
	if ( in_array( $p['type'], array( 'oidc', 'saml' ), true ) ) {
		$provider[ $pid ] = (string) ( $p['label'] ?? $pid );
	}
}
if ( ! SsoRoles::ready() ) {
	$notice = sp_admin_notice( 'Apply the pending database updates (Admin → Database Updates) to map groups.', 'error' );
} elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$a = (string) ( $_POST['action'] ?? '' );
	if ( $a === 'settings' ) {
		$input  = sp_admin_posted_settings( sp_admin_keys( array( 'sso' ) ) );
		$errors = Settings::save( $input, (int) ( $_SESSION['staff_id'] ?? 0 ) );
		if ( ! $errors ) {
			AuditLog::add( 'settings.update', 'settings', 'sso', 'Updated single sign-on roles', array( 'values' => $input ) );
		}
		$notice = $errors ? sp_admin_notice( 'Nothing was saved.', 'error' ) : sp_admin_notice( 'Saved.' );
	} elseif ( $a === 'add' || $a === 'update' ) {
		$prov = (string) ( $_POST['provider'] ?? '*' );
		$id   = SsoRoles::save( isset( $provider[ $prov ] ) ? $prov : '*', (string) ( $_POST['group_value'] ?? '' ), (array) ( $_POST['perms'] ?? array() ), (string) ( $_POST['note'] ?? '' ), $a === 'update' ? (int) ( $_POST['map_id'] ?? 0 ) : 0 );
		$notice = $id ? sp_admin_notice( 'Group mapping saved.' ) : sp_admin_notice( 'Enter the group value.', 'error' );
	} elseif ( $a === 'delete' ) {
		SsoRoles::delete( (int) ( $_POST['map_id'] ?? 0 ) );
		$notice = sp_admin_notice( 'Group mapping removed.' );
	} elseif ( $a === 'try' ) {
		$groups = array_map( 'mb_strtolower', array_filter( array_map( 'trim', preg_split( '/[\r\n;]+/', (string) ( $_POST['groups'] ?? '' ) ) ?: array() ) ) );
		$tryOut = SsoRoles::resolve( $groups, (string) ( $_POST['try_provider'] ?? '*' ) );
	}
}
$values = Settings::all();
$e      = fn( $s ) => Html::e( (string) $s );
$tok    = '<input type="hidden" name="sp_csrf" value="' . $e( sp_csrf_token() ) . '">';
$perms  = SsoRoles::allPerms();
$permBoxes = function ( string $prefix, array $checked ) use ( $perms, $e ) {
	$o = '<fieldset class="sp-sso-perms"><legend>Permissions</legend>';
	foreach ( $perms as $p ) {
		$o .= '<span class="sp-sso-perm"><input type="checkbox" id="' . $e( $prefix . $p ) . '" name="perms[]" value="' . $e( $p ) . '"' . ( in_array( $p, $checked, true ) ? ' checked' : '' ) . '> <label for="' . $e( $prefix . $p ) . '">' . $e( $p ) . '</label></span> ';
	}

	return $o . '</fieldset>';
};
$provSel = function ( string $id, string $name, string $cur ) use ( $provider, $e ) {
	$o = '<select id="' . $e( $id ) . '" name="' . $e( $name ) . '">';
	foreach ( $provider as $k => $l ) {
		$o .= '<option value="' . $e( $k ) . '"' . ( $k === $cur ? ' selected' : '' ) . '>' . $e( $l ) . '</option>';
	}

	return $o . '</select>';
};

$out = sp_admin_page_start( 'Single sign-on roles', 'Give people their SubjectsPlus permissions from the groups your sign-in service (Microsoft Entra ID, Google, Shibboleth…) sends, and create accounts for them at their first sign-in.' ) . $notice;
if ( count( $provider ) === 1 ) {
	$out .= sp_admin_notice( 'No OpenID Connect or SAML sign-in service is set up in config.php ($sp_auth_providers), so these mappings are not used yet.', 'warning' );
}
$out .= '<section class="sp-admin-section" aria-labelledby="h-sso-how"><h2 id="h-sso-how">Groups from the sign-in service</h2><p class="sp-help">'
	. 'OpenID Connect: the “groups” or “roles” claim of the ID token (Microsoft Entra ID: add the groups claim in the app registration — values are group IDs — or use app roles; Google sends no groups). '
	. 'SAML / Shibboleth: add <code>\'groups_attribute\' =&gt; \'isMemberOf\'</code> (or eduPersonEntitlement, eduPersonAffiliation…) to the provider in config.php. Group values are compared without regard to capitals.</p></section>';

$out .= '<section class="sp-admin-section" aria-labelledby="h-sso-set"><h2 id="h-sso-set">At each single sign-on</h2><form method="post">' . $tok . '<input type="hidden" name="action" value="settings"><div class="sp-form-grid">'
	. sp_admin_field( 'sso.sync', $values['sso.sync'], $errors )
	. sp_admin_field( 'sso.provision', $values['sso.provision'], $errors, 'New accounts get the mapped permissions and a random password (they sign in through single sign-on).' )
	. sp_admin_field( 'sso.require_group', $values['sso.require_group'], $errors, 'Others are refused even if they have an account. Password sign-in is not affected.' )
	. '</div><div class="sp-actions"><button type="submit" class="sp-btn">Save</button></div></form></section>';

$out .= '<section class="sp-admin-section" aria-labelledby="h-sso-map"><h2 id="h-sso-map">Mappings</h2>';
$maps = SsoRoles::maps();
if ( ! $maps ) {
	$out .= '<p>No group is mapped yet: single sign-on only lets in people who already have an account, with the permissions set in Admin → Users.</p>';
}
foreach ( $maps as $m ) {
	$id   = (int) $m['map_id'];
	$out .= '<form method="post" class="sp-sso-map">' . $tok . '<input type="hidden" name="map_id" value="' . $id . '"><div class="sp-form-grid">'
		. '<div class="sp-field"><label for="sso-g' . $id . '">Group value</label><input type="text" id="sso-g' . $id . '" name="group_value" value="' . $e( $m['group_value'] ) . '" maxlength="255" required></div>'
		. '<div class="sp-field"><label for="sso-p' . $id . '">Sign-in service</label>' . $provSel( 'sso-p' . $id, 'provider', $m['provider'] ) . '</div>'
		. '<div class="sp-field"><label for="sso-n' . $id . '">Note</label><input type="text" id="sso-n' . $id . '" name="note" value="' . $e( $m['note'] ) . '" maxlength="200"></div>'
		. '</div>' . $permBoxes( 'sso-' . $id . '-', $m['perms'] )
		. '<div class="sp-actions"><button type="submit" class="sp-btn sp-btn--secondary" name="action" value="update">Save</button>'
		. '<button type="submit" class="sp-btn sp-btn--danger" name="action" value="delete">Remove<span class="sp-visually-hidden"> ' . $e( $m['group_value'] ) . '</span></button></div></form>';
}
$out .= '<h3>Add a group</h3><form method="post" class="sp-sso-map">' . $tok . '<input type="hidden" name="action" value="add"><div class="sp-form-grid">'
	. '<div class="sp-field"><label for="sso-g-new">Group value</label><input type="text" id="sso-g-new" name="group_value" maxlength="255" required placeholder="e.g. library-staff, or an Entra group ID"></div>'
	. '<div class="sp-field"><label for="sso-p-new">Sign-in service</label>' . $provSel( 'sso-p-new', 'provider', '*' ) . '</div>'
	. '<div class="sp-field"><label for="sso-n-new">Note</label><input type="text" id="sso-n-new" name="note" maxlength="200"></div>'
	. '</div>' . $permBoxes( 'sso-new-', array() ) . '<p class="sp-help">A group with no permissions only lets its members sign in (with “Only people in a mapped group”) or creates their accounts.</p>'
	. '<div class="sp-actions"><button type="submit" class="sp-btn">Add the mapping</button></div></form></section>';

$out .= '<section class="sp-admin-section" aria-labelledby="h-sso-try"><h2 id="h-sso-try">Try it</h2><form method="post">' . $tok . '<input type="hidden" name="action" value="try"><div class="sp-form-grid">'
	. '<div class="sp-field"><label for="sso-try-g">Groups of a person (one per line)</label><textarea id="sso-try-g" name="groups" rows="3">' . $e( (string) ( $_POST['groups'] ?? '' ) ) . '</textarea></div>'
	. '<div class="sp-field"><label for="sso-try-p">Sign-in service</label>' . $provSel( 'sso-try-p', 'try_provider', (string) ( $_POST['try_provider'] ?? '*' ) ) . '</div>'
	. '</div><div class="sp-actions"><button type="submit" class="sp-btn sp-btn--secondary">Show the permissions</button></div></form>';
if ( $tryOut !== null ) {
	$out .= '<p role="status" class="sp-sso-result">' . ( $tryOut[0] ? 'In a mapped group. Permissions: <strong>' . $e( $tryOut[1] ? implode( ', ', $tryOut[1] ) : 'none (sign-in only)' ) . '</strong>.' : 'Not in any mapped group.' ) . '</p>';
}
$out .= '</section></div><script src="' . $e( $AssetPath ) . 'js/admin/settings-form.js"></script>';
print $out;
include( "../includes/footer.php" );
