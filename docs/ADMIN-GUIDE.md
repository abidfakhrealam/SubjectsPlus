# Administrator guide (4.8 features)

All pages are under **Admin** in the staff area. Changes are recorded in *Admin → Audit Log*.

## Institution Settings
Identity (institution, library, organization type, website, contact e-mail, phone, address, time zone,
default language), logo and favicon, footer text and copyright, accessibility / privacy / terms links (or
an accessibility statement published at `subjects/accessibility.php`), main navigation (up to 12 links:
a page of the public site such as `databases.php`, or an `https://` address), footer links, social
media, homepage introduction and sections. Invalid values are refused field by field and nothing is
saved until all are valid. *Restore* buttons remove saved values per group.

## Rich-text editor
Every rich-text field (guide boxes, records, FAQs, TalkBack, videos, staff biographies) uses the same
editor with a *Visual* and an *HTML* mode. Content the visual mode cannot keep exactly (tables, embedded
video, inline styles …) opens in HTML mode and is saved unchanged. *Institution Settings → Editing*
decides who may use HTML mode: everyone who can edit the content (default), administrators only, or
nobody. `php tools/editor-content-report.php` lists the content that opens in HTML mode. Details:
[EDITOR.md](EDITOR.md).

## Themes (Theme Manager)
- **Activate** a theme for everyone, or **Preview** it: only you see it, on every page, with a banner
  to end the preview.
- **Customise**: primary and secondary colour (text colours are corrected automatically for
  contrast), typefaces (system font stacks; no external font services), base text size, header
  layout (standard / centred / compact), corner style, and whether visitors may switch to dark or
  high-contrast display (those palettes apply on top of any theme).
- **Export / Import** theme, colours, logo, navigation, footer and homepage options as a JSON file
  (to copy between sites or keep a backup); imports are validated and refused as a whole if anything is wrong.
- **Restore defaults** for the appearance options.

- **Databases page** (4.8.4): *filters* (default) opens the Databases page with filters for subject, type, access
  and features, each with a count; *classic* keeps the A–Z letters.

Themes (4.8.5): Mosaic (the default: search, tasks and the subject index together), Atlas (search first), Ledger
(editorial index), Commons (task hub), Verdigris (4.8.9: discovery band with section tiles, toolbar with hours and
Ask a librarian), JGU (4.8.9: the Global Library look of O.P. Jindal Global University; import
`subjects/themes/jgu/settings/jgu-settings.json` in *Admin → Themes* for its logo, menu and footer links) and Splux.
The older built-in themes were removed in 4.8.5.

## Guide collections (4.8.5)
*Admin → Guide Collections*: sets of guides for a course, a program or a group of readers. Each has a name, a short
name (its address, `collection.php?d=<short name>`), a description, an optional cover image (JPEG, PNG or WebP up to
2 MB) and librarian ("Put together by"), and is *published* or a draft. *Featured* collections appear on the homepage
of the Atlas, Ledger, Commons and Mosaic themes (when none is featured, the first ones). Put collections, and the
guides of each, in order with the arrows or by dragging. Guides that are not public are marked and are not shown
to visitors. Visitors find collections on the Guide collections page, on the homepage and in search results.

## Best bets (4.8.4)
*Records → Best for a subject*: choose up to 6 databases per subject. When a visitor filters the Databases page
by that subject, they are shown first under *Best for <subject> — chosen by your librarian*. Needs the database update
`2026_12_30_rank_best_bet`.

## Two-factor sign-in (4.8.4)
Each staff member switches it on from their name menu → *Two-factor sign-in*: scan the QR code with an
authenticator app (or type the key), enter a code to confirm, and keep the 10 recovery codes somewhere safe.
After the password, the sign-in page then asks for a 6-digit code (or a recovery code, each usable once).
Someone who lost their phone and codes: *Admin → Users → the person → Switch it off (lost phone)*.
*System Health* warns while any administrator has it off. From 4.8.5 the code is asked after single sign-on too
(`$sp_2fa_after_sso`). Changing `$salt` in config.php switches it off for
everyone. Needs the database update `2026_12_31_two_factor`.

## Form security (4.8.6)
*Admin → Form Security* keeps automated spam out of TalkBack, the e-resource request form (`request.php`) and the
search problem report (`usearch-problem-report.php`). Per form: open or closed, the check, messages per address per
hour, the minimum number of seconds before sending, and the number of links allowed.

