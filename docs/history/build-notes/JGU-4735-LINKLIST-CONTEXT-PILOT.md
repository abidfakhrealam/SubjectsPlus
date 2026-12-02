# Build 35: Opt-in Quill Link List context pilot

Set **both** `JGU_QUILL_RECORD_PILOT=1` and `JGU_QUILL_LINKLIST_PILOT=1` in staging PHP environment. The Link List context pilot is restricted to pluslets with no stored body or context HTML. Existing content remains CKEditor-managed. The guide loader must verify bundled Quill assets before activating the pilot.

This is not full guide-editor migration. Test adding an empty Link List, editing context, saving, reopening, and checking output in a staging database. If Quill cannot mount, a plain textarea remains available. CKEditor remains the default when the feature flag is unset.

Risk: legacy Link List DOM/pluslet initialization varies; verify actual browser workflows before enabling on production.
