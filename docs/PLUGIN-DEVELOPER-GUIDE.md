# Plugin developer guide

Plugins and institution packs live in `plugins/<slug>/`. A worked example is
`plugins/university-of-miami/` (header templates, filters, a LibGuides link rewriter).

## Manifest: plugin.json
```json
{
  "slug": "example-analytics",
  "name": "Example analytics",
  "version": "1.0.0",
  "type": "analytics",
  "description": "Adds a privacy-friendly analytics snippet to public pages.",
  "author": "Example Library",
  "license": "GPL-2.0-or-later",
  "requires": { "subjectsplus": "^4.8", "php": ">=8.2", "plugins": { "other-plugin": "^1.0" } },
  "entry": "plugin.php",
  "permissions": ["hooks:public"],
  "settings": { "site_id": { "type": "text", "label": "Site ID", "max": 64 },
                "api_key": { "type": "secret", "label": "API key" } }
}
```
`type`: integration, institution, authentication, search, discovery, content, notification, analytics,
metadata, ai. `permissions` are shown to the administrator before enabling: hooks:public, hooks:admin,
admin-page, database, outbound-http, authentication, files. Setting types: text, url (https only),
bool, int, secret (never shown again after saving). Values can be overridden in config.php:
`$sp_plugin_settings['example-analytics']['api_key'] = getenv('…');` (keeps secrets out of the database).

## Entry file
```php
<?php
/** @var SubjectsPlus\Core\PluginContext $plugin */
$plugin->on( 'public.head', function () use ( $plugin ) {
	$id = (string) $plugin->setting( 'site_id', '' );
	if ( $id !== '' ) {
		echo '<script src="' . htmlspecialchars( $plugin->assetUrl( 'tracker.js' ) ) . '" data-site="' . htmlspecialchars( $id ) . '" defer></script>';
	}
} );
```
`$plugin->path()`, `$plugin->assetUrl()` (only `plugins/<slug>/assets/` is served to browsers, never as
code), `$plugin->setting()`, `$plugin->on()` (action), `$plugin->filter()`.

## Hooks fired by the core (4.8)
| Hook | Type | Arguments | Use |
|---|---|---|---|
| `plugins.loaded` | action | — | all enabled plugins are loaded |
| `public.head` | action | — | print tags into `<head>` of public pages |
| `public.after_header` | action | — | banner/notices below the site header |
| `public.footer` | action | — | extra footer content |
| `public.footer_scripts` | action | — | scripts before `</body>` |
| `admin.head` | action | — | tags in `<head>` of staff pages |
| `public.title` | filter | `$title` | document title |
| `public.navigation` | filter | `$items` (label/url) | change main navigation |
| `theme.file` | filter | `$found, $requested, $headerType` | provide guide header/footer types |
| `guide.minimal_header_types` | filter | `$types` | header types using the minimal guide chrome |
| `staff.headshot` | filter | `$html, $email, $size, $dir` | change or suppress staff photos |
| `staff.profile_url` | filter | `$url, $name` | staff profile addresses |
| `lgimport.link_rewriter` | filter | `$rewriter` | return a `Control\Import\LinkRewriter` for LibGuides imports |
| `recycle_bin.providers` | filter | `$providers` | add a soft-deletable content type |

A callback that throws is logged (`hook.failed`) and skipped; the page keeps working.

## Security model — read this before installing third-party plugins
- Nothing runs until an administrator enables the plugin after review (or it is listed in
  `$sp_enabled_plugins` in config.php).
- A SHA-256 checksum of all plugin files is stored when it is enabled; if any file changes, the plugin
  stops loading until it is reviewed and enabled again.
- Version, PHP and plugin dependencies are checked; circular dependencies are refused; a plugin cannot
  be disabled while an enabled plugin depends on it.
- **PHP cannot sandbox code.** A plugin can do anything SubjectsPlus can: read the database
  (including staff data), send mail, call other servers. Declared permissions are a statement of
  intent, not an enforced boundary. Install plugins only from sources you trust, review the code, and
  keep the folder read-only for the web server.
- Use the platform helpers: `SubjectsPlus\Core\Html::e()` for output, prepared statements on
  `SubjectsPlus\Core\Db::pdo()`, `sp_csrf_token()`/`sp_csrf_valid()` for forms, `sp_has_role()` for
  permission checks, `SubjectsPlus\Core\Log` (secrets are redacted) for logging.
