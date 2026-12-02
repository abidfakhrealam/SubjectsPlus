# Build 52: explicit manual quarantine (staging only)

This release adds a **CLI-only** quarantine and restore tool. No web administrator can trigger file mutations. Do not use it until you have backed up the database and `assets/users` and manually verified every reference, including external/static/archive references. The tool does not establish that an image is unused. It does not update database content. Moving a referenced image will break that image.

Create a manifest such as:

```json
{"mode":"manual_quarantine_request","paths":["assets/users/_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png"]}
```

`APP_ROOT` must be the absolute application root; `PRIVATE_ROOT` must be a different, existing absolute directory outside the app and webroot, accessible only to trusted administrators. The private directory must be on the **same filesystem** as the app for atomic rename semantics. Run with a dedicated OS operator account, not the web server account:

```bash
php tools/jgu-image-quarantine.php dry-run request.json /srv/subjectsplus /var/lib/subjectsplus-private
php tools/jgu-image-quarantine.php quarantine request.json /srv/subjectsplus /var/lib/subjectsplus-private --confirm=QUARANTINE
php tools/jgu-image-quarantine.php restore request.json /srv/subjectsplus /var/lib/subjectsplus-private --confirm=RESTORE
```

The tool refuses symlink paths, invalid filenames, overlapping storage roots, and overwriting an existing destination. It writes JSONL events to `jgu-quarantine-audit.jsonl` under PRIVATE_ROOT and uses a file lock. It does not automatically purge files or enforce a retention schedule. Audit append failure after a move is not yet transactional. A multi-image request can partially succeed before a later failure; inspect the audit log and filesystem and restore explicitly as needed. Never expose the private directory via HTTP. Perform end-to-end permission and restore tests on staging before use.
