# Build 45: accessible Card Image Quill format (staging only)

The Card Image pilot now registers an image blot **before** editor initialization. Its Delta value is `{src, alt}` rather than a bare URL. The blot writes both attributes into the `<img>` DOM element and reads both back, so Quill editor transformations can retain alternative text. The upload handler inserts the object directly instead of setting `alt` on an image node after insertion.

Only root-relative image URLs and non-empty alternative text up to 250 characters are accepted. Existing cards continue using CKEditor. The format is opt-in through the existing `JGU_QUILL_CARD_PILOT` and `JGU_QUILL_IMAGE_UPLOAD_PILOT` flags.

**Important:** This implementation rejects preexisting images with missing alt on Quill import; existing cards are deliberately excluded. The browser save/reopen path, image clipboard paste, Quill Delta round-trip in a real browser, and database persistence still require staging integration tests. Do not use in production without these checks.
