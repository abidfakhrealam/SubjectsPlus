# Build 67: historical HTML source editing in FAQ, Video and TalkBack

Enable independently: `JGU_FAQ_HTML_SOURCE=1`, `JGU_VIDEO_HTML_SOURCE=1`, `JGU_TALKBACK_HTML_SOURCE=1`.

When WYSIWYG mode is active and the saved field contains HTML, render an HTML-source textarea rather than instantiating CKEditor. Textarea contents are HTML-escaped for safe editing and submitted through the existing form field names. No database conversion occurs. Plain text continues to use Quill where enabled and eligible, otherwise the existing editor. Existing rich markup is never imported into Quill.

**Staging only**: verify that the application save handlers accept the source textarea, and round-trip representative markup including images, links, entities and embedded content. Source mode permits direct HTML authoring; review the application's server-side sanitization and permissions before production use. CKEditor remains bundled for unconverted paths.
