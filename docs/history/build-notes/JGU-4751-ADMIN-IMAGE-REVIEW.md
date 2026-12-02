# JGU Build 51: restricted image review (staging)

The page `control/admin/jgu_image_review.php` is disabled unless `JGU_IMAGE_REVIEW_ADMIN_PILOT=1`. It requires a valid SubjectsPlus staff session, same-origin request and `$_SESSION['admin'] === 1`. It never modifies files or database records.

Set `JGU_IMAGE_REVIEW_PRIVATE_DIR` to an **absolute directory outside the application/web root** containing `image-db-inventory.json` and `image-candidates.json` from Builds 49 and 48. Directory and files must not be symlinks; limit read permissions to the PHP runtime. Do not put these reports under the document root. Visit `/control/admin/jgu_image_review.php` while signed in as an administrator. Access and failure metadata are written to the PHP error log. Do not enable on production without verifying log handling, session permissions, TLS, and actual report schemas.

The viewer intentionally has no deletion, quarantine, restoration, upload, export or mutation actions. A missing DB reference is not evidence an image is unused; archived, external, static or cached references can remain. Confirm live behavior in a staging browser with both administrator and nonadministrator accounts. Automated tests cover only the standalone parser and static checks, not live authentication.
