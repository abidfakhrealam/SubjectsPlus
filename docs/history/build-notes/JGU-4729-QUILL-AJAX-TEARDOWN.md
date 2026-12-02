# Build 29 — Quill AJAX editor teardown

The Quill bridge now exposes `destroyWithin(container)`, releasing registered editors whose backing textareas are inside an AJAX-replaced pluslet. The API exposes the textarea for containment checks and uses a snapshot of instances to avoid mutation during iteration. `saveSetup.js` calls it before replacing pluslet HTML and before legacy CKEditor teardown.

This prevents orphaned Quill listeners/DOM and stale named registrations during pluslet refresh. It does **not** install Quill 2, remove CKEditor, or complete the migration. Requires browser and database integration testing before production.
