# Build 62: Link List record description HTML-source fallback

The Link List record-description editor now supports `JGU_LINKLIST_RECORD_HTML_SOURCE=1`. When enabled, record descriptions that are not eligible for the existing Quill pilot remain editable in the original HTML textarea rather than invoking CKEditor. The original markup is not converted to Quill. `JGUEditorReader.getHTML` and `.clear` continue to use the textarea if no rich editor is mounted, retaining the existing save path.

This is an opt-in staging change, not a completed CKEditor migration. The Link List context, other pluslets and other administrative editors may still rely on CKEditor. Test create/edit/save/reopen, HTML entities, tables, links and empty descriptions against a backed-up staging database. Source mode permits HTML and must retain existing server-side sanitization and permissions. Do not remove CKEditor yet.