Every form always carries a signed form token (used once, at most two hours old), a hidden trap field and these
limits. The **check** adds one of:
- **Built-in check** (default for TalkBack and the problem report): the visitor's browser solves a small
  proof of work while they type. There is nothing to click and nothing is sent to another company. Visitors
  with JavaScript switched off: TalkBack holds their question for review, the other forms ask them to switch it on.
- **Cloudflare Turnstile, hCaptcha or Google reCAPTCHA v3**: choose the service and enter its site key and secret
  key under *Outside check service* (the secret is stored encrypted; leave the box empty to keep it). Without keys a
  form falls back to the built-in check. If the service cannot be reached, messages are refused, not let through.

**Doubtful TalkBack questions** (more links than allowed, or no JavaScript) are held: no email or Slack message is
sent, and staff see them under *TalkBack → Possible spam* to approve (they join the list, unanswered and not yet
public) or delete. Set *Doubtful TalkBack questions* to *Refuse them* to turn this off. The table at the top counts
refused and held submissions for the last 7 days.

## Parent and child guides (4.8.6)
A guide becomes the child of another in the guide's metadata (*Guides → a guide → Metadata → Parent guides*). On the homepages a child whose
parent has the same type is listed only inside its parent: the parent's name opens the parent guide, the "N guides"
button next to it shows the child guides. Child guides of another type (a course guide under a subject guide) stay
in their own type's list as well. Guide pages show "Part of" and "Guides in this group".

## Databases with several locations (4.8.6)
A record can have several locations (*Records → a record → Add another location*). The Databases page lists the
record once with its **main link**; the other locations that are on the A–Z list appear under "Also available".
Choose the main link in the record editor (*Main link*, shown when the record has two or more saved locations); by
default it is the first location on the A–Z list. For a printed copy, choose the *Print* format and enter the call
number as the location. `record.php?id=N&view=details` is the record's own page.

## Homepage hours and announcement (4.8.6)
*Institution Settings → Homepage*: *Opening hours* (free text, e.g. "8:00–22:00, Sat 10:00–18:00"),
*Announcement* and *Link to all hours and news* appear in a band under the homepage search of Mosaic, Atlas, Ledger
and Commons, and in the hours tile of Verdigris. Leave them empty to hide the band.

## FAQ feedback (4.8.7)
Every FAQ ends with "Was this answer helpful? Yes / No"; after "No" the visitor may say what was missing. *FAQs →
Feedback* lists the FAQs by the share of "Yes", least helpful first, with the latest notes: rewrite the answers at the
top. One vote per visitor per answer per day counts; no address or cookie is kept.

## Search Insights (4.8.7)
*Admin → Search Insights* shows what visitors searched for and which searches found nothing. For each of those, add
what was missing: a guide, an FAQ, an alternate title on a database record, or keywords on a guide (*Guides → a guide
→ Metadata*). Searches that found little also offer "Did you mean …?" built from the same titles and keywords.

## Opening hours (4.8.7)
*Institution Settings → Opening hours*: one line per weekday — `08:00-22:00`, `08:00-12:00, 13:00-17:00`, `closed`,
or `20:00-02:00` past midnight — and *Holidays and other days*, one per line: `2026-12-25 closed Christmas` or
`2026-12-24 09:00-13:00 Christmas Eve` (the note is shown to visitors). The homepages then show "Open now · until
22:00" or when the library opens next, using *Institution → Time zone*.

## Upgrading with tools/upgrade.sh (4.8.7)
See docs/UPGRADE.md section 0: `sudo bash tools/upgrade.sh upgrade <version>` backs up, installs, updates the
database and restores everything by itself if an update fails; `rollback` undoes the last upgrade.

## Backups (4.8.8)
`tools/backup.sh` saves the database and the site's own files (config, uploads, thumbnails, covers, own themes and
plugins) to `/var/backups/subjectsplus/scheduled/`, keeping 7 daily and 4 weekly backups (`--keep-daily`,
`--keep-weekly`), and can copy them to another server (`--copy-to`). Run it nightly from cron (see docs/UPGRADE.md,
item 28); *Admin → Site Health* shows the last run. To restore: `gunzip -c database.sql.gz | mysql DB` and
`tar -xzf files.tar.gz -C /var/www/sp`.

