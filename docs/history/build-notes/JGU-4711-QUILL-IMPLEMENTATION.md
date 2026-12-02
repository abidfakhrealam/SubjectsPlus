# Build 11: Quill migration safety increment

## Implemented
- Hardened the opt-in Quill bridge: refuses silent import of historical HTML, accepts only explicitly pre-sanitized HTML for import, synchronizes changes with the existing textarea, restores the textarea on destroy, and cleans up after initialization errors.
- Added `tools/jgu/editor-integration-inventory.py` to identify existing CKEditor API integration points without modifying source.
- Added automated adapter tests with a mock Quill constructor.

## Limitations
- Quill library is **not bundled**: package registry is unreachable from this environment. Do not load it from an unpinned CDN in production.
- CKEditor is still active. No editor UI has been switched. CKEditor-dependent dialogs, drag/drop, pluslets, link lists and saved HTML are not yet migrated.
- The `sanitizedHTML` option is a **trust contract**, not a sanitizer. The server must sanitize and validate the content before passing it. Quill output also needs server-side sanitization on save.
- No browser, database, or WCAG verification performed. This is a staging-only migration preparation build.

## Next steps
1. Supply a locally vendored, version-pinned Quill 2 distribution (JS, CSS, license), or enable package registry access.
2. Implement and test server-side HTML allowlist sanitization and representative historical-content round trips.
3. Replace all CKEditor-specific guide and Link List APIs and test with a staging database.
4. Run Playwright and axe-core against the running application, plus manual keyboard/screen-reader review.
