# Build 37 — Existing plain-text Basic guide pilot

With `JGU_QUILL_RECORD_PILOT=1` and `JGU_QUILL_BASIC_PILOT=1`, eligible existing Basic boxes containing plain text (no `<` character) and newly created empty Basic boxes can mount Quill. The existing textarea content is HTML-escaped when rendered and loaded as plain text into Quill. Existing Basic boxes with HTML markup continue using CKEditor.

**Important:** This is not a migration of historical rich HTML. On an intentional edit, Quill may serialize plain text as HTML paragraphs. Confirm save/reopen behavior on a staging database, including Unicode, ampersands, quotes, multiline text, cancel, and delete. No production browser/database validation has been performed.
