# Theme developer guide

A theme is a folder in `subjects/themes/<slug>/` (`assets/themes/<slug>/` before 4.8.3): its manifest and the
files it changes. From 4.8.4 a theme is normally **sparse** — it holds only `theme.json`, `css/theme.css`, a preview
image and any page or part it really changes; everything else comes from the theme it extends and from `base`.
A **full** theme (as before 4.8.4) carries its own copies of every public page, CSS and JavaScript. It is picked up automatically and appears in
*Admin → Themes*. Core updates never overwrite folders that the release does not ship, so a local
theme survives upgrades.

A sparse theme:

```
subjects/themes/my-library/
  theme.json           manifest with "sparse": true (required)
  css/theme.css        this theme's styling
  images/preview.png   shown in Admin → Themes
  pages/includes/footer.php   (only if you change it: any page or part you add here replaces base's)
```

A full theme:

```
subjects/themes/my-library/
  theme.json           manifest (required)
  pages/               the public pages of this theme: logic and HTML (complete copies)
    index.php          homepage            guide.php        guides
    databases.php      Databases A–Z       record.php       record redirect
    faq.php  staff.php  staff_details.php  search.php  events.php  event.php  collection.php
    talkback.php  video.php  request.php  noguide.php  blank-404.php  accessibility.php
    usearch-problem-report.php
    includes/          header.php, footer.php, header_<type>.php …, layout/home.php, js/
    views/talkback/    Talkback templates
  css/                 base.css, layouts.css (copies), theme.css (this theme's styling)
  js/                  display.js, layouts.js (copies) and any scripts of your own
  images/              preview.png (Admin → Themes) and the theme's own images
  pages.lock.json      which base version each copy was made from (used by tools/theme-pages.php)
```

**How a page is served.** `subjects/databases.php` is a three-line router: it loads SubjectsPlus and
runs `pages/databases.php` of the active theme (then of the theme it extends, then of `base`). Page
fragments asked for with `theme_file()` (`includes/header.php`, `views/talkback/…`) come from the
same theme. (The 4.7-style page overrides named by `$subjects_theme` in `config.php` ended in
4.8.3; the Splux look is now the `splux` theme.) Every PHP file in a theme starts with
`if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; }` and the web server refuses
`.php` under `subjects/themes/` (`subjects/themes/.htaccess`, `docs/server/nginx-subjectsplus.conf`).
Keep both when you add files.

**Changing one page.** Edit that file in your theme's `pages/` (for example `pages/databases.php`),
and its styling in `css/theme.css` (every page has `<body class="sp-public sp-page-databases">`). A
theme's pages are full copies, so you can change markup and logic freely — but you also own them.

**Themes from before 4.8.3.** Themes used to live in `assets/themes/`. A theme of your own that is
still there keeps working (it is read after `subjects/themes/`), and `php tools/theme-pages.php
move-old` moves it to `subjects/themes/<slug>/`; the same command lists old copies of the built-in
themes in `assets/themes/`, which are no longer used and can be deleted.

**Starting a theme.** `php tools/theme-pages.php new my-library "My Library" --from=mosaic` makes a
sparse theme that extends Mosaic (its `theme.json`, an empty `css/theme.css`). To change a page,
copy just that file from `subjects/themes/base/pages/` into the same place in your theme. Add `--full` to copy
every file instead (the pre-4.8.4 way).

**Sparse or full.** Prefer sparse: fixes to pages you did not copy reach your theme with no action, and
`status` only has your own files to report. A page or part is looked up in your theme, then in the theme it
extends, then in `base`; pages include their parts with `sp_theme_page( 'includes/…' )`, so you can replace one
part (say `includes/footer.php`) without copying the pages that use it. `php tools/theme-pages.php slim
my-library` turns a full theme into a sparse one: it deletes the copies you never changed and keeps the rest.

**Fonts.** Don't load fonts from other servers. Put `.woff2` files in your theme (or use the ones in
`assets/fonts/`, which the Atlas, Ledger, Commons, Mosaic and Verdigris themes use, plus Open Sans for any theme: Inter,
IBM Plex Sans, IBM Plex Mono, Source Serif 4, Figtree, Open Sans, all under the SIL Open Font License) and declare them with `@font-face` in `css/theme.css`.

**After an upgrade.** Fixes reach `subjects/themes/base/` and the built-in themes. Your theme keeps the
copies it has (all of them for a full theme, only the ones you added for a sparse one), so run:

