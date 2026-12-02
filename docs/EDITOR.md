# The rich-text editor (Quill 2)

From 4.8.0 every rich-text field in SubjectsPlus uses one editor, built on the bundled
[Quill](https://quilljs.com) 2.0.3 (`assets/vendor/quill`, BSD-3-Clause, SHA-256 checked before
use). CKEditor 4 has been removed.

| Where | Field | Toolbar |
|---|---|---|
| Guides | Editable Box (Basic) | full: headings, bold/italic/underline/strike, lists, alignment, quotation, link, image, file, clear formatting |
| Guides | Card Image | image |
| Guides | Link List context, record description in the Link List form | text / basic |
| Guides | Subject Specialist description | text: bold, italic, lists, link |
| Records | description, internal notes, display note (first location) | basic: bold, italic, underline, lists, link, file |
| FAQs, TalkBack | answer | full |
| Videos | description | basic |
| Staff | biography (user form and "set biography") | basic |

`$wysiwyg_desc = 0` in config.php still switches the record, FAQ, video, TalkBack and biography
fields to plain HTML text areas.

## For staff

- **Visual / HTML.** Each editor has a *Visual* and an *HTML* button. HTML mode shows the stored HTML
  and lets you change it directly. Who may use HTML mode is set by the administrator.
- **Content the visual editor cannot keep opens in HTML mode** with a note saying why, for example
  tables, embedded video (`<iframe>`), inline styles such as colours or font sizes, custom classes,
  `<hr>`, named anchors or comments. Nothing is removed. You can edit it as HTML, or press *Visual*:
  you are then told what would be removed and must confirm.
- **Images** need a text alternative, or must be marked decorative. Upload JPEG, PNG, GIF or WebP
  (up to 5 MB), or give the address of an image. Select an image and press the image button to change
  its text alternative. Dropping or pasting an image file opens the same dialog.
- **Files** (PDF, Word, … – the types in `$upload_whitelist`) are uploaded with the file button and
  inserted as a link. Uploads go to your folder `assets/users/_<name>/`, which the guide file manager
  shows. An existing file is never replaced: a second `list.pdf` becomes `list-2.pdf`.
- **Links** can point to `https://`, `mailto:`, `tel:` or a page of this site (`/subjects/faq.php`,
  `#section`). They open in a new tab only if you tick *Open in a new tab*.
- **Keyboard.** Tab indents list items; anywhere else Tab moves to the next field (Shift+Tab back).
  Ctrl/⌘+B, I, U for bold, italic and underline; Ctrl/⌘+K for a link. Toolbar buttons have names
  for screen readers and the link/image/file dialogs are standard modal dialogs.

## For administrators

*Admin → Institution Settings → Editing → Who may use the editor's HTML mode:*

| Setting | Effect |
|---|---|
| Everyone who can edit the content (default) | Same as before 4.8: anyone who may edit the content may write HTML. |
| Administrators only | Others use the visual editor. Content that only HTML mode can keep is shown to them **read-only** and saved unchanged. |
| Nobody | Visual editor only, also for administrators. |

HTML mode accepts any markup, including scripts, exactly as CKEditor's *Source* button did. Content
written in the visual editor contains only the editor's own safe markup. Restrict HTML mode if staff
accounts are not fully trusted.

**Before or after upgrading**, see how much existing content will open in HTML mode, and why:

```
php tools/editor-content-report.php          # summary per field
php tools/editor-content-report.php --list   # every item with its reasons
php tools/editor-content-report.php --json
```

The report only reads the database.

### What changes when old content is edited in the visual editor
Content that opens in the visual editor is already in a form the editor keeps. When it is edited and
saved, it is written in the editor's normalised form:

