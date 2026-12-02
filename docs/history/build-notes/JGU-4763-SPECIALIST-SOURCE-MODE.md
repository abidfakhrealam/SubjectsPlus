# Build 63: Subject Specialist lossless source mode

Set `JGU_SPECIALIST_HTML_SOURCE=1` in the staging environment to expose the original Subject Specialist description textarea. Historical HTML is not imported into Quill and is not rewritten by this mode. Empty descriptions remain eligible for the existing opt-in Quill specialist pilot. The existing save adapter (`JGUEditorReader.getHTML`) reads the textarea when no Quill editor is mounted.

This change is not a complete CKEditor removal. The specialist display template, Card pluslet, Link List and other editor integrations still require live browser/database acceptance testing. Source editing permits HTML, so retain server-side sanitization, authorization and CSRF protections. Before deployment, test HTML links, tables, formatting, empty content, save/reopen and rollback on a backed-up staging database.
