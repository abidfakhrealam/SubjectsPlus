# Build 59: Video and Talkback Quill pilots

On a backed-up staging instance, set `JGU_QUILL_VIDEO_PILOT=1` and/or `JGU_QUILL_TALKBACK_PILOT=1` to enable Quill for new/empty and existing plain-text descriptions or answers when WYSIWYG is enabled. Existing rich HTML stays on CKEditor. Local Quill assets are verified against `integrity.json`; if verification fails, the existing editor path is retained. The Quill bridge retains the form textarea for posting and falls back to it if mounting fails.

Before production, test creating, saving, reopening, editing, canceling and AJAX reloading for each module; verify CSRF, access permissions, sanitization and database round trips. This build does not remove CKEditor or migrate historical HTML. Disable the flags to roll back.
