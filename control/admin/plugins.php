<?php
/**
 * Admin → Plugins: review, enable, disable and configure plugins and institution packs.
 * Nothing is enabled automatically; see SubjectsPlus\Core\PluginManager for the security model.
 * @since 4.8.0
 */
use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\PluginManager;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Plugins";
include( "../includes/header.php" );
require_once __DIR__ . '/../includes/admin-ui.php';
sp_require_role();

$notice = '';
$ready  = \SubjectsPlus\Core\Db::hasTable( 'sp_plugin' );
if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$slug = preg_replace( '/[^a-z0-9-]/', '', (string) ( $_POST['slug'] ?? '' ) );
	if ( ! sp_csrf_valid( $_POST['sp_csrf'] ?? '' ) ) {
		$notice = sp_admin_notice( 'Your session has expired. Reload the page and try again.', 'error' );
	} elseif ( ! $ready ) {
		$notice = sp_admin_notice( 'Apply the pending database updates first.', 'error' );
	} elseif ( isset( $_POST['enable'] ) ) {
		if ( empty( $_POST['reviewed'] ) ) {
			$notice = sp_admin_notice( 'Tick “I have reviewed this plugin” to enable it.', 'error' );
		} else {
			$err    = PluginManager::enable( $slug, (int) ( $_SESSION['staff_id'] ?? 0 ) );
			$notice = $err ? sp_admin_notice( $err, 'error' ) : sp_admin_notice( 'Plugin enabled.' );
			if ( ! $err ) {
				AuditLog::add( 'plugin.enable', 'plugin', $slug, 'Enabled a plugin', array( 'checksum' => PluginManager::checksum( $slug ) ) );
			}
		}
	} elseif ( isset( $_POST['disable'] ) ) {
		$err    = PluginManager::disable( $slug );
		$notice = $err ? sp_admin_notice( $err, 'error' ) : sp_admin_notice( 'Plugin disabled.' );
		if ( ! $err ) {
			AuditLog::add( 'plugin.disable', 'plugin', $slug, 'Disabled a plugin' );
		}
	} elseif ( isset( $_POST['settings'] ) ) {
		$err    = PluginManager::saveSettings( $slug, is_array( $_POST['p'] ?? null ) ? $_POST['p'] : array() );
		$notice = $err ? sp_admin_notice( 'Settings not saved: ' . implode( ' ', $err ), 'error' ) : sp_admin_notice( 'Plugin settings saved.' );
		if ( ! $err ) {
			AuditLog::add( 'plugin.settings', 'plugin', $slug, 'Changed plugin settings' );
		}
	}
	PluginManager::reset();
}
$token = sp_h( sp_csrf_token() );
$reg   = $ready ? PluginManager::registry() : array();
$out   = sp_admin_page_start( 'Plugins', 'Optional extensions and institution packs. Plugins run with the same rights as SubjectsPlus itself: enable only plugins from sources you trust, after reading what they ask for.' ) . $notice;
$all   = PluginManager::discover();
if ( ! $all ) {
	$out .= '<div class="sp-empty">No plugins are installed. Copy a plugin folder into plugins/ on the server, then review it here.</div>';
}
foreach ( $all as $slug => list( $m, $errors ) ) {
	list( $ok, $why ) = $ready ? PluginManager::loadable( $slug, $reg ) : array( false, 'database update pending' );
	$enabled          = ! empty( $reg[ $slug ]['enabled'] );
	$out             .= '<section class="sp-admin-section" aria-labelledby="p-' . Html::e( $slug ) . '"><h2 id="p-' . Html::e( $slug ) . '">' . Html::e( $m['name'] ?? $slug )
	                  . ' <span class="sp-badge">' . Html::e( $m['version'] ?? '?' ) . '</span> <span class="sp-badge' . ( $ok ? ' sp-badge--success' : '' ) . '">' . Html::e( $ok ? 'Active' : ucfirst( $why ) ) . '</span></h2>'
	                  . '<p>' . Html::e( $m['description'] ?? '' ) . '</p><dl class="sp-meta"><dt>Type</dt><dd>' . Html::e( $m['type'] ?? '?' ) . '</dd><dt>Author</dt><dd>' . Html::e( $m['author'] ?? 'unknown' ) . '</dd><dt>Needs</dt><dd>SubjectsPlus '
	                  . Html::e( $m['requires']['subjectsplus'] ?? '?' ) . ( isset( $m['requires']['plugins'] ) ? '; plugins ' . Html::e( implode( ', ', array_keys( (array) $m['requires']['plugins'] ) ) ) : '' ) . '</dd></dl>';
	$perms = (array) ( $m['permissions'] ?? array() );
	$out  .= '<h3>Requested permissions</h3><ul>' . ( $perms ? implode( '', array_map( fn( $p ) => '<li>' . Html::e( PluginManager::PERMISSIONS[ $p ] ?? $p ) . '</li>', $perms ) ) : '<li>None declared</li>' ) . '</ul>';
	if ( $errors ) {
		$out .= sp_admin_notice( 'Cannot be enabled: ' . implode( '; ', $errors ), 'error' );
	} elseif ( $enabled ) {
		$out .= '<form method="post"><input type="hidden" name="sp_csrf" value="' . $token . '"><input type="hidden" name="slug" value="' . Html::e( $slug ) . '"><button class="sp-btn sp-btn--danger" name="disable" value="1">Disable</button></form>';
		if ( ! empty( $m['settings'] ) ) {
			$cur  = json_decode( (string) ( $reg[ $slug ]['settings'] ?? '' ), true ) ?: array();
			$out .= '<h3>Settings</h3><form method="post" class="sp-form-grid"><input type="hidden" name="sp_csrf" value="' . $token . '"><input type="hidden" name="slug" value="' . Html::e( $slug ) . '">';
			foreach ( $m['settings'] as $k => $d ) {
				$id   = 'ps-' . $slug . '-' . $k;
				$type = $d['type'];
				$val  = $type === 'secret' ? '' : ( $cur[ $k ] ?? '' );
				$out .= '<div class="sp-field"><label for="' . Html::e( $id ) . '">' . Html::e( $d['label'] ?? $k ) . '</label>'
				      . ( $type === 'bool' ? '<input type="hidden" name="p[' . Html::e( $k ) . ']" value="0"><input type="checkbox" id="' . Html::e( $id ) . '" name="p[' . Html::e( $k ) . ']" value="1"' . ( ! empty( $cur[ $k ] ) ? ' checked' : '' ) . '>'
				        : '<input type="' . ( $type === 'secret' ? 'password' : 'text' ) . '" id="' . Html::e( $id ) . '" name="p[' . Html::e( $k ) . ']" value="' . Html::e( (string) $val ) . '" autocomplete="off"' . ( $type === 'secret' && ! empty( $cur[ $k ] ) ? ' placeholder="(stored — leave empty to keep)"' : '' ) . '>' )
				      . '</div>';
			}
			$out .= '<div class="sp-actions"><button class="sp-btn" name="settings" value="1">Save plugin settings</button></div></form>';
		}
	} else {
		$out .= '<form method="post"><input type="hidden" name="sp_csrf" value="' . $token . '"><input type="hidden" name="slug" value="' . Html::e( $slug ) . '">'
		      . '<p><input type="checkbox" id="rev-' . Html::e( $slug ) . '" name="reviewed" value="1" required> <label for="rev-' . Html::e( $slug ) . '">I have reviewed this plugin and trust its source</label></p>'
		      . '<button class="sp-btn" name="enable" value="1">Enable</button></form>';
	}
	$out .= '</section>';
}
$out .= '<p class="sp-help">Plugins can also be enabled by the server administrator in config.php: <code>$sp_enabled_plugins = array(\'slug\');</code> Writing plugins: docs/PLUGIN-DEVELOPER-GUIDE.md.</p></div>';
print $out;
include( "../includes/footer.php" );