```
php tools/theme-pages.php status my-library     # current / changed by you / out of date / merge by hand / missing
php tools/theme-pages.php update my-library     # replaces copies you have NOT changed, adds new files
php tools/theme-pages.php force my-library pages/guide.php   # take the base version (yours kept as .bak)
```

Files you changed and that also changed in base are listed as *merge by hand*: compare your file with
`subjects/themes/base/<same path>` and apply the change. Security fixes in pages only reach your theme
this way — check `status` after every upgrade.

## theme.json
```json
{
  "name": "My Library",
  "slug": "my-library",
  "version": "1.0.0",
  "description": "Shown in the Theme Manager.",
  "extends": "mosaic",
  "requires": { "subjectsplus": ">=4.8.4" },
  "scheme": "light",
  "contrast": "normal",
  "tokens": { "--sp-color-primary": "#00563f", "--sp-color-header-bg": "#00563f" },
  "sparse": true,
  "stylesheets": ["css/theme.css"],
  "preview": "images/preview.png"
}
```
- `slug` must equal the folder name (`a-z0-9-`). `version` is `x.y.z`.
- `extends` inherits the tokens (and, for files a theme does not have, the pages) of another theme
  (any depth; every chain starts at `base`).
- `sparse: true` — the theme holds only the files it changes (see above); `tools/theme-pages.php` then reports
  and updates only those. Leave `standalone` out, so base's CSS and JavaScript load first.
- `standalone: true` (full themes) — the theme carries its own `css/` and `js/`: stylesheets and scripts of the
  themes it extends are not loaded. A theme without it adds its `stylesheets` after its parent's.
- `stylesheets` (`css/<name>.css`), `head_scripts` (loaded in `<head>`, e.g. the display-preference
  script) and `scripts` (loaded with `defer`) are paths inside the theme (`js/<name>.js`).
- `preview`: an image in `images/` shown on the theme's card in *Admin → Themes*.
- `scheme`: `light` or `dark`. `contrast`: `high` makes the theme ignore administrator brand colours.
- **Tokens** must be named `--sp-…` and their values must look like colours, lengths, numbers, font
  stacks, shadows or `calc()`. Values containing `url(`, `;`, `{`, `}`, `<`, `>`, `@`, `\` or comments
  are rejected and the theme is not listed (see the web server error log).

The full token list with defaults is in `subjects/themes/base/theme.json` (colours for page, surfaces,
text, links, focus, header, navigation, footer, status colours; type families and size; radius;
shadows; spacing; container width; link decoration).

## Rules
- Prefer styling over rewriting: `css/base.css` has the component classes (`.sp-site-header`,
  `.sp-site-nav`, `.sp-card`, `.pluslet`, `.sp-button`, `.sp-pill`, `#letterhead`, `.sp-calendar` …).
  Every page file you change is one more file to merge after upgrades.
- Escape everything you print (`Html::e()`), keep the `sp_csrf` fields in forms, and keep the
  `SP_THEME_PAGE` guard at the top of every PHP file.
- Keep contrast: text 4.5:1, large text and focus indicators 3:1. On a test site run
  `node tests/a11y/sp-a11y.cjs` (axe-core on every theme's pages, yours included) and
  `node tests/visual/sp-visual.cjs` (screenshots of every theme on desktop and phone, in
  `tests/e2e/results/visual/index.html`); see README.md → Development.
- Respect `prefers-reduced-motion`; never remove focus outlines; don't load fonts or images from other
  servers (privacy, CSP) — put files in your theme folder and reference them relatively.
- Visitors may switch to dark / high contrast: those palettes are in `subjects/themes/base/display.json`
  (4.8.5; before, the Dark Mode and High Contrast themes) and override yours with `:root[data-sp-display=…]`.
  Check your theme in both: the *Display* menu in the page header switches them.

## Layouts (page structure)
A theme can also choose a ready-made **structure** for the pages with a `layout` object, without
editing page files. The structures are in the theme's own copies (`pages/includes/layout/home.php`,
`css/layouts.css`, `js/layouts.js`) and in `control/includes/layout.php` (headers, mega menus).
Leave a part out to keep the standard structure.

```json
"layout": { "header": "logo-bar", "home": "tabs-sidebar", "listing": "sidebar", "guide": "tabs", "footer": "columns" }
```

