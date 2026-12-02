# Build 18 — targeted security remediation and Quill asset preflight

- `control/videos/video_bits.php`: replaced unsafe SQL string interpolation in the video ingestion INSERT with existing Querier quoting and `scrubData`; fixed missing whitespace before `LIMIT 1` in update lookup.
- `tools/jgu/check-quill-assets.py`: read-only local Quill asset existence and SHA-256 inventory. This is **not** a provenance verifier.
- The existing Build 17 opt-in Quill record-description pilot is retained, but Quill is **not bundled** and no additional CKEditor editing interface has been migrated.
- No schema changes. No live database, browser, or accessibility testing performed.
- Next: obtain verified Quill 2 files, exercise pilot in a running staging installation, then migrate one additional CKEditor surface with content-preservation tests.
