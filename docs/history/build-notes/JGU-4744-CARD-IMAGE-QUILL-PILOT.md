# Build 44: Card Image Quill pilot

Set `JGU_QUILL_CARD_PILOT=1` and `JGU_QUILL_IMAGE_UPLOAD_PILOT=1` on **staging**. Both flags are required. New/empty Card Image editors use Quill with a separate upload control; existing image-rich cards stay on CKEditor. The upload form submits a CSRF token to the authenticated Build 43 endpoint, validates file size and requires alternative text. Quill insertion marks the editor dirty for existing save routing.

**Known limitation:** Quill 2 default image blot does not reliably persist custom `alt` attributes through subsequent editor transformations. This build sets `alt` on insertion, but production deployment must wait for a custom image blot with verified round-trip persistence. The endpoint also requires live authorization and upload tests, and the card save/reopen path requires browser/database tests. If assets fail integrity checks, the Quill pilot is not available; disable both flags to revert to CKEditor. Avoid deploying on production.
