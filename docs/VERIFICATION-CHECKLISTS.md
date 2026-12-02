# Verification checklists (on your own servers)

These are the checks that could not be done in the build environment and are marked **NOT VERIFIED**
in [PRODUCTION-ACCEPTANCE.md](PRODUCTION-ACCEPTANCE.md). Work through them on a **staging** server
that is configured like production. Record each result (pass / fail, who, date, notes) in the tables.
A failed step is a release blocker until it is fixed or consciously accepted.

Rough time: staging upgrade ½–1 day; screen reader ½ day per reader; sign-in, email, Nginx 1–2 h each;
browsers ½ day.

---

## 1. Staging upgrade with a copy of the production database

Before you start, make a fresh production backup and restore it into an **empty staging database**.
Copy the production `control/includes/config.php`, point it at the staging database, and put the
4.8.0 files in a new folder.

| # | Step | Expected | Result |
|---|---|---|---|
| 1.1 | `sha256sum -c SHA256SUMS.txt` on the downloaded archive | `OK` for every file | |
| 1.2 | `php tools/upgrade-checklist.php` | no `FAIL` | |
| 1.3 | `php tools/migrate.php --preflight` | no blocking problem. Note any warnings (nullable keys, duplicates) | |
| 1.4 | `php tools/migrate.php --dry-run` and keep the output | list of pending updates, nothing changed | |
| 1.5 | `php tools/migrate.php`, then `--status` | every update `applied` | |
| 1.6 | `php tools/migrate.php --verify` and `--integrity` | schema matches; no orphans or duplicates. If not, record which ones | |
| 1.7 | `php tools/editor-content-report.php --list` | count per field; save the list | |
| 1.8 | `php tools/institution-audit.php` (only if you changed core files) | clean | |
| 1.9 | Sign in, open the dashboard, *Admin → Health* | no errors; PHP version and database shown | |
| 1.10 | Open 10 real guides (the largest, the most visited, ones with tables or videos) on the public site | look the same as in production | |
| 1.11 | In the guide editor, open and save 3 of them without changes; check the public pages again | unchanged | |
| 1.12 | Edit one box with ordinary text, one box from the HTML-mode list (1.7), one FAQ, one record description | saved, displayed correctly | |
| 1.13 | Upload an image (with a text alternative) and a PDF in a box | both show / download on the public page | |
| 1.14 | Delete a test guide, a record, an FAQ and a box; restore each from *Admin → Recycle Bin* | each returns complete. The box is back in its tab | |
| 1.14a | Edit a box in a test guide twice; open *Version history*, compare the first entry with now, restore it, then restore the entry just below | changes listed; the guide goes back and then forward again | |
| 1.15 | Search, A–Z databases, staff list, FAQ and events pages | work, real content shown | |
| 1.16 | Choose a theme in *Admin → Themes* and preview it; set *Institution Settings* (name, logo, footer, time zone) | public pages follow | |
| 1.17 | Rollback rehearsal: restore the backup you made before 1.1 into a second database and run the old version against it ([ROLLBACK.md](ROLLBACK.md)) | old version works | |

## 2. Screen readers (WCAG 2.2 AA, manual)

Use at least **NVDA + Firefox or Chrome** on Windows and **VoiceOver + Safari** on macOS or iOS. JAWS
too, if your institution uses it. Use the keyboard only, with no mouse. Test the default theme and
*High contrast*.

