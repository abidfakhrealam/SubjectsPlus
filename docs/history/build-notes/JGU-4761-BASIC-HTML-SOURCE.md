# Build 61 - Lossless Basic pluslet HTML source editor

## Actual implementation

When `JGU_BASIC_HTML_SOURCE_EDITOR=1`, Basic pluslets that are **not** eligible for Quill now render an escaped HTML-source textarea rather than instantiating CKEditor. This avoids lossy Quill import of historical tables, embeds and custom markup. The existing AJAX save path now reads either a Quill candidate textarea or the HTML-source textarea when no rich editor instance is present. The original content remains unchanged unless the user edits it.

This feature is opt-in and defaults off. Source editing requires HTML proficiency and retains the application's existing server-side content-security requirements; it is not an HTML sanitizer. Back up the database before testing. Verify creation, editing, save, reopen, and rendering for representative legacy Basic pluslets, including complex HTML.

## Remaining CKEditor dependencies

This is **not** a full CKEditor replacement. Card, Subject Specialist, Link List, Record, FAQ, Staff, Video, TalkBack, and their dynamic editors retain legacy paths. Quill cannot represent all historical HTML losslessly. Replacing CKEditor everywhere requires either an audited source-mode fallback or a tested conversion for each editor, plus browser/database acceptance tests. Do not remove the CKEditor directory.
