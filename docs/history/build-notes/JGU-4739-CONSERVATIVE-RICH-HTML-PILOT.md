# Build 39: opt-in conservative rich-HTML Basic pilot

Set `JGU_QUILL_RECORD_PILOT=1`, `JGU_QUILL_BASIC_PILOT=1` and `JGU_QUILL_BASIC_RICH_PILOT=1` **on staging only**.

Existing Basic boxes are eligible for Quill only when their HTML is strictly limited to balanced, attribute-free `p`, `br`, `strong`, `em`, `u`, `ul`, `ol`, `li`, `blockquote`, `h2`, `h3` elements. Other markup (including links, tables, images, inline styles, classes, comments and scripts) remains in CKEditor. No HTML is modified in the database as part of enabling the pilot. The bridge preserves original textarea content until user editing. Disable `JGU_QUILL_BASIC_RICH_PILOT` for immediate fallback on next page load.

**Caution:** This eligibility gate is not a general HTML sanitizer. It must not be reused to accept untrusted HTML or as a security boundary. Quill may normalize even eligible markup when edited. Test each content type on a staging database with backup, including save/reopen, cancel, Unicode, lists, headings, empty paragraphs, and rollback. Browser/database acceptance tests have not been performed here.
