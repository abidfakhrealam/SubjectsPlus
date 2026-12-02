# Build 16 — Quill legacy-content preflight and round-trip pilot

## Delivered
- `tools/jgu/audit-legacy-editor-html.py`: **read-only** inventory of tags, inline event handlers, unsafe URL schemes and formatting likely to be changed by Quill. Accepts exported HTML files, never accesses the database or rewrites content.
- `tests/jgu/quill-pilot.html`: round-trip check using the actual Quill clipboard conversion when a verified local Quill distribution has been installed. A changed result is flagged for review.
- `assets/js/jgu/quill-bridge.js`: clarifies that `setSanitizedHTML` requires trusted, independently sanitized input.

## Usage
Export representative guide content to UTF-8 HTML files (do not export confidential content to a public directory). Run:
`python3 tools/jgu/audit-legacy-editor-html.py /secure/export/guide1.html --output /secure/report.json`

Install verified Quill assets using the Build 15 offline installer, then open the isolated pilot in a staging-only web server. Run the round-trip check on representative, pre-sanitized HTML. The pilot does **not** connect to the database.

## Release blockers
Quill browser assets are still unavailable in this build due to DNS/network restrictions. No guide editor has been switched; CKEditor remains active. Quill cannot be considered integrated or tested end-to-end. Live migration tests, browser/axe-core tests, complete CSRF/SQL/XSS remediation, and WCAG 2.2 AA manual verification remain outstanding.
