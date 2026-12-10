# Changelog

## 4.8.9 — 2026-12-08

A new built-in theme, **Verdigris**, with two page structures any theme can choose (the **toolbar** header and the
**discovery** homepage), and an institution theme, **JGU**, the Global Library look of O.P. Jindal Global University
(in `subjects/themes/jgu/`, not listed as built-in, so the core stays institution-neutral). No database updates.
See UPGRADE.md (items 36 and 37 of section 4).

### Verdigris theme
- Plum, verdigris and saffron on a cool linen page; Source Serif 4 headings, IBM Plex Sans text and IBM Plex Mono
  figures (all served from `assets/fonts/`, IBM Plex Mono added in this release). A shelf of book spines under the
  header and over the footer, folded corners on guide cards, a saffron line under the current tab.
- Sparse like the other built-in themes: `theme.json`, `css/theme.css` and a preview; every page comes from `base`.
  Checked with axe-core on the public pages in the standard, dark and high-contrast displays, on desktop and phone.

### JGU theme
- The look of the Global Library research guides at O.P. Jindal Global University (libguides.jgu.edu.in), rebuilt
  on the 4.8 theme system: a navy logo bar with an orange rule, a teal menu bar, guide types as buttons above the
  guides in two columns (each guide a light olive card; a guide with child guides shows their number and opens the
  list), a crimson *New resources* box and a teal footer with a copyright strip. Open Sans, served from
  `assets/fonts/open-sans/` (added in this release).
- Uses existing structures only: `logo-bar` header, `tabs-sidebar` homepage, `sidebar` listings, `tabs` guides,
  `columns` footer. Sparse: `theme.json`, `css/theme.css`, the logo and a preview; every page comes from `base`.
- Ships `settings/jgu-settings.json` for *Admin → Themes → Import*: switches the theme on and sets the logo, the
  menu (Home, A-Z List of Databases, FAQs, The Global Library), footer links and quick links (Library, Catalogue,
  PURE, Preserve). The address and names stay in *Institution Settings*.
- Dark and high-contrast displays follow the visitor's choice. Checked with axe-core on the public pages in the
  three displays, on desktop and phone.

### Page structures (theme.json "layout")
- **`header: toolbar`**: a thin bar with today's opening hours ("Open now · until 22:00", from Institution Settings →
  Opening hours), *Ask a librarian* (opens the chat panel when chat is on, otherwise TalkBack), the language and
  display menus and *Staff sign-in*; then the name with the site search, then the menu.
- **`home: discovery`**: a band with the search and a *Search in* menu (everything, guides, databases, FAQs),
  shortcuts (most viewed guides, else Quick links, else the newest guides) and tiles with the number of guides,
  databases, librarians, collections and FAQs; an opening-hours tile with the week and the announcement; guides by
  type as cards; four large links (Databases, Librarians, Collections, Workshops and events); new resources,
  recently updated guides and librarians; a help band with recent FAQs and answered TalkBack questions.
- `/` moves to the page's search box on pages that mark it (`data-sp-slash`), unless the visitor is typing.

### Other changes
- The header search form is labelled *Search the site*, so pages with their own search form no longer have two
  unnamed search landmarks (also in the Splux header).
- `HomeData::counts()`, `HomeData::faqs()` and `HomeData::answeredTalkback()` for homepage layouts (TalkBack: only
  questions shown publicly, as plain text).

## 4.8.8 — 2026-12-04

Accessible guide tabs with "On this tab", scheduled backups, Site Health checks for backups, the certificate and
the newest release, the themes brought up to date, **course reading lists** (Koha, Alma/Leganto or CSV, with live
availability), an **"Ask a librarian" chat** (built in, or LibChat, with WhatsApp and Teams links), a **citation
helper**, **guides readable offline**, the **Content Health** report, **usage by subject**, **bulk database import
from vendor files**, **single sign-on group → permission mapping**, **alerts** (audit events and broken database
links), **spam protection on the sign-in page** and a **performance budget in CI**.
**Four database updates** (`tools/migrate.php`, or Admin → Database Updates): `2027_04_01_reading_lists` (tables
`sp_reading_list`, `sp_reading_item`), `2027_04_02_chat` (tables `sp_chat_session`, `sp_chat_message`,
`sp_chat_agent`), `2027_05_01_sso_groups` (table `sp_sso_group`) and `2027_05_02_link_alerts` (column
`link_check.alerted_at`). None changes existing data. See UPGRADE.md (items 27–35 of section 4).

### Guide pages
- **Accessible tabs without jQuery UI**: WAI-ARIA tabs (one tab in the Tab order, arrow keys, Home/End, Up/Down for
  side tabs), external-address tabs open their page, `#tab-N` links open a tab and stay in the address. Older guide
  scripts keep working through a small compatibility layer.
- **"On this tab"**: a list of the boxes of a long tab (four boxes or more), and a thin reading-progress bar on long
  tabs. Themes whose guide layout already has "On this page" keep that. Printing shows every tab, without either.
- Find in this guide, "Part of" and "Copy link" share one row. The find box has a label and its own id: it shared
  the header search's id, so the header search received the guide's suggestions.

### Backups and Site Health
- **`tools/backup.sh`**: database and the site's own files with checksums, 7 daily and 4 weekly backups kept by
  default, optional copy with rsync. One cron line runs it nightly.
- **Admin → Site Health** shows the last backup (and how to set it up), the days left on the HTTPS certificate and
  whether a newer release exists (checked with GitHub at most twice a day; `$sp_no_update_check = TRUE` turns it off).
- **Admin → Upgrade** shows the newest release, its notes and the exact `tools/upgrade.sh` commands.

### Themes
- Mosaic, Atlas, Ledger and Commons style the guide tabs, "On this tab", the staff directory, the hours band,
  "Continue where you left off" and the feedback buttons in their own manner. All themes: balanced headings,
  anchors that stay clear of the top of the page, gentle hover on cards (none with reduced motion).

### Course reading lists
- **Guides → Reading Lists**: a list per course (code, term, teacher) with sections, essential titles and notes for
  students. Titles come from **Alma / Leganto** (import a course by its code; its reading lists and sections come
  along, and can be imported again), from **Koha** (record numbers or ISBNs), from a **CSV file** (comma, semicolon
  or tab; downloadable again) or are typed in.
- **Availability next to every title**: "2 of 3 available · call number", "None available · 1 on loan", "Library use
  only", "Available online". Kept with the title and checked again after 30 minutes (adjustable): by the page itself,
  a few titles at a time, and for all lists by `php tools/reading-lists.php refresh` from cron.
- Shown with the new **Reading List** guide box and on `subjects/reading-list.php` (all courses, searchable).
- **Admin → Reading List Setup** connects Koha (API client with OAuth2, user name and password, or the public API)
  and Alma (API key and region, link to your discovery page), with a connection test. The Koha secret and the Alma
  key are stored encrypted.

### "Ask a librarian" chat
- **Built-in chat**: a button on every public page. A visitor asks a question; staff with the TalkBack permission
  answer under **Chat** (queue, conversation, new-chat tone and optional desktop notification). Offered while
  someone is marked available and, by default, while the library is open (the 4.8.7 opening hours). The chat goes on
  across the pages of the visitor's tab; the visitor can rate it at the end. History with ratings for staff.
- **Springshare LibChat** in the same panel instead (its servers are added to the Content-Security-Policy), or only
  **WhatsApp and Microsoft Teams** links, which also appear under the other modes.
- Messages are plain text. The visitor's key to a chat is random and only its hash is stored; other sites,
  requests without the widget's header and a hidden trap field are refused, with limits per address and per chat.
  Conversations are deleted after 90 days (adjustable). **Admin → Chat Setup.**

### Citation helper, offline guides, Content Health
- **Citation helper** (`subjects/cite.php` and the **Citation Helper** guide box): paste a DOI or an ISBN, or type the
  details, and get the reference in **APA 7, MLA 9, Chicago (author-date), Harvard and IEEE**, with copy buttons and
  **RIS / BibTeX** downloads for Zotero, Mendeley and EndNote. DOIs come from Crossref; ISBNs from your Koha catalogue
  (when reading lists are connected), then Open Library. Look-ups are made by the server and kept 30 days.
- **Guides readable offline**: "Save for offline" on guide pages keeps the guide (all its tabs) on the visitor's
  device; the last guides opened are kept too. Without a connection the saved copy opens, and other pages show
  *Guides on this device*. A service worker for the public pages only (`subjects/sp-sw.js`), network first, so
  nobody sees an old copy while online. Admin → Study Tools.
- **Content Health** (Guides → Content Health, `tools/content-health.php`): one list of what needs attention —
  guides without an owner, with broken links, overdue reviews, not changed for 12 months, accessibility problems,
  empty boxes, no description or no views; A–Z databases with broken links, ended trials still shown, no subject or
  description; FAQs without an answer; TalkBack questions waiting more than a week; empty reading lists — with a
  score per area, filters, "Only my guides", CSV, and an email to each guide owner with their own list.

### Analytics, imports, sign-in and alerts
- **Usage by subject** (Admin → Usage Statistics): views, tab clicks, link clicks and database clicks per subject
  area, the use of each subject's databases wherever they were clicked, and the guides of one subject; CSV for each.
- **Bulk database import from vendor files** (Records → Import & Export → Vendor database lists): LibGuides / LibApps
  A–Z exports, EBSCOadmin, ProQuest, Gale and other platform lists (CSV or Excel), Alma electronic collection
  exports, and **MARC records** of databases (.mrc, MARCXML). Same check-then-import as the other imports; existing
  databases are matched by link; access-proxy login links are stored as the plain address.
- **Single sign-on roles** (Admin → Single Sign-On Roles): groups sent by Microsoft Entra ID, Google or Shibboleth
  (`groups_claim` / `groups_attribute` in `$sp_auth_providers`) map to permissions, added or set exactly at each
  sign-on; optionally accounts are created for people in a mapped group, and only mapped groups may sign in. The
  last administrator never loses admin rights this way. "Try it" shows the permissions for a list of groups.
- **Alerts** (Admin → Alerts): email and/or a Slack, Teams or Google Chat webhook when permissions or accounts change,
  failed sign-ins pile up, settings, themes or plugins change, or things are deleted for good — and after each link
  check, one message listing the **A–Z databases whose link broke or works again** (each reported once). Account
  creation and deletion are now in the audit log.
- **Sign-in page protection** (Admin → Form Security → Sign-in page): a hidden field robots fill in, a limit of
  attempts per network address per hour, and after repeated failures from one address a robot check (the built-in
  check, or Turnstile / hCaptcha / reCAPTCHA) on the password and library-card forms.
- **Performance budget in CI** (`tests/perf/sp-perf.cjs`, `tests/perf/budget.json`): server time, page weight,
  JavaScript, CSS and requests of the main public and staff pages, checked on every push.

### Security
- **PHPMailer 7.5.0** (was 6.12.0): fixes the advisories published on 2026-12-04 (header injection through the
  Priority, MIME type and DKIM properties, address injection with SMTPUTF8, a ReDoS in html2text(), unescaped
  backslashes in attachment names, and more), all fixed only in the 7.x series. SubjectsPlus uses no feature that
  changed between 6 and 7; mail was tested again (password reset, alerts, Content Health, link alerts).

