# SubjectsPlus 4.8

SubjectsPlus is an open-source web application for managing the research-help side of a library website:
subject and course research guides, an A–Z list of databases and e-resources, a staff directory, FAQs,
events, a suggestion box (TalkBack) and videos. It was created at Ithaca College Library and developed for
many years at the University of Miami Libraries; it is released under the GNU GPL.

Version **4.8** is a general-purpose distribution for any academic, public, school or special library or
research organisation: nothing in the core is specific to one institution. Your identity, logo, colours,
navigation and footer are set in *Admin → Institution Settings* and *Admin → Themes*; institution-specific
code belongs in plugins / institution packs (`plugins/`). It runs on PHP 8.3+ with MySQL 8.0 or MariaDB 10.11.

**What changed in 4.8:** [CHANGELOG.md](CHANGELOG.md) · audits: [docs/audit/](docs/audit/) ·
what is not done yet: [docs/KNOWN-ISSUES.md](docs/KNOWN-ISSUES.md) · acceptance: [docs/PRODUCTION-ACCEPTANCE.md](docs/PRODUCTION-ACCEPTANCE.md) ·
checks to do on your servers: [docs/VERIFICATION-CHECKLISTS.md](docs/VERIFICATION-CHECKLISTS.md)

## Features

**Research guides**
- Drag-and-drop guide editor with tabs, sections and 11 column layouts (plus custom widths), top or side tabs
- Box types: rich text (Quill 2 editor with visual and HTML modes, image and file upload), link lists, database lists, book lists, RSS, video, FAQs, subject
  specialists, catalogue / discovery search boxes and more; boxes can be shared (linked) between guides
- Show/hide dates for any box, guide templates, copy a guide, per-guide analytics (views, tab / box / link /
  database clicks) with Excel export
- Review reminders (default every 6 months) and an accessibility check (alt text, link text, headings,
  tables, colour contrast) in the editor and across all guides
- Scheduled link checker for guides and A–Z records (broken links listed per guide in *Guide Health*)
- Per-guide editors: only admins, staff with *allguides* and a guide's own editors can change it

**E-resources (A–Z list)**
- Records with formats, access restrictions, statuses, custom fields and a **Vendor / Publisher** (browse and
  filter the A–Z list by vendor) managed by administrators
- **Find & Bulk Edit**: search records and change status, vendor, format, access, A–Z display or subject at once
- Off-campus access through any number of providers — EZproxy, OpenAthens, RemoteXs/RemoteLog,
  app-based services or a custom link template — chosen per domain
- Optional workflow: approval, e-resource lifecycle (trial → active → renewal → cancelled) and patron
  requests, with date rules, reminders and history
- Import / export as Excel or CSV, KBART title-list import, monthly usage reports

**Staff and security**
- bcrypt passwords (legacy MD5 hashes upgraded at next sign-in), login throttling
- Optional single sign-on: OpenID Connect (Microsoft Entra ID, Google Workspace), SAML / Shibboleth, SIP2
  (Koha or any ILS); only existing, active staff accounts can sign in
- Role-based permissions (admin, records, e-resource manager, approver, FAQ, TalkBack, videos …) and
  administrator-managed user types
- **Audit log** of sign-ins and changes; **System Health** page; **web upgrade wizard** with database backup
- Optional strict Content-Security-Policy; signed release archives (build-provenance attestation + SBOM)

**Public site and appearance**
- Seven themes (Mosaic, Atlas, Ledger, Commons, Verdigris, JGU, Splux) on one token-based theme system, Theme Manager with
  preview, customisation, import/export; visitors can switch to dark or high-contrast display with any theme
- Guide collections (themed pages, homepage section, search), Databases page with filters and best bets,
  search results grouped by type, two-factor sign-in for staff
- Institution Settings: names, contact details, logo, footer, policies, navigation, social links, homepage
- Events with calendar, archive, iCalendar feed; recycle bin
- Plugins and institution packs with review-before-enable and tamper detection
- Optional public-interface translations (a Hindi translation is included as an example)
- REST API (JSON / XML) with per-application keys, rate limits and usage statistics; usage statistics for guides,
  databases and vendors

