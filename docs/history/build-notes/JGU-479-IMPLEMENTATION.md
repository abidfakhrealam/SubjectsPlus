# SubjectsPlus 4.7.2-jgu.9 — targeted TalkBack security remediation

- Reject GET-triggered TalkBack deletions with HTTP 405.
- Require same-origin verification for TalkBack POST updates/deletions.
- Validate TalkBack record IDs as positive integers before use.
- Add opt-in `sp_require_csrf_token()` for gradual endpoint migration. **Not globally enabled** because existing forms do not all transmit tokens.
- Add four static regression assertions.

## Compatibility
No database migrations or table changes. Existing POST forms remain accepted when their request-origin evidence is accepted by the existing security helper. Test popup editing and deletion in staging.

## Not complete
Token-based CSRF protection is **not** enabled on TalkBack forms; origin checking is not equivalent to comprehensive CSRF protection. SQL injection/XSS remediation, database migration execution, browser/axe scans and manual WCAG review remain outstanding. This is staging-only.
