# SubjectsPlus 4.7.2-jgu.2 — initial implementation build

## Implemented and packaged
- Three selectable additive themes: `jgu-modern`, `library-classic`, `clean-light`. CSS overlays apply to the legacy public header and administrative header; pages that use alternative headers need separate integration verification.
- Theme selection is restricted to an allow-list and controlled by `$jgu_theme` in `control/includes/config.php` or the `SP_JGU_THEME` environment variable. No public query-string override.
- Keyboard focus outlines, reduced-motion handling, mobile table overflow, responsive media sizing, and baseline contrast-aware palettes.
- Admin session cookies request HttpOnly and SameSite=Lax, and Secure when HTTPS is detected. Other session entry points are not yet covered.
- No database tables, columns, records, URLs, authentication credentials, or migration scripts were modified.

## Not yet implemented / not claimed
- Full WCAG 2.2 AA compliance; independent axe-core and screen-reader testing required.
- Comprehensive XSS/CSRF/PDO remediation, CKEditor replacement, full CSP enforcement, all admin layouts, events, recycle bin, queues, OAuth, webhooks, backups.
- Runtime compatibility with the deployed database; no live server or schema dump available.

## Installation on staging only
1. Back up files, uploads, config.php, and database; record original version and PHP/MySQL versions.
2. Extract package into an isolated staging directory. Retain the existing site's `control/includes/config.php` and private uploads through a controlled migration; do not overwrite blindly.
3. Add `$jgu_theme = 'jgu-modern';` to staging `control/includes/config.php` (alternatives: `library-classic`, `clean-light`).
4. Run `php -l` on modified PHP files; then test all public pages and admin pages, login, SSO, and uploads on staging.
5. Check contrast, keyboard focus, screen-reader output, and responsive pages; resolve custom CSS conflicts.
6. Do not run migrations as part of this overlay. Roll back by restoring the original application files and config.

## Security / compatibility caveats
- Session cookie Secure is only enabled when HTTPS is detected by PHP; reverse proxies require verified HTTPS forwarding configuration.
- Existing bundled CKEditor 4 and legacy code risks remain. Do not deploy publicly without completing the security work.
- Theme overlay cannot guarantee the mockups' page structures; the mockups are visual design targets, not screenshots.
