# Build 43 — Quill image upload endpoint (staging only)

Endpoint: `POST control/includes/jgu_quill_image_upload.php`, multipart field `image`. Requires valid staff session, same-origin request and `sp_csrf` POST field or `X-CSRF-Token` header. Requires `JGU_QUILL_IMAGE_UPLOAD_PILOT=1`. Success HTTP 201 JSON: `url`, `mime`, `width`, `height`. Errors use JSON `error`.

Controls: POST-only; feature flag off by default; maximum 5 MiB; JPEG/PNG/GIF/WebP MIME and image header checks; pixel/dimension limits; cryptographically random filename; authenticated user directory; no client filename use; symlink directory refusal; no absolute Host-derived URL; no file overwrite; safe error messages. Existing CKEditor upload behavior unchanged.

**Limitations:** This is an upload endpoint, not the completed Card Image migration. It is not wired into Quill yet. Configure the web server to prohibit script execution in `assets/users`, enforce file serving MIME and prevent directory listing. GIF/WebP metadata parsing does not fully decode or re-encode images. Consider server-side image re-encoding and malware scanning before production. Test CSRF, authorization, upload, storage permissions, and save/reopen on staging.
