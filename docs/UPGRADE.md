# Upgrading to SubjectsPlus 4.8

Supported starting points (verified on MySQL 8.0 and MariaDB 10.11): upstream SubjectsPlus **4.0.1 – 4.6**
and **4.7.x** including the 4.7.2-jgu builds. Older 1.x–3.x sites: upgrade to upstream 4.x first.
PHP 8.3 or newer is required (8.3 and 8.4 tested). PHP 8.1 and 8.2 no longer receive security fixes; upgrade PHP before upgrading SubjectsPlus.

## 0. The short way (from 4.8.6 on): `tools/upgrade.sh`
On a Linux server where SubjectsPlus runs from one folder (for example `/var/www/sp`), one command does sections 1–3
below, and undoes them if a database update fails:
```sh
# a site on 4.8.6 does not have the script yet: take it from the release
curl -fsSL -o /tmp/upgrade.sh https://raw.githubusercontent.com/abidfakhrealam/SubjectsPlus/v4.8.8/tools/upgrade.sh
sudo bash /tmp/upgrade.sh check   --site /var/www/sp            # what would happen; changes nothing
sudo bash /tmp/upgrade.sh upgrade 4.8.8 --site /var/www/sp      # backup, download, check, copy, swap, update
sudo systemctl reload apache2                                    # or php8.3-fpm
sudo bash /var/www/sp/tools/upgrade.sh rollback --site /var/www/sp   # only if you want the old version back
```
It reads the database settings from `config.php`; backups go to `/var/backups/subjectsplus/<date>-<old version>/`
(`database.sql.gz`, `site.tar.gz`) and the old folder stays as `/var/www/sp-<old version>`. Options: `--zip FILE`
(a release archive you downloaded; its checksum is then not checked), `--web-user USER` (default `www-data`),
`--backups DIR`, `--yes` (no questions). A rollback also undoes everything changed on the site since the upgrade.
Still test on a staging copy first, and read section 4 for the release you install.

## 1. Before you start
1. Copy the site to a staging server with the same database server version. Never upgrade production first.
2. **Back up** the database (*Admin → Upgrade → Download a database backup*, or
   `mysqldump --single-transaction --routines DB > backup.sql`) and the whole folder, including
   `control/includes/config.php`, `assets/users/`, `assets/records/`, `assets/images/`, your own
   theme folders (`subjects/themes/<slug>/`, or `assets/themes/<slug>/` before 4.8.3) and your own `plugins/` folders.
3. Test that the backup restores (into a scratch database): `mysql scratch < backup.sql`.

## 2. Install the files
Unpack the release into a **new folder**, then copy from the old site: `control/includes/config.php`,
`control/includes/.installed`, `assets/users/`, `assets/records/`, `assets/images/guide_thumbs/`,
`assets/images/collections/` (collection covers, 4.8.5 on), `assets/images/video_thumbs/`,
your own theme folders (`subjects/themes/<slug>/`; from a site before 4.8.3 also `assets/themes/<slug>/`, see
step 8 of section 4), `subjects/.htaccess` (pretty URLs) and your own plugin folders.
Empty `assets/cache/`. Point the web server at the new folder (keep the old one for rollback).

## 3. Check, then apply the database updates
```sh
sudo -u www-data php tools/migrate.php --preflight   # server, privileges, pending updates, MySQL 1171 guard
sudo -u www-data php tools/migrate.php --dry-run     # the SQL that will run — review it
sudo -u www-data php tools/migrate.php               # apply (or Admin → Database Updates)
sudo -u www-data php tools/migrate.php --verify      # must say: "Schema matches the reference of this release."
sudo -u www-data php tools/migrate.php --integrity   # orphaned / duplicate rows (report only)
```
4.8 adds: `2026_09_30_upstream_4x_schema_alignment` (only does something on sites that started on
upstream 4.0–4.5), `2026_11_20_platform_core` (settings, plugin registry), `2026_11_21_events_recycle_bin`,
`2026_11_22_neutral_defaults`, `2026_11_23_recycle_snapshots`, `2026_11_24_guide_versions` (new table
`sp_guide_version`). None deletes data. A run that stops half-way can simply be repeated.

