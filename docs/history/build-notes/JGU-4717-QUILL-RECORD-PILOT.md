# Build 17 — opt-in Quill record-description pilot

## Actual integration
- `control/guides/guide.php` conditionally loads **local** Quill assets and the existing bridge when `JGU_QUILL_RECORD_PILOT=1` and both vendor files exist.
- `assets/js/guides/LinkList.js` uses Quill only for the **new record description** textarea (`id=description`), provided it contains no historical HTML. Saving and resetting that field use Quill; other CKEditor integrations remain unchanged.
- On missing assets, disabled flag, existing HTML, or initialization error, the original CKEditor path is used.

## Enable in a private staging environment
1. Supply independently verified `quill.js` and `quill.snow.css` using `tools/jgu/install-quill-assets.py` (see `JGU-4715-QUILL-PILOT.md`). These files are NOT included in this archive because registry DNS resolution is unavailable.
2. Set `JGU_QUILL_RECORD_PILOT=1` in the PHP web-server environment (not a public query parameter).
3. Open the guide editor, create a NEW database/record entry, type and format its description, save and reopen the record. Compare HTML and behavior with CKEditor. Also verify empty reset, keyboard operation and error fallback.
4. Disable the environment flag immediately if there are discrepancies.

## Scope and limitations
This is a narrow feature-flagged integration, **not a replacement of CKEditor**. Existing rich HTML is not automatically imported. The new HTML is submitted through the existing record-save path; server-side sanitization must be enforced there before production use. No browser test or live database test has been performed. Quill itself is not bundled. Full security and WCAG 2.2 AA verification remain outstanding. Staging only.
