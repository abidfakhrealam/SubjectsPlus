# Build 30 — Preserve pristine HTML during editor reads

The Quill bridge previously preserved the original textarea at mount but returned Quill-rendered HTML from `getData()` even before a user edit. Guide save paths that read through `JGUEditorReader` could therefore rewrite historical markup without any edit.

Build 30 changes `getData()` and `getHTML()` to return the exact original textarea value until a user edit or an explicit programmatic `sync()`/`setSanitizedHTML()`. The `isDirty()` API allows tests and callers to inspect this state. The explicit `sync()` path marks content dirty, ensuring that `JGUEditorReader.clear()` persists empty content.

**Important:** This is a staging safety fix, not a completed Quill migration. Quill 2 vendor assets remain absent; CKEditor is still active. Test with representative production data and a live browser before deployment.