## Reading lists (4.8.8)
*Guides → Reading Lists* holds a list per course. Make a list and add titles from Koha (record numbers or ISBNs, one
per line), from a CSV file (first row: `title`, and any of `author`, `year`, `isbn`, `record_id`, `url`, `section`,
`note`, `required`), or by hand; or import a whole course from Alma / Leganto by its code. Each title shows whether it
can be borrowed now; *Check availability now* asks the catalogue at once. Show a list in a guide with the
**Reading List** box (it lists the first titles and links to the whole list) or link to
`subjects/reading-list.php?list=N`; `subjects/reading-list.php` lists every shown list. Untick *Shown to visitors*
to prepare a list in private. Connections: *Admin → Reading List Setup* (see docs/UPGRADE.md, item 30);
`php tools/reading-lists.php test` checks them from the command line.

## Chat (4.8.8)
*Admin → Chat Setup* puts an "Ask a librarian" button on every public page:
- **Built-in chat**: staff with the TalkBack permission open *Chat*, tick **Available for chat** and keep the page
  open (in a tab of its own is fine). The button shows a green dot while someone is available and, with *During
  opening hours*, the library is open. New chats appear at the top of the queue with a tone; *Notify me of new
  chats* adds desktop notifications. The first reply takes the chat; *End the chat* closes it and the visitor can
  rate it. Finished chats are under *History*.
- **LibChat**: paste the address of the LibChat widget script; the widget opens in the same panel.
- **WhatsApp / Teams**: a number and/or a Teams chat link, shown in the panel in every mode (or alone).
Visitors who find nobody available see your offline text, today's hours and those links.

## Study tools (4.8.8)
- **Citation helper**: `subjects/cite.php`, or a **Citation Helper** box in any guide. DOI → Crossref; ISBN → your Koha
  catalogue, then Open Library; or type the details. Five styles, copy buttons, RIS and BibTeX. Remind students to
  check capitals in titles against their style guide.
- **Offline guides**: "Save for offline" sits next to the guide's search box. Saved guides and the last ten opened
  (Admin → Study Tools) are on the visitor's device only; `subjects/offline.php` lists them.
- **Content Health**: Guides → Content Health. Problems first, then warnings and tips; click an item to fix it.
  Admins can email each guide owner their own list.

## Usage by subject (4.8.8)
Admin → Usage Statistics → *By subject* groups guide use by the subject areas of Admin → Disciplines. Give every guide
a subject area (Guides → Metadata) to make it complete. CSV links on each table.

## Importing databases from vendor files (4.8.8)
Records → Import & Export → *Vendor database lists*: upload the platform's list (CSV/Excel) or MARC records, choose
format, access, status and category for new records, check, then import. Existing databases with the same link are
updated (their access, status and display are kept).

## Single sign-on roles, alerts and the sign-in page (4.8.8)
- *Admin → Single Sign-On Roles*: map the group values your sign-in service sends to permissions. "Add" never takes
  permissions away; "exact" makes the groups the source of truth. Use *Try it* before switching on "create accounts".
- *Admin → Alerts*: recipients, a webhook, and what raises an alert; *Save and send a test alert* checks the setup.
  The page also lists the A–Z databases whose link is broken now.
- *Admin → Form Security → Sign-in page*: the hidden field, attempts per address per hour, and the robot check after
  repeated failures.

## Plugins
Lists plugins and institution packs found in `plugins/`, with type, author, requirements and the
permissions they ask for. Enabling requires ticking "I have reviewed this plugin". If a plugin's files
change after it was enabled, it is switched off until you review it again. Plugins have full access to
SubjectsPlus — install only plugins you trust.

## Events
Create events with category, summary, description, speakers, start/end, all-day, weekly or monthly
repetition (until a date), in-person / online / hybrid location, registration link and capacity.
Status: draft (never shown), published (optionally from a "publish on" date), cancelled (stays visible
with a note). Public pages: `events.php` (upcoming, calendar, past; search and filters), `event.php`,
and the iCalendar feed `events-ics.php` people can subscribe to. Permission: administrators and staff
with the `events` tag.

## Recycle Bin
Deleted **guides** (with their tabs, sections, boxes, editors and database listings), **records** (with
their locations, guide listings and uploaded custom-field files), **FAQs**, **videos**, **TalkBack
comments** and **events** go to *Admin → Recycle Bin*. The delete buttons now say *Move to Recycle Bin*.

