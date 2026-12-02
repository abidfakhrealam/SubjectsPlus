# Build 58: staff biography Quill pilot

Set `JGU_QUILL_STAFF_BIO_PILOT=1` on staging to enable local Quill for empty and existing plain-text staff biographies when WYSIWYG is enabled. Existing HTML stays with CKEditor. Local Quill assets are SHA-256 verified before mounting. On initialization failure the underlying textarea remains available. This is **not** a full CKEditor replacement.

Also fixes the WYSIWYG-disabled biography textarea's incorrect `answer` field name and `_answer` value; it now posts `bio` with the stored biography, escaped for HTML.

Test creating/editing staff records, changing biographies, form validation, saving and reopening, multiple AJAX navigations, and rollback against a backed-up staging database. The PHP and JavaScript checks are source-level only.
