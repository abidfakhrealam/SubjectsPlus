# Build 73: Guide Quill integrity and Link List fallback

- The guide controller publishes each Record, Basic, and Link List Quill pilot flag once, and only when the verified local Quill vendor assets pass the manifest check.
- The Link List PHP pluslet no longer emits an unconditional inline script that could re-enable the pilot after verification fails.
- Link List HTML-source mode explicitly shows its textarea after the shared hide routine, allowing editing even if Quill fails to load.
- CKEditor remains available for legacy paths. This build does not remove its vendor files.

## Staging acceptance

1. With valid assets and `JGU_QUILL_LINKLIST_PILOT=1`, open a new empty Link List and check Quill mounting.
2. Temporarily invalidate a copy of the Quill integrity manifest on staging; verify pilot flags are false and the original context remains editable without data loss.
3. With `JGU_LINKLIST_CONTEXT_HTML_SOURCE=1`, open a historical context, edit, save, reopen, and compare HTML in the database. Test top/bottom placement.
4. Repeat with Record and Basic pilots individually enabled. Check browser console and AJAX save response.

**Not verified:** browser/DB integration and server-side HTML sanitization. Back up data before staging tests.
