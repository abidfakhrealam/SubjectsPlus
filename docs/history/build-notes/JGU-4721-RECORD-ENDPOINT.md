# Build 21 — Record insertion response integrity

- The record insertion endpoint now sends **one** JSON response after title, location and location-title operations have completed, instead of announcing success immediately after the title insert.
- Invalid JSON, missing title, absent/invalid location arrays and non-POST requests are rejected before any insertion.
- Failures are logged server-side and return an error response rather than claiming success.
- The UI warns users to check the records list before retrying an uncertain save, to reduce accidental duplicates.

## Known limitations

The legacy TitleDb, LocationDb and LocationTitleDb classes each commit independently. This change **does not make multi-table inserts atomic**; partial writes remain possible. Their internal SQL error handling is also inconsistent. A later milestone must refactor the operation into one transaction and test it against MySQL/MariaDB. Quill assets remain unbundled, CKEditor remains active, and this release is staging-only.
