# Build 22: Atomic record insertion

The record creation endpoint now uses a single PDO transaction spanning title, optional subject ranks, locations, and location/title associations. It uses prepared statements and temporary PDO exception mode, and rolls back on error. The legacy insert classes remain unchanged for other callers.

## Preconditions and limitations

- **MySQL/MariaDB tables must use transactional storage engines (e.g., InnoDB)** for rollback to work. Verify all four tables (`title`, `rank`, `location`, `location_title`).
- A staging database is required to verify rollback, constraints, valid creation and reopen workflows. No DB integration test has been executed here.
- The endpoint's staff authorization and CSRF enforcement require deployment-specific testing.
- Quill 2 browser assets are still not bundled; guide, Link List and other CKEditor integrations are not migrated. **This is not a full Quill migration.**
- Avoid production deployment until staging validation is complete.
