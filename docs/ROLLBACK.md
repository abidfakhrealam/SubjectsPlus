# Rolling back a 4.8 upgrade

MySQL and MariaDB cannot undo schema changes inside a transaction, so **rollback = restore the
pre-upgrade backup and the previous code**. This procedure was tested (`tests/db/backup-restore-test.php`:
backup → upgrade → restore → schema and all table contents identical to the pre-upgrade state).

1. Put the site in maintenance (web server returns 503, or point it at a static page).
2. Point the web server back at the **old folder** (kept during the upgrade). If you upgraded in place,
   restore the old folder from your file backup.
3. Restore the database into a **new, empty** database (safer than overwriting):
   ```sh
   mysql -e "CREATE DATABASE sp_rollback CHARACTER SET utf8mb4"
   gunzip < subjectsplus-db-YYYY-MM-DD-HHMMSS.sql.gz | mysql sp_rollback   # or: mysql sp_rollback < backup.sql
   ```
4. Set `$dbName_SPlus` (or `SP_DB_NAME`) in the old config.php to `sp_rollback`; reload.
5. Check sign-in, a guide, the A–Z list. Keep the upgraded database untouched for diagnosis.
6. Content created after the upgrade (events, settings) is not in the backup; export it first if needed
   (*Admin → Themes → Export settings*; events from the database table `sp_event`).

Partial rollback without a backup is **not supported**: the 4.8 tables (`sp_setting`, `sp_plugin`,
`sp_event`, `sp_event_category`) can stay in place harmlessly for older code; the alignment migration's
added columns and widened keys are compatible with 4.6/4.7 code.
