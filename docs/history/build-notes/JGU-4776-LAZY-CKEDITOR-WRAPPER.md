# Build 76 — Lazy CKEditor PHP wrapper initialization

This staging release moves the legacy CKEditor PHP wrapper loading and object creation inside the actual CKEditor fallback branches for **Basic**, **Link List context**, and **Card** Guide pluslets.

- Basic: the Quill candidate and HTML-source candidate branches no longer load or construct the PHP CKEditor wrapper.
- Link List context: HTML-source mode and the empty-context Quill pilot no longer load or construct the PHP CKEditor wrapper.
- Card: the empty-Card Quill image pilot no longer loads or constructs the PHP CKEditor wrapper; existing Card HTML-source mode already returned early.
- Legacy CKEditor branches still initialize the same toolbar, height, and upload URL.

**Scope:** server-side PHP wrapper only. The Guide page still loads `ckeditor/ckeditor.js` globally because other dynamic Guide editors require it. No claim of a CKEditor-free Guide page is made. Existing server-side HTML filtering and save paths are unchanged.

## Staging acceptance

1. Back up files and database before deployment; test on a staging server.
2. Test Basic new/legacy/Quill/source editor open, edit, save, reopen.
3. Test Link List context legacy/source/empty Quill and Record description independently.
4. Test Card existing image, HTML-source, and empty Quill image pilot, including image upload and alt text.
5. Confirm browser console has no missing CKEditor errors; compare saved HTML before/after.
6. Leave CKEditor bundled until the dependency audit and integration acceptance gates pass.
