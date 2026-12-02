# Build 77 — Subject Specialist editor precedence and lazy CKEditor fallback

The Subject Specialist pluslet now renders an HTML-source textarea when `JGU_SPECIALIST_HTML_SOURCE=1`, regardless of whether the Quill specialist pilot is enabled. The HTML is escaped for safe embedding inside the textarea and decoded by the browser on form submission. With source mode off, the empty-description Quill pilot remains eligible; all other descriptions continue to use the existing CKEditor fallback. The CKEditor PHP wrapper is not included for source or Quill branches.

## Staging acceptance

1. Back up the application and database. Enable `JGU_SPECIALIST_HTML_SOURCE=1` and `JGU_QUILL_SPECIALIST_PILOT=1` simultaneously; confirm the source textarea appears for both empty and existing specialist descriptions.
2. Open, edit, save, and reopen content containing HTML links, tables, entities, and images; compare the database values before and after an unchanged save.
3. Disable source mode and confirm empty descriptions use the Quill pilot and populated descriptions use legacy CKEditor.
4. Confirm Guide pluslet AJAX updates, multiple pluslets, and rollback behavior.

No database schema changes. Staging only; browser/DB integration testing and server-side sanitizer review remain outstanding. CKEditor is still bundled.
