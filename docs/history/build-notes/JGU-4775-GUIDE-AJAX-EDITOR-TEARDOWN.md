# JGU Build 75 — Optional CKEditor during Guide AJAX teardown

Guide pluslet saves replace the edited DOM using an AJAX response. The existing code releases Quill editors and destroys CKEditor instances within the replaced subtree. Build 75 changes the CKEditor teardown to use the guarded `window.CKEDITOR.instances` reference and checks that `destroy()` exists before calling it. Exceptions raised by detached or stale instances are isolated and logged to the browser console without blocking replacement. Quill teardown and existing save routing are unchanged.

## Staging acceptance

1. Save a Basic pluslet with HTML-source mode; verify the updated pluslet appears and no CKEditor reference error occurs.
2. Save with a Quill pilot and verify editor teardown, content persistence, and remounting.
3. Save with legacy CKEditor enabled and verify no iframe/selection polling errors after DOM replacement.
4. Repeat save and reopen for historical markup containing links, images, and alt attributes. Compare stored database content before and after.
5. Review server-side sanitization, authorization, and XSS protections.

This is a staging-only compatibility fix, **not** a claim that CKEditor can be removed. No database migration is needed.
