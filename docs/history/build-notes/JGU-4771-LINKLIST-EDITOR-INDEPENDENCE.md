# Build 71 — Independent Link List editor initialization

## Fixed

The `LinkList()` constructor previously called `activateCKEditors()` only when `JGU_LINKLIST_CONTEXT_HTML_SOURCE` was disabled. This inadvertently disabled the **separate record description editor** when context HTML-source mode was enabled.

Build 71 always calls `activateCKEditors()` for the record description. The existing context-specific Quill condition remains gated by `JGU_LINKLIST_CONTEXT_HTML_SOURCE`. Despite the legacy function name, `activateCKEditors()` already chooses among Quill, HTML source, and CKEditor based on independent record settings.

## Staging acceptance

1. Enable `JGU_LINKLIST_CONTEXT_HTML_SOURCE=1` and leave `JGU_LINKLIST_RECORD_HTML_SOURCE=0`. Verify context edits as source and record description initializes the legacy editor.
2. Enable both source flags. Verify both textareas remain editable and their values save independently.
3. Enable context source with `JGU_QUILL_RECORD_PILOT=1`; verify eligible record descriptions mount Quill.
4. Save and reopen records with complex historical HTML and compare stored HTML before/after. Do not promote until the server-side filter is reviewed.

No database migration. CKEditor remains bundled for legacy editing. Static tests are not substitutes for browser/database tests.
