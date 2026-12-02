# Build 27 — Shared editor clearing

The shared editor adapter now supports `clear(name)` for an active Quill pilot or legacy CKEditor instance. The Link List new-record form calls the shared API after confirmed save. Quill uses `setText('', 'silent')` followed by `sync()` to clear its backing textarea; CKEditor uses `setData('')`. Unsupported editors fail explicitly.

This does **not** permit arbitrary HTML imports or replace CKEditor initialization. Quill 2 vendor assets remain unavailable. No browser/database integration testing has been performed. Staging only.
