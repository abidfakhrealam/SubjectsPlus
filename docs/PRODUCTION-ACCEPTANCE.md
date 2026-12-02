# Production acceptance report — SubjectsPlus 4.8.0

Date: 2026-11-14. Baseline: SubjectsPlus 4.7.2-jgu.81 release candidate (as supplied).
Artifact tested: `SubjectsPlus-4.8.0.tar.gz` built by `build/package-release.sh`, checksum-verified,
extracted into an empty folder and installed through the web installer on **MySQL 8.0.46**; the
development tree ran in parallel on **MariaDB 10.11.14** (upgraded in place from a 4.7.2-jgu.81 install).
Stack: Ubuntu 24.04, PHP 8.3.6, Apache 2.4.58, Chromium 141.

## Verdict

**Not yet production-ready by the brief's own criteria (§25).** The release candidate passes every
automated gate that could be run here, but some acceptance items need an environment or people
that were not available (screen-reader users, a staging copy of a real production database, Nginx,
real SSO/SMTP). Several modules from the brief are not implemented (see KNOWN-ISSUES.md). Recommended
path: deploy to staging with a copy of production data, complete the NOT VERIFIED rows below, then decide.

## §25 criteria

| Criterion | Status | Evidence |
|---|---|---|
| Critical and high-severity vulnerabilities resolved | **PASS** (for those found) | SP-SEC-001 (critical) and SP-SEC-002 (high) fixed; `http_security_test.py` 129/129 on the release package (`audit/evidence/security-http-release.json`), incl. 15 checks of the editor upload endpoint 6 of the recycle bin and 5 of the guide version history (only the guide's editors can open, compare or restore; restore needs the session token); baseline failed 11 of its 71 checks. CKEditor 4 (end-of-life) removed. No independent penetration test. |
| Mandatory tests pass | **PASS** (automated) | PHPUnit 133 tests / 2478 assertions; 11/11 remaining pre-existing static tests (the 37 static tests of the removed CKEditor/Quill-pilot code were removed with it and replaced by the editor tests); Playwright 138/138 on the release package; security 129/129; recycle-bin round trip on 16 databases and guide-version restore round trip on 17 databases (below); crawler 600 pages (its page limit), 0 errors, 0 PHP warnings/notices in the server log; PHPStan level 6 (platform layer incl. editor, recycle bin, guide versions, upload endpoint) 0 errors; ESLint clean; PHP lint 0 errors; `composer audit` and `npm audit` 0 advisories. |
| Database migrations verified | **PASS** | Upgrade matrix 14/14 (upstream 4.0.1–4.6 × MySQL 8 / MariaDB) incl. idempotence, schema verification, integrity and content fingerprints; fresh installs on both servers; in-place upgrade of a 4.7.2-jgu.81 database; 1171 guard and interrupted-run recovery 12/12 per server.; the 4.8 migrations (incl. `2026_11_23_recycle_snapshots` and `2026_11_24_guide_versions`) applied to every upstream copy in the recycle-bin and guide-version round trips. |
| Authentication and authorization work | **PASS** (local accounts) / **NOT VERIFIED** (SSO) | Sign-in, throttling, role checks on admin pages, guide IDOR, events/recycle-bin permissions tested. OIDC/SAML/SIP2 not tested against real providers. |
| Editor content preservation verified | **PASS** (automated) / **NOT VERIFIED** (production content) | One Quill 2 editor everywhere, CKEditor removed. PHP and JS content rules agree on a 50-case fixture corpus; all 25 "visual-safe" cases keep text, formatting, links, images, lists and alignment through the real editor and are stable on a second pass; unsupported HTML (tables, iframes, styles, comments …) opens in HTML mode and is saved byte for byte; nothing is rewritten until edited. Browser save → reopen → publish on FAQ, record (3 fields), staff biography and guide boxes, uploads, and new Basic/Card/Link List/Subject Specialist boxes (`tests/e2e/editors.spec.js`, `editor-roundtrip.spec.js`). Not run against real production content: use `tools/editor-content-report.php` on staging. |
| All built-in themes pass acceptance tests | **PASS** (automated) | 12 built-in themes (5 colour themes + 7 layout themes) and the JGU institution theme — each running its own copies of the pages (`pages/`), CSS and JS — × 17 public page types × 3 viewports + 26 staff pages (incl. the guide builder, its version history, guide statistics, Manage Files, the link checker and 5 editing screens with the editor): HTTP status, landmarks, one h1, no horizontal overflow at 390 px, no JS errors, axe-core 0 violations in 1001 scans; WCAG contrast unit tests per theme (incl. the layout bar / band / rail colours); layout behaviour tests (tabs, mega menu, off-canvas drawer, A–Z filter, table of contents, accordion, no-JavaScript fallback). Screen-reader checks of the new layouts NOT VERIFIED. No approved visual baselines exist yet (screenshots produced: `audit/evidence/screenshots/`). |
| Public and administrative workflows work | **PASS** (tested workflows) | Install, settings, theme activate/preview/import/export, plugin enable/disable/tamper detection, event create/publish/schedule/cancel/delete/restore/purge, guide version history (save → compare → restore → undo), iCalendar, file manager, security probes, and editing/saving with the rich-text editor on every editing screen. Other legacy workflows (records workflow, import/export, statistics) covered by the crawler only (pages load without errors), not functionally re-tested. |
| Accessibility acceptance completed | **NOT VERIFIED** | Automated acceptance passed; NVDA / VoiceOver / TalkBack procedures written (`audit/ACCESSIBILITY-REPORT.md`) but not performed. Everything in the guide builder that needed drag-and-drop (moving boxes, sections, tabs; adding boxes) also works with the keyboard. |
| Backup and restoration verified | **PASS** (test data) / **NOT VERIFIED** (production data) | Application backup → upgrade → restore → identical schema and content (30 tables) → re-upgrade, on both servers. Not done with a real production database. |
| Rollback tested | **PASS** (procedure) | `docs/ROLLBACK.md` steps exercised by the backup/restore test. |
| Installation and upgrade documentation validated | **PASS** (Apache) / **NOT VERIFIED** (Nginx) | Installation followed from the package (checksum, extract, permissions, wizard). Upgrade steps followed on test databases. Nginx config updated but not run. |
| No known critical data-loss defect remains | **PASS** | The critical file-deletion defect is fixed; no migration deletes data. Deleted guides, guide boxes, records, FAQs, videos, TalkBack comments and events go to the recycle bin. Delete → restore leaves the whole database identical (every table, every row) on the current schema and 7 upstream versions × MySQL 8 / MariaDB (`tests/db/recycle-roundtrip-test.php`), and the browser tests restore each content type through the staff pages. Boxes removed in the guide editor go to the bin as well and return to their tab. Guides also keep a version history: a version restore puts back tabs, sections, placement and box content, keeps the state before it (undo) and sends boxes added since to the recycle bin; on the current schema and 7 upstream versions × MySQL 8 / MariaDB nothing outside the guide changes (`tests/db/guide-versions-roundtrip-test.php`). Still permanent: staff accounts (KNOWN-ISSUES). |

## Release artifacts
`dist/SubjectsPlus-4.8.0.tar.gz`, `dist/SubjectsPlus-4.8.0.zip`, `dist/SHA256SUMS.txt`,
`dist/sbom.cdx.json` (CycloneDX 1.5). Checksums are in `SHA256SUMS.txt` of the delivered
package (this report is inside the archive, so it cannot contain the archive's own checksum).

## Required before go-live
1. Work through [VERIFICATION-CHECKLISTS.md](VERIFICATION-CHECKLISTS.md). Staging deployment with a copy of production data: `migrate.php --preflight`, upgrade, `--verify`, `--integrity`, `tools/editor-content-report.php`, functional check of guides, records and editing (open and save some old guide boxes).
2. Manual screen-reader acceptance (procedures in the accessibility report) and Firefox/Safari smoke tests.
3. Approve the screenshot set as visual baselines.
4. Configure Institution Settings, theme, `$all_ptags` (`events`), daily tasks (`workflow-daily.php`, `recycle-bin.php --purge-expired`).
5. Verify SSO, SMTP and Nginx (if used) on staging.
6. Decide on the unimplemented modules listed in KNOWN-ISSUES.md.
