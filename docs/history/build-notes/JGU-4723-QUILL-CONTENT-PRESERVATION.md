# Build 23 — Quill content-preservation guard

## Implemented
- The Quill adapter no longer rewrites the hidden source textarea merely because it mounted.
- Historical HTML imported through an explicitly supplied sanitized representation remains unchanged in the original textarea until a user edit or explicit sanitized replacement.
- Quill `text-change` events with `source=user` trigger synchronization; programmatic initialization events do not.
- The form submit listener synchronizes only after an actual user edit.
- `setSanitizedHTML()` remains an explicit destructive replacement and synchronizes immediately.
- Regression tests cover unmodified historical content and the user-edit path.

## Limitations
- The Quill distribution is not bundled; external package hosts were not resolvable in the build environment.
- CKEditor remains the default; Quill record pilot remains feature-flagged.
- Full migration of guide, specialist, card and Link List editing is not complete.
- No live browser, MySQL/MariaDB or WCAG acceptance tests have been run.
- Sanitized Quill HTML must be verified against the original before enabling a new editing surface.
