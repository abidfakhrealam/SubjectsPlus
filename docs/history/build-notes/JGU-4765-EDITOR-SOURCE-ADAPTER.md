# Build 65: Lossless source-mode editor adapter

The shared `JGUEditorReader` now reads and clears **explicitly marked** HTML-source textareas when neither Quill nor CKEditor has an active instance. This repairs save/clear paths that previously threw `Editor instance not found` for source-mode Basic pluslets or for a Quill candidate that failed to initialize. Rich-editor instances retain precedence. Ordinary textareas are not treated as editors.

No HTML parsing or rewriting occurs: the textarea value is returned verbatim. Existing CKEditor-backed interfaces remain unchanged. This build does **not** remove CKEditor, and must undergo staging browser and database round-trip verification.

Run `node tests/jgu/editor-source-fallback.test.js` and the existing `tests/jgu/*.test.js` suite. Test Basic pluslet source-mode save, edit, clear, reload and a deliberately failed Quill initialization.
