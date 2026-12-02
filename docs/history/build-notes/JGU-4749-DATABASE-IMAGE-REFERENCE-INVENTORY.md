# Build 49: read-only database image-reference inventory

A new CLI-only tool `tools/jgu-image-db-inventory.php` scans textual columns in the configured MySQL/MariaDB database for hashed-directory image references. It does not mutate the database or filesystem.

```sh
export JGU_IMAGE_DB_DSN='mysql:host=127.0.0.1;dbname=subjectsplus;charset=utf8mb4'
export JGU_IMAGE_DB_USER='read_only_inventory_user'
export JGU_IMAGE_DB_PASSWORD='(set privately)'
php tools/jgu-image-db-inventory.php --inventory > image-db-inventory.json
```

Use a dedicated database account with SELECT permissions on application tables and information_schema visibility. Do not put credentials in command-line arguments or commit them to files. Verify `complete: true`, review `failed_columns`, and confirm database scope. **This report is not a complete inventory of external URLs, file-based pages, caches, legacy upload directories, archived databases, or dynamically constructed URLs.** It cannot authorize cleanup. No deletion, quarantine, restoration, or admin dashboard has been implemented.

Run with a recent database backup on a staging copy first. The scanner can be expensive on large text tables; it currently scans every text column using a LIKE predicate. The previous Build 48 orphan candidate tool still requires an independently verified plain-text reference export, not this JSON file.

Validation: PHP lint, existing PHP and JS tests, checksum. No live database integration test or browser acceptance test performed.
