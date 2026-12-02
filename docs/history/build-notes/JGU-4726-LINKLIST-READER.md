# Build 26 — Link List editor reader integration

The Link List description and new-record description now read editor HTML through the shared `JGUEditorReader.getHTML()` interface. This is a real call-site migration away from direct CKEditor reads and supports a registered Quill instance with the same editor name.

The Link List creation, editor initialization, and other CKEditor operations have **not** been migrated. CKEditor is still active. Quill 2 vendor assets are not included. The code has not been tested in a running browser or database.

Regression: `node tests/jgu/linklist-reader-integration.test.js`.