- **Restore** puts the item back with its original ID, address and links. If something it was linked to
  was deleted in the meantime (for example a guide editor's staff account), that link is left out and
  the page says how many. If the ID or a guide's short form is taken by something newer, nothing is
  changed and the page says what to rename.
- Who sees an item: people with the content type's permission (guides: administrators; records:
  *eresource_mgr*; FAQs: *faq*; videos: *videos*; TalkBack: *talkback*; events: *events*) and the person
  who deleted it. Only administrators delete permanently.
- Items are purged after `$sp_recycle_retention_days` (default 30; 0 = keep until purged by hand) by
  `php tools/recycle-bin.php --purge-expired` (add it to the daily task). `--list` shows the bin.
- **Guide boxes** removed in the guide editor (the box's delete button, or a box that disappears when the
  guide is saved because its section or tab was removed) also go to the bin. Restored boxes return to
  the same tab and column, at the end of the column. If the guide itself is deleted, restore it first.
- Not covered: staff accounts, and content types added by plugins unless they register with the
  `recycle_bin.providers` filter.

## Staff menu and Workspace
- The menu at the top has one entry per section. Point at it, or use the small arrow button next to it
  (Enter/Space; Escape closes), to see everything in that section, including its settings for
  administrators (e.g. *Records → Settings → Sources*). On a phone, use **Menu**.
- **Display** (Standard / Dark / High contrast) and your own menu (profile, *View public site*, log out)
  are at the right of the bar.
- The **Workspace** (staff home) has shortcuts to the sections you can use, your account, quick
  *Create* links, recent activity and a **Page background** choice that is saved for you.

## Recycle Bin for uploads
Deleting a file in **Guides → Manage Files** moves it to **Admin → Recycle Bin** (type *Uploaded file*).
Restore puts it back in the same folder; if a new file with the same name was uploaded since, restore
refuses — rename or delete that file first. Files are removed for good after the retention period, or
with *Delete permanently* (administrators).

## Saving a guide
- The bar at the top of the guide builder shows the state: **Save changes** (something is not saved) or
  **All changes saved**. Ctrl+S (Cmd+S on a Mac) saves too.
- Moving boxes, sections or tabs and adding, renaming or deleting tabs are saved straight away. Box
  content and box settings are saved with **Save changes**.
- If a save fails (connection, session expired), the bar says so and the changes stay unsaved: save again.
- Leaving the page with unsaved changes asks first.
- The staff menu is shown above the guide; the menu button at the top left hides it (remembered in this
  browser).

## Moving and adding boxes without the mouse
- Every box has a **Move box** button (arrows icon) in its title bar. It opens a dialog: **Move up** /
  **Move down** within the column, or **Move to** any column of any section on any tab, at the top or the
  bottom. The guide is saved straight away, as after dragging.
- In the guide tools flyout (the arrow button at the left edge), each box type is a button: press Enter or
  Space to add that box at the top of the first section.
- **Sections:** the move handle (arrows icon) of a section opens a dialog with **Move up** / **Move down**.
- **Tabs:** in the guide tools flyout, open **Tabs**: each tab has **Move up** / **Move down** buttons;
  choose **Save Tab Order** to keep the new order (it is recorded in the version history).

## Guide version history
Every save in the guide builder keeps a version of the guide (tabs, sections, where each box is, box
titles and content). Open it from the **Version history** link (clock icon) at the top of the guide builder.

- **Compare with now** shows what changed since that version: tabs added, removed or reordered; boxes
  added, removed, moved or changed, with the changed words marked (removed text struck through, new text
  underlined). A change of formatting only is named as such.
- **Restore** makes the guide look as it did in that version. The current state is kept first, so you can
  undo a restore by restoring the entry just below it. Boxes added after that version go to the Recycle
  Bin, so they can be brought back.
- Saves that change nothing are not kept twice. The first time a guide is changed after the update, its
  state before the change is kept as *Before the first change*.
- 50 versions per guide are kept (`$sp_guide_versions_keep` in config.php, minimum 5); older ones are
  removed automatically.
- Who can use it: the guide's editors and administrators.
- A box shared by several guides has one content: restoring a guide also restores the content of such a
  box, which then shows in the other guides too.

## Database tools (command line)
`php tools/migrate.php --preflight | --dry-run | --verify | --integrity | --status`,
`php tools/institution-audit.php`, `php tools/recycle-bin.php --list`.
