# Build 42 — Card Image safety preflight

## Implemented
- Encode existing Card HTML when embedding it in the editor textarea (avoids closing the textarea with user content).
- Encode teaser, link text, and URL values in their HTML contexts; tolerate absent `extra` keys.
- Give the editor textarea an accessible name.
- Keep the existing CKEditor `ImageOnly` editor and uploader intact; no Quill Card Image migration is claimed.

## Before enabling Quill for Card Image
1. Audit `ckeditor/php/uploader.php` for authentication, CSRF, MIME detection, extension restrictions, maximum size, filename normalization, storage path isolation, and executable file rejection.
2. Implement a dedicated authenticated image upload endpoint with server-generated safe filenames and a documented JSON response.
3. Wire a Quill image handler to the endpoint; validate and escape returned URLs; require meaningful image alt text and test keyboard-only insertion.
4. Test existing images, editing, save/reopen, failed uploads, permission denials, XSS payloads, and rollback against a staging database.
5. Keep a backup and deploy only after manual acceptance.

No upload security certification or production readiness is implied by this build.
