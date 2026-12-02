#!/bin/bash
# Build the release archives from the committed tree:
#   dist/SubjectsPlus-<version>.zip, .tar.gz, SHA256SUMS.txt, sbom.cdx.json
# Development/test files are excluded via .gitattributes (export-ignore). The script refuses to
# package a tree with uncommitted changes, local configuration or development dependencies.
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=$(php -r 'include "control/includes/version.php"; echo $sp_version;')
NAME="SubjectsPlus-$VERSION"
[ -z "$(git status --porcelain --untracked-files=no)" ] || { echo "Commit your changes first." >&2; exit 1; }
for f in control/includes/config.php control/includes/.installed control/includes/install-code.php; do
  git ls-files --error-unmatch "$f" >/dev/null 2>&1 && { echo "$f is tracked: refusing to package a local configuration" >&2; exit 1; }
done
git ls-files lib/vendor | grep -qE '^lib/vendor/(phpunit|sebastian|phpstan|squizlabs)/' && { echo "development packages in lib/vendor" >&2; exit 1; }
php tools/institution-audit.php >/dev/null || { echo "institution-specific references found (php tools/institution-audit.php)" >&2; exit 1; }

rm -rf dist && mkdir -p dist
git archive --format=tar --prefix="$NAME/" HEAD | gzip -9n > "dist/$NAME.tar.gz"
git archive --format=zip --prefix="$NAME/" -9 HEAD > "dist/$NAME.zip"
python3 -I build/sbom.py "$VERSION" "$(git rev-parse HEAD)" > dist/sbom.cdx.json
(cd dist && sha256sum "$NAME.tar.gz" "$NAME.zip" sbom.cdx.json > SHA256SUMS.txt)
# sanity: the archive contains no test/dev files and installs from scratch (see docs/PRODUCTION-ACCEPTANCE.md)
if tar -tzf "dist/$NAME.tar.gz" | grep -qE "^$NAME/(tests|build/dev-tools|node_modules)/|^$NAME/package\.json$"; then echo "dev files in archive" >&2; exit 1; fi
cat dist/SHA256SUMS.txt
