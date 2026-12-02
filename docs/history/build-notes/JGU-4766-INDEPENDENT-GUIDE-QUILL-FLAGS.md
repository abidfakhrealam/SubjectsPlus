# Build 66 — Independent guide Quill feature flags

Guide Basic and Link List context Quill pilots no longer require the unrelated Record pilot. Enable `JGU_QUILL_BASIC_PILOT=1` and/or `JGU_QUILL_LINKLIST_PILOT=1` independently. Existing eligibility restrictions remain: Basic uses empty/plain-text or explicitly vetted HTML; Link List context only uses empty content. Historical HTML remains available in the opt-in source modes.

This is a staging build. CKEditor is still bundled and required for other paths. Validate create, edit, save, reopen, clone and drag/drop on staging before rollout.
