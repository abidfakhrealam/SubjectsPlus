# Build 47 — Image upload hardening and staging acceptance

## Changes
- Extracted testable metadata, dimension and identity-derived folder policy.
- Upload directory is derived from a hash of the authenticated full email, avoiding local-part collisions.
- On permission-finalization or stored-size verification failure, remove the newly written file.
- Maintains opt-in gate, staff session, CSRF, server-side MIME detection and image dimensions validation.

## Migration note
Existing Build 43–46 uploads reside in `assets/users/_<localpart>/`; Build 47 uploads use `assets/users/_<sha256-prefix>`. Existing URLs are not rewritten. Keep the old directories readable during staging validation. Verify filesystem and web-server access policies.

## Browser acceptance checklist (not yet executed)
1. Enable both Card and upload flags on a staging server, authenticate as a staff user and test upload with a valid CSRF token.
2. Confirm valid PNG/JPEG/GIF/WebP files insert and persist with alternative text after save/reopen.
3. Confirm invalid MIME, oversized files, corrupt images, unauthenticated requests and missing CSRF are rejected.
4. Confirm uploaded URLs resolve, no PHP executes from upload storage, and no directory listing is enabled.
5. Simulate a non-writable upload directory and verify no partial file remains.
6. Test image clipboard insertion, keyboard-only navigation and screen-reader announcements.
7. Test rollback by disabling both flags and verifying CKEditor remains usable.

## Remaining limitations
No browser, live HTTP, database persistence or filesystem permission fault-injection tests have been performed here. Existing uploaded files are not garbage-collected when a card is deleted; implementing safe orphan cleanup requires database reference tracking.
