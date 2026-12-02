# Build 69: Record HTML-source mode

Set `JGU_RECORD_HTML_SOURCE=1` in the PHP runtime environment to enable source textareas for Record description, internal notes, and resource display notes (where the user is authorized to edit them). This is independent of the existing Quill pilot. Disable the flag to revert to the existing editor.

The textareas use the original form field names and escape HTML for safe editing. Existing save-side `scrubData(..., "richtext")` remains in place; it may normalize or remove markup. Thus **byte-for-byte database preservation is not guaranteed** and must be verified against a staging database. Existing PHP CKEditor code and files are retained for rollback.

## Staging acceptance

1. Back up the database and enable the flag for a staging PHP process.
2. Open a Record with nested markup, links, images, ampersands, and quotes in description and notes.
3. Verify original markup appears as source, and that save/reopen works without a CKEditor instance.
4. Compare saved values with originals, including the `scrubData` transformation.
5. Test display notes for multiple locations, permissions, blank values, and switching between locations.
6. Disable the flag and confirm legacy editor rollback.

Not production-certified: browser/database integration and sanitization review remain outstanding.
