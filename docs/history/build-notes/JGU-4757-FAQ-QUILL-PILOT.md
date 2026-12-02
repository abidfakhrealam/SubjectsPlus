# Build 57: FAQ Quill opt-in pilot

Enable `JGU_QUILL_FAQ_PILOT=1` only on a staging copy with a backed-up database. When the FAQ WYSIWYG setting is enabled, empty and plain-text answers can use locally bundled Quill assets. Existing HTML or markup-like answers continue to use CKEditor; Quill does not migrate or rewrite them. Asset hashes are checked against the existing integrity manifest before selecting Quill. If initialization fails, the underlying textarea remains available, but it is not an equivalent CKEditor fallback.

Test FAQ create, edit, validation, save, reopen, popup/AJAX navigation, form submission, and rollback in a real browser and staging database. Ensure Quill asset URLs resolve correctly under the configured BaseURL. The feature is intentionally not enabled by default and is not a completed CKEditor replacement. Image uploads and rich HTML compatibility are not claimed for FAQ Quill.
