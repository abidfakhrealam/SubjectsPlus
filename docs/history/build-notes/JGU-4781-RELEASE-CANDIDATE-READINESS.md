# JGU Build 81 — Release candidate and production acceptance

## Implemented in this build
- Make nine directly bound Link List event handlers idempotent with selector-specific namespaced off/on registration.
- Retain eleven selector-scoped delegated handlers introduced in Build 80.
- Preserve existing editor selection, save callbacks, legacy CKEditor and opt-in Quill behavior.
- No database migration in Build 81.

## Mandatory production acceptance (not performed in offline packaging environment)
1. Create a database backup and verify an actual restore into an isolated test database.
2. Test a fresh install and an upgrade from the deployed JGU version, including all pending schema migrations under MySQL/MariaDB strict mode. Confirm the earlier PRIMARY KEY nullable-column error is resolved on the real database.
3. Run Guide pluslet create/edit/save/reopen and AJAX refresh tests for Basic, Card, Link List and Subject Specialist, with legacy CKEditor, Quill pilots and source-only modes.
4. Verify existing rich HTML, embedded images, links, image alt attributes, and accessibility markup survive roundtrips without unintended mutation.
5. Test authorization, CSRF, XSS, file upload, API authentication and webhook permissions against a deployed web server.
6. Run axe-core and keyboard/screen-reader accessibility checks on each theme and admin workflow.
7. Verify event management, recycle-bin retention/purge, background workers, OAuth/API key rotation, backups and logging against operational requirements.
8. Verify PHP 8.2+ and deployed database compatibility, logs, cron, outbound mail and reverse-proxy headers.
9. Run a rollback drill restoring both previous application release and database; confirm content and permissions.
10. Obtain named JGU operations/security sign-off and a maintenance-window plan.

## Release decision
This artifact is a **release candidate for integration testing**, not a certified production release. The repository's own Quill release gate requires evidence from browser, database, security and rollback testing. Do not bypass it or mark unverified checks as passed.