**4.8.2 adds** `2026_12_10_password_reset` (new table `sp_password_reset`) and `2026_12_20_utf8mb4`, which
converts every table that is not yet `utf8mb4_unicode_ci` (most tables from before 4.7 are `utf8`/`utf8mb3`)
so emoji and all other characters can be stored. It rebuilds each table: allow about a minute per
100 MB of data, and take the backup first. MySQL widens some `TEXT` columns to `MEDIUMTEXT` so they still
hold the same number of characters; the old multi-column search indexes on `subject` and `title` get
shorter prefixes. Text that was already garbled before the update stays as it was.

**4.8.4 adds** `2026_12_30_rank_best_bet` (column `rank.best_bet`) and `2026_12_31_two_factor` (three columns
in `staff`, new table `sp_recovery_code`). Both are quick and delete nothing. Until they are applied the
Databases page works without best bets and two-factor sign-in is not offered.

**4.8.5 adds** `2027_01_05_retired_themes` (a site on a removed theme switches to Mosaic),
`2027_01_06_collections` (columns `cover`, `featured`, `published`, `sort`, `staff_id`, `updated_at` in
`collection`; indexes on `collection_subject`) and `2027_01_07_indexes` (indexes on `subject`, `location` and
`rank`). All are quick and delete nothing; existing collections stay published, in alphabetical order.

**4.8.6 adds** `2027_02_01_form_events` (new table `sp_form_event`: refused and held form submissions, kept 90 days)
and `2027_02_02_primary_location` (column `title.primary_location_id`). Both are quick and delete nothing. Until
they are applied the forms are still protected (without the counts) and records open their first location.

**Error 1171 "All parts of a PRIMARY KEY must be NOT NULL":** 4.8 refuses such a statement before
running anything and tells you which table/column it is. If you see it from your *own* SQL, add
`NOT NULL` to the column definition (fix NULL rows first).

## 4. After the update
1. Sign in, open *Admin → System Health*.
2. *Admin → Institution Settings*: your values from `$sp_brand` / `$resource_name` / `$administrator_email`
   in config.php are used until you save this page; check them and save.
3. *Admin → Themes*: the default is **Mosaic** (Modern Academic before 4.8.5). Preview others before activating.
   Sites that used `$subjects_theme = 'splux'`: choose the **Splux** theme here (4.8.3 on; the old
   template folders `subjects/themes/splux/` and `custom/` are gone).
4. Add `"events"` to `$all_ptags` in config.php if staff other than administrators will manage
   events, then give them the permission in *Admin → Users*.
5. Add the recycle-bin clean-up to the daily task: `php tools/recycle-bin.php --purge-expired`.
   Optional: `$sp_guide_versions_keep` (default 50) sets how many versions of each guide are kept.
6. Run the checks in INSTALL.md §8.
7. **Themes carry their own pages** (4.8): the public pages are in `subjects/themes/<theme>/pages/`;
   `subjects/<page>.php` only routes to them. Changes you made directly to `subjects/*.php` or
   `subjects/includes/header.php` / `footer.php` in 4.x are replaced — copy them into your theme's
   `pages/` instead (`php tools/theme-pages.php new my-library "My Library" --from=<theme>` makes the
   theme). After **every** later upgrade run `php tools/theme-pages.php status` and `update` for
   your own themes (see THEME-DEVELOPER-GUIDE.md): fixes to pages reach your copies only this way.
   Nginx: add the `themes` rules from `docs/server/nginx-subjectsplus.conf`.
8. **Themes moved to `subjects/themes/`** (4.8.3). Built-in themes are shipped there. A theme of your own
   in `assets/themes/<slug>/` keeps working; move it with `php tools/theme-pages.php move-old` (it also
   lists the old copies of built-in themes left in `assets/themes/`, and any 4.7 page copies left in
   `subjects/themes/splux/` or `custom/` when files were copied over an old site, which can be deleted). With
   `$subjects_theme = 'splux'` the old Splux page copies are no longer used: pick the Splux theme in
   *Admin → Themes*. Nginx: replace the `assets/themes` rules with the new `themes` rules from
   `docs/server/nginx-subjectsplus.conf`.

