# JGU 4.7.2-jgu.6 — Implementation and verification

## Delivered
- Reusable, output-escaped PHP page banner component in `control/includes/jgu-theme.php`.
- Banners on guide landing, databases, search, FAQ and video pages; original data retrieval, routing and rendering remain in place.
- Administrative dashboard quick-access cards; existing dashboard retained.
- Responsive shared CSS and keyboard focus treatments.
- Output escaping of admin welcome name and video tag labels, URL encoding of video tag links.
- No SQL schema or migration changes.

## Not delivered / release blockers
- CKEditor 4 is **not replaced**. Swapping editor assets without a tested compatibility adapter would risk loss of existing editing features and HTML fidelity. A replacement needs a supported editor, a license review, editor API integration, sanitization and content round-trip tests.
- No comprehensive application-wide SQLi/XSS/CSRF audit or remediation has been completed.
- WCAG 2.2 AA **has not been verified**; no automated axe-core or manual keyboard/screen-reader test suite has run.
- Visual browser, live PHP application, database upgrade and end-to-end functional tests have not run.
- This is a staging preview only, not a production-ready security release.

## Staging verification checklist
1. Back up files and database; deploy to isolated staging on PHP 8.2+.
2. Check the five public page routes with and without query parameters and custom themes.
3. Check admin login, dashboard, guide editing, FAQ/video CRUD and permissions.
4. Test theme switching, keyboard navigation, screen reader headings and mobile breakpoints.
5. Run axe-core on every template and manually verify WCAG 2.2 AA success criteria.
6. Test CKEditor with legacy saved HTML before attempting replacement.
7. Review CSP, CSRF, session lifecycle and every query/input sink before production.
