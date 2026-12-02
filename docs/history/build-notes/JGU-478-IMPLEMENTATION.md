# SubjectsPlus 4.7.2-jgu.8 — security and verification increment

## Implemented
- Additive administration styling (`assets/css/jgu/admin-modern.css`), included in existing administration header; no admin routes or forms removed.
- PHP security smoke tests covering escaping, safe redirects, and request-origin checks.
- Read-only migration identifier integrity test.
- Playwright + axe-core browser test scaffold for four public routes. It is **not executed** in this build because browser dependencies and a running staging application are unavailable.

## Not completed
- Full SQL injection, XSS and CSRF remediation across 1,000+ PHP request references.
- Full administration redesign and CKEditor replacement.
- Real MySQL/MariaDB migration execution, including reproduction of error 1171.
- Browser regression and WCAG 2.2 AA verification. Manual testing remains mandatory.

## Run
`php tests/jgu/security-smoke.php`
`php tests/jgu/theme-smoke.php`
`python3 tests/jgu/migration-static.py`
For staging browser tests, install Playwright, browsers and axe-core, set `SP_STAGING_URL`, then run `npx playwright test tests/jgu/browser-accessibility.spec.js`. Verify actual route names before execution.

## Manual WCAG checklist
Keyboard-only navigation, visible focus, skip link, modal focus trapping, meaningful form labels and errors, 200%/400% zoom, screen-reader announcement, contrast, motion reduction, captions and transcripts, touch targets and drag alternatives.

**Staging only; do not deploy as production-ready.**