9. **4.8.4: themes are sparse.** The built-in themes now hold only the files they change. If you unpacked
   4.8.4 over an older folder instead of into a new one, old copies are left in the built-in theme folders and
   are used instead of base's (with their old bugs): run `php tools/theme-pages.php slim --all --dry-run`,
   then without `--dry-run`. It deletes only copies nobody changed (identical to a file base shipped in 4.8.0 or
   later, listed in `tools/theme-pages-history.json`); files you changed are kept and listed. Your own full themes keep working; `slim <theme>` makes one sparse.
10. **4.8.4: Databases page.** It now opens with filters (subject, type, access, features). To keep the A–Z
   page, choose *classic* under *Admin → Themes → Databases page*. Pick best bets per subject in
   *Records → Best for a subject*.
11. **4.8.4: two-factor sign-in.** Ask every administrator to switch it on (*name menu → Two-factor sign-in*);
   System Health lists administrators without it. The secrets are encrypted with a key made from `$salt`
   (and `$sp_encryption_key`): **changing `$salt` switches two-factor sign-in off for everyone**, who then set
   it up again. An administrator can switch it off for one person in *Admin → Users*.
12. **4.8.4: optional stricter policy.** `$sp_csp = "strict-styles";` in config.php also blocks `<style>` blocks
   that are not part of the page (for example typed into a guide box; `style="…"` attributes still work).
   Try it on the staging site first and open guides that have their own styling; staff pages are not affected.
13. **4.8.4: new themes** Atlas, Ledger, Commons and Mosaic are in *Admin → Themes*. Their fonts are in
   `assets/fonts/`; nothing is loaded from other servers.
14. **4.8.5: five themes.** Mosaic (the default), Atlas, Ledger, Commons and Splux remain; the other twelve
   built-in themes are gone and a site on one of them now shows Mosaic (choose another in *Admin → Themes*).
   Dark and high-contrast display for visitors still work with every theme. If you unpacked over the old folder,
   run `php tools/theme-pages.php retired --dry-run`, then without `--dry-run`: it deletes the folders of the
   removed themes and keeps (and lists) any that hold files of your own. Copied and changed a removed theme? Give
   the copy a new name and slug, and set its `"extends"` to `mosaic`, `atlas`, `ledger`, `commons` or `base`;
   System Health lists themes that still extend a removed one.
15. **4.8.5: Guide collections.** Open *Admin → Guide Collections*: add covers and a librarian, mark the
   collections to feature on the homepage (when none is featured, the first ones are shown) and put them in order.
   Make sure the web server can write to `assets/images/collections/` (it is created on the first upload).
16. **4.8.5: the policy now applies to staff pages.** With `$sp_csp = "strict"`, `"report-only"` or
   `"strict-styles"` it was only ever sent on public pages (a loading-order bug). From 4.8.5 staff pages get it
   too. If you use one of these modes and added your own inline `<script>` to staff pages (a plugin, a custom
   page), give it `nonce="<?php echo $GLOBALS['sp_csp_nonce']; ?>"` or move it to a file. Check with
   `report-only` on staging first if unsure.
17. **4.8.5: two-factor sign-in after single sign-on.** Staff who switched two-factor sign-in on now also enter
   the code after OpenID Connect or SAML/Shibboleth sign-in. If your sign-in service already asks for a second
   factor, set `$sp_2fa_after_sso = FALSE;` (or `'trust_mfa' => TRUE` for that provider) in config.php.
18. **4.8.5: staff HTML.** `$sp_sanitize_staff_html = 'all';` cleans administrators' HTML too. Give the new
   `raw_html` permission (*Admin → Users*) only to the people who must paste scripts or forms into guides.
