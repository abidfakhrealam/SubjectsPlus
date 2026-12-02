# Build 78 — Link List context Quill failure fallback

The Link List constructor hides the context textarea container during setup. If an opt-in Quill context pilot fails to mount, merely showing the textarea does not expose it because its parent remains hidden. This build reveals the parent and textarea after mount exceptions. It also exposes the original context textarea when the pilot is requested but the Quill vendor or bridge is unavailable and no CKEditor instance is active. Explicit HTML-source mode and legacy CKEditor fallback remain unchanged.

## Staging acceptance

1. Back up application and database; enable `JGU_QUILL_LINKLIST_PILOT=1` without enabling context HTML-source mode.
2. Simulate a Quill mount exception and verify the context textarea and its parent are visible and editable.
3. Simulate missing Quill vendor/bridge and verify the original textarea is visible and editable.
4. Confirm a normal Quill mount and a legacy CKEditor instance do not create duplicate editors.
5. Save and reopen descriptions with historical HTML and verify database values and sanitizer output.

No schema changes. Staging only; browser and database integration verification is outstanding.
