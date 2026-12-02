# JGU Build 14 — Quill HTML import security groundwork

## Implemented
- Added `control/includes/jgu-html-sanitizer.php`, a conservative, opt-in HTML allowlist sanitizer for future Quill import flows. Disallows scripts, event handlers, embedded content, arbitrary attributes, and unsafe link protocols. Limits input to 1 MiB.
- Sanitizer requires PHP ext-dom and **fails closed** if missing. The current build environment lacks ext-dom, so full positive-path sanitizer tests could not run here.
- Updated Quill adapter to distinguish explicitly provided empty sanitized HTML from missing sanitization approval.
- Added `tests/jgu/quill-sanitizer-smoke.php`.

## Not yet implemented
- Sanitizer is **not wired to any save or read endpoint**. It is not a substitute for comprehensive HTML sanitization and must be tested with real legacy content before integration.
- Quill is not bundled or activated; CKEditor remains the active editor.
- No live browser, MySQL, or accessibility tests were run.
- Staging only, not production ready.
