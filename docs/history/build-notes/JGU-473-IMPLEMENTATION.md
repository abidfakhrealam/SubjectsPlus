# SubjectsPlus 4.7.2-jgu.3 — shared theme integration

This is a staging-only incremental implementation, **not** a completed security or accessibility certification.

## Added / changed
- `assets/css/jgu/design-system.css`: shared responsive, focus, reduced-motion and high-contrast foundations.
- `assets/css/jgu/{jgu-modern,library-classic,clean-light}.css`: three palette files.
- `control/includes/jgu-theme.php`: allowlisted theme selector, shared stylesheet loader and skip link.
- `subjects/includes/header.php`: skip link and in-page anchor on the existing public header layout.
- `control/includes/header.php`: skip link and in-page anchor on the admin layout.

## Configuration
Add `$jgu_theme = 'jgu-modern';` in `control/includes/config.php` on your installation, or set `SP_JGU_THEME` to one of `jgu-modern`, `library-classic`, `clean-light`. No database changes are required.

## Test and rollback
Deploy only to a cloned staging instance; backup files and DB. Visit public guide pages, search, FAQ, videos, events, admin dashboard and guide editor; test Tab/Shift+Tab, skip link, screen reader, narrow screens, and forms. Clear caches. Roll back by restoring previous application files; database is unchanged by this release.

## Explicitly not delivered
Full HTML redesign of every page, CKEditor replacement, complete SQL/CSRF audit, event/recycle-bin expansion, WCAG 2.2 AA verification, PHP 8.2 runtime compatibility proof, live DB migration testing. These require further code-level work and environment-specific tests.