## Requirements

| Component | Supported |
|---|---|
| PHP | **8.2+** (8.3 tested) with `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `xml`/`simplexml`, `json`, `iconv` (`intl` and `gettext` optional) |
| Database | **MySQL 8.0** or **MariaDB 10.11** (both tested, strict SQL modes fine); MySQL 8.4 / MariaDB 11 expected to work, not tested |
| Web server | **Apache 2.4** (`mod_rewrite`, `mod_headers`; `.htaccess` files included; tested) or **Nginx** + PHP-FPM ([`docs/server/nginx-subjectsplus.conf`](docs/server/nginx-subjectsplus.conf); not tested in 4.8) |
| Browser (staff) | Current Chrome, Edge, Firefox or Safari |

Composer is not needed on the server: the PHP libraries are included in `lib/vendor`.

## Quick start

```sh
# 1. code
unzip SubjectsPlus-4.8.0.zip -d /var/www && mv /var/www/SubjectsPlus-4.8.0 /var/www/subjectsplus
cd /var/www/subjectsplus
chown -R www-data:www-data assets/cache assets/users assets/records assets/images/guide_thumbs

# 2. web server: point Apache or Nginx at /var/www/subjectsplus (INSTALL.md §3–4)
```

3. Open `https://your-server/` and follow the **installer wizard**: install code (the wizard tells you which file
   on the server holds it) → requirements check → database (use yours, or let the wizard create the database and
   its user) → site address and administrator password → email test, off-campus access, sample content → install.
   The wizard then switches itself off.
4. Add the daily task `php tools/workflow-daily.php` and check *Admin → System Health*.

Upgrading (from upstream 4.0–4.6 or 4.7.x): **[docs/UPGRADE.md](docs/UPGRADE.md)** — rollback: [docs/ROLLBACK.md](docs/ROLLBACK.md).

Full instructions, upgrades and hardening: **[INSTALL.md](INSTALL.md)**.

## Documentation
[INSTALL.md](INSTALL.md) · [docs/UPGRADE.md](docs/UPGRADE.md) · [docs/ROLLBACK.md](docs/ROLLBACK.md) ·
[docs/ADMIN-GUIDE.md](docs/ADMIN-GUIDE.md) · [docs/THEME-DEVELOPER-GUIDE.md](docs/THEME-DEVELOPER-GUIDE.md) ·
[docs/PLUGIN-DEVELOPER-GUIDE.md](docs/PLUGIN-DEVELOPER-GUIDE.md) · [docs/API.md](docs/API.md) · [docs/EDITOR.md](docs/EDITOR.md) · [SECURITY.md](SECURITY.md)

## Development

```sh
npm ci && npx playwright install chromium          # browser tests (not shipped)
php phpstan.phar analyse -c phpstan.neon.dist      # static analysis, level 3 (PHPStan 2.1)
npm run lint:php                                   # php -l on every file
php tools/institution-audit.php                    # core stays institution-neutral
# against a test site (fresh database; the first suite installs it through the wizard with the code from
# sudo -u www-data php tools/install-code.php):
SP_BASE=http://localhost SP_INSTALL_CODE=… SP_DB_HOST=… SP_DB_USER=… SP_DB_PASS=… SP_DB_NAME=… \
  node tests/e2e/sp-e2e.cjs --install              # end-to-end
SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/security/sp-security.cjs   # security regressions
SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/a11y/sp-a11y.cjs           # axe-core, every theme
SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/visual/sp-visual.cjs       # screenshots, every theme
bash tools/release.sh check <version>               # versions, changelog, themes (see docs/RELEASING.md)
bash build/package-release.sh                      # dist/: zip, tar.gz, SHA256SUMS.txt, SBOM
```

## License

GNU General Public License v2.0 or later — see [LICENSE.txt](LICENSE.txt). Bundled libraries (Quill,
jQuery, HTMLPurifier, PHPMailer, phpseclib, OpenID Connect client …) keep their own licences.
