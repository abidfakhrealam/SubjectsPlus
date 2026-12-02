# JGU Build 80 — Link List delegated click handler lifecycle

## Change
The LinkList constructor is invoked again after AJAX Guide pluslet updates. Its eleven delegated `body` click handlers previously accumulated with each invocation, causing repeated add/remove/toggle operations. Each handler now uses the `click.jguLinkList` event namespace and replaces only its own selector-specific previous registration with `.off(...).on(...)`.

## Scope and compatibility
- Only the eleven LinkList delegated body click registrations are changed. Direct element handlers and other pluslets are untouched.
- `.off('click.jguLinkList', selector)` removes only this namespace and matching selector; other application handlers remain intact.
- Existing callback bodies, editor selection, and save paths are unchanged.
- No database migration or configuration change.

## Staging acceptance
1. Open a Guide with a Link List pluslet and add a record; confirm one record is added.
2. Save or reopen the pluslet through AJAX several times; add a record again and confirm exactly one addition.
3. Repeat for removal, toggles, description overrides and modal controls.
4. Verify Basic and other pluslets' delegated handlers continue working.
5. Test Quill, CKEditor and HTML-source modes and save/reopen HTML content.

Browser and database integration tests have not been run in the packaging environment.
