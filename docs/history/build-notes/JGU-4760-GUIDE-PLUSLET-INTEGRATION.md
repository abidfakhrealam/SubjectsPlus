# Build 60 - Guide and pluslet editor migration hardening

This release fixes three actual integration defects in the Guide editing path:

1. The Guide page now checks for **Basic** and **Link List** pilot flags when deciding whether to load locally verified Quill assets. Previously, enabling those flags alone could leave their editor without Quill assets.
2. The global `JGU_QUILL_RECORD_PILOT` browser flag now reflects its own server environment variable, rather than being silently set to true whenever any unrelated guide Quill pilot is enabled. This prevents accidental activation of the record-description pilot.
3. Basic pluslet save logic reads the original textarea if the Quill candidate has not mounted, rather than serializing the pluslet's surrounding HTML. Existing mounted Quill and CKEditor instances retain their editor-reader save path.
4. Legacy CKEditor drag/drop dialogs are guarded against missing instances after AJAX transitions.

## Remaining migration work

**CKEditor has not been fully removed.** Historical rich HTML, Card, Link List and Subject Specialist legacy flows still have CKEditor dependencies. The Quill document model does not guarantee a lossless round trip for arbitrary historical HTML, tables, custom widgets or embeds. Do not delete the `ckeditor/` directory or switch off CKEditor globally until the corresponding workflows have verified import, editing, saving and reopening in a real browser and staging database.

## Staging checks

Set flags separately as appropriate (`JGU_QUILL_RECORD_PILOT`, `JGU_QUILL_BASIC_PILOT`, `JGU_QUILL_LINKLIST_PILOT`). Confirm locally verified Quill assets load, edit and save Basic pluslets, create and reopen Link Lists, and check no unexpected record editor activation. Check both AJAX and full-page reload paths. Back up the database first. Disable flags to roll back.
