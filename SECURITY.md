# Security policy

## Supported versions

| Version | Supported |
|---|---|
| 4.8.x | Yes |
| 4.7.x | Critical fixes only — please move to 4.8 ([docs/UPGRADE.md](docs/UPGRADE.md)) |
| < 4.7 | No — upgrade (see [docs/UPGRADE.md](docs/UPGRADE.md)) |

## Reporting a vulnerability

Please **do not open a public issue**. Use GitHub's private vulnerability reporting
(*Security → Report a vulnerability* on the repository) and include the affected file/URL, steps to
reproduce, the impact you expect and your SubjectsPlus, PHP, database and web-server versions.
We aim to acknowledge reports within 5 working days and to publish a fixed release with a changelog entry
crediting the reporter (unless you prefer otherwise).

## Hardening

Deploy with the shipped `.htaccess` files (Apache) or `docs/server/nginx-subjectsplus.conf` (Nginx) and work
through the checklist in [INSTALL.md §17](INSTALL.md#17-hardening-checklist). *Admin → System Health* checks
most of it for you. The audits and the list of fixed issues are in [docs/AUDIT-REPORT.md](docs/AUDIT-REPORT.md).

Verify a downloaded release before installing it: `sha256sum -c SHA256SUMS.txt`. Each release also
ships a CycloneDX SBOM (`sbom.cdx.json`) listing the bundled PHP and JavaScript components.
The 4.8 security audit and its regression suite: [docs/audit/SECURITY-AUDIT.md](docs/audit/SECURITY-AUDIT.md).

## Known limitations

- The rich-text editor's HTML mode accepts any markup, as CKEditor's *Source* button did. *Institution
  Settings → Editing* can limit HTML mode to administrators or switch it off (docs/EDITOR.md).
  Content written in the visual editor contains only the editor's own markup.
- Guide boxes, record descriptions and FAQ answers are HTML written by staff and are published as written
  (that is how embeds, widgets and custom markup work). Give editing permissions only to trusted staff.
- Guides can be changed by administrators, staff with the *allguides* permission and the guide's own editors
  (4.7.1). Records, FAQs and TalkBack are still per module (anyone with the module permission).
- Even the strict Content-Security-Policy (`$sp_csp = "strict"`) allows inline scripts, because legacy SubjectsPlus
  pages still contain them (the 4.8 public header, footer and new pages have none); it blocks scripts, styles, fonts and connections from other sites. Removing
  `'unsafe-inline'` needs the inline scripts moved into files first (the 4.8 editor itself needs no inline script).
- `scrubData()` cleans HTML; it is not an escape for SQL or for HTML attributes. Use prepared statements and
  `sp_h()` when writing new code.
- Plugins run with the same rights as SubjectsPlus (PHP cannot sandbox them). Enable only plugins you have
  reviewed; see [docs/PLUGIN-DEVELOPER-GUIDE.md](docs/PLUGIN-DEVELOPER-GUIDE.md).