| # | Page / task | Check | NVDA | VoiceOver |
|---|---|---|---|---|
| 2.1 | Public home | "Skip to main content" works; landmarks (banner, navigation, main, contentinfo) listed; one heading level 1 | | |
| 2.2 | Display options (Standard / Dark / High contrast) | buttons announced with their state; the choice is kept on the next page | | |
| 2.3 | A guide with several tabs | tabs announced as tabs; the selected one identified; content reachable | | |
| 2.4 | Search, then the results filter pills | results count announced; pills say whether they are pressed | | |
| 2.5 | A–Z databases | letter navigation and links make sense out of context | | |
| 2.6 | Events list, one event, calendar download | dates and times read correctly; cancelled events say so | | |
| 2.7 | Staff list and a profile | photo alternatives are sensible; contact links named | | |
| 2.8 | Feedback / TalkBack form | every field named; errors announced and linked to the field | | |
| 2.9 | Staff sign-in | fields named; a wrong password is announced | | |
| 2.10 | FAQ editing: the editor | toolbar buttons named; "Visual"/"HTML" state announced; typing and formatting with Ctrl+B / Ctrl+I; Tab leaves the editor | | |
| 2.11 | Editor dialogs: link, image (text alternative, "decorative"), file | dialog title read; focus inside; Escape closes and returns focus; errors read | | |
| 2.12 | Admin → Institution Settings, Themes, Recycle Bin | groups and fields named; result messages announced | | |
| 2.13 | Zoom to 200 % and 400 % (reflow) on the home page, a guide and the FAQ editor | no horizontal scrolling for text; nothing cut off | | |
| 2.14 | Windows high-contrast mode / forced colours | focus outline and buttons visible | | |

| 2.15 | Guide builder: switch tabs with the arrow keys; *Add a tab*; *Settings of the selected tab*; open a box with its edit button (Enter) and save the guide | tabs announced with their state; every button named; dialogs read | | |

| 2.16 | Guide builder: on a box, *Move box* (Enter): *Move down*, then *Move to* another section (top) and *Move*; in the guide tools flyout, add an *Editable Box* with Enter | dialog name and current place read; the result is announced; focus back on the box; the new box gets the cursor | | |

| 2.17 | Guide builder: a section's move handle (Enter) → *Move down*; guide tools → *Tabs* → *Move down* on a tab → *Save Tab Order* | dialog and buttons named; result announced; order kept after reload | | |
| 2.18 | Guide builder with the mouse: edit a box, add a box and change one of its settings, add a tab, add a section; save with the button at the top; reload | the bar with *Save changes* is at the top; after saving it says *All changes saved*; everything is still there after the reload | | |
| 2.19 | Staff menu: open each section with the mouse and with Tab + Enter on its arrow button; Escape; on a phone, Menu. As a librarian without admin rights, check that no Settings groups appear | panels open/close; settings only for administrators | | |
| 2.20 | Workspace: choose each Page background, reload; Guides → Manage Files: delete a test upload, restore it from the Recycle Bin, open its link | background kept; file back and served | | |
| 2.21 | Admin → Themes: preview each layout theme (and any institution theme copied from `contrib/institution-themes/`) on the homepage, a guide with tabs, Databases A–Z and FAQs, with a screen reader (NVDA / VoiceOver): guide-type tabs, “Expand all”, mega menus (Campus Mega Menu), the Menu drawer (Feature Hero), “On this page” (Navigator), collapsible boxes (Directory) | each control announced with its state; Escape closes menus and the drawer; focus returns to the button | | |
| 2.22 | Institution Settings → Navigation → Quick links: add 2–4 links; check the Campus Mega Menu and Health Sciences headers and the footer “Quick links” column | links shown, open the right pages | | |

## 3. Sign-in (single sign-on)

Configured in `config.php` (`$sp_auth_providers`, `$sp_auth_local`, `$sp_auth_allowed_domains`).
Test every provider you will use in production.

| # | Step | Expected | Result |
|---|---|---|---|
| 3.1 | Microsoft / Google (OIDC): the provider's redirect URL is registered exactly as the sign-in page shows it | — | |
| 3.2 | Sign in with an account that has a staff record | arrives at the dashboard with that person's permissions | |
| 3.3 | Sign in with a valid account **without** a staff record, and with one from a domain not in `$sp_auth_allowed_domains` | refused with a message; nothing created | |
| 3.4 | SAML / Shibboleth: `control/auth-saml.php` protected by the web server; `trust_server_variable` only then `TRUE` | direct request without a SAML session is refused | |
| 3.5 | Koha (SIP2): valid card + PIN; then a wrong PIN more than `$sp_login_max_attempts` (default 5) times | sign-in works; then throttled | |
| 3.6 | Sign out | session ended at SubjectsPlus. With Shibboleth, `$shibboleth_logout` also ends the SSO session | |
| 3.7 | `$sp_auth_local = FALSE` (if you want SSO only) | password form gone; local accounts cannot sign in | |

