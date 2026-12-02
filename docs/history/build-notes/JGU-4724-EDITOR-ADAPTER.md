# Build 24 — shared editor read adapter

Added `assets/js/jgu/editor-reader.js`, a read-only HTML accessor that prefers a registered Quill bridge instance and otherwise reads CKEditor. Added a Node regression test for both paths, missing instances, and invalid names. `saveSetup.js` uses the accessor when explicitly loaded; existing CKEditor behavior remains the fallback when the adapter is not loaded. This is an incremental integration seam, **not** an activated guide editor migration.

The script is not yet injected into production pages. Quill 2 vendor assets are not bundled. The main guide editor, specialist editor, cards and Link List require live integration, sanitization and save/reopen verification before CKEditor can be removed. No browser or database acceptance tests have been run.