### Testing
- The security suite (138 checks) adds the guide tabs (ARIA roles, one tab in the Tab order, arrow keys, `#tab-N`,
  "On this tab"), Site Health backups, Admin → Upgrade, reading lists against a pretend Koha and Alma
  (`tests/fixtures/mock-catalogue.php`: connection test, encrypted keys, Koha and CSV import, Alma course import,
  availability, the guide box, hidden lists) and the chat (offline links, console, a whole conversation across
  pages, text-only messages, rating, origin and key checks, limits, opening hours, LibChat and its policy).
  Wave 3 and 4 checks use a pretend Crossref, Open Library and webhook: references in five styles, RIS/BibTeX,
  ISBNs from Koha and Open Library, the guide box, offline reading of a saved guide, Content Health and its owner
  emails, usage by subject with CSV, vendor and MARC imports, alerts by email and webhook, database link alerts,
  single sign-on group mapping (add, exact, new accounts, refusal) and the sign-in protection.
  The accessibility suite adds the reading-list, citation and offline pages, the chat panel and the new staff pages.
  `tools/backup.sh` was tested with retention.

## 4.8.7 — 2026-12-04

Visitor feedback on FAQs, "Did you mean …?" and a report of searches that find nothing, real opening hours with
"Open now", a staff directory with a filter, and a one-command upgrade. **Two database updates** (`tools/migrate.php`,
or Admin → Database Updates): `2027_03_01_feedback` (table `sp_feedback`) and `2027_03_02_search_log` (table
`sp_search_log`). Both are quick and delete nothing. See UPGRADE.md (section 0, and items 23–26 of section 4).

### Upgrading
- **`tools/upgrade.sh`** upgrades a site with one command: `sudo bash tools/upgrade.sh upgrade 4.8.7`. It checks the
  site, backs up the database and the folder to `/var/backups/subjectsplus/`, downloads the release and checks it
  against `SHA256SUMS.txt`, copies the site's own files (config, uploads, thumbnails, covers, own themes and plugins),
  swaps the folders, applies the database updates and checks the schema. If an update fails it **puts the previous
  version and the database back by itself**. `tools/upgrade.sh rollback` undoes the last upgrade; `check` only looks.

### FAQs
- **"Was this answer helpful?"** under every FAQ, with an optional note after "No". Works without JavaScript. No
  personal data is kept; one vote per visitor per answer per day; votes from other sites and notes with links are
  refused.
- **FAQs → Feedback** shows the share of "Yes" per FAQ, least helpful first, with the latest notes.

### Search
- **"Did you mean …?"** when a search finds little and a word looks misspelt (the closest word from the titles and
  keywords of guides, databases and FAQs, offered only when it finds more).
- **Admin → Search Insights**: the searches that found nothing and the most frequent searches, for 7 to 365 days.
  Only words and daily counts are kept; searches containing an email address or a long number are not kept.

### Opening hours
- **Institution Settings → Opening hours**: one line per weekday (`08:00-22:00`, several periods, `closed`, or past
  midnight) and holidays or short days (`2026-12-25 closed Christmas`).
- The homepages show **"Open now · until 22:00"** or **"Closed now · opens tomorrow at 08:00"**, today's hours with
  the holiday note, and this week's hours, in the site's time zone.

### Staff
- The staff page opens on a **directory**: a card per person with their photo or initials, title, department,
  subject guides and contact details, and a filter by name, subject or role, by department, or to subject
  librarians. The older A–Z and department tables are still there.

### Testing
- The security suite (90 checks) adds FAQ feedback, search suggestions and what is counted, Search Insights, opening
  hours and the staff filter. `tools/upgrade.sh` was tested on a copy: upgrade, automatic restore after a failing
  update, and rollback.

## 4.8.6 — 2026-12-03

Spam protection for the public forms, parent and child guides shown as groups everywhere, every location of a
database, and reworked TalkBack, FAQ, search and not-found pages. **Two database updates** (`tools/migrate.php`, or
Admin → Database Updates): `2027_02_01_form_events` (new table `sp_form_event`) and `2027_02_02_primary_location`
(column `title.primary_location_id`). Both are quick and delete nothing. See UPGRADE.md (section 3, items 19–22 of
section 4).

### Form security
- **Admin → Form Security** protects TalkBack, the e-resource request form and the search problem report. Every
  form carries a signed form token (from this site, used once, at most two hours old), a hidden trap field, a
  minimum time to fill it in, a limit per address per hour and a limit of links. A check can be added per form:
  a **built-in check** (the browser solves a small proof of work while the visitor types; no puzzle, no outside
  service) or **Cloudflare Turnstile, hCaptcha or reCAPTCHA v3**, verified on the server. A form with a check refuses
  anything that does not pass it, including a missing answer or an unreachable service.
- **TalkBack holds doubtful questions** (many links, or sent without JavaScript) instead of mailing them: staff see
  them under *TalkBack → Possible spam* and approve or delete them. Admin → Form Security counts refused and held
  submissions for the last 7 days.
- The service's secret key is stored encrypted. The Content-Security-Policy allows the chosen service only when a
  form uses it (before, the reCAPTCHA hosts were allowed whenever it was switched on in config.php).
- reCAPTCHA set up for TalkBack in config.php keeps working: it is read as the starting setting.

### Parent and child guides
- A guide whose parent has the same type is listed **once, inside its parent**, on every homepage, instead of a
  second time on its own. In lists the parent's **name opens the guide** and a separate **"N guides" button** shows
  or hides the child guides (closed by default, open without JavaScript; "Expand all" opens every group).
- Mosaic: the index of subjects uses the button; Ledger: child guides indented under the parent; Atlas: subject
  tiles with their child guides; card layouts (Commons, Mosaic's "All guides"): the first child guides as small
  links, then "+N more". The index of subjects has letters to jump to.
- **Guide pages** show "Part of" (the parent guides), "Guides in this group" (the child guides) and **Copy link**.
  Site search shows "in Nursing" beside a child guide.

### Homepages
- **Today's hours and an announcement** under the search (*Institution Settings → Homepage*: hours, announcement,
  link to all hours and news); nothing is shown while they are empty.
- **Continue where you left off**: the guides this visitor opened last, kept in their browser only, with Clear.

### Databases
- **Every location of a database**: a record with several locations (a second platform, a mirror, a printed copy)
  is listed once, with its main link, and its other locations under **Also available** with their format, call
  number, access, note and trial. The access filter counts every location. The classic A–Z list shows each record
  once, with "Also available:" links, and the newest and featured boxes list each record once.
- **Main link**: the record editor chooses which location the A–Z list and `record.php?id=` open (else the first
  location on the A–Z list).
- **A page for each database**: `record.php?id=N&view=details` (the "Details" link): description, notes, publisher,
  type, subjects and every location. `record.php?id=N&loc=M` opens one location; `record.php` redirects only to
  http(s) addresses.

### Public pages
- **TalkBack** on the theme layout: the form first, answered questions as cards, an FAQ search beside them.
- **FAQ page**: a filter narrows the questions on the page as you type. **Search results** mark the words searched
  for. **Not-found page**: search, the main pages and the newest guides. **Back to top** on long pages.

### Fixed
- The **search problem report** did not work at all since 4.8.4 (its templates were removed with the old themes); it
  is rebuilt on the theme layout. A request without `use_recaptcha` skipped its reCAPTCHA check, and TalkBack's
  check was skipped by leaving out `recaptcha_response`.
- TalkBack printed a line of PHP as text above the page, its "Ask a Librarian" link went nowhere, the form kept the
  text after sending, and it filled in the site's own address when the visitor left theirs empty.
- "Details" on the Databases page opened the database instead of its details.

### Testing
- The security suite (82 checks) covers the form protection (token, trap, time, replay, forged token, wrong answer,
  rate limit, hold and approve, encrypted secret, CSP hosts, fail closed), parent and child guides on the four
  homepages, and records with several locations.

## 4.8.5 — 2026-12-03

Five themes, rebuilt Guide Collections, every public page on the theme layouts, and security, speed and testing
work. **Three database updates** (`tools/migrate.php`, or Admin → Database Updates): `2027_01_05_retired_themes`,
`2027_01_06_collections` and `2027_01_07_indexes`. None deletes data. See UPGRADE.md (section 3, items 14–18 of
section 4).

### Themes
- **Five built-in themes**: Mosaic (now the default), Atlas, Ledger, Commons and Splux. The twelve older themes
  (Modern Academic, Minimal Professional, Contemporary Library, Dark Mode, High Contrast, Campus Mega, Health
  Sciences, Feature Hero, Navigator, Discovery, Directory, Bento) are removed. A site on one of them switches to
  Mosaic. Folders left by unpacking over an older site are ignored; `php tools/theme-pages.php retired` deletes
  them and keeps any that hold files of your own. System Health lists leftovers and themes that extend a removed one.
- Visitors can still choose **dark or high-contrast display** with every theme: the palettes moved into base
  (`subjects/themes/base/display.json`), with the high-contrast rules (underlined links, thick focus, outlines).

### Guide collections
- **Themed pages**: the list of collections and each collection follow the theme through a new `collection`
  layout part (`cards`, `tiles`, `list`, `index`, `facets`): Atlas tiles, Ledger a numbered reading list, Commons
  cards, Mosaic filters on the side. A collection shows its guides in order with type filters, its librarian, the
  collections that share a guide and an "Ask a question" box; drafts are not shown.
- **Homepage**: a Guide collections section (featured collections) in the Atlas, Ledger, Commons and Mosaic
  layouts; the Collections tab shows guide counts. **Search**: a Collections group in the results.
- **Admin → Guide Collections** is a plain server-side page: cover image (JPEG/PNG/WebP up to 2 MB, checked from
  its content), librarian, featured, published/draft, the order of collections and of their guides (arrows, or
  drag and drop), a warning for guides that are not public.

### Public pages
- Staff, staff details, FAQs, videos, the e-resource request form, events and "guide unavailable" use one
  structure (main and side column) that the theme's `listing` layout arranges, like the Databases and search pages.
- **No jQuery** on the public pages except the guide page and the classic homepage and A–Z list. Suggestions as you
  type use the new `assets/js/public/sp-suggest.js` (ARIA combobox, keyboard).

### Security
- **The Content-Security-Policy really applies to staff pages.** `functions.php` looked for `config.php` relative to
  the page's folder, so on staff pages `$sp_csp`, `$sp_force_https` and `$sp_debug` were not known yet when the
  policy was sent: staff pages got only the web server's baseline header. Their 40 `<style>` blocks now carry the
  page nonce; with `strict-styles` they also send the `<style>` rule as Report-Only.
- **Two-factor sign-in after single sign-on** (OpenID Connect, SAML/Shibboleth) as well. `$sp_2fa_after_sso = FALSE`,
  or `'trust_mfa' => TRUE` for one provider, trusts the sign-in service's own second factor.
- **Staff HTML per role**: `$sp_sanitize_staff_html = 'all'` cleans administrators' HTML too; the new `raw_html`
  permission (Admin → Users) keeps one person's HTML as written.
- Collection titles and descriptions were printed as HTML; FAQ collection names and video titles were not escaped.

### Fixed
- Guide collections: every guide thumbnail was checked with an HTTP request to the site itself; the collection search
  built invalid SQL.
