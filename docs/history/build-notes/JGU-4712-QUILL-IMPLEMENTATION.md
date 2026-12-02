# Build 12 — Quill integration safety and dependency inventory

## Implemented
- Existing opt-in Quill adapter now synchronizes the underlying textarea on native form submission, in addition to `text-change` events.
- Adapter teardown removes the form submit listener to prevent duplicate handlers after remounting.
- Added a read-only CKEditor dependency inventory (`python3 tools/jgu/ckeditor-migration-report.py`) which excludes vendored CKEditor files and lists first-party integration locations.
- Extended mock-based tests to cover submit synchronization and listener cleanup.

## Critical limitations
- CKEditor is still active; Quill 2 is not bundled or enabled.
- No verified HTML round-trip conversion, sanitizer, editor toolbar parity, or production content migration.
- No running database, browser, or WCAG testing was performed. Do not deploy to production.

## Inventory
```
CKEditor migration inventory: 24 files, 150 references
assets/js/guides/LinkList.js: 7, 73, 211, 212, 215, 401, 433, 434
assets/js/guides/drag.js: 137, 139
assets/js/guides/saveSetup.js: 102, 131, 164, 173, 175, 220, 244, 432, 433, 435, 437
control/edit-config.php: 648, 653, 746, 747, 748, 753
control/guides/guide.php: 186, 498
control/includes/config-default.php: 246, 270, 272, 382, 386, 393, 395
control/includes/functions.php: 577, 579, 1922
control/installer/index.php: 334
control/talkback/index.php: 173
lib/SubjectsPlus/Control/Config.php: 538, 1223, 1647
lib/SubjectsPlus/Control/FAQ.php: 133, 134, 167, 171, 172, 174, 176
lib/SubjectsPlus/Control/Install/Environment.php: 19, 27, 45
lib/SubjectsPlus/Control/Pluslet/Basic.php: 38, 39, 69, 73, 74, 75, 78, 82
lib/SubjectsPlus/Control/Pluslet/Card.php: 48, 49, 51, 55, 56, 57, 60, 63
lib/SubjectsPlus/Control/Pluslet/LinkList.php: 92, 93, 95, 99, 100, 101, 104, 107
lib/SubjectsPlus/Control/Pluslet/Pluslet.php: 240
lib/SubjectsPlus/Control/Pluslet/SubjectSpecialist.php: 56, 59, 60, 62, 199, 201, 202, 204, 208, 209, 210, 211, 214, 217, 218
lib/SubjectsPlus/Control/Pluslet/views/LinkListEdit.php: 198, 203, 209
lib/SubjectsPlus/Control/Record.php: 190, 191, 228, 232, 233, 235, 237, 248, 252, 253, 255, 257, 641, 642, 709, 711, 712, 715, 717
lib/SubjectsPlus/Control/RefStat.php: 105, 106
lib/SubjectsPlus/Control/Staff.php: 261, 262, 1376, 1377, 1380, 1383, 1384, 1387, 1389
lib/SubjectsPlus/Control/StaffBrief.php: 105, 106, 510, 511, 514, 517, 518, 521, 523
lib/SubjectsPlus/Control/Talkback.php: 109, 110, 148, 151, 152, 155, 157
lib/SubjectsPlus/Control/Video.php: 94, 95, 131, 134, 135, 138, 140
```
