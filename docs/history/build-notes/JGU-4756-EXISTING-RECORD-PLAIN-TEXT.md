# Build 56: Existing plain-text record descriptions

This build strengthens the opt-in Quill path for existing record descriptions. Existing plain-text descriptions are eligible, not just empty/new records. Existing rich HTML, including incomplete HTML tags, remains in CKEditor. A conservative plain-text eligibility check is shared between the Quill bridge and LinkList activation to prevent inconsistent decisions.

Enable only in staging using `JGU_QUILL_RECORD_PILOT=1`. This is **not** application-wide CKEditor removal. Verify actual record create/edit/save, Ajax navigation, unchanged HTML records, and rollback using a staging database and browser. No historical database migration occurs.
