# Build 20 — Record creation reliability during Quill migration

- `createRecord.insertRecord` now reports malformed JSON, application errors and network failures without invoking the success callback.
- The new-record form and Quill/CKEditor description are cleared **only after confirmed successful insertion**. Previously they were cleared immediately even when the request failed.
- Notifications use text/DOM APIs instead of interpolating record titles into HTML. External links receive `rel=noopener noreferrer`.
- The new record editor remains behind the existing feature flag; Quill vendor files are not bundled.
- No live browser/database tests were possible. Review server response contracts before deployment.
