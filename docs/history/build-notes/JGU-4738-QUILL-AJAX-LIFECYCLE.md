# Build 38 — Quill AJAX lifecycle hardening

This staging milestone fixes a risk during AJAX replacement of Basic guide content: when the old textarea is removed without explicit teardown, its Quill instance can retain the textarea ID and prevent mounting the replacement. `JGUQuillBridge.pruneDetached()` destroys only instances whose textarea is disconnected from the DOM. The Basic pilot invokes pruning before scanning and during mutation handling. Existing rich HTML still uses CKEditor; this is **not** a verified rich-HTML migration.

## Staging acceptance checklist

1. Create a new Basic box, type text, save, reopen and confirm content persists.
2. Edit an existing plain-text Basic box, save, reopen and verify Unicode, ampersands, quotes and line breaks.
3. Replace a Basic box via AJAX repeatedly and verify no duplicate-editor errors or lost content.
4. Cancel editing and confirm original content remains unchanged.
5. Open existing Basic boxes with lists, links, tables and images; verify they remain in CKEditor.
6. Disable `JGU_QUILL_BASIC_PILOT` to roll back Basic editing to CKEditor.

These are manual tests, **not** claimed as executed. Do not enable production until they pass against a staging database and browser.
