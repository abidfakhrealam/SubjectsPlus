# Build 55: Quill release gate and rollback

**Not production-ready by default.** Run `python3 tools/jgu/quill-release-gate.py`. The command exits nonzero while CKEditor dependencies remain or external acceptance evidence is missing. A JSON evidence file may be supplied with `--evidence`, with boolean fields `browser_tested`, `database_roundtrip_tested`, `historical_html_preserved`, `authorization_tested`, `rollback_tested`. Evidence must reflect actual tests, not guesses.

Before deployment: back up application and database; keep legacy CKEditor files and pilot flags available; validate content round trips with representative production-like records in staging; use feature flags for incremental rollout. Roll back by disabling Quill pilot flags and restoring the prior application release; restore database only when necessary and after assessing changes made during the rollout. Never bulk-convert historical HTML without an audited, reversible migration.