| Part | Values (first = default) |
|---|---|
| `header` | `standard` · `logo-bar` (brand bar, coloured menu bar with search) · `utility` (quick-link cells, mega menus) · `split` (brand · partner area) · `slim` (off-canvas menu) · `rail` (fixed left column) · `masthead` (centred name, text menu) · `compact` (one row) · `toolbar` (4.8.9: a bar with today's hours, *Ask a librarian*, display and staff sign-in; name with search; menu) |
| `home` | `standard` · `tabs-sidebar` · `tabs-tips` · `browse-experts` · `feature` · `dashboard` · `cards` · `az-index` · `bento` · `search-first` (big search with scopes, shortcuts, subject chips) · `index` (subjects in columns by letter) · `tasks` (“What do you need to do?” cards) · `mosaic` (search, tasks and index together) · `discovery` (4.8.9: search with a *Search in* menu and section tiles with totals, hours tile, guide cards, portals, a help band) |
| `listing` | `standard` · `sidebar` · `tips` · `feature` · `rail` · `facets` (sidebar on the left) · `index` (one column, sticky letters) · `tiles` |
| `guide` | `standard` · `tabs` · `letterhead` · `minimal` · `toc` (tabs as contents + “On this page”) · `cards` · `accordion` · `masonry` |
| `footer` | `standard` · `columns` · `wide` · `split` · `band` · `slim` · `line` · `tiles` |
| `collection` (4.8.5) | `cards` · `tiles` (image-led) · `list` (numbered reading list) · `index` (compact columns) · `facets` (filters and related collections on the left) |

**Shared page structure (4.8.5).** Public pages other than the homepage, a guide and the Databases page are a main
column and a side column: `<div class="sp-listing"><div class="sp-listing__main">…</div><aside
class="sp-listing__aside">…</aside></div>`, boxes made with `sp_card( $title, $html )` and side search boxes with
`sp_side_search( $action, $label )`. The `listing` part arranges them (`facets` puts the side column first,
`index` puts it under the main column). Suggestions as you type: `<input data-sp-suggest="guides|azrecords"
data-sp-suggest-url="…/includes/autocomplete_data.php">` and `sp_suggest_script()`; no jQuery needed.

Unknown parts or values make the manifest invalid (the theme is not listed). `<html>` carries
`data-sp-layout-header|home|listing|guide|footer|collection`, so `theme.css` can refine a structure.

Optional colour tokens used by the structures (each falls back to the header / primary colours, and
visitors who choose dark or high contrast get safe values): `--sp-color-bar-bg` / `-bar-fg` (menu bar),
`--sp-color-band-bg` / `-band-fg` (feature bands, search heroes, the discovery band), `--sp-color-rail-bg` / `-rail-fg`;
the toolbar uses the menu bar colours. Mark a page's own search box with `data-sp-slash` and `/` moves to it (4.8.9).
The accessibility test checks the result on every page.

Homepage data: guide types (`$guide_types`) with their public guides; a guide that has **child guides**
(Admin → guide → *Metadata → Parent guides*, table `subject_subject`) is shown as a group. From 4.8.6
`HomeData::guides( $type )` leaves out guides whose parent has the same type (`guides( $type, true )` lists every
guide), and `sp_home_guide_item()` prints the parent's name as a link plus a separate
`<button data-sp-group-toggle aria-expanded aria-controls>` that `js/layouts.js` uses to show or hide the
`.sp-guide-group__kids` list (keep both if you override the markup). `sp_home_child_chips()`,
`HomeData::parentsOf()` and `HomeData::childrenOf()` serve cards, tiles and guide pages;
“New resources” are records tagged `New_Databases`, otherwise the newest records; experts are active
staff with the `librarian` tag linked to guides. **Quick links** (Institution Settings → Navigation)
fill the utility / split headers and a footer column. Interactive parts follow the ARIA tabs and
disclosure patterns and work without JavaScript (every list is then visible).

Institution themes that should not ship with the core live in `contrib/institution-themes/<slug>/`
(excluded from release archives); install one by copying the folder to `subjects/themes/<slug>/`.

*Admin → Themes → Import* takes settings (JSON) only, never files: a theme with pages is installed by
copying its folder on the server.

## Hooks
To add something to every page without changing page files (analytics, a banner, a chat widget), a
plugin can use `public.head`, `public.after_header`, `public.footer_scripts` and the filter
`public.navigation`; this works with every theme.

## Export / import
*Admin → Themes → Export* saves the active theme name and all appearance, branding, navigation, footer
and homepage settings. Import validates every value with the same rules as the forms.
