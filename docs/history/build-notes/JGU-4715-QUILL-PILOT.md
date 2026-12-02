# Build 15 — Offline Quill 2 pilot and verified vendor installer

## Delivered
- `tests/jgu/quill-pilot.html`: isolated, accessible-label pilot to exercise a locally supplied Quill 2 distribution, textarea synchronization and HTML inspection. Does not save to the database and is not wired into SubjectsPlus guide editing.
- `tools/jgu/install-quill-assets.py`: offline installer requiring independent SHA-256 hashes for both `quill.js` and `quill.snow.css`; refuses missing/mismatched files.
- `assets/vendor/quill/README.md`: explains that upstream assets are not bundled.

## Install vendor files
1. Obtain the pinned Quill 2 browser build from the official Quill release/package; verify its origin and version. For the distribution layout see https://quilljs.com/docs/quickstart and https://github.com/slab/quill .
2. Calculate SHA-256 for `quill.js` and `quill.snow.css` independently.
3. Run `python3 tools/jgu/install-quill-assets.py --js /path/quill.js --css /path/quill.snow.css --js-sha256 HEX --css-sha256 HEX`.
4. Open `tests/jgu/quill-pilot.html` from a web server serving the SubjectsPlus directory. Test typing, keyboard navigation, toolbar, generated HTML and textarea synchronization.

## Limitations and blockers
- Network/DNS resolution prevented downloading Quill here. No Quill JavaScript or CSS is bundled; pilot cannot initialize until assets are supplied.
- CKEditor remains active. No production editing endpoint has been modified.
- Existing CKEditor HTML may not round-trip losslessly through Quill; content preservation and server-side sanitization need validation on representative guides.
- Full SQL/XSS/CSRF remediation, live browser testing, MySQL migration testing, and WCAG 2.2 AA verification remain incomplete.
- Keep pilot restricted to staging; do not expose it publicly.
