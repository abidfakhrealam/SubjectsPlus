# SubjectsPlus 4.7.1-jgu.1 — source audit and controlled upgrade plan

Status: **assessment/preflight build; not a production-ready feature release**. Baseline: user-supplied SubjectsPlus 4.7.1 archive. No live database, PHP web server, browser tests, or production configuration were provided.

## Verified from source
- ~1,221 PHP files; bundled Composer dependencies and an existing migration runner (`tools/migrations.php`).
- Existing features include guide management, A–Z records, FAQs, TalkBack, staff, videos, installer, API clients, audit log, statistics, upgrade UI, link checking, and health checks (see CHANGELOG.md).
- `SECURITY.md` explicitly documents unsupported CKEditor 4 and remaining inline-script CSP exceptions; staff-authored HTML is rendered as trusted content.
- `lib/ims-blti/blti.php` contains a legacy `mysql_query` call; determine whether the code path is reachable before changing it.
- `lib/Assetic/Factory/Loader/BasePhpFormulaLoader.php` contains `unserialize(shell_exec(...))`; determine whether the library is loaded or reachable before assigning severity.
- Migration SQL inspected has NOT NULL declarations for its composite primary-key columns. A previously reported MySQL error 1171 cannot be attributed to a specific statement without the failing migration ID and database server version.

## Changes in this assessment build
- Added `tools/jgu-upgrade-preflight.php`, a read-only CLI checklist. It does not connect to or modify the database.
- Added this documented release plan. No existing application code, schema, or user data was changed.

## Deployment protocol
1. Keep the original tar.gz and take a tested database dump and copy of `control/includes/config.php`, custom themes, uploads, and site-specific code.
2. Clone the running site to staging, using a sanitized database copy with the same schema and database engine version.
3. Run `php tools/jgu-upgrade-preflight.php` in staging. A missing config or installer lock in the distributed archive is expected; check the *installed server*.
4. Run the built-in Admin → System Health, review pending migrations, and inspect SQL statements individually before Admin → Upgrade. Do not run migrations against production first.
5. Regression-test authentication, admin permissions, guides, records, public themes, APIs, SSO/LTI, uploads, accessibility, and restores.
6. Deploy only after staging sign-off, maintenance window, verified backups, and rollback rehearsal.

## Next releases (not implemented in this assessment build)
- `4.7.2-jgu.2`: dependency/SBOM review, eliminate reachable legacy database calls, tighten upload/HTML policies, CSP report-only instrumentation, automated PHPStan and security regression tests.
- `4.8.0-jgu.1`: upgrade-safe theme layer and three accessible themes, shared navigation/components across all public and staff pages, axe-core coverage.
- `4.8.1-jgu.1`: user-management consolidation, events module with Admin navigation, error logging, soft-delete and restore/purge authorization, retention policy.
- `4.9.0-jgu.1`: job queue management and heartbeat, OAuth 2.1 client credentials, API analytics and rotation reminders, webhook replay/dead-letter, encrypted off-site backups and restore verification.

## Compatibility contract
- Existing tables/columns and persistent IDs are preserved; additive migrations only, with NOT NULL primary-key components and explicit defaults.
- No automatic destructive migrations or forced changes to passwords, user roles, URLs, or guide identifiers.
- Customizations should live in version-controlled overlays/themes/plugins, not upstream core where avoidable.
- Every migration needs a schema snapshot, forward test, rollback plan, and MySQL/MariaDB compatibility checks.
