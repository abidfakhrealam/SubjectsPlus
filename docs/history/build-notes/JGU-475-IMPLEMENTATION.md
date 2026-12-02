# SubjectsPlus 4.7.2-jgu.5 — public layout and theme-selector repair

## Implemented
- Fixed the theme selector's missing stylesheet ID, enabling client-side theme changes.
- Added a responsive, semantic quick-navigation bar to pages using `subjects/includes/header.php`.
- Added theme-aware navigation styles and content padding.
- Escaped public page title and meta description/keywords in the primary public header.
- Preserved all existing database schema, existing SubjectsPlus menus and backend behavior.

## Limitations
- Quick links use existing SubjectsPlus endpoints. The Subject Guides link deliberately points to the existing homepage; no new guide index endpoint was invented.
- No event page link is added because this build does not verify an existing public event route.
- Alternative public headers, editor workflows, and admin dashboard redesign remain pending.
- No claim of full SQL/XSS/CSRF remediation or WCAG conformance. Stage and regression-test before production.

## Staging check
1. Back up site and database. Extract to a separate staging document root.
2. Configure the existing SubjectsPlus database in the staging config; do not run migrations on production.
3. Load the public homepage and admin area. Select each theme and confirm the palette changes immediately.
4. Confirm keyboard access, skip link, links to Databases/Search/FAQs/Videos, and mobile wrapping.
5. Confirm PHP logs and all existing admin forms work; revert by restoring Build 4 files.
