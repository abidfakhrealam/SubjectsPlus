# Build 41 — Subject Specialist Quill pilot

On a backed-up staging installation, set `JGU_QUILL_SPECIALIST_PILOT=1`. Local Quill assets must pass the existing integrity check. A truly empty Subject Specialist description receives Quill; existing text or HTML continues to use CKEditor. If Quill fails, the underlying textarea remains available. Disabling the flag rolls back on reload.

The Card Image editor is intentionally **not migrated**: its CKEditor `ImageOnly` toolbar and upload integration need a Quill image-upload implementation and acceptance testing before parity is possible.

Test new specialist content, AJAX reopens, save and reload, existing HTML, keyboard operation, and asset-integrity failure on a staging database. No production approval is implied by static tests.
