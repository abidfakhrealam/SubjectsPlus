# Build 68: Staff and StaffBrief HTML-source editing

Optional environment flags:

- `JGU_STAFF_BIO_HTML_SOURCE=1`: Staff biography source textarea for non-Quill content. Existing eligible plain-text Quill pilot takes precedence.
- `JGU_STAFF_BRIEF_HTML_SOURCE=1`: StaffBrief biography source textarea.

The original HTML is HTML-escaped for safe textarea display, and the field name `bio` is preserved. No automatic conversion of historical HTML to Quill occurs. StaffBrief non-WYSIWYG mode also now uses `bio` rather than the unrelated `answer` field.

## Manual staging acceptance

1. Back up the database. Test both flags independently.
2. Open a biography containing links, lists, images and custom HTML; verify the exact source is visible.
3. Save without edits and compare database bytes before/after. Repeat after an intentional edit.
4. Reopen and confirm rendering, permission checks, and server-side HTML sanitization.
5. Confirm the existing plain-text Staff Quill pilot still works.

Not production-certified: browser/database round-trip and security review remain outstanding.
