# JGU Build 34: explicit sanitized HTML import

Adds `JGUEditorReader.setSanitizedHTML(name, html)` as the write-side companion to the existing editor reader. This method requires a mounted Quill instance with `setSanitizedHTML` and deliberately rejects CKEditor fallback. **The caller is responsible for server-side sanitization**: this API does not sanitize content. It is not yet wired to legacy guide editing, where the stored HTML needs a separate reviewed import path.

## Tests

Run `node tests/jgu/editor-sanitized-import.test.js` and existing editor regression tests. No browser/database integration was performed. Quill remains opt-in for new record descriptions only.
