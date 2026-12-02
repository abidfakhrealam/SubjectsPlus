# Build 36 — New empty Basic guide box Quill pilot

Set `JGU_QUILL_RECORD_PILOT=1` and `JGU_QUILL_BASIC_PILOT=1` in the staging PHP environment. Quill vendor assets must pass the integrity check in `control/guides/guide.php`.

Only **new, empty** Basic pluslets use the Quill editor. Existing Basic pluslets and historical HTML remain on CKEditor. Dynamic AJAX insertion is handled by a MutationObserver; the bridge retains the textarea for legacy save handlers. If Quill initialization fails, the textarea remains available.

**Not production-validated:** Test adding a Basic box, typing, saving, reopening, editing, cancelling, and deleting in a browser against a staging database. Verify HTML round-trips and permission checks. Existing rich HTML migration, Subject Specialist, and Card editor activation remain future work.
