# JGU Build 79 — Link List active CKEditor to HTML-source transition

## Change
When `JGU_LINKLIST_RECORD_HTML_SOURCE=1`, the Record description source textarea takes precedence even if a live CKEditor instance was retained across an AJAX update. Before exposing the source textarea, the instance is synchronized using `updateElement()` and destroyed. If either operation fails, source activation stops to avoid displaying potentially stale HTML. When source mode is off, existing CKEditor instances are reused and not duplicated. The Quill eligibility and legacy fallback logic remain unchanged.

## Staging acceptance
1. Back up the database and enable `JGU_LINKLIST_RECORD_HTML_SOURCE=1`.
2. Open a Link List, edit a Record description in CKEditor, then transition to source mode in the same browser lifecycle. Confirm unsaved edits are present in source.
3. Save, reopen and compare HTML; repeat with historical links, images and formatted text.
4. Simulate an exception from `updateElement()` and confirm source is not exposed with stale content.
5. Disable source mode and confirm legacy CKEditor and opt-in Quill still initialize correctly.

No schema migration. CKEditor is not removed. Static tests are not a substitute for browser/database testing.
