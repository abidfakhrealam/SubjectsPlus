# Build 70: Link List context HTML-source migration

Enable `JGU_LINKLIST_CONTEXT_HTML_SOURCE=1` in the PHP runtime for the Guide editor. This bypasses CKEditor construction for the Link List context field and initializes its native textarea from existing top/bottom context markup. It disables the Quill context pilot for this field while enabled, but does not affect the separate Record description editor.

The original context save path remains `JGUEditorReader.getHTML('link-list-textarea')`. No database schema changes are needed. Existing server-side rich-text filtering may normalize HTML; byte-for-byte database preservation has **not** been verified.

## Staging acceptance

1. Back up the database and enable the flag in staging.
2. Open Link Lists with top and bottom context containing nested HTML, links, and images. Verify source textarea and selected placement.
3. Save, reopen, and compare original versus saved HTML and placement.
4. Test empty context and Quill flags both enabled; source mode must win.
5. Disable the flag and verify CKEditor fallback.

Do not deploy to production before browser/database tests and sanitization review. CKEditor remains bundled for other workflows.