- FAQs: a search from the search box matched every FAQ (the words were only read from POST), and the box was a form
  inside a form. Videos: the "All" tag showed nothing and thumbnails were fetched over HTTP. The staff details page
  showed placeholder text.

### Speed
- Indexes for guides by status and type, guide addresses, the A–Z list and databases by subject
  (`2027_01_07_indexes`); collections get indexes too.
- The Databases page keeps the A–Z records for `$sp_finder_cache_seconds` (60; 0 = off) in `assets/cache/`;
  saving a record or best bets clears it.

### Testing and release
- CI **installs the release archive** (`build/package-release.sh`) and runs the browser suite against it, and
  **upgrades the previous release** (installed and filled by its own suite) and runs the security and screenshot
  suites on the result.
- New `tests/security/sp-csp-crawl.cjs`: every staff page linked from the menus (113) under the strict-styles policy;
  CI fails on any refused script or style.
- The screenshot test covers collections, staff, FAQs, videos, the request form and TalkBack and fails on JavaScript
  errors; the accessibility test covers the collection and video pages and the request form; the security suite
  covers collections, suggestions, two-factor after single sign-on and staff HTML roles.
- PHPStan knows the settings from `config.php` by name; the baseline shrinks from 1641 to 1341 known problems.

## 4.8.4 — 2026-12-03

New themes, a Databases page with filters, grouped search results, two-factor sign-in for staff, and security
and clean-up fixes. **Everyone signed in is signed out once** by the update. **Two database updates**
(`tools/migrate.php`, or Admin → Database Updates): `2026_12_30_rank_best_bet` and `2026_12_31_two_factor`.
Both only add a column or a table. See UPGRADE.md (section 3, and items 9–13 of section 4).

### New
- **Four themes**: **Atlas** (search first), **Ledger** (an editorial index with a serif masthead),
  **Commons** (a task hub: “What do you need to do?”) and **Mosaic** (the three together). They bring four
  homepage layouts any theme can use: `search-first`, `index`, `tasks` and `mosaic`. Their fonts (Inter,
  IBM Plex Sans, Source Serif 4, Figtree; SIL Open Font License) are served from `assets/fonts/`, so no
  outside font host is needed.
- **Databases page with filters**: subject, type, access and features, each with a count, plus a search box;
  the filters are links, so every view has its own address and works without JavaScript. The A–Z letters and
  `?letter=` / `?subject_id=` addresses still work. Admin → Themes → *Databases page* switches back to the
  old page (`classic`).
- **Best bets**: *Records → Best for a subject* picks up to 6 databases per subject; they are shown first when a
  visitor filters by that subject.
- **Search results grouped** by type (guides, databases, FAQs, staff, …) with counts, and a best match with the
  subject's librarian when the search names a subject.
- **Two-factor sign-in** for staff with any authenticator app (TOTP, RFC 6238), 10 single-use recovery codes,
  *your name menu → Two-factor sign-in*. Administrators can switch it off for someone who lost their phone
  (*Admin → Users*); System Health warns while an administrator has it off. The secrets are stored encrypted.
- `$sp_csp = "strict-styles"`: like `strict`, and on public pages `<style>` blocks need the page's nonce, so CSS
  injected into a page cannot run.

### Themes
- **Sparse themes**: a theme now keeps only the files it changes; every other page, stylesheet and script comes
  from the theme it extends and from `base`, so fixes reach it with no action. The 13 built-in themes are sparse.
  `php tools/theme-pages.php new` makes a sparse theme (`--full` for the old full copy), and
  `php tools/theme-pages.php slim <theme>|--all` slims an existing theme (copies you changed are kept).
- Theme pages include their parts through the theme chain, so a sparse theme can replace any one part.
- `tools/theme-pages.php` recognises an unchanged copy from any release since 4.8.0 even when `pages.lock.json`
  no longer lists it (for example after unpacking 4.8.4 over an older folder), so `slim --all` removes it.
  `tools/release.sh check` fails while a built-in theme has copies to update or merge.

### Security
- Staff sessions now end when the account's password is changed or reset elsewhere, or the account is switched
  off (checked every 5 minutes). The session marker is an HMAC of the email instead of `md5(email) . $salt`.
- The JavaScript helpers that staff pages call (`control/includes/staff_only.php`) now require the CSRF token
  on requests that change data, like every staff page.
- Removed `control/records/update_record.php` and `get_record.php`: unused, and they let any signed-in staff
  member read or change any database record.
- The "splux" header style no longer loads Bootstrap from cdnjs (the Content-Security-Policy blocked it anyway).
- The "Organize resources" page escapes the guide name it shows.
- The staff-list token in guide boxes (`{{sss}…}`) binds its email addresses instead of putting them into the SQL.

### Fixed
- PHP warnings in Organize resources (`manage_items.php`) and the database-record helpers (`AzRecord`, `TitleFactory`).
- Accessibility: the sign-in page has a language and a logo text alternative; TalkBack filter links are underlined.
- The installer explains MariaDB/MySQL error 1698 (root may only sign in from the server's own command line,
  as on Ubuntu) and shows the SQL to create the database and user by hand.
- The staff-list token shows the staff photos again, and the table-of-contents token works again.

### Clean-up
- Removed `subjects/index_c.php` and `control/migrate_to_v1_from_v09.php` (unused).
- `$subjects_theme` is now `$lti_layout` (only the Blackboard LTI views read it; the old name still works) and is
  no longer on the Config Site page.

### Release process and tests
- `tools/release.sh bump|check|publish <version>`: sets the release number in every file that keeps it, checks
  them, and publishes the GitHub release as you after the merge (it refuses unless `main` is that release).
  CI runs the check on every change.
- New accessibility checks in CI (`tests/a11y/sp-a11y.cjs`, axe-core, WCAG 2.1 AA): the public pages of every
  theme and the main staff pages; serious problems fail unless listed in `tests/a11y/baseline.json` (empty).
- The security suite checks that a password change elsewhere signs the account's other sessions out, and
  covers two-factor sign-in and the strict-styles policy on every theme.
- CI screenshots every theme (17 themes × 4 pages × phone and desktop, `tests/visual/sp-visual.cjs`) and checks
  each for horizontal scrolling, files that did not load, an empty page and the wrong font. The accessibility
  audit covers every theme.
- PHPStan level 3 (was 1) for all code, theme pages included. The baseline holds what was there before 4.8.4.
- CI fails on any PHP warning or error logged while the tests run, and the nginx job runs with
  `$sp_csp = "strict-styles"` so both policies are tested.
- README → Development lists the tests that exist (the PHPUnit and Playwright-runner commands were left over
  from before 4.8).


## 4.8.3 — 2026-12-03

All themes now live in **`subjects/themes/`**, and the Splux look is a real theme.

### Upgrading
- Copy the files over as usual. Built-in themes are now shipped in `subjects/themes/<theme>/`.
- **Your own themes** in `assets/themes/<slug>/` keep working (they are read after `subjects/themes/`).
  Move them with `php tools/theme-pages.php move-old` (`--dry-run` first); it also lists the old copies of
  the built-in themes left in `assets/themes/`, which are no longer used and can be deleted.
  *Admin → System Health → Themes* shows what is still in the old folder. If you copied the release over
  an older site instead of into a new folder, `move-old` also lists the old 4.7 page copies left in
  `subjects/themes/splux/` and `subjects/themes/custom/` for you to delete.
- **Nginx:** replace the two `assets/themes` rules with the `themes` rules in
  `docs/server/nginx-subjectsplus.conf` (Apache: `subjects/themes/.htaccess` is included).
- **Splux:** the 4.7 page copies in `subjects/themes/splux/` and `subjects/themes/custom/` are removed, and
  `$subjects_theme` no longer swaps pages (it is still read by the Blackboard LTI views for `"med"`).
  Sites that used `$subjects_theme = 'splux'`: choose **Splux** in *Admin → Themes*, then set
  `$subjects_theme = ""`. Sites that used `custom`: make a theme with `php tools/theme-pages.php new`.

### Themes
- New **Splux (SubjectsPlus UX)** theme, built on base: the Splux site bar and footer with your site name
  and logo from *Institution Settings*, a menu panel on small screens, and the accessible turquoise. Every
  page is base's, so it gets the same fixes as the other themes. The "splux" header style a guide can pick
  takes its site bar from this theme.
- `tools/theme-pages.php move-old` moves themes from the old folder.
- The old Splux and Custom page copies were broken on 4.8 (missing footers and titles, a fatal error on the
  not-found page) and had not received the fixes made to the base pages since 4.8.0.

### Fixed
- `Version::current()` reported 4.8.0 on 4.8.1 and 4.8.2, so stylesheet cache keys (`?v=`) did not change
  and theme/plugin "requires" checks saw the wrong release. It now reads `control/includes/version.php`.

### Tests
- The security suite checks that page scripts and `pages.lock.json` under `subjects/themes/` are refused,
  that theme stylesheets are served, and that every theme (Splux included) renders the public pages.


## 4.8.2 — 2026-12-03

Hardening release. Requires **PHP 8.3 or newer** and adds two database updates.

### Upgrading
- Upgrade PHP to 8.3, 8.4 or 8.5 first (8.1 and 8.2 no longer get security fixes).
- Back up, copy the files over the old ones (keep `control/includes/config.php`, `assets/users/`,
  `assets/records/`), then apply the database updates (`php tools/migrate.php` or *Admin → Database
  Updates*): `2026_12_10_password_reset` and `2026_12_20_utf8mb4`. The second one rebuilds every table that
  is not yet `utf8mb4_unicode_ci`; on a large site it takes a few minutes. Run `--verify` afterwards.
- New settings (add them to `config.php` to change the defaults): `$sp_session_idle_minutes` (60),
  `$sp_csrf_tokens` (TRUE), `$sp_password_reset` (TRUE), `$stats_record_usage` (TRUE),
  `$sp_sanitize_staff_html` (FALSE). `$sp_csp = 'strict';` now really blocks inline scripts.
- Custom themes and plugins: inline `<script>` blocks need
  `nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>"` to run under the strict policy, and `onclick=`
  style attributes must move into script files (or use `data-sp-confirm` / `data-sp-navigate`). Run `php tools/theme-pages.php status` and `update` for your themes.
- Custom staff pages that post with their own JavaScript: `assets/js/admin/sp-csrf.js` adds the token to
  forms, `fetch()` and jQuery/XHR requests on the same site. Code that builds requests some other way must
  send the `sp_csrf` field or the `X-CSRF-Token` header (`sp_csrf_token()`).

### Security
- **Strict Content-Security-Policy:** with `$sp_csp = 'strict'`, `script-src` no longer contains
  `'unsafe-inline'`; every script the application writes carries a per-session nonce and inline event
  handlers were replaced (`assets/js/admin/sp-actions.js`).
- **CSRF tokens on every staff request that changes data** (forms, AJAX helpers, uploads), on top of the
  Origin/Referer check. Requests without the session's token get HTTP 403.
- **Idle sign-out:** staff sessions end after `$sp_session_idle_minutes` minutes without activity.
- **Self-service password reset** (`control/password-reset.php`): single-use links valid for 30 minutes,
  only a SHA-256 of each link stored, the same answer for every address, rate limited, audit-logged.
  Hidden when local sign-in or mail is not configured.