19. **4.8.6: form security.** TalkBack and the search problem report now use the built-in check, and every public form
   refuses posts that do not come from its page (form token), arrive within seconds, fill the trap field, or exceed
   the hourly limit. Review *Admin → Form Security* once. Scripts or other sites that post to `talkback.php` or
   `request.php` directly no longer get through. TalkBack with reCAPTCHA in config.php keeps reCAPTCHA (it becomes the
   starting setting); the problem report's reCAPTCHA keys are not carried over: enter them under *Outside check
   service* if you want reCAPTCHA there. With `$sp_csp` set, the policy now allows the chosen service's hosts only
   while a form uses it; nothing to do.
20. **4.8.6: held TalkBack questions.** Questions with many links, or sent with JavaScript switched off, wait under
   *TalkBack → Possible spam* and are not mailed. Check that list now and then, or set *Doubtful TalkBack questions*
   to *Refuse them*.
21. **4.8.6: the search problem report works again.** It stopped working in 4.8.4. Open it with *Admin → Form
   Security → Search problem report is open* (or `$problem_report_use = TRUE;` as before). Primo links of the form
   `usearch-problem-report.php?item_title=…&item_permalink=…&v=…` still fill in the item.
22. **4.8.6: parent and child guides and records with several locations.** A child guide whose parent has the same
   type is no longer listed a second time on its own on the homepage; a record with several locations is listed
   once. If a record should open a location other than its first, choose its *Main link* in the record editor.
   The "Details" link of the Databases page now opens `record.php?id=N&view=details`; plain `record.php?id=N`
   (used by guide boxes) still opens the database.
23. **4.8.7: FAQ feedback.** "Was this answer helpful?" appears under every FAQ once the database update is applied.
   Read the results under *FAQs → Feedback*. Nothing about the visitor is stored.
24. **4.8.7: search insights.** Searches are counted (words and daily counts only) from now on: *Admin → Search
   Insights*. Mention it in your privacy notice if you list what the site records.
25. **4.8.7: opening hours.** To show "Open now", fill in *Institution Settings → Opening hours* and check *Time zone*
   under Institution. The free-text hours of 4.8.6 keep working while no weekday is filled in.
26. **4.8.7: staff page.** It opens on the new directory (`staff.php`); the old tables are `staff.php?letter=A-Z` and
   the other tabs. Links to `staff.php?letter=…` keep working.
27. **4.8.8: guide tabs.** Public guides no longer use jQuery UI's tabs. Custom scripts in guide boxes that call
   `$('#tabs').tabs('select', n)` keep working; scripts that read jQuery UI's own tab events or classes beyond
   `.ui-tabs-active` should listen to the `sp:tabchange` event on `#tabs` instead.
28. **4.8.8: backups.** Add the nightly backup (as root), then check *Admin → Site Health*:
   `30 2 * * * root bash /var/www/sp/tools/backup.sh --site /var/www/sp >> /var/log/subjectsplus-backup.log 2>&1`
   in `/etc/cron.d/subjectsplus-backup`. Copy backups off the server with `--copy-to user@host:/path/`.
29. **4.8.8: release check.** Site Health and Admin → Upgrade ask GitHub for the newest release twice a day. Set
   `$sp_no_update_check = TRUE;` in config.php on servers without internet access.
30. **4.8.8: reading lists.** Apply the database updates, then *Admin → Reading List Setup*: switch them on and
   connect Koha and/or Alma ("Save and test the connections"). Koha's public API is usually off: in Koha set
   `RESTOAuth2ClientCredentials` to Enable, give a staff user only the *catalogue* permission and create an API key
   for them (*Patrons → that user → More → Manage API keys*). Keep availability fresh for all lists with
   `*/30 * * * * www-data php /var/www/sp/tools/reading-lists.php refresh` in `/etc/cron.d/subjectsplus-readinglists`.
31. **4.8.8: chat.** Off until you choose a mode in *Admin → Chat Setup*. With the built-in chat, staff with the
   TalkBack permission answer under *Chat*; mention the chat (name and email are optional, conversations are kept
   90 days) in your privacy notice. LibChat's servers are allowed by the Content-Security-Policy only while LibChat
   is chosen.
