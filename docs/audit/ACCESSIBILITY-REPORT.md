# Accessibility report — SubjectsPlus 4.8.0

Target: WCAG 2.2 level AA, all five themes, public site and staff area.

**Status: automated acceptance passed; manual screen-reader acceptance NOT VERIFIED.** Automated tools
find roughly a third to a half of WCAG issues. Do not claim conformance until the manual procedures
below have been carried out and recorded.

## Automated results (verified)
| Test | Scope | Result |
|---|---|---|
| axe-core 4.11 (tags wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa) | 5 themes × 17 public page types × 3 viewports (1280, 820, 390 px) + 5 × 26 staff pages (incl. the guide builder, its version history page, guide statistics, Manage Files, the link checker, and the FAQ, record, TalkBack, video and biography editing screens with the rich-text editor) = **385 scans**; plus the guide builder with a box open for editing (light and dark) the version comparison view, the *Move box* dialog (light and dark), the open staff mega menu and the Workspace with a page background | **0 violations** (tests fail on any violation; JSON per theme in `evidence/axe/`) |
| Theme token contrast (PHPUnit) | 25 text/background, link, focus and UI pairs per theme | All ≥ 4.5:1 (text) / ≥ 3:1 (focus, non-text); high-contrast theme ≥ 7:1 (AAA) for text, links, header, footer |
| Custom brand colours | Pale colours chosen by an administrator | Text on brand colour picks black/white automatically; link colour darkened until ≥ 4.5:1 (unit test) |
| Keyboard (Playwright) | Skip link first and moves focus to `main`; visible focus outline; mobile menu is a disclosure (`aria-expanded`, Enter opens, Escape closes and returns focus); first invalid field focused after a failed save | pass |
| Structure (Playwright, every page/theme/viewport) | exactly one `h1`; `header`, `nav`, `main`, `footer` landmarks; no horizontal scrolling at 390 px (reflow, 1.4.10) | pass |
| Preferences | `prefers-reduced-motion` honoured; `prefers-color-scheme: dark` honoured when the visitor has not chosen; visitor display choice (standard/dark/high contrast) persists | pass |
| Print | site chrome hidden, content printed | pass |
| Guide builder (Playwright, `tests/e2e/guide-builder.spec.js`) | tabs are real tabs (role on the links, arrow keys / Home / End, `aria-selected`); *Add a tab*, *Collapse/Expand all boxes* (`aria-expanded`) and *Settings of the selected tab* are buttons next to the tab list; box edit / delete and section move / delete are named buttons usable with Enter and Space; box title and title-bar style fields labelled; drop zones, box settings and metadata readable in every theme; adding a section still goes to the selected tab; saving keeps everything | pass |
| Rich-text editor (Playwright) | every toolbar button and picker named, `role=toolbar`; editable area has `role=textbox`, a label and a hint; link/image/file dialogs are modal `<dialog>`s with labelled fields and error messages in `role=alert`; Tab leaves the editor outside lists (no keyboard trap, 2.1.2); images require a text alternative or an explicit "decorative" choice | pass |

Fixed during the audit (baseline failures): unlabelled select, images without alt, icon-only links
without names, link text colour 2.47:1 in the admin menu, hard-coded colours invisible in dark mode,
small target sizes on A–Z links in the staff area, the 404 page that rendered empty. See SP-DEF-011.

## Not covered by the automated suite
- Screen-reader use of the rich-text editor (toolbar names, dialogs, the editable area's role and
  label and keyboard exit are tested automatically: `tests/e2e/editors.spec.js`, `editor-roundtrip.spec.js`).
- Guide builder: boxes are moved with the *Move box* dialog and added from the drawer with the keyboard
  and sections and tabs are reordered with buttons (`tests/e2e/guide-move.spec.js`, incl. axe with the
  dialogs open in light and dark). No part of the guide builder needs drag-and-drop any more.
- Legacy pages not in the list (e.g. workflow, statistics charts, LibGuides import).
- Text resize to 200 % and 400 % zoom beyond the 390 px reflow check; Windows High Contrast / forced colours.
- Content authored by staff (alt text, headings, link text in guide boxes) — the guide editor's
  "Check" feature reports these per guide.

## Manual test procedures (to be performed and recorded before claiming conformance)
Use one guide page, the A–Z list, the events page, the search results, the staff profile, the
TalkBack form, the sign-in page, and in the staff area Institution Settings, Themes and Events.

**NVDA 2024+ with Firefox and Chrome (Windows)**
1. `H` / `1`–`3`: headings are announced in order, one level-1 heading per page.
2. `D` (landmarks): banner, navigation "Main", main, content info.
3. `Tab` from page load: first stop "Skip to main content"; Enter moves to the page title.
4. Forms mode on Search, TalkBack and Institution Settings: every field announces its label; submit
   with an invalid value: the error is announced and focus is on the field.
5. Display selector: changing it is announced; content stays readable.
6. Events calendar: table navigation (`Ctrl+Alt+arrows`) announces day headers.

**VoiceOver (macOS Safari, iOS Safari)**
1. Rotor → Headings, Landmarks, Links, Form Controls: names are meaningful (no "link", "button" only).
2. iOS at 390 px: the Menu button announces "collapsed/expanded"; swipe order follows the visual order.
3. Pinch-zoom 200 %: no content lost; text spacing override bookmarklet (1.4.12) does not clip text.

**TalkBack (Android Chrome)**
1. Explore by touch on the header: brand link, search, display selector, Menu button.
2. Swipe through an event detail page: date/time, place, Register and Add to calendar buttons.
3. Double-tap the Menu button, navigate the list, close it again.

Record for each: assistive technology + version, browser + version, page, result, issue link.
