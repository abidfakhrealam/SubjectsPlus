# Known issues and scope of 4.8.0

This release was produced against a very broad modernisation brief. Below is what is **not**
implemented or **not** verified, so nobody has to guess. Items are ordered by expected impact.

## Open defects
| ID | Issue | Impact | Workaround / plan |
|---|---|---|---|
| SP-DB-005 | Legacy tables and the legacy DB connection use utf8 (utf8mb3): 4-byte characters (emoji, some CJK) cannot be stored in guides, records, FAQs. | Medium for multilingual sites | New 4.8 tables are utf8mb4. A converting migration needs testing on large real databases (index length, row format) before release. |
| KI-001 | Editor (Quill 2): tables, embedded video, inline styles and custom classes are kept but can only be edited in HTML mode; no table or embed tools in the visual editor. Editing old content in the visual editor turns `<br>` line breaks into paragraphs and single non-breaking spaces into spaces (docs/EDITOR.md). | Low–medium | `php tools/editor-content-report.php` lists affected content; edit those items in HTML mode. |
| KI-002 | Strict CSP still allows `'unsafe-inline'` for scripts: legacy pages (guide editor, admin pages) contain inline scripts. New 4.8 public header/footer and pages have none. | Low–medium | Move remaining inline scripts to files; then drop `'unsafe-inline'`. |
| KI-005 | The staff area keeps its legacy layout (top menu, page structures); 4.8 restyles it with the theme tokens and adds new pages built from shared components, but there is no new responsive sidebar, global search, breadcrumbs on legacy pages, toast notifications or bulk-action framework. | Medium (UX) | Redesign of legacy admin modules page by page. |
| KI-011 | The link checker needs the PHP cURL extension. Without it the page now says so (before: blank page). | Low | Enable `extension=curl` in php.ini; Admin → System Health lists missing extensions. |
| KI-012 | Every theme carries complete copies of the public pages (`pages/`) and of `css/base.css`, `css/layouts.css`, `js/*.js`. A fix to a page has to reach each copy: built-in themes are updated with releases, local themes only when `php tools/theme-pages.php update` is run, and pages you changed must be merged by hand. | Medium (maintenance) | Run `tools/theme-pages.php status` after every upgrade; change as few page files as possible (prefer `css/theme.css` and the `layout` setting). |
| KI-008 | Guide builder: box **content** is not saved automatically — saving re-draws the boxes, which would close an editor while someone types. Layout changes (moving boxes, sections, tabs) and tab changes are saved straight away; the save state is always shown and leaving with unsaved changes asks first. | Low | Save with the button or Ctrl+S. A draft autosave (kept in the browser, offered back after a crash) is possible later. |
| KI-009 | Guide builder markup: each section repeats the ids `container-0..2` and `dropspot-*-1`; two new *Link List* or *Image Card* boxes open at the same time share their form ids. No functional effect found (only one such editor is used at a time). | Low | Save one new Link List / Card box before adding another. |

## Requirements from the brief that are NOT implemented in 4.8.0
- **Rich-text editor (§6)** — done in 4.8.0: one Quill 2 editor for all content types, CKEditor removed
  (docs/EDITOR.md). Not done: table and embed tools, a media picker for files already uploaded.
- **Users & Access consolidation** (§10): single menu, groups, login history page, configurable roles,
  last-administrator protection, SSO adapter framework. Existing users/permissions pages are unchanged
  (a new `events` permission tag was added).
- **Recycle bin (§12)** — done in 4.8.0 for guides, guide boxes, records, FAQs, videos, TalkBack and events.
  Not covered: staff accounts, shared-media protection.
- **Background jobs / queues** (§13): no job queue, workers, retry, dead-letter or queue dashboard.
  The existing daily cron task (`tools/workflow-daily.php`) is unchanged.
- **API v2** (§14): no versioned API, OAuth, token expiry/rotation endpoints, webhooks, usage
  analytics beyond the existing per-key counters. v1 documented (`docs/API.md`, OpenAPI file).
- **Media library** (§19): no central media manager, thumbnails, duplicate detection or quarantine UI
  (the offline image-review tools from 4.7.2-jgu remain).
- **Logging/monitoring/backups** (§20): structured logging exists for the platform layer only; no log
  rotation/retention UI, scheduled/encrypted off-site backups. The existing download backup and audit
  log are unchanged.
- **§21 features**: approval workflows for guides, scheduled publishing of guides, sitemap, RSS/Atom, notification centre, content expiration, analytics dashboards —
  not implemented (the existing record workflow and guide review reminders remain).
- **Version history / diff / restore (§21)** — done in 4.8.0 for guides (tabs, sections, boxes). Not
  covered: records, FAQs and other content types; the shared settings of boxes used in several guides
  are restored with the guide that is restored.
- **Search** (§18): unified search across events and staff profiles, facets, highlighting and
  suggestions are not implemented (existing search page restyled and fixed only).
- **Frontend libraries** (§8): none of Bootstrap, Lucide, DataTables, Chart.js, FullCalendar, Tom Select,
  Flatpickr, SweetAlert2, PhotoSwipe or Vite were added. The new UI uses native HTML controls
  (`datetime-local`, `<select>`, `<dialog>`-free confirms) and ~1 KB of new JavaScript; the event
  calendar is a server-rendered accessible table. This was a deliberate choice (no duplicate libraries,
  no build step), not an evaluation that rules them out.
- **Visual regression baselines** (§22): screenshots of every theme/page/viewport are produced by the
  test run, but there are no *approved* baselines to compare against yet. Approve a set, then enable
  `toHaveScreenshot()` comparisons.

## Not verified (environment not available)
- PHP 8.2 and 8.4/8.5 at runtime (only 8.3 tested; code is linted with 8.3). MySQL 8.4, MariaDB 11.x.
- Nginx (the shipped server block was updated but not run), PHP-FPM, Windows/IIS.
- Real SSO providers (Entra ID, Google, SAML/Shibboleth, SIP2), real SMTP delivery.
- Screen readers (NVDA, VoiceOver, TalkBack) — procedures in `audit/ACCESSIBILITY-REPORT.md`.
- Firefox and Safari (tests ran in Chromium only).
- Production-size data (performance with thousands of guides/records), concurrent load.
- Restore of a backup taken from a real production site.
