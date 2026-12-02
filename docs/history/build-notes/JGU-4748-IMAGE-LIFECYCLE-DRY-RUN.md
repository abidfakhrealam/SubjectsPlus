# Build 48: image lifecycle and authorization regression preflight

- Added **CLI-only, read-only** orphan *candidate* reporting; never deletes files.
- Only considers Build 47 hashed staff directories and 40-character random image names, older than 90 days.
- Requires a non-empty **complete** export of all relevant HTML/image references. The tool cannot verify export completeness.
- Referenced images are excluded. An unreferenced image in the supplied export is **not proof** that it is orphaned.
- Rejects symlinked root, directories and files. No database modifications, no automatic deletion or quarantine.
- Static authorization regression asserts feature flag, POST guard, staff session, CSRF, verified upload, hashed staff directory and randomized filename. It is not an authenticated HTTP test.

Run on staging only after exporting references from all guides, pluslets, cards, archived records and other content stores:

```sh
php tools/jgu-image-orphan-report.php complete-reference-export.txt assets/users > image-candidates.json
php tests/jgu/image-lifecycle.php
php tests/jgu/image-upload-authorization-static.php
```

Before any manual deletion: verify backup and restore, complete reference coverage, legacy directory mappings, live links, permissions, upload concurrency, and retention requirements. No deletion capability is provided.

Browser acceptance remains required: staff/guest upload authorization, CSRF denial, malicious and oversize file rejection, image alternative text, save/reopen and accessible error messaging. These checks require a running staging site and test accounts.
