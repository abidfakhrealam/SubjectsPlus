# JGU Build 13 — Quill compatibility adapter and migration inventory

- Added a named editor registry for planned replacement of CKEditor instance lookups.
- Added `getData()` compatibility and `setSanitizedHTML()` for explicit, caller-sanitized HTML import.
- Deliberately rejects `setData()` with untrusted HTML rather than silently importing it.
- Added tests for registry lookup, HTML import, cleanup, and unsafe API rejection.
- Added `tools/jgu/quill-integration-inventory.py` to identify CKEditor-dependent application code.

## Important limitations

**Quill is not bundled or active.** The npm registry was unreachable in this environment (EAI_AGAIN). CKEditor remains installed and in use. `setSanitizedHTML` trusts the caller's sanitizer; it is not itself a sanitizer. Do not treat this adapter as a security boundary. No live DB, browser, or WCAG tests were run. Do not deploy to production without end-to-end testing.

## Next steps

Acquire a verified pinned Quill 2 distribution with its license, add a server-side allowlist HTML sanitizer, migrate guide dialogs and save handlers, and test existing HTML round trips in a running staging installation.
