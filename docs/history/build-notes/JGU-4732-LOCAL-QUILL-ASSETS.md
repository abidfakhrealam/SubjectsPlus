# Build 32 — bundled local Quill 2 browser assets

User supplied `quill.zip` with `quill.js`, `quill.snow.css`, `quill.core.js`, and `quill.core.css`. This build installs only the required Snow theme files under `assets/vendor/quill/` and generates `integrity.json` containing SHA-256 checksums. The PHP admin guide page checks both digests before enabling the opt-in new-record-description Quill pilot.

## Staging activation

1. Back up the database and application; deploy Build 32 to a separate staging instance.
2. Run `python3 tools/jgu/check-quill-assets.py` in the deployed root.
3. Set `JGU_QUILL_RECORD_PILOT=1` in the PHP server environment, then reload PHP workers.
4. Create a new record and verify editor, save, reopen, empty content, links, XSS filtering, and accessibility. Existing rich HTML stays in CKEditor by design.
5. Unset `JGU_QUILL_RECORD_PILOT` to roll back to CKEditor.

**Limitations:** The supplied archive's publisher provenance and exact version cannot be independently authenticated from filenames alone. The editor is only active for new record descriptions when the flag is set; other CKEditor instances remain. No live browser or database validation was performed. Do not deploy to production without validation.
