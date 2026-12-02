# Build 72 — CKEditor dependency inventory and removal gate

This build introduces a deterministic first-party source inventory of CKEditor usage and a CI release gate. It **does not remove CKEditor** or disable any legacy editor. The Link List record initialization now uses the guarded `window.CKEDITOR.replace` call consistently.

Run from the application root:

```sh
python3 tools/jgu/ckeditor-dependency-audit.py
python3 tools/jgu/ckeditor-dependency-audit.py --json
python3 tools/jgu/ckeditor-dependency-audit.py --require-zero
```

The last command exits with status **2** while any first-party CKEditor references remain; it must not be made a mandatory gate until the migration is ready to remove the library. Results include comments and defensive compatibility references, so review them individually before removing code. The audit intentionally excludes third-party vendor directories and is not a dynamic browser test.

Before deletion, run staging browser and database save/reopen tests for Guides, Basic/Card/Link List/Subject Specialist pluslets, Records, FAQ, Staff/StaffBrief, Videos and TalkBack; compare historical HTML, links, images and alt text. Review server-side HTML sanitization and authorization. No database migration is required by this build.