- **RSS proxy:** anonymous visitors can only fetch feeds that are used in a guide box; staff can preview any
  public feed.
- **Optional cleaning of staff HTML:** with `$sp_sanitize_staff_html = TRUE`, HTML saved by staff who are not
  administrators (guide boxes, FAQ answers, record descriptions and notes, TalkBack answers, bios, video
  descriptions) goes through HTMLPurifier; video and map iframes from known hosts are kept.
- **Usage recording switch:** `$stats_record_usage = FALSE` stops `subjects/track.php` storing anything.

### Database
- All tables and text columns are `utf8mb4_unicode_ci` (emoji and other four-byte characters can be saved
  everywhere); the application connects with `utf8mb4`. Old search indexes that would be too long get
  shorter prefixes. `tools/schema/reference-schema.json` is regenerated.

### Requirements and CI
- PHP 8.3 is the minimum (`composer.json`, installer and System Health checks, PHPStan, CI lint on 8.3–8.5).
- New workflow `audit.yml`: `composer audit` and `npm audit` on every change and every Monday.
- New `tests/security/sp-security.cjs` (42 checks) runs after the browser suite in both end-to-end jobs.

### Fixed
- TalkBack list helper failed with "Class Querier not found".
- Blackboard course page: PHP 8 TypeError (`count()` on a string).
- Password change by email: warning about a missing staff id in the change log.
- Image review pilot: HTTP 500 (call to the undefined `sp_getenv()`) instead of 404 when it is switched off.

## 4.8.1 — 2026-12-02

