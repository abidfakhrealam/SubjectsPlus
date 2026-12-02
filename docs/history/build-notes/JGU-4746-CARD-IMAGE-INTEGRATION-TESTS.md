# Build 46 — Card Image upload integration harness (staging)

Adds a Node-based simulated DOM/Quill upload-flow test (`tests/jgu/card-upload-flow.test.js`). It exercises required alt text, missing file, upload request with credentials and CSRF token, response URL validation, image insertion, textarea synchronization, oversized file and missing upload configuration. Upload response must advertise JSON content type. These tests **do not** constitute a real browser, network, PHP session, database or accessibility audit.

## Mandatory staging acceptance checklist

1. Authenticate as a permitted staff account; open a new Card Image pluslet with both pilot flags enabled.
2. Upload JPEG/PNG/GIF/WebP under 5 MB, enter meaningful alt text, and confirm image insertion.
3. Save the guide; reload it from the database and inspect the saved image `src` and `alt`. Existing cards remain on CKEditor.
4. Repeat with missing alt, oversized file, forged/missing CSRF token, unauthenticated session, invalid MIME, malformed upload response and blocked upload directory permissions.
5. Test keyboard-only flow, screen-reader label announcement, error announcement, and image alt preservation after editing and clipboard operations.
6. Test server-side content sanitization, access control and image URL delivery policy in the deployed configuration.

**Do not enable in production until these tests pass on the real staging stack.**
