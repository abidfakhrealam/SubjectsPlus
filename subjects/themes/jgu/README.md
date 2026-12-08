# JGU theme

The Global Library look of O.P. Jindal Global University (libguides.jgu.edu.in), on the SubjectsPlus 4.8 theme
system. It replaces the SubjectsPlus 4.6 `jgu` theme (`header_jgu.php`, `footer_jgu.php`, `site-header.php`,
`site-footer.php` and the edited `assets/css/public/sp-lux-default.css`).

| File | What it is |
|---|---|
| `theme.json` | Colours, Open Sans and the page structures: `logo-bar` header, `tabs-sidebar` homepage, `sidebar` listings, `tabs` guides, `columns` footer |
| `css/theme.css` | The JGU details: orange rule, teal menu, guide-type buttons, olive guide cards with a count badge, crimson *New resources* box, teal footer |
| `images/jgu-logo.webp` | The Global Library logo (shown through the logo setting, not hard-coded) |
| `images/preview.png` | Picture shown in *Admin → Themes* |
| `settings/jgu-settings.json` | Logo, menu, footer links and quick links, for *Admin → Themes → Import* |

## Switching it on

1. *Admin → Themes*: preview **JGU**, then use it.
2. *Admin → Themes → Export, import and restore*: import `settings/jgu-settings.json`. This sets the logo,
   the menu (Home, A-Z List of Databases, FAQs, The Global Library), the footer links and the quick links
   (Library, Catalogue, PURE, Preserve), and hides "Powered by SubjectsPlus".
   The logo address in the file is `/subjects/themes/jgu/images/jgu-logo.webp`, which works when SubjectsPlus is at
   the root of the site. If it is in a folder (for example `/sp/`), change the address in *Institution Settings →
   Branding* after importing.
3. *Institution Settings*: institution name *O.P. Jindal Global University*, library name *Global Library*, the
   address, contact email and website. The footer's *Contact* column and the copyright line use them.

## Where the old pieces went

| SubjectsPlus 4.6 `jgu` | Now |
|---|---|
| Logo in `site-header.php` | `brand.logo_url` setting (imported) |
| Menu in `site-header.php` | `nav.items` setting (imported); edit in *Institution Settings → Navigation* |
| Footer address and links in `site-footer.php` | Institution Settings (address) and `nav.footer_links` / `nav.quick_links` (imported) |
| Guide-type buttons from `$guide_types` | The guide types in use, with a count on each button |
| Parent guides with a ⊕ and a count | Each guide is a card; a parent shows "N guides" and opens its child guides. Its name now opens the parent guide, and guides without children are listed too |
| *New Resources* (5 titles) | *New resources* box (links to the databases) and *Newest guides* |
| Colours in `sp-lux-default.css` | `theme.json` tokens and `css/theme.css`; the core stylesheet is no longer edited |
| Google Fonts / CDN Bootstrap and jQuery UI | Open Sans from `assets/fonts/open-sans/`; nothing loaded from other servers |

Changes of your own: copy this folder to a new name (for example `jgu-local`), set `"slug"` and `"name"` in its
`theme.json`, and edit there, so an upgrade does not overwrite them. See docs/THEME-DEVELOPER-GUIDE.md.
