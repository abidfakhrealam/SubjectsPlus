# Build 74: Explicit Link List Record HTML-source precedence

When `JGU_LINKLIST_RECORD_HTML_SOURCE=1`, the Link List Record description must remain an editable source textarea even if `JGU_QUILL_RECORD_PILOT=1` and the description contains only plain text. Previously the Quill branch ran first and could mount despite the explicit source preference. This release reverses the decision order; it does not change the persistence endpoint, sanitize content, or remove CKEditor.

## Staging acceptance

1. Enable both flags, open an existing Record description with plain text, and confirm an HTML-source textarea is shown rather than Quill.
2. Edit, save and reopen; compare the stored content with the original and intended edit.
3. Repeat with HTML including image, links and custom attributes; verify no unintended normalization and inspect server-side filtering.
4. Disable source mode, keep Quill enabled and verify the eligible plain-text pilot still mounts.
5. Disable both and confirm the CKEditor legacy path still functions.

**Release gate:** browser/DB save/reopen and XSS/security review are required before production use.