## 4. Outgoing email

Settings: `$email_host`, `$email_port`, `$email_smtp_auth`, `$email_username`, `SP_SMTP_PASSWORD`
(environment variable, preferred over `$email_password`), `$administrator_email`.

| # | Step | Expected | Result |
|---|---|---|---|
| 4.1 | *Admin → Health → Send a test email* | arrives within a minute; sender is `$administrator_email` | |
| 4.2 | Check the message headers | SPF and DKIM pass for your domain; not marked as spam | |
| 4.3 | Submit a TalkBack question on the public site | notification reaches the TalkBack address | |
| 4.4 | Password reset for a local account | mail arrives; the link works once and then expires | |
| 4.5 | Guide link-report email ("email link report") | arrives, plain text, only for people who may edit the guide | |
| 4.6 | Stop the mail server (or use a wrong password) and repeat 4.1 | clear error in the page and the log; no password in the log | |

## 5. Nginx (only if you use Nginx instead of Apache)

Start from `docs/server/nginx-subjectsplus.conf`. Replace the paths and PHP-FPM socket, then
`nginx -t && systemctl reload nginx`. Replace `https://staging.example` with your staging address.

| # | Check | Expected | Result |
|---|---|---|---|
| 5.1 | `curl -I https://staging.example/subjects/` | 200; security headers present (CSP, `X-Content-Type-Options`, `Referrer-Policy`) | |
| 5.2 | `curl -I .../control/includes/config.php`, `.../control/includes/.installed`, `.../.git/config`, `.../composer.json`, `.../lib/vendor/autoload.php` | 403 or 404, never content | |
| 5.3 | `curl -I .../assets/users/` and a `.php` file placed there by hand (then delete it) | no listing; the PHP file is **not executed** (403/404, or downloaded as text) | |
| 5.4 | `curl -I .../assets/records/` and a file inside | 404 (record files are only served by `control/records/field_file.php`) | |
| 5.5 | `curl -I .../plugins/university-of-miami/plugin.php` and `.../plugins/.../assets/css/um.css` | PHP refused; CSS served | |
| 5.6 | Pages under `subjects/views`, `subjects/themes`, `control/guides/flyouts` called directly | 403/404 | |
| 5.7 | Upload a 15 MB PDF in the editor | works (`client_max_body_size` and PHP `upload_max_filesize` ≥ 20 MB) | |
| 5.8 | Run the HTTP security suite against staging: `SP_BASE=https://staging.example SP_ADMIN_EMAIL=… SP_ADMIN_PASS=… python3 tests/security/http_security_test.py` | all pass. Use test accounts: the suite locks one account at the end | |

## 6. Browsers

Latest **Firefox**, **Safari** (macOS and iPhone) and **Edge**, plus Chrome on Android. The automated
tests ran in Chromium only.

| # | Check | Firefox | Safari macOS | Safari iOS | Edge | Chrome Android |
|---|---|---|---|---|---|---|
| 6.1 | Home, a guide, search, A–Z, events in all five themes | | | | | |
| 6.2 | Mobile menu and display options (phones) | | | | — | |
| 6.3 | Guide editor: open, edit and save a box; drag a box to another column | | | — | | — |
| 6.4 | Editor: lists, links, image upload with text alternative, HTML mode | | | | | |
| 6.5 | Dark mode follows the system setting when no choice was made | | | | | |
| 6.6 | Printing a guide | | | — | | — |

The Playwright suite can run in Firefox and WebKit too:
`npx playwright install firefox webkit`, then run it with a project for each browser added to
`playwright.config.js`.

## 7. Approve the visual baselines

`npm test` writes screenshots of every page in every theme to `test-results/screens/`.

1. Look through them, especially the staff editing pages and your most important public pages.
2. Approved images become the reference: copy them to `tests/e2e/baselines/` and commit.
3. From then on a reviewer compares new screenshots against the baselines before each release, by
   eye or with a visual-diff step in CI.

---

When sections 1–6 pass, update the **NOT VERIFIED** rows in PRODUCTION-ACCEPTANCE.md with the date,
the name of whoever checked them and a link to the completed tables.
