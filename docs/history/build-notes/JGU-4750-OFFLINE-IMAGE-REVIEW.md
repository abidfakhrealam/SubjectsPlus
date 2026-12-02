# Build 50 — Offline image review dashboard

Build 50 adds `tools/jgu-image-review-dashboard.php`, a **CLI-only static HTML renderer** combining the Build 49 database inventory and Build 48 dry-run candidate report. It is not a web admin dashboard and requires no new application permissions. It performs no writes to the database or image store.

```sh
php tools/jgu-image-review-dashboard.php --render image-db-inventory.json image-candidates.json > private-review.html
```

Keep the HTML outside the public web root and restrict filesystem permissions (`chmod 0600 private-review.html`). Inspect the report locally. **Do not publish it** or treat a missing database match as proof an image is orphaned. Build 49 scans only database text columns; Build 48 candidates depend on an independently complete reference export. Both can be incomplete. No quarantine, restore, deletion, or authenticated web dashboard exists yet.

A later release may add a staff-only server dashboard after authorization and full inventory coverage are validated. Production acceptance requires real database and browser tests.