- Lines separated by `<br>` become separate paragraphs (`<p>`). This was CKEditor's "Enter = `<br>`" mode.
- `<b>`, `<i>`, `<strike>` and `<div>` become `<strong>`, `<em>`, `<s>` and `<p>`.
- Image sizes written as `style="width: …px"` become `width`/`height` attributes.
- A single non-breaking space between words becomes an ordinary space. Runs of spaces and lines that
  contain only spaces are kept (as `&nbsp;` and empty paragraphs).
- The old editor's token chips (`<span class="subsplus_…">`) are unwrapped. The `{{dab},…}`, `{{faq},…}`
  and similar tokens inside them are plain text and keep working.

Nothing is rewritten until somebody edits the field, so opening and saving a page without touching
an editor stores the original HTML.

## Upload endpoint

`control/editor-upload.php` replaces `ckeditor/php/uploader.php`:

- POST only; a signed-in staff session; same-origin request and the session's CSRF token.
- Images: the content is checked (finfo and `getimagesize`), not the name. JPEG/PNG/GIF/WebP only,
  5 MB, at most 10,000 px a side.
- Files: the extension must be in `$upload_whitelist`. Web-page, script and SVG types are always
  refused, as are files whose content does not match an image name. 20 MB at most.
- Cleaned file names, no overwriting, logged (`editor upload`), JSON answers.
- `assets/users/` never runs code (`.htaccess` / Nginx rules). Uploaded `.txt` files can be downloaded:
  the site-wide rule that hides `*.txt` files makes an exception for this folder.

## For developers

- **Server:** `SubjectsPlus\Core\Editor::render( $name, $html, $profile, array( 'id' => …, 'label' => …, 'height' => … ) )`
  returns the field, and the CSS/JS the first time it is called on a page. It returns no assets
  for AJAX requests, because the host page already has them. Use `Editor::assets()` in pages that add
  editors later. Profiles: `full`, `basic`, `text`, `image`.
- **Client:** `assets/js/editor/sp-editor.js` mounts every `textarea.sp-editor`, including ones
  inserted later, and releases editors whose textarea is removed. The textarea is always the
  field's value, so ordinary form posts and `$('#id').val()` work. API: `SPEditor.get(id)`,
  `.getHTML(id)`, `.setHTML(id, html)`, `.clear(id)`, `.destroyWithin(element)`,
  `.unsupported(html)`. `SPEditorReader` is kept for the guide scripts.
- **Content rule:** `Editor::unsupported()` (PHP) and `SPEditor.unsupported()` (JS) must agree.
  Both are tested against `tests/fixtures/editor-html.json`, and every "safe" fixture goes through
  the real editor in `tests/e2e/editor-roundtrip.spec.js`, which compares what a reader sees before
  and after. Add a fixture when you widen the rule.
- **Tests:** `tests/unit/EditorTest.php`; `tests/e2e/editor-roundtrip.spec.js` (no server needed);
  `tests/e2e/editors.spec.js` (save → reopen → publish on every editing screen, uploads, new boxes of
  each type); upload checks in `tests/security/http_security_test.py` (`SEC-EDITOR`).
- **Updating Quill:** `python3 tools/editor/install-quill-assets.py` / `check-quill-assets.py` keep
  `assets/vendor/quill/integrity.json` in step. If the files do not match the manifest, the editors
  fall back to HTML text areas and an error is logged.

## Removed in 4.8.0
`ckeditor/` (CKEditor 4.22.1 and the `subsplus_*` plugins), `$CKBasePath` / `$CKPath` (can be deleted
from config.php; they are ignored), `control/includes/quill_image_upload.php`, the per-field Quill
pilot scripts and their `SP_QUILL_*` / `JGU_QUILL_*`, `*_HTML_SOURCE` and `SP_QUILL_IMAGE_UPLOAD_PILOT`
flags (they no longer have any effect), and the 4.7.2-jgu migration tools under `tools/editor/` except
the Quill asset installer and checker. The CKEditor drag-a-box-into-the-editor dialogs were not used by
any toolbar and are gone. Boxes are added with the box drawer as before.
