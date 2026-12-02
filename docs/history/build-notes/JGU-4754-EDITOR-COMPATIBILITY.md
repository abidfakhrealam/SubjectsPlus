# Build 54: editor compatibility preflight

Run `python3 tools/jgu/quill-compatibility-preflight.py` and every `tests/jgu/*.test.js`. Static checks confirm the existing compatibility safeguards remain in place. These checks cannot establish round-trip equivalence for arbitrary CKEditor HTML, including tables, embedded media, custom widgets and inline styles. Retain CKEditor fallback until real browser/database round-trip tests are successful.

Acceptance scenarios: create and edit new/plain and historical rich-text guide records; test lists, links, headings, images and alt text; inspect saved database HTML before/after a no-op edit; test repeated AJAX opening/closing; verify no XSS; compare legacy tables, embeds and custom classes before/after. Test both staff and nonstaff permissions.
