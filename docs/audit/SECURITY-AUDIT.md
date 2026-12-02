# Security audit — SubjectsPlus 4.8.0

Scope: first-party PHP/JS of the supplied 4.7.2-jgu.81 archive (452 PHP files, ~90 k lines excluding
bundled libraries), its configuration files, dependencies, and the code added in 4.8.0. Method: static
review of every request-reachable sink class (SQL, file system, shell, redirects, output), dynamic tests
against a live installation (baseline and fixed build side by side), dependency audits. Reference:
OWASP ASVS 4.0.3 level 2 categories and OWASP Top 10 2021.

**Result:** 1 critical, 1 high, 3 medium and 3 low findings on the baseline — all fixed and covered by
regression tests (see [DEFECT-REGISTER.md](DEFECT-REGISTER.md), IDs SP-SEC-001…008). No open critical
or high security findings are known. This is not a penetration test by an independent party; see
"Not verified" below.

## Dynamic test suite

`tests/security/http_security_test.py` — 104 checks against a running test site (anonymous, records-only
staff, administrator). Evidence: `evidence/security-http-baseline.json` (baseline: 60/71 of the checks
that existed for it; the 11 failures are SP-SEC-001/002/004/005/006) and `evidence/security-http-fixed.json`
(4.8.0: 104/104 on the release package; 15 of them cover the editor upload endpoint and the removal of CKEditor, `SEC-EDITOR`).

| Area (ASVS) | What is tested | Result 4.8.0 |
|---|---|---|
| V5 Injection | Reflected XSS on 17 public parameters (incl. events, theme CSS); SQL probes on 7 endpoints; stored XSS in event descriptions and footer text | pass |
| V4 Access control | 11 staff pages without a session; 11 admin-only pages as records-only staff; self-escalation through `admin_bits.php`; guide save by a non-editor (IDOR); events and recycle bin without the "events" permission | pass |
| V4/V12 Files | Path-traversal deletion (3 variants), other user's files, directory listing traversal, include fragments, plugin code/manifests not served, sensitive files (`config.php`, `lib/`, `tools/`, `.git`, `composer.*`, docs, tests) | pass |
| V12 File upload (editor) | `control/editor-upload.php`: anonymous, GET, missing token, foreign origin; `.php`, `.php.txt`, `.html`, `.svg`, `.htaccess`, fake images; path traversal in the file name; uploaded files served as inert static files; `ckeditor/` and its uploader gone | pass |
| V4.2 CSRF | No-header POST, cross-site Fetch-Metadata, foreign Origin, missing token on 4.8 forms | pass |
| V3 Sessions | HttpOnly, SameSite; preview state confined to the administrator's session; visitors receive no session cookie | pass |
| V2 Authentication | Throttling after repeated failures; open redirect after sign-in | pass |
| V14 Configuration | nosniff, frame-ancestors/X-Frame-Options, Referrer-Policy | pass |

## Found later in 4.8.0 testing
- **SP-SEC-009 (medium, stored XSS):** `control/guides/stats.php` printed page titles, tab names and link
  URLs from the `stats` table without escaping. These values are written by the public, unauthenticated
  tracking endpoint `subjects/track.php`, so anyone could plant script that ran in a staff member's
  session when the guide statistics were opened (only with `$stats_enabled`, which is off by default).
  Fixed: every value escaped, only `http(s)` links linked; `SEC-STATS` check sends probes through the
  tracker.
- `fetch_tab_ids.php` / `fetch_section_ids_by_subject_id.php` answered for any guide (ids only; SP-DEF-033).
- The link checker wrote a cURL cookie jar to `assets/cookies.txt` inside the public folder (denied by
  Apache's rules here; not guaranteed elsewhere). Cookies now stay in memory (SP-DEF-039).
- The personal background endpoint (`control/includes/config_bits.php`) was rewritten: POST only,
  same-origin, listed values only (`SEC-BG`).

## 4.8.0 design controls
- **Settings and themes** are schema-validated on write *and* on read (`Core\Settings::clean`); URLs
  must be http(s) or site-relative (no `javascript:`, `data:`, `//host`); rich text goes through
  HTMLPurifier with a small allow-list; theme tokens must match a safe pattern (no `url()`, `;{}<>`,
  `@`, comments), and the generated CSS is served as a stylesheet (CSP `style-src 'self'` compatible).
  Theme imports are refused as a whole if any value is invalid.
- **Plugins** never run automatically: enable requires an administrator's explicit review (or
  `$sp_enabled_plugins` in config.php); file checksums are recorded and a changed plugin is unloaded
  until re-reviewed; only `plugins/*/assets/` is web-served and never executed. PHP cannot sandbox
  plugins — this is stated in the Plugins page and the developer guide.
- **Platform database access** uses its own exception-mode PDO connection with native prepared
  statements; identifiers are never taken from requests.
- **Logging** (`Core\Log`) redacts keys that look like secrets and truncates long values.
- **New public JavaScript is external** (no inline script in the new header/footer), a prerequisite
  for removing `'unsafe-inline'` from the CSP.

## Dependencies (2026-11-14)
`composer audit`: no advisories (htmlpurifier 4.19.1, phpmailer 6.12.0, phpseclib 3.0.58,
openid-connect-php 1.0.2 + local PHP 8.4 patch, paragonie 3.1.4/9.99.100). `npm audit` (test tooling
only): 0 vulnerabilities. CKEditor 4 (end-of-life upstream) was removed in 4.8.0; the editor is the
bundled Quill 2.0.3, loaded only after its SHA-256 matches `assets/vendor/quill/integrity.json`.

## Not verified / residual risk
- No independent penetration test, no authenticated fuzzing of every legacy admin form.
- Legacy pages still contain inline scripts, so the strict CSP keeps `'unsafe-inline'` for scripts.
- Legacy admin endpoints rely on origin checks for CSRF; the token is enforced only where no origin
  signal exists and on new 4.8 forms.
- SSO adapters (OIDC, SAML, SIP2) were not tested against real identity providers.
- Staff-authored HTML in guide boxes is published as written by design (trusted editors). The editor's
  HTML mode can be limited to administrators or disabled (*Institution Settings → Editing*).
