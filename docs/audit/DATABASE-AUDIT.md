# Database audit — SubjectsPlus 4.8.0

## Supported servers (verified)
MariaDB 10.11.14 and MySQL 8.0.46 (default `sql_mode` incl. `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,
NO_ZERO_DATE`). Fresh installation through the web installer succeeded on both (51 legacy + 4 new
tables, 17 migrations). Other versions listed in INSTALL.md are **not verified** here.

## Schema review
| Check | Finding |
|---|---|
| Primary keys | Every table has one; all PK columns NOT NULL in all 63 `CREATE TABLE` statements of the code and of upstream 4.0–4.6 installers (scanner). |
| Nullable PK / error 1171 | Root cause and guard: SP-DB-003. |
| Foreign keys | Present on guide structure (tab/section/pluslet_section), staff_subject, location_title, faq links; legacy tables without FKs are covered by `migrate.php --integrity` (11 orphan checks + duplicate shortforms/emails). Integrity check on all upgraded test databases: 0 problems. |
| Indexes | Reference schema records all indexes; `--verify` warns about missing ones. New tables are indexed for their queries (`idx_event_public`, etc.). |
| Character set | Legacy tables utf8 (utf8mb3) and legacy connection `charset=utf8` — open (SP-DB-005). New tables utf8mb4. |
| Transactions | DDL auto-commits in MySQL/MariaDB; migrations are idempotent and recorded only after all statements succeed; interrupted runs are completed by the next run (tested). |
| Versioning | `jgu_schema_migration` table (name kept for compatibility) + `tools/schema/reference-schema.json` + `--verify`. |

## Migration verification
`tests/db/upgrade-matrix.sh` builds each upstream SubjectsPlus installer schema with its sample content,
then runs this release's preflight, migrations, schema verification, a second (idempotent) run,
integrity check and a content fingerprint comparison (row counts + MD5 of guide/box/record/staff/FAQ/tab
content). Result (`evidence/upgrade-matrix.md`): **14/14 cells pass** (v4.0.1, 4.1, 4.2, 4.3, 4.4, 4.5.1,
4.6 × MySQL 8 and MariaDB). Before the fix: v4.0.1 failed, v4.1–4.3 verified with 6–32 schema errors.

The in-place upgrade of a database created by the **4.7.2-jgu.81 installer** (the supplied baseline)
was performed on the MariaDB test site: all new migrations applied, `--verify` matches the reference.

`tests/db/backup-restore-test.php`: application backup (`Upgrade\Backup::dump`) → upgrade → restore into
a new database → schema and content of all 30 tables identical to the pre-upgrade state → re-upgrade
succeeds. 6/6 on MySQL 8 and on MariaDB.

`tests/db/migration-guard-test.php`: 1171 guard (8 cases), "a bad migration changes nothing",
interrupted alignment run repaired (FKs restored, schema = reference). 12/12 on each server.

## Upgrade procedure (summary)
Backup → `php tools/migrate.php --preflight` → `--dry-run` (review SQL) → `php tools/migrate.php` →
`--verify` → `--integrity`. Destructive statements: none in 4.8 migrations (no DROP TABLE/COLUMN, no
data deletion); the alignment step drops and re-creates two foreign keys around a type change only.
Full steps: [../UPGRADE.md](../UPGRADE.md), rollback: [../ROLLBACK.md](../ROLLBACK.md).
