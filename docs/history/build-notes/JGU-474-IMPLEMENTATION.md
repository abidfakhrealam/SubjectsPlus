# SubjectsPlus 4.7.2-jgu.4 — working theme selector

## Delivered
- A visible, keyboard-accessible theme selector on the primary public and administrative headers.
- Switching among JGU Modern, Library Classic, and Clean Light without reloading the page.
- Local-browser preference retained using localStorage (where permitted); no database or server state.
- Theme script is an external JavaScript file (no new inline script or event handler).
- CSS applies the chosen palette to existing public/admin containers.

## Files changed
- `control/includes/jgu-theme.php` — selector markup, external script URL, stylesheet ID.
- `subjects/includes/header.php`, `control/includes/header.php` — selector injection.
- `assets/js/jgu/theme-switcher.js` — allowlisted client-side switching.
- `assets/css/jgu/*.css` — toolbar styling and shared panel treatment.

## Limits and testing
Only pages using the two integrated headers display the selector. Alternative headers and the entire page-template redesign are not complete. Existing app navigation, editor, forms, authentication and migrations have not been modified. Run PHP lint, then test on a staging clone with real permissions and database. Verify CSP permits same-origin scripts and styles, keyboard focus, contrast, and mobile screens. The application is not production certified.

## Rollback
Restore previous application files; no database rollback required. Browser preference can be cleared by removing localStorage key `sp-jgu-theme`.
