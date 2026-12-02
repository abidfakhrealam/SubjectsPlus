# SubjectsPlus 4.7.2-jgu.10: Quill migration groundwork

## Scope and release status
This build includes a **non-activated** Quill integration bridge only. CKEditor remains the active editor; no claim of complete replacement is made. No database changes were made.

## Why Quill cannot be switched on safely yet
- CKEditor API references occur in `assets/js/guides/LinkList.js`, `drag.js`, and `saveSetup.js`.
- Guide pluslets rely on CKEditor-specific dialogs, drag/drop and instance identifiers.
- Existing HTML must be sanitized on the server and round-trip tested before Quill imports it. Quill Delta is not interchangeable with stored HTML.
- Quill's current JS/CSS distribution must be vetted and bundled locally with version/license/integrity metadata. The distribution is not included in this build.
- Images, tables, embedded media, custom pluslets, links, copy/paste, undo, keyboard support, and save/reopen must be validated.

## Added file
`assets/js/jgu/quill-bridge.js` exposes `JGUQuillBridge.mount(textarea, QuillConstructor)` for isolated integration tests; it is not referenced by production pages. It deliberately does not import existing HTML automatically, to avoid silently losing formatting or importing unsafe markup. It synchronizes edits back to a hidden textarea for form compatibility.

## Release gates
1. Vendor a reviewed Quill distribution locally and pin its version.
2. Build an allowlisted HTML sanitizer and test historical guide content.
3. Replace every CKEditor-specific call and dialog with supported Quill extensions or redesigned UI.
4. Test HTML import/export with real sanitized fixtures; verify no content loss.
5. Run guide, link list, specialist, card, upload, accessibility and browser regression suites.
6. Enable only after staging approval; retain backup and rollback procedure.

**Do not deploy this build as a CKEditor replacement.**
