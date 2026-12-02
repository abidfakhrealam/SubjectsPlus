# Build 33 — Quill-aware guide save routing

The Basic pluslet save branch now checks for an active editor through the Quill bridge or CKEditor registry, instead of requiring the CKEditor global. When either is active it reads HTML through `JGUEditorReader.getHTML`. Settings-only saves continue using the existing rendered body. Subject Specialist and Card save branches now use the shared reader exclusively, removing legacy direct CKEditor fallbacks.

This change fixes a blocker for later Quill activation but does **not** activate Quill for Basic, Specialist or Card editors. The existing record-description pilot remains opt-in. Quill asset provenance and browser/database save-and-reopen behavior remain unverified. Test on staging before deployment.