Security release for 4.8.0. It fixes the findings of a security review of 4.8.0 (#27–#30, #32–#36,
#38, #39) and two bugs found while testing the upgrade (#31, #37). There are no database changes.

### Upgrading
- **From 4.8.0:** back up, copy the 4.8.1 files over the old ones (keep `control/includes/config.php`,
  `assets/users/`, `assets/records/`), empty `assets/cache/` and sign in. No database updates.
- **From 4.7.x or older:** follow `docs/UPGRADE.md`, then apply the database updates
  (`php tools/migrate.php` or *Admin → Database Updates*). Tested from a populated 4.7.1 site.
- **Custom themes:** TalkBack and the search problem report changed in every built-in theme. For a theme you
  made yourself, run `php tools/theme-pages.php status` and merge `pages/talkback.php` and
  `pages/usearch-problem-report.php` from `assets/themes/base/`.
- **Delete `subjects/includes/pgcache/`** if it exists: the old RSS cache, which could hold files from any web
  address.
- **Staff permissions:** staff now need the `faq`, `talkback` or `videos` permission (*Admin → Users*) to use
  those modules. Check that the right people have them.
- **TalkBack email** is only sent when `$talkback_use_email = TRUE;` is set in `config.php`. It now comes
  from `$administrator_email`, with the visitor's address as Reply-To.
- **Video importer:** `assets/images/video_thumbs/` must be writable by the web server.

### Security
- **Video thumbnails, SSRF and local file read (#27):** `control/videos/video_bits.php` fetched the posted
  thumbnail URLs with any curl protocol (`file://`, `gopher://`, internal hosts) and saved the response in
  the public `assets/images/video_thumbs/` folder. Thumbnails now come only from the YouTube and Vimeo image
  hosts through `sp_http_get()` and must be real images. `curl_get()` now goes through `sp_http_get()`
  (http/https only, public addresses only, TLS verified).
- **Module permissions (#28):** the FAQ, TalkBack and Videos permissions only hid menu entries, so any
  signed-in staff member could use those modules (FAQ answers are published as HTML).
  `control/includes/header.php` now enforces them (administrators always pass).
- **RSS proxy cache (#29):** `subjects/includes/feedme.php` stored the raw response of any posted URL as
  `subjects/includes/pgcache/<sha1>.xml`, served from the site's own origin where that folder was
  writable. The cache is now `assets/cache/pgcache/` (deny-all) and holds only well-formed RSS/Atom. The proxy
  allows 30 requests a minute per address. `.xml`, `.xsl` and `.feed` are denied in `assets/cache/`
  (Apache and Nginx).
- **OAI-PMH disclosure (#30):** `GetRecord` answered for inactive and hidden guides; it now answers for
  published guides only. `oai.php` no longer forces `display_errors` on (server paths were shown). The record
  list is rebuilt at most every 15 minutes instead of on every request.
- **Link checker (#32):** the interactive check (`LinkChecker::checkUrl`) now refuses private, loopback and
  metadata addresses, re-checks every redirect and verifies TLS, like the scheduled check.
- **Public form email (#33):** TalkBack and the search problem report (every theme) were sent with the
  visitor's address as From; they are now sent from `$administrator_email`, with the visitor in Reply-To.
- **Tracking beacon (#34):** `subjects/track.php` accepts at most 120 requests a minute per address.
- **LibGuides importer (#35):** images in an imported export were fetched with any curl protocol and saved
  under a name taken from the URL (e.g. `.html`). They now go through `sp_http_get()`, must be real images
  and get a safe name with the image's own extension. The JSON import endpoints need the guides (`records`)
  permission, like the importer page.
- **Records (#36):** `control/records/record_bits.php` printed posted ids and names unescaped.
- **Removed `control/forgotpassword.php` (#38):** disabled since 4.6; the code under it changed passwords
  without checking the reset link.
- **`control/update.php` (#39):** it needs no sign-in, so it now asks for a one-time code before it changes the
  database. Create the code with `php tools/install-code.php --update`.

### Fixed
- **OAI-PMH (#31):** `ListRecords` (and `GetRecord` for that guide) stopped with a fatal error when a
  published guide had no description, owner or date, so harvesting failed on most sites. Every value is now
  passed as text.
- **Records (#37):** the "There is already a record with this title" notice linked to `record_id=Array`; it
  now links to the existing record.
- **Link checker:** no more "undefined variable `$cookie_file`" warning for every link checked.

### Development
- **CI passes on 4.8 (#40):** PHPStan configuration and baseline for 4.8.0, `Mailer` and
  `Pluslet_LinkList` declare their properties, `events-ics.php` includes by `__DIR__`. The browser suite is
  updated for the Quill editor and the section "Move" dialog. Playwright 1.65.1.
- **Release workflow:** it packages with the 4.8 script (`SubjectsPlus-<version>.zip` / `.tar.gz`,
  `sbom.cdx.json`, `SHA256SUMS.txt`). It adds the signed archives to a draft release that was just
  published instead of failing, and reads release notes from both changelog heading styles.
  `build/build-assets.php` checks the 4.8 file locations.
- **Dependabot configuration removed:** dependency updates are made by hand. PHPMailer stays at 6.12.0, the
  version 4.8.0 ships (no known advisories).

## 4.8.0 — 2026-11-14

A general-purpose, institution-independent release built on the 4.7.2-jgu.81 development baseline.
Audit details: `docs/audit/`. What is *not* included: `docs/KNOWN-ISSUES.md`.

### Self-contained themes
- Each theme folder now holds complete copies of all public pages (`pages/`: logic and HTML, incl.
  header, footer, homepage layouts and Talkback views) and its own `css/`, `js/` and `images/`
  (preview shown in *Admin → Themes*). `subjects/<page>.php` is a router to the active theme's page.
  Applies to all 12 built-in themes, `base` and the JGU institution theme.
- `tools/theme-pages.php` (status / update / force / new): reports which copies differ from base and
  updates the copies you have not changed after an upgrade (`pages.lock.json`).
- Theme PHP files refuse to run directly; `.php` under `assets/themes/` is blocked (Apache and Nginx).
- theme.json: `standalone`, `head_scripts`, `scripts`, `preview`.

### Theme layouts
- Themes choose a page **structure** (`"layout"` in theme.json: header, homepage, listing pages, guide
  pages, footer) — 8 headers, 9 homepages, 8 listing and 8 guide structures, 8 footers, all in core.
- 7 new themes: Campus Mega Menu, Health Sciences and Feature Hero (layouts of the 4.3 `um`, `med` and
  `um-new` themes, without University of Miami branding), Navigator, Discovery Cards, Directory (A–Z
  index) and Bento Portal. Institution theme for the JGU Library (port of its 4.6 theme) in
  `contrib/institution-themes/jgu/` (not in the release archive).
- Homepage: parent → child guide groups with counts and “Expand all”, New resources (`New_Databases`
  tag), subject experts, A–Z guide filter; new setting *Quick links*.
- Fixed: the header search box posted the term, which the search page ignored (no results) (SP-DEF-040).

### Security
- **Critical:** arbitrary file deletion by path traversal in the guide file manager (any staff member
  with the records permission) — fixed (SP-SEC-001).
- Directory listing outside `assets/users/` (SP-SEC-002); removed a `shell_exec("find …")` branch (SP-SEC-003).
- CSRF: state-changing requests without any origin header now need the session token (SP-SEC-004).
- Link-report e-mail could be used as a relay (SP-SEC-005); include fragments no longer directly reachable (SP-SEC-006).
- phpseclib 3.0.58 (GHSA-w3p9-g4p2-h3rr) (SP-SEC-007); no more third-party requests from visitors'
  browsers on default pages (Google Fonts, hot-linked images) (SP-SEC-008).
- HTTP security regression suite (104 checks), baseline vs fixed evidence.

### Database
- Upgrades from upstream SubjectsPlus 4.0–4.5 fixed (failed on 4.0, silently incomplete on 4.1–4.3).
- Root cause of `1171 All parts of a PRIMARY KEY must be NOT NULL` documented; the migration runner
  refuses such statements before running anything; FK-safe key widening.
- `tools/migrate.php --preflight --dry-run --verify --integrity --snapshot`; reference schema;
  upgrade matrix (7 upstream versions × MySQL 8 / MariaDB), backup/restore and guard tests.

### Institution independence
- University of Miami code moved into the optional institution pack `plugins/university-of-miami`;
  LibGuides importer uses a generic link-rewriter interface; OAI publisher no longer hard-coded.
- JGU-specific names replaced (compatibility kept for `JGU_*` flags, `Jgu*` classes, `jgu_*` theme
  functions); neutral defaults (currency, catalogue labels, map, talkback title).
- `tools/institution-audit.php` keeps the core free of institution names, domains and addresses (CI test).

### Platform
- **Institution Settings** (identity, contact, logo, footer, policies, navigation, social links,
  homepage, time zone) — validated, XSS-safe, with config.php fallback.
- **Themes:** token-based theme system with inheritance; five themes (Modern Academic, Minimal
  Professional, Contemporary Library, Dark Mode, High Contrast Accessible); **Theme Manager** with
  activate, administrator-only preview, colour/typeface/layout customisation, import/export, restore.
  Visitor display choice (dark / high contrast) and system dark-mode support.
- **Plugins:** manifest, version/dependency checks, review-before-enable, checksum tamper detection,
  documented hooks; admin page.
- **Events:** categories, in-person/online/hybrid, registration, recurrence, scheduled publishing,
  cancellation, list/calendar/archive, search, iCalendar feed, schema.org data.
- **Recycle bin** (events) with retention and purge tool.
- Installer asks for time zone and theme and stores institution settings.

### Editor
- **CKEditor 4 removed; one Quill 2 editor for every rich-text field.** This covers guide boxes (Editable,
  Card, Link List, Subject Specialist), records (description, notes, display note), FAQ and TalkBack
  answers, video descriptions and staff biographies, including boxes added by AJAX.
- Existing content is never stripped. HTML the visual editor cannot keep (tables, iframes, inline
  styles, classes, comments …) opens in **HTML mode**. Nothing is rewritten until someone edits it.
  Converting to visual is explicit and lists what would be removed. The PHP and JavaScript rules are
  tested together on a fixture corpus and round-tripped through the real editor.
- Clean output: nested `ul`/`ol`, `text-align` styles, no editor classes. Relative links and images are
  kept. Links open in a new tab only on request.
- Images need alt text or must be marked decorative. Image and file upload, also by dropping or pasting.
  Uploads use `control/editor-upload.php`, which replaces `ckeditor/php/uploader.php`: staff session,
  CSRF token, content-checked images, extension whitelist, no overwrite, logged.
- Accessible: named toolbar buttons, `role=toolbar`, modal dialogs, labelled editable area. Tab leaves
  the editor, so there is no keyboard trap.
- *Institution Settings → Editing*: who may use HTML mode (everyone / administrators / nobody).
- `tools/editor-content-report.php` lists stored content that opens in HTML mode, and why.
- Removed: `ckeditor/` (2,742 files, 16 MB), `$CKBasePath`/`$CKPath`, the 4.7.2-jgu Quill pilot
  scripts, flags, tests and migration tools. Uploaded `.txt` files can now be downloaded (they were
  blocked by the site-wide `*.txt` rule).
- FAQ, record, TalkBack and video forms: labels connected to their fields (axe-clean in all themes); with
  `$wysiwyg_desc = 0` the HTML fields are escaped in their text areas as the editor does.

### Recycle bin
- Deleting a **guide, record, FAQ, video or TalkBack comment** moves it to *Admin → Recycle Bin* instead of
  removing it for good. Everything the delete removes is kept (for a guide: tabs, sections, boxes,
  editors, database listings; for a record: locations, guide listings and its uploaded files), found from
  the delete code and the database's own cascading foreign keys.
- Boxes removed in the guide editor (delete button, or dropped when the guide is saved) go to the bin too
  and return to the same tab and column.
- Restore is all-or-nothing: original IDs, addresses and links come back. A clash (ID or guide short form
  taken meanwhile) changes nothing and says what to rename. Links to things deleted meanwhile are left
  out and counted. Retention purge, permissions per content type plus the person who deleted the item,
  audit log entries.
- Tested on every supported schema: delete → restore leaves the whole database identical
  (`tests/db/recycle-roundtrip-test.php`, 7 upstream versions on MySQL 8 and MariaDB). The browser
  tests cover each content type through the normal staff pages.
- Fixed while doing this: deleting an FAQ ended in a PHP 8 fatal error; new videos could not be saved
  (invalid date); the TalkBack delete link was refused (it used GET after deletes became POST-only);
  deleting a guide removed its links to shared boxes before checking permission; a refused record delete
  still removed the record's uploaded files.

### Guide builder accessibility
- The guide builder passes the automated WCAG 2.2 AA checks in all five themes, also with a box open,
  and is now part of the theme test matrix.
- Tabs are proper tabs for screen readers (role and state on the links, arrow keys / Home / End). *Add a
  tab*, *Collapse/Expand all boxes* and the new *Settings of the selected tab* are real buttons next to the
  tab list instead of icons inside it.
- Box controls (edit, delete) and section controls (move, delete) can be reached with Tab, have names
  and work with Enter / Space. Box title and title-bar style fields are labelled. The rename-tab field no
  longer shares its id with the new-tab field.
- Drop zones, box settings and box metadata are readable in every theme.
- **Move box** button on every box: a dialog moves the box up or down, or to the top or bottom of any
  column of any section on any tab, without drag-and-drop. The guide is saved as after a drag, focus
  returns to the moved box and the result is announced to screen readers.
- The box drawer works with the keyboard: each box type is a button (Enter / Space adds the box at the
  top of the first section and puts the cursor in it); the flyout trigger is a named button.
- Sections: the section move handle opens a dialog (*Move up* / *Move down* on the tab).
- Tabs: the tab-order list in the *Tabs* flyout has *Move up* / *Move down* buttons per tab; *Save Tab
  Order* keeps the order, which is now also recorded in the guide's version history.
- With this, everything in the guide builder that needed drag-and-drop also works with the keyboard.

### Guide version history
- Each save in the guide builder (and each box edit, tab or settings change) keeps a version of the guide:
  tabs, sections, box placement and box content. Identical saves are not kept twice; the original is kept
  before the first change. 50 versions per guide by default (`$sp_guide_versions_keep`).
- *Version history* (link in the guide builder): who saved, when, size of the guide; **Compare with now**
  lists tabs added/removed/reordered and boxes added/removed/moved/changed, with a word-level difference of
  the text (formatting-only changes are named as such).
- **Restore** puts the guide back as it was in that version. The state just before is kept first, so a
  restore can be undone from the same list. Boxes that were added after the version go to the Recycle
  Bin rather than being deleted. Audit log entry for every restore.
- Only people who can edit the guide (its editors and administrators) can see, compare or restore its
  versions.

### Staff area: menu, Workspace, section pages, uploads in the Recycle Bin (reported in testing)
- **Staff menu** is one bar with mega menus. Each section holds its administrator pages: Sources, Record
  Settings, Workflow and Off-campus Access under **Records**; Manage Guides and Guide Collections under
  **Guides**; FAQ Collections under **FAQs**. Admin keeps Site, People, Content and System. Every link
  carries its permission; menus open on hover, or with the button next to each section (keyboard,
  touch, screen readers; Escape closes); narrow screens get a Menu button. The **Display** choice and
  the person's own menu (profile, *View public site*, log out) are in the same bar (the separate strip
  above it is gone).
- **Workspace** (`control/index.php`): greeting, *View public site*, section cards (only what the person
  can open), account, create shortcuts, recent activity, guide views. **Page background** works again,
  with four backgrounds built from the theme colours.
- **Section home pages** (Records, Guides, FAQs, TalkBack, Videos, Admin) share a page head with the main
  actions and a consistent panel style; Admin home shows the same groups as the Admin menu.
- **Guide statistics** (`control/guides/stats.php`): figures, views per guide with bars, tab and link
  clicks; explains how to switch them on when off; all values escaped (SP-SEC-009).
- **Uploads** deleted in Guides → Manage Files go to the **Recycle Bin** and can be restored.
- **Link Checker** explains a missing PHP cURL extension instead of showing a blank page; no cookie
  file in the public folder.
- The default staff photo is a neutral silhouette (it was a university logo).

### Guide builder: saving and layout fixes (reported in testing)
- **Save button was out of sight**: the guide bar (title, *Save changes*, view / history links) was drawn
  below the whole guide. It now sits at the top, under the staff menu, and stays there while scrolling.
- **Save state always shown**: *Save changes* when something is not saved, *All changes saved* otherwise;
  a failed save says so and stays unsaved; leaving the page with unsaved changes asks first; Ctrl+S / Cmd+S
  saves. New tabs are saved straight away, like renamed or deleted ones (they were lost on leaving).
  Box content is saved with the button (KNOWN-ISSUES KI-008).
- **Data-loss fixes**: changing a setting of a new box before the first save made the whole save fail
  (nothing was saved); the settings of new boxes were dropped on their first save.
- **Add section after a save** works again: the page now takes over the new tab and section ids after
  each save (this had been switched off, so the request failed silently).
- **Staff menu** is shown by default in the guide builder; the menu button hides it (remembered per
  browser) and is a real button.
- Keyboard: box settings close / remove, the collapse arrow of each box, and "create a new guide from
  tabs" (add / remove buttons); the closed guide tools flyout is no longer in the tab order; focusing a
  section selects it for layouts.
- Contrast fixes on the guide bar, the tools flyout and the box drawer (light and dark).
- Box title styles: neutral *Regular heading* / *Alternative heading* (`ts-regular`, `ts-alternative`),
  shown by name and styled by every theme; the old University of Miami class names still work. The
  article-search box defaults to "Article Search".
- `fetch_tab_ids.php` / `fetch_section_ids_by_subject_id.php` only answer for guides the person may edit.

### Clean-up
- The theme stylesheet's URL version is a hash of what the stylesheet is made from (theme, `theme.*`
  settings, theme manifests, release) instead of the generated stylesheet: about 0.02 ms instead of
  0.22 ms per page view (KNOWN-ISSUES KI-004, closed).
- Removed the unused `uploader2()` function (SP-DEF-013).

### Documentation
- `docs/VERIFICATION-CHECKLISTS.md`: step-by-step checks for the staging upgrade, screen readers, single
  sign-on, outgoing email, Nginx, browsers and approving visual baselines.

### Public site and accessibility
- New semantic header/footer (landmarks, skip link, responsive disclosure menu, one `h1`), themed
  404 page with real 404 status, missing guides no longer "soft 404".
- WCAG 2.2 AA: axe-core reports no violations on every tested page in all five themes at three viewport
  widths; keyboard/focus/reflow/reduced-motion tests. Manual screen-reader testing still to do.
- Fixed: "Databases by subject" list always empty; 4.7.x design-system CSS/JS never loaded (404).

### Development
- Composer PSR-4 autoloading; dev tools (PHPUnit, PHPStan, PHPCS) outside the shipped vendor folder;
  PHPUnit suite, PHPStan level 6 on the platform layer, ESLint, Playwright + axe suites;
  release script with SHA-256 checksums and CycloneDX SBOM.

## JGU Build 81 — Release candidate / direct Link List handler lifecycle

- Make nine directly bound Link List handlers idempotent across repeated AJAX initialization.
- Add static regression and a production acceptance / rollback checklist.
- Not certified for production without deployed-environment evidence.

## JGU Build 80 — Link List delegated handler lifecycle

- Prevent duplicate delegated Link List click handlers on repeated AJAX initialization using selector-scoped `click.jguLinkList` off/on registration.
- Add regression test and staging acceptance checklist.

## JGU Build 79 — Link List active editor to source transition

- Prioritize explicit Record HTML-source mode even when a live CKEditor instance exists.
- Synchronize and destroy the existing CKEditor before exposing the textarea; fail closed on teardown errors.
- Retain CKEditor reuse in legacy mode and the existing Quill pilot behavior.
- Add static regression and staging acceptance notes.

## JGU Build 78 — Link List context Quill fallback visibility

- Reveal hidden parent container and original textarea if Link List Quill context mounting throws.
- Reveal original textarea if the opt-in Quill context pilot lacks its vendor or bridge and no legacy editor is active.
- Add regression test and staging acceptance checklist.

## JGU Build 77 — Subject Specialist source-mode precedence

- Render the Subject Specialist HTML-source textarea without CKEditor PHP initialization when explicitly enabled.
- Give explicit source mode priority over the empty-description Quill pilot; retain CKEditor fallback for legacy content.
- Add regression test and staging acceptance documentation.

## JGU Build 76 — Lazy CKEditor PHP wrapper loading

- Load the CKEditor PHP wrapper only in legacy fallback branches for Basic, Link List context, and Card.
- Retain legacy toolbars, upload URLs, HTML-source and Quill pilots.
- Add static regression checks and staging acceptance checklist.

## JGU Build 73 — Guide pilot integrity and Link List source fallback

- Fail-closed, nonduplicated verified Quill pilot flags for Guide Record, Basic, and Link List.
- Remove Link List inline pilot flag override.
- Keep Link List context source textarea visible after initialization.
- Add static regression test and staging acceptance notes.

## JGU Build 72 — CKEditor dependency audit and removal gate

- Added deterministic first-party CKEditor dependency inventory and optional zero-reference CI gate.
- Standardized guarded Link List record CKEditor initialization to `window.CKEDITOR.replace`.
- Added regression test and staging checklist; no editor removed.

## JGU Build 71 — Link List editor independence

- Fixed context HTML-source flag inadvertently suppressing record-description editor initialization.
- Added regression test and staging acceptance checklist.

## JGU Build 70 (staging)
- Opt-in CKEditor-free Link List context HTML source mode; retain existing placement and save paths.
- Flag: `JGU_LINKLIST_CONTEXT_HTML_SOURCE=1`.

## JGU Build 69 — Record HTML-source mode

- Added opt-in CKEditor-free source textareas for Record description, internal notes, and location display notes.
- Preserved existing field names and server-side save filtering; no database migration.
- Retained CKEditor rollback path.

## Build 68 — Staff biography HTML-source fallback

- Added opt-in lossless HTML-source textarea for Staff and StaffBrief biography fields.
- Corrected StaffBrief non-WYSIWYG field name to `bio`.
- Retained existing Staff Quill and legacy CKEditor paths.

## JGU Build 64 — Card historical HTML-source editor

- Opt-in CKEditor-free Card editing for existing markup, preserving image attributes and HTML source.
- Save path reads the source textarea directly; empty Card Quill upload remains unchanged.

## JGU Build 63 - Specialist source editing

- Opt-in lossless HTML source mode for Subject Specialist descriptions.
- Preserve original textarea and existing save adapter.
- Keep empty Specialist Quill pilot intact.

## JGU Build 62 - Link List record description source mode

- Opt-in lossless HTML source fallback for Link List record descriptions.
- Keep original textarea visible if rich editor is unavailable.
- Preserve existing save/read/clear adapter path.

## Build 60 - Guide/pluslet Quill integration hardening

# Build 60 - Guide and pluslet editor migration hardening

This release fixes three actual integration defects in the Guide editing path:

1. The Guide page now checks for **Basic** and **Link List** pilot flags when deciding whether to load locally verified Quill assets. Previously, enabling those flags alone could leave their editor without Quill assets.
2. The global `JGU_QUILL_RECORD_PILOT` browser flag now reflects its own server environment variable, rather than being silently set to true whenever any unrelated guide Quill pilot is enabled. This prevents accidental activation of the record-description pilot.
3. Basic pluslet save logic reads the original textarea if the Quill candidate has not mounted, rather than serializing the pluslet's surrounding HTML. Existing mounted Quill and CKEditor instances retain their editor-reader save path.
4. Legacy CKEditor drag/drop dialogs are guarded against missing instances after AJAX transitions.

## Remaining migration work

**CKEditor has not been fully removed.** Historical rich HTML, Card, Link List and Subject Specialist legacy flows still have CKEditor dependencies. The Quill document model does not guarantee a lossless round trip for arbitrary historical HTML, tables, custom widgets or embeds. Do not delete the `ckeditor/` directory or switch off CKEditor globally until the corresponding workflows have verified import, editing, saving and reopening in a real browser and staging database.

## Staging checks

Set flags separately as appropriate (`JGU_QUILL_RECORD_PILOT`, `JGU_QUILL_BASIC_PILOT`, `JGU_QUILL_LINKLIST_PILOT`). Confirm locally verified Quill assets load, edit and save Basic pluslets, create and reopen Link Lists, and check no unexpected record editor activation. Check both AJAX and full-page reload paths. Back up the database first. Disable flags to roll back.

## JGU Build 59 — Video and Talkback Quill opt-in pilots

- Added Quill to plain-text Video descriptions and Talkback answers behind separate environment flags.
- Preserved CKEditor for rich HTML, local asset integrity checks and textarea fallback.
- Added static tests and staging guidance.

## JGU Build 58 — Staff biography Quill opt-in pilot

- Plain-text staff biographies use locally bundled Quill behind `JGU_QUILL_STAFF_BIO_PILOT=1`.
- Rich HTML remains in CKEditor; asset-integrity validation and textarea fallback remain.
- Corrected non-WYSIWYG biography form field name and value.
- Added source-level test and deployment guidance.

## JGU Build 57 — FAQ Quill pilot
- Opt-in plain-text FAQ answer Quill integration with asset integrity verification and historical HTML CKEditor fallback.
- FAQ pilot regression assertions and staging documentation.

## JGU Build 56 — Existing plain-text record eligibility safety

- Shared conservative eligibility check for existing plain-text record descriptions and Quill bridge.
- Reject incomplete markup-like content from implicit Quill import; retain CKEditor fallback.
- Add regression tests and staging deployment notes.


## JGU Build 55 — Quill migration release gate

Added migration tooling and documentation; existing CKEditor fallback retained to prevent historical HTML loss.


## JGU Build 54 — Quill migration compatibility preflight

Added migration tooling and documentation; existing CKEditor fallback retained to prevent historical HTML loss.


## JGU Build 53 — Quill migration dependency gate

Added migration tooling and documentation; existing CKEditor fallback retained to prevent historical HTML loss.

## JGU Build 52 — manual image quarantine CLI
- Explicit manifest-only quarantine and restoration; dry-run default; no web mutation or purge.
- Private audit JSONL and locking, strict paths, no-overwrite protection.
- Staging-only, requires backup and manual verification.

## JGU Build 51 — restricted image review
- Opt-in admin-only read-only report viewer; private report storage, strict path validation, safe HTML output, access audit logging.
- No cleanup or quarantine mutations.

## JGU Build 50 — offline image lifecycle review
- Added CLI-only, read-only static HTML report for inventory and candidate reconciliation.
- Escapes paths, validates report formats and limits input size; no network scripts or mutation controls.
- No production web admin dashboard, quarantine, or deletion in this release.

## JGU Build 48 — Read-only image lifecycle review and authorization preflight
- Added CLI-only dry-run orphan candidate inventory, with age and naming restrictions and no deletion.
- Added lifecycle fixture tests and static upload authorization guard checks.
- Documented browser/DB acceptance tasks and limits of incomplete reference exports.

## JGU Build 47 — Image upload hardening
- Validated upload metadata and dimensions via tested pure policy helpers.
- Full-email-derived upload directories prevent local-part collisions.
- Cleanup on finalization failure and post-move verification.
- Staging acceptance checklist in JGU-4747-IMAGE-UPLOAD-HARDENING.md.

## JGU Build 46 — Card Image upload flow regression harness (staging)

- Added simulated upload/insert/save integration test with negative cases.
- Fail closed when upload URL or CSRF configuration is missing.
- Require JSON response content type from image upload endpoint.
- Added mandatory real-browser and database staging acceptance checklist.

## JGU Build 45 - Card Image alternative text persistence (staging)

- Registered an accessible Quill image blot that stores image source and alternative text together in Delta values.
- Image insertion now uses the structured embed rather than post-insertion DOM mutation.
- Added format validation tests and staging documentation.

## JGU Build 44 - Card Image Quill upload pilot (staging)

- Added empty-card-only Quill integration, authenticated upload UI, CSRF submission, alternative-text entry, and editor save sync.
- Existing Card Image HTML remains on CKEditor. Known Quill image alt persistence limitation; see JGU-4744-CARD-IMAGE-QUILL-PILOT.md.

## JGU Build 43 — Opt-in Quill image upload endpoint

- Added authenticated, CSRF-protected, restricted image upload JSON endpoint (disabled by default).
- Retained Card Image CKEditor while Quill image handler and accessibility workflow remain pending.

## JGU Build 42 — Card Image editor safety preflight

- Context-escaped Card editor HTML and form values; handled missing metadata keys.
- Added accessible Card editor textarea label.
- Documented image-upload security and accessibility prerequisites; retained CKEditor for Card Image.

## JGU Build 41 — Subject Specialist empty-description Quill pilot

- Added opt-in `JGU_QUILL_SPECIALIST_PILOT` for genuinely empty Subject Specialist descriptions.
- Added dynamic AJAX mounting and CKEditor fallback for existing content.
- Preserved Card Image CKEditor until image-upload feature parity is available.

## JGU Build 40 — Existing Basic guide links pilot

- Added independent opt-in link eligibility for existing Basic content, restricted to explicit HTTP(S)/mailto anchors with a single href.
- Rejects extra link attributes, relative URLs, disallowed schemes and malformed nesting.
- Existing complex markup remains on CKEditor; original HTML preserved until editing.
- Added PHP fixture tests and rollback instructions.

## JGU Build 39 — Conservative existing rich-HTML Basic pilot

- Added opt-in `JGU_QUILL_BASIC_RICH_PILOT` for a narrow, balanced, attribute-free HTML subset in existing Basic boxes.
- Historical links, images, tables, styles and other complex HTML remain in CKEditor.
- Preserves original HTML until user edit; no database migration.
- Added eligibility tests and staging rollback instructions.

## JGU Build 38
- Reclaim disconnected Quill editors during AJAX Basic box replacement.
- Prevent stale editor IDs from blocking remount after DOM updates.
- Add lifecycle static checks and staging acceptance checklist.
- Existing rich HTML remains on CKEditor pending tested migration.

## JGU Build 37
- Extend opt-in Basic Quill pilot to existing plain-text boxes; keep HTML boxes on CKEditor.
- Escape preloaded textarea content and add client-side markup guard.
- Add staging migration notes and regression checks.

## JGU Build 36 — Basic guide Quill pilot (staging)

- Opt-in Quill for newly added, empty Basic guide pluslets only.
- Dynamic initialization after AJAX DOM insertion, with textarea fallback.
- Keep CKEditor for existing Basic content and avoid unreviewed HTML conversion.
- Added staging validation checklist.

## JGU Build 35 — Link List context Quill pilot (staging)

- Add explicitly opt-in Quill initialization for empty Link List context editors.
- Preserve CKEditor for existing pluslets and historical HTML.
- Guard legacy CKEditor instance lookup when pilot is active.
- Retain plain textarea on Quill initialization failure.

## JGU Build 34 (staging)
- Added explicit sanitized-HTML Quill write adapter; fails closed without a Quill instance.
- Added sanitized-import regression test and deployment documentation.
- No expanded Quill activation or full migration is claimed.

## JGU Build 33 — Quill-aware guide save routing

- Basic pluslet save no longer depends on the CKEditor global when a Quill editor is active.
- Subject Specialist and Card saves use the shared editor reader.
- Added save-routing regression checks.

## JGU Build 31 — Quill asset integrity gating
- Require exact SHA-256 matching local manifest before loading pilot Quill assets.
- Vendor installer generates manifest and checker validates it.
- Missing/mismatched assets fail closed to CKEditor.

# Changelog

All notable changes to SubjectsPlus are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).
History up to the original 4.6.0 code base (July 2021) is in [docs/history/CHANGELOG-upstream.md](docs/history/CHANGELOG-upstream.md).

## [Unreleased]

## [4.7.1] - 2026-11-12

Installer, records, administration and security improvements. Upgrading from 4.7.0 (or any 4.x): copy the new
files over the old ones, sign in as an administrator and follow **Admin → Upgrade** (backup, then 6 database
updates). Add `php tools/workflow-daily.php` to cron if it is not there yet: it now also runs the link checker.

### Security
- **High — reflected XSS on the public search page** (`subjects/search.php?searchterm=…`, also the staff search):
  the search box echoed the term into its `value` attribute after `scrubData()`, which turns `&quot;` back into
  `"`, so `x" autofocus onfocus="…` ran script. All search-box attributes are now escaped.
- **High — reflected XSS in the TalkBack form** (all themes): the comment and email were echoed raw into the form
  after a failed submission; a cross-site POST could run script. Values are escaped (and the comment is now put
  inside the textarea).
- **High — SQL injection in the REST API** `database/letter/…` parameter (needed a valid key): pasted between
  quotes. Now quoted; the `ONLY_FULL_GROUP_BY` error in the same query (subjects list) is fixed too.
- **Per-guide permissions enforced in every guide-editor helper** (`save_guide`, `save_tab`, `save_tab_order`,
  `save_section`, `update_section_layout`, `section_data`, `guide_data`, `ajax_mod`, `metadata`): staff without
  *admin* or *allguides* can only change guides they are an editor of (4.7.0 only checked the guide page itself).
- Box type names posted to the editor are reduced to letters and digits before a class is loaded (could name a
  path for the autoloader); guide and box ids are always integers; tab order ids are cast.
- **Third-party scripts removed** from the SP-Lux theme (modernizr and js-offcanvas were loaded from another
  library's web site) and Google's reCAPTCHA script is only loaded on TalkBack when reCAPTCHA is switched on.
- `changeMe()` / `lastModded()` (change history) use prepared statements.
- LibGuides exports are no longer served from `control/guides/lgimporter/` (`.htaccess` and Nginx rule).

### Added
- **Installer starts from the site root**: opening `https://your-site/` on a new installation goes straight to the
  wizard. If no install code exists yet, the wizard **creates one** in `control/includes/install-code.php` and
  says where to read it (no command line needed).
- **Installer switches itself off for good** after a successful installation: it answers 404 and runs no code,
  whether or not `control/installer/` is deleted; the "remove the installer" warning is gone.
- **Vendor / Publisher** on every record (record form, with suggestions), in the public A–Z list (shown under each
  database, *By vendor* list and dropdown, found by the A–Z search), the REST API (`vendor` field and
  `…/database/vendor/NAME`), Excel / CSV import-export (`Vendor / Publisher`, KBART `publisher_name`) and the staff
  search.
- **Records → Find & Bulk Edit**: search title, alternate title, vendor, URL or ID; filter by vendor, status, format,
  access, A–Z display and subject; change the ticked records at once (status through the workflow rules, vendor,
  format, access restriction, show / hide in the A–Z list, add to a subject, delete for e-resource managers).
- **Admin → Record Settings → User types**: add, rename, describe, order and delete user types (Staff, Machine,
  Student …); choose which types appear in the public staff directory, the staff API and OAI (was type 1 only).
- **Admin → Audit Log**: sign-ins (and failures), sign-outs, permission changes, user / record / guide / FAQ /
  TalkBack / video changes, settings saved on any Admin page (field names only, never values), bulk edits, API
  keys, backups and upgrades. Filters, CSV download, retention `$sp_audit_retention_days` (default 730 days).
- **Admin → API Clients**: one key per application (only a hash is stored; the key is shown once), its own
  rate limit and allowed services, enable / disable / delete, usage for the last 30 days.
- **REST API**: keys accepted in the `X-API-Key` or `Authorization: Bearer` header (URLs end up in logs); rate
  limits (`$api_rate_limit` per key, default 120/min; `$api_rate_limit_failed` per IP for wrong keys, default
  20/min) with `X-RateLimit-*` headers and 429 + `Retry-After`; JSON errors with proper status codes (401, 403, 404,
  405, 429, 503); CORS for the sites in `$api_cors_origins`; usage counts.
- **Admin → Usage Statistics** (replaces the old page, which failed): any date range or 7 / 30 / 90 / 365 days;
  guide views, tab, link and database clicks; daily chart; top guides, databases (with vendor), vendors, other
  links and tabs; REST API requests; CSV downloads.
- **Admin → System Health**: versions (with PHP security-support dates), database updates, size and time zone,
  PHP settings and folders, web-server protection, installer state, leftover files, default salt, daily task and
  link-checker heartbeats, email (with a test message), API and Content-Security-Policy settings, number of admins.
- **Admin → Upgrade** (web upgrade wizard): what changed (from CHANGELOG.md), server check, **database backup
  download** (gzip SQL, pure PHP, optional without statistics rows), apply the database updates and record the
  version; the admin banner now links here.
- **Scheduled link checker** (`tools/link-check.php`, also run by the daily task): checks the links of public
  guides and A–Z records in batches about once a week, politely (one request per second per site, private
  addresses never requested); **Guides → Guide Health → Broken links** lists links that failed twice in a row, per
  guide or record, with *Check again* and *Ignore*.
- **Stricter Content-Security-Policy** (`$sp_csp = "strict"`, or `"report-only"` to try it first): scripts, styles,
  fonts, connections and plug-ins only from the site and `$sp_csp_allow` (Google Analytics / reCAPTCHA added
  automatically when configured). Inline scripts are still allowed (SubjectsPlus 4 needs them). Tested with no
  violations on the public pages and the main staff pages.
- **Signed releases**: the release workflow adds a GitHub build-provenance attestation (Sigstore) for the zip,
  tar.gz and SHA256SUMS.txt (`gh attestation verify …`) and a CycloneDX software bill of materials
  (`build/sbom.php`).
- **Static analysis**: PHPStan level 1 (`phpstan.neon.dist`) with a baseline of the problems already present, run
  in CI so new code is checked; Dependabot for Composer, npm and GitHub Actions; PHP 8.5 in the lint matrices; a
  second browser-test job (Nginx + PHP 8.4-FPM + MySQL 8.4, database created by the wizard).

### Changed
- **Accessibility of the public pages (WCAG 2.2 AA)**: skip link, visible keyboard focus, zoom no longer blocked
  (SP-Lux), accessible names for every dropdown and the search box, labelled TalkBack fields, links that open a new
  window say so, icon-only "more information" toggles are keyboard buttons, decorative icons hidden from screen
  readers, footer / letter / button contrast fixed (SP-Lux turquoise darkened), reduced motion respected. The
  default theme has **no axe-core violations** on the home, A–Z, guide, staff, FAQ, TalkBack and search pages.
- The A–Z dropdowns use a script file instead of inline `onChange` handlers.
- Usage statistics: known crawlers are not counted and visitor IP addresses are shortened before they are stored
  (`$stats_skip_bots`, `$stats_anonymise_ip`).
- Installer: when the wizard creates the database user, it also allows the address the database server actually
  sees (Docker, port forwarding), so the new user can connect.
- `$sp_version` is now set for every page (the installer lock and some pages had no version).

### Fixed
- Staff email that failed with a fatal error: "recommend delete" for records and FAQs, the guide link report, the
  TalkBack FAQ suggestion (new `sp_send_mail()` helper, uses the SMTP user and password too).
- TalkBack ignored the email address people typed (field name mismatch), so every comment was "Anonymous".
- Record form: with the plain-text editor, *Internal notes* overwrote the description; title fields are escaped.
- Deleting a box in the guide editor: PHP 8 `count()` TypeError and a wrong table alias.
- Old usage-statistics class: a no-op `(int)` cast and an `ONLY_FULL_GROUP_BY` error.
- LibGuides importer: a clear message instead of HTTP 500 when no export has been uploaded; `$libguides_xml_path`
  and `$libguides_url` settings (links pointed at one university's LibGuides site).
- Upstream e-mail templates and an "Ask a Librarian" link pointed at another university's servers.
- Staff records list joined the `source` table without a condition (slow, and empty when `source` was empty).

### Removed
- Unused, broken classes `Databases\AzList*` and `AllHandler`.

## [4.7.0] - 2026-11-12

A guided, safer installation. Existing sites upgrade as usual (INSTALL.md §7); no database update. Includes the 4.6.1 `.htaccess` fix.

### Added
- **Installer wizard** (`control/installer/`) replacing `control/setup-config.php` and `control/install.php`:
  install code → requirements → database → site & administrator → options → install.
- **One-time install code** (`php tools/install-code.php`, a file you create yourself, or `SP_INSTALL_CODE`):
  nobody can install the site without access to the server. The code is deleted after installation.
- **Requirements check**: PHP version and extensions, writable folders, upload limit, `display_errors`, HTTPS,
  and a live test that configuration and code folders are not downloadable (shipped `.htaccess` / Nginx rules
  active). Each problem shows its fix; red items block the installation.
- **Create the database and user from the wizard** with a database administrator account that is used once and
  never stored: `utf8mb4` database, a user with rights on it only, strong generated password, connection test.
- **Administrator chooses the password** (12+ characters, strength meter, common-password check) instead of a
  generated password shown once.
- **config.php without a writable folder**: when `control/includes/` is read-only the wizard offers
  `config.php` for download and checks the uploaded copy. Values are written with `var_export()`, so passwords
  containing `$ " \ '` work (the 4.x writer broke on them).
- **Secrets outside config.php**: `SP_DB_*`, `SP_SALT`, `SP_ENCRYPTION_KEY`, `SP_API_KEY`, `SP_SMTP_PASSWORD`
  from environment variables or a `.env` file outside the web root.
- **Site address detection behind proxies** (`X-Forwarded-Proto`, `X-Forwarded-Host`, trusted only from
  private/loopback addresses), editable, and **Always use HTTPS** (`$sp_force_https`).
- **Email test** (SMTP) and **off-campus access provider** set-up in the wizard.
- **Sample content** (optional): public guide, hidden course-guide template, three open-access databases, an FAQ.
- **Installer locks itself** after a successful run (`control/includes/.installed`, HTTP 404) and admins see a
  reminder until the installer files are removed.
- Browser tests for the wizard (code, requirements, create / existing database, read-only config download,
  password rules, lock-out, sample content).

### Changed
- `/control/` on a site without `config.php` opens the wizard (was an error page / the old installer).
- The guide editor's side panel now sits above the fixed guide header, so the top of the Boxes / Layouts /
  Analytics / Check panels is no longer hidden when an admin notice pushes the header down.

### Removed
- `control/setup-config.php` and `control/install.php` (superseded by the wizard).

### Fixed
- `build/package-release.sh` is now stored as executable in Git (mode `100755`); in 4.6.1 it was still
  `100644`, so `release.yml` could not run it directly.

## [4.6.1] - 2026-11-12

### Fixed
- **Apache 2.4 `.htaccess` compatibility (`assets/users/.htaccess`, `assets/cache/.htaccess`):** Replaced `php_admin_flag engine off` with `php_flag engine off` inside `<IfModule mod_php.c>`, resolving Apache HTTP 500 Internal Server Errors when serving uploaded headshots and cached assets under `mod_php`.
- **Release packaging permissions (`build/package-release.sh`):** Set executable (`100755`) file mode in Git so Linux CI runners execute the release packaging script directly without permission errors.

## [4.6.0] - 2026-11-12

Maintained, institution-neutral release of SubjectsPlus 4.6. Runs on PHP 8.1 – 8.4, MariaDB 10.11 and
MySQL 8.0 / 8.4 in strict SQL mode, behind Apache 2.4 or Nginx. Upgrading from any 4.x release: see
[INSTALL.md §7](INSTALL.md#7-upgrading-an-existing-4x-site). The full audit is in
[docs/AUDIT-REPORT.md](docs/AUDIT-REPORT.md).

### Security

Found and fixed in the 4.6.0 release audit:

- **Critical — privilege escalation:** any signed-in staff member could make themselves an administrator
  (`control/admin/admin_bits.php` `update_permissions` had no role check; `control/admin/profile.php`
  trusted the posted `staff_id`, `ptags`, `user_type_id` and `active`, so it could also rewrite other
  people's accounts). Both are now limited to administrators / the signed-in person's own record.
- **Critical — role checks did not stop the page:** `control/includes/header.php` redirected non-admin staff
  away from admin pages but kept executing the page (no `exit`), so admin actions in the page body still ran.
- **Critical — unauthenticated upload + SQL injection:** `control/includes/asset_manager_upload.php` accepted
  files from anyone and put the posted `staff_id` straight into SQL. Now staff-only, images only, the
  caller's own folder.
- **High — SSRF / local file access:** `subjects/includes/feedme.php` (public) fetched any URL or local path
  (`file://`, `php://`, internal addresses) and printed the result unescaped; the public Book List helper
  (`subjects/bookListPlusletActionRouter.php`) fetched any `url=` with TLS checks off and used `isbn=` in file
  paths. New `sp_http_get()` allows only public http(s) hosts (DNS pinned, redirects re-checked, size and time
  limits); ISBNs are validated; covers must be images; public visitors can only fill an empty cache entry for
  an ISBN used in a Book List box; feed output is escaped / purified.
- **High — SQL injection:** public guide rendering (`?subject=` in `Pluslet.php`, `TextTokenizer.php`,
  `functions.php`), `findDescOverride()`, the REST API (`email`, `type`, `shortform`, `search`, dates, `max`),
  and staff pages `admin_bits.php`, `ajax_mod.php`, `guide_bits.php`, `talkback/index.php`,
  `talkback/tb_bits.php`, `export_contacts.php`. All parameterised, quoted or cast.
- **High — data exposure:** `control/includes/autocomplete_data.php` returned hidden guides, box contents and
  staff details to anyone; now staff-only.
- **High — CKEditor uploader:** accepted `x.php.jpg`, HTML, SVG and fake images and trusted any session with an
  email in it. Now requires a full staff session, checks images with `getimagesize()`, refuses executable /
  active-content extensions and cross-site posts.
- **Medium — CSRF:** cross-site requests are refused on every staff helper script (all methods) and on every
  POST to a staff page (`sp_require_same_origin()`, Fetch-Metadata / Origin / Referer); the email + password
  login form and SAML return now require a token / pending sign-in.
- **Medium — open redirect after login** (`//evil.example/…` in `desired_page`); **session fixation**
  (`session_regenerate_id()` kept the old session alive).
- **Medium — LTI launch accepted unsigned requests** (`$lti->valid` was never checked); `coursesCodeImport.php`
  ran from a browser.
- **Medium — path traversal:** guide thumbnails (`metadata.php` `shortform` / `old-shortform` → delete or move
  any `.jpg`); folder names built from staff emails.
- **Medium — REST API key:** loose comparison, an empty key matched an empty key, and the shipped default key
  was public. Now `hash_equals()`, empty key = API refuses, service names restricted to letters.
- **Low:** leaked third-party reCAPTCHA keys in comments removed; problem-report form verified reCAPTCHA with
  the TalkBack key; reCAPTCHA request values were not URL-encoded; theme CSS name from the database used
  unescaped in a `<link>`; record files in public fields downloadable for non-public records; SAML email
  attribute could name a browser-supplied `HTTP_*` variable; LTI error messages echoed to the browser.
- **Hardening shipped with the release:** `.htaccess` set (root, `lib/`, `tools/`, `assets/users`,
  `assets/cache`, `assets/records`, `control/lti_controller`, `api/`) and an equivalent hardened Nginx server
  block; security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `Cross-Origin-Opener-Policy`, a baseline `Content-Security-Policy`).

Carried over from the 4.6 maintenance releases (already in production before this release): bcrypt
passwords with transparent MD5 upgrade, login throttling, AES-256-GCM for optional staff data, sign-in
required on 27 editor helper scripts, CKEditor 4.22.1, jQuery 3.7.1 / jQuery UI 1.13.3, PHPMailer 6.12,
HTMLPurifier 4.19, front-end libraries served locally, `random_int()` for generated secrets, XSS fixes in
the CKEditor callback and login form.

### Added
- Release tooling: `build/package-release.sh` and `build/package-release.ps1` (zip + tar.gz + `SHA256SUMS.txt`),
  `build/build-assets.php` (compiles and verifies the CSS/JS bundles), GitHub Actions `ci.yml` and `release.yml`.
- Real-browser test suite `tests/e2e/sp-e2e.cjs` (Playwright; desktop 1440×900 and mobile 375×812): installer,
  database updates, sign-in, throttling, admin pages, guide editor (drag & drop, layouts, flyouts, CKEditor,
  accessibility check), records, off-campus access, workflow, user management, public pages, and HTTP-level
  security regression checks.
- `control/includes/security.php`: `sp_h()`, `sp_require_same_origin()`, `sp_require_role()`, `sp_int()`,
  `sp_int_list()`, `sp_safe_filename()`, `sp_isbn()`, `sp_http_get()` (SSRF-safe fetch).
- Nginx and Apache virtual-host examples in `docs/server/`; `INSTALL.md`, `SECURITY.md`, `docs/AUDIT-REPORT.md`.
- `$sp_academic_year_start_month` (usage-report "academic year" shortcuts; default July).
- The installer now applies all database updates at the end of a fresh install.

### Changed
- Institution-neutral release: package `subjectsplus/subjectsplus` 4.6.0; neutral wording ("Guide templates",
  accreditation / statistics returns, `library.edu` placeholders); the public language switcher defaults to
  English only (the bundled Hindi translation is one setting away).
- `Querier::prepareStatement()` binds values with `bindValue()` (it bound every placeholder to the last value).
- Admin CSS on the setup / error pages is loaded through `css.php` (fonts and images resolve).

### Fixed
- **MySQL 8.4 / MariaDB strict mode (`ONLY_FULL_GROUP_BY`):** record default source, FAQ browse by subject, FAQ
  collections, staff details, "experts" on the home page and box, top-links statistics and the LTI statistics
  API — in the core and the bundled themes.
- PHP 8: `scrubData(…, 'integer')` threw a `TypeError` for non-numeric input; `Querier::fetch()` and
  `num_rows()` called methods that do not exist; `uploader2()` passed a non-variable by reference;
  `Autocomplete` included `functions.php` a second time (fatal "cannot redeclare"); undefined-index warnings
  in the staff form; implicit nullable parameters (PHP 8.4).
- Guide editor: CKEditor kept polling a removed iframe after every save (`Cannot read properties of undefined
  (reading 'getSelection')`); public "Suggest an e-resource" page used jQuery without loading it; setup page
  loaded three scripts from wrong paths; `guide_bits.php` used `Querier` without importing it; the public
  Book List cache wrote outside the web root (covers were never cached); department page links were
  hard-coded to one institution's website.

### Removed
- `api/adddisciplinedescription.php` (unauthenticated development script that overwrote every guide description).
- Unused copy `control/includes/PGFeed.php`, the dead `tablesorter` jQuery option (its files were never shipped),
  institution-specific documents, sample thumbnails and private Git submodules.

## Earlier 4.6 maintenance releases

The 4.6 maintenance line (October 2026) brought PHP 8.1 – 8.4 and MySQL 8 support and the features listed
under *Added* in the README: managed record settings and custom fields, record workflow, multiple
off-campus access providers, staff single sign-on (OIDC, SAML, SIP2), branding, 11 guide layouts and side
tabs, Excel / CSV / KBART import & export with usage reports, box show/hide dates, guide templates, per-guide
analytics, review reminders, the editor accessibility check and public-interface translations. Those
releases are folded into 4.6.0.

[Unreleased]: https://github.com/abidfakhrealam/SubjectsPlus/compare/v4.7.1...HEAD
[4.7.1]: https://github.com/abidfakhrealam/SubjectsPlus/releases/tag/v4.7.1
[4.7.0]: https://github.com/abidfakhrealam/SubjectsPlus/releases/tag/v4.7.0
[4.6.1]: https://github.com/abidfakhrealam/SubjectsPlus/releases/tag/v4.6.1
[4.6.0]: https://github.com/abidfakhrealam/SubjectsPlus/releases/tag/v4.6.0

## JGU Build 23
Quill bridge content-preservation guard: defer source textarea writes until deliberate edits; see JGU-4723-QUILL-CONTENT-PRESERVATION.md.

## JGU Build 24
Added shared Quill/CKEditor HTML read adapter and regression tests; see JGU-4724-EDITOR-ADAPTER.md.

## JGU Build 25
Activated the shared editor reader on the guide administration page; added load-order regression test. See JGU-4725-EDITOR-LOADING.md.

## JGU Build 26
- Route Link List description and new-record description HTML reads through the shared editor adapter.
- Add Link List reader integration regression test.
- CKEditor remains active; Quill 2 assets and full browser/database verification are outstanding.

## JGU Build 27
- Add shared `JGUEditorReader.clear(name)` supporting Quill and CKEditor.
- Migrate Link List record-description reset to the shared adapter.
- Add clear/reset regression tests; CKEditor remains active.

## JGU Build 28
- Harden dynamic Link List record-editor remount and missing-editor handling.
- Generate machine-readable CKEditor migration inventory for remaining work.
- Staging only; full Quill migration not complete.

## JGU Build 29
- Release Quill editors within pluslets before AJAX DOM replacement; add teardown regression guard.

## JGU Build 32
- Bundled user-supplied local Quill browser JS and Snow CSS, with SHA-256 integrity manifest; opt-in pilot activation remains unchanged.

## JGU Build 49
- Added read-only CLI MySQL image-reference inventory with explicit partial-scan status; no cleanup or dashboard.

## JGU Build 61
- Opt-in lossless HTML-source fallback for historical Basic pluslets; AJAX save reads source textarea.

Build 65: Lossless source-mode textarea support in shared editor reader, with regression tests.

## JGU Build 66
- Decoupled Basic and Link List Quill pilots from Record pilot flag.
- Published dedicated feature flags to guide JavaScript.
- Added independent pilot flag regression test.

## JGU Build 67
- Added opt-in historical HTML source editing for FAQ, Video, and TalkBack fields, retaining existing form submission names.
- Preserved Quill plain-text eligibility and CKEditor fallback when source mode disabled.
- Added static regression tests.

## JGU Build 74
- Explicit Link List Record HTML-source mode now takes precedence over the plain-text Quill pilot.
- Added regression test for source-mode ordering.

## JGU Build 75
- Guarded CKEditor instance teardown in Guide AJAX pluslet replacement; stale instances cannot abort DOM replacement.
- Added regression test and staging acceptance instructions.