32. **4.8.8: study tools.** The citation helper and "Save for offline" are on after the upgrade (Admin → Study Tools).
   Offline reading needs the site on https (or localhost). The citation helper asks api.crossref.org and
   openlibrary.org from the server: allow them if outbound traffic is filtered.
33. **4.8.8: Content Health.** Guides → Content Health. For a monthly email to guide owners add
   `0 7 1-7 * 1 www-data php /var/www/sp/tools/content-health.php --email-owners` to cron.
34. **4.8.8: alerts and single sign-on roles.** Add the alert recipients under Admin → Alerts (nothing is sent
   until then; database link alerts follow the link checker run by the daily task). For group mapping add
   `'groups_claim'` (OpenID Connect) or `'groups_attribute'` (SAML) to the provider in config.php, then map groups
   under Admin → Single Sign-On Roles. Nothing changes for anyone until a group is mapped.
35. **4.8.8: sign-in page.** After 3 failed attempts from one address the sign-in form asks for the built-in robot
   check (JavaScript needed) — Admin → Form Security → Sign-in page; scripts that sign in should use an API client.
36. **4.8.9: Verdigris.** A sixth built-in theme in *Admin → Themes* (preview it first). Its toolbar shows "Open now"
   only when *Institution Settings → Opening hours* are filled in, and *Ask a librarian* opens the chat when a chat
   mode is chosen (otherwise it links to TalkBack). Your own themes can use the same structures with
   `"layout": { "header": "toolbar", "home": "discovery" }`. A theme of your own in a folder called
   `subjects/themes/verdigris/` would be overwritten by the upgrade: rename it first.
37. **4.8.9: JGU.** A built-in theme with the Global Library look of O.P. Jindal Global University. Coming from the
   old SubjectsPlus 4.6 `jgu` theme (`$subjects_theme = "jgu"` in config.php, with `header_jgu.php`,
   `footer_jgu.php` and an edited `sp-lux-default.css`): those files are not used any more. Choose JGU in
   *Admin → Themes*, then *Import* `subjects/themes/jgu/settings/jgu-settings.json` (logo, menu, footer links), and
   fill in *Institution Settings* (institution and library name, address). Before upgrading, move an old
   `subjects/themes/jgu/` folder out of the way (and remove backup copies such as `*.php_ORG` or
   `config.php_ORIGINAL` from the web folders: a web server sends them as plain text).

## 5. Notes for specific sites
- **University of Miami sites** (header types `um`, `um-new`, `chc`, `med`, UM search box, UM LibGuides
  link rules): enable the institution pack — *Admin → Plugins → University of Miami Libraries*, or in
  config.php `$sp_enabled_plugins = array( 'university-of-miami' );`.
- **Recycle bin:** the database update `2026_11_23_recycle_snapshots` adds the table `sp_recycle_item`.
- **Guide version history:** the database update `2026_11_24_guide_versions` adds the table `sp_guide_version`. Versions are kept from the first save after the update on; there is no history of earlier changes.
  Until it is applied, deleting works as before (permanently). Add `php tools/recycle-bin.php --purge-expired`
  to the daily task.
- **Editor:** CKEditor is removed; every rich-text field uses the Quill 2 editor (docs/EDITOR.md). Run
  `php tools/editor-content-report.php` to see which existing content will open in HTML mode (it is
  kept unchanged). `$CKBasePath` / `$CKPath` in config.php are ignored and can be deleted; delete a
  leftover `ckeditor/` folder when you upgrade by copying files over an old installation.
- **4.7.2-jgu sites:** environment flags keep working under their old names (`JGU_*`); the new names are
  `SP_…`. The `*_QUILL_*` and `*_HTML_SOURCE` editor pilot flags no longer have any effect. Custom code calling `jgu_*()` theme functions should use the
  `sp_*` names (`sp_page_banner`, `sp_theme_head` …); classes `Jgu*` are aliased. The theme selector
  values `jgu-modern`, `library-classic`, `clean-light` are replaced by the five 4.8 themes.
- **Custom templates** that include `includes/header.php` / `footer.php` get the new header and footer.
  They must keep the wrapper contract described at the top of `subjects/includes/header.php`.
