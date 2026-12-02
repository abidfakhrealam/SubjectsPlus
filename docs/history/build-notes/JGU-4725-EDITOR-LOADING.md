# Build 25: Activate shared editor reader in guide administration

The guide administration page now loads `assets/js/jgu/editor-reader.js` after CKEditor and before `includes/js_custom.php`. The previously prepared save handler reads from the shared adapter when it is available. It selects a named Quill bridge instance if one is mounted, and otherwise selects CKEditor. This is a non-destructive activation of the compatibility layer; no guide editors are automatically converted to Quill.

## Validation
Run `node tests/jgu/editor-reader.test.js` and `node tests/jgu/editor-loading.test.js`. These are static/unit checks only. A staging browser with a database is still needed to verify guide save/reopen, legacy HTML, specialist cards, and Link Lists.

## Limitations
Quill 2 is not bundled; CKEditor remains the active guide editor. This is not a completed Quill migration and is not approved for production deployment.
