# Build 64: Card image HTML-source editing

Set `JGU_CARD_HTML_SOURCE=1` on a staging instance. Existing nonempty Card pluslets bypass CKEditor and show the original markup in a visible source textarea. Empty cards retain the existing opt-in Quill image-upload pilot. The Card save path reads the source textarea directly, without serializing through CKEditor or Quill. The setting is disabled by default.

This is a lossless source-editing path, **not** a sanitization or production acceptance guarantee. Authorized editors can enter arbitrary HTML; retain existing server-side validation, sanitization, authorization and CSRF protections. Test image src/alt, linked images, teaser, URLs, editing, save/reopen, and rollback on a staging database. CKEditor remains in other paths.
