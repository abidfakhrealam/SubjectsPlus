# SubjectsPlus 4.7.2-jgu.7 — targeted hardening and regression scaffolding

## Changes
- Constrained theme asset URL prefixes to reject URL schemes, protocol-relative URLs and control/HTML delimiter characters.
- Corrected theme configuration precedence explicitly.
- Added CLI-only smoke tests for theme selection, escaping, safe URL handling and accessible navigation.
- Added read-only heuristic PHP risk inventory. Its matches are **review candidates**, not verified vulnerabilities.
- No changes to SQL schema, content records, routes, or editor integration.

## Run
`php tests/jgu/theme-smoke.php`
`python3 tests/jgu/risk-inventory.py > risk-inventory.json`

## Outstanding release blockers
CKEditor 4 replacement, comprehensive security remediation, database migration testing, full browser regression and WCAG 2.2 AA axe-core plus manual testing are NOT complete. Staging only.
