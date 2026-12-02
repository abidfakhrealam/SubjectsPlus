# Build 28 — Record editor lifecycle and migration inventory

- The dynamic Link List record-description editor now destroys a previous Quill pilot instance before remounting, preventing duplicate editor registrations and detached DOM editors.
- Existing CKEditor instances are not replaced in place without teardown.
- Missing editor engines produce a clear console error instead of an uncaught `CKEDITOR` reference error.
- `docs/JGU-QUILL-MIGRATION-INVENTORY.json` enumerates CKEditor API references in PHP/JS application source to guide remaining migration work.
- **Quill 2 is not bundled**; CKEditor remains the default. Existing rich HTML requires a reviewed sanitization/import path. No live browser or database tests have been performed.
