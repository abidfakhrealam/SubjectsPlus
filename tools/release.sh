#!/usr/bin/env bash
# Release helper. Run from the repository root (Linux or Git Bash on Windows; needs GNU sed).
#
#   tools/release.sh bump 4.8.5      set the release number everywhere it is kept, and add a
#                                    "## 4.8.5 — <today>" section to CHANGELOG.md if there is none
#   tools/release.sh check 4.8.5     check that every file says 4.8.5 and the changelog has its section
#   tools/release.sh publish 4.8.5   after the pull request is merged: check that main is clean, up to date
#                                    and says 4.8.5, then create the GitHub release (and its v4.8.5 tag)
#                                    as YOU with gh. The release workflow then builds and attaches the
#                                    archives to that release.
#
# The release number lives in: control/includes/version.php (the one the application reads),
# composer.json, composer.lock (content-hash), package.json, package-lock.json,
# lib/vendor/composer/installed.php, lib/SubjectsPlus/Core/Version.php (fallback) and the example
# in .github/workflows/release.yml.
set -euo pipefail

cmd=${1:-}
v=${2:-}
[[ "$cmd" =~ ^(bump|check|publish)$ && "$v" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { sed -n '2,12p' "$0"; exit 2; }
cd "$(dirname "$0")/.."

current() { sed -n "s/^\$sp_version = '\([^']*\)';.*/\1/p" control/includes/version.php; }

check() {
  local bad=0 want=$1
  expect() { # file, grep -F pattern
    if ! grep -qF -- "$2" "$1"; then echo "  ✗ $1 does not contain: $2"; bad=1; else echo "  ✓ $1"; fi
  }
  expect control/includes/version.php "\$sp_version = '$want';"
  expect composer.json "\"version\": \"$want\""
  expect package.json "\"version\": \"$want\""
  expect package-lock.json "\"version\": \"$want\""
  expect lib/vendor/composer/installed.php "'pretty_version' => '$want'"
  expect lib/SubjectsPlus/Core/Version.php "RELEASE = '$want'"
  expect .github/workflows/release.yml "SubjectsPlus-$want.zip"
  if grep -qE "^## $want — [0-9]{4}-[0-9]{2}-[0-9]{2}" CHANGELOG.md; then echo "  ✓ CHANGELOG.md has a dated \"## $want — …\" section"
  else echo "  ✗ CHANGELOG.md needs a section headed \"## $want — YYYY-MM-DD\""; bad=1; fi
  if command -v composer >/dev/null 2>&1; then
    if composer validate --no-check-publish --no-check-all -q 2>/dev/null; then echo "  ✓ composer.lock matches composer.json"
    else echo "  ✗ composer.lock is out of date: run  composer update --lock"; bad=1; fi
  fi
  if command -v php >/dev/null 2>&1; then
    if php tools/theme-pages.php status >/dev/null 2>&1; then echo "  ✓ built-in themes are up to date with base"
    else echo "  ✗ a built-in theme has copies to update or merge: php tools/theme-pages.php status"; bad=1; fi
  fi
  return $bad
}

case "$cmd" in
bump)
  old=$(current)
  [ "$old" != "$v" ] || { echo "Already $v"; check "$v"; exit $?; }
  echo "Changing $old -> $v"
  sed -i "s/^\$sp_version = '[^']*';/\$sp_version = '$v';/" control/includes/version.php
  sed -i "0,/\"version\": \"[^\"]*\"/s//\"version\": \"$v\"/" composer.json package.json
  # package-lock.json: the package's own version, at the top and under "packages" → ""
  awk -v v="$v" 'n<2 && /"version": "/ { sub(/"version": "[^"]*"/, "\"version\": \"" v "\""); n++ } { print }' package-lock.json > package-lock.json.tmp && mv package-lock.json.tmp package-lock.json
  sed -i "s/'pretty_version' => '$old'/'pretty_version' => '$v'/g; s/'version' => '$old\.0'/'version' => '$v.0'/g" lib/vendor/composer/installed.php
  sed -i "s/RELEASE = '[^']*'/RELEASE = '$v'/" lib/SubjectsPlus/Core/Version.php
  sed -i "s/SubjectsPlus-[0-9.]*\.zip --repo/SubjectsPlus-$v.zip --repo/" .github/workflows/release.yml
  if ! grep -qE "^## $v " CHANGELOG.md; then
    { sed -n '1p' CHANGELOG.md; printf '\n## %s — %s\n\n- \n' "$v" "$(date +%F)"; sed '1d' CHANGELOG.md; } > CHANGELOG.md.tmp && mv CHANGELOG.md.tmp CHANGELOG.md
    echo "Added a \"## $v\" section to CHANGELOG.md: write the notes there."
  fi
  if command -v composer >/dev/null 2>&1; then composer update --lock --no-install -q || true
  else echo "composer is not installed here: run  composer update --lock  before committing (it updates the lock hash)."; fi
  check "$v" || true
  ;;
check)
  echo "Release $v:"; check "$v"
  ;;
publish)
  command -v gh >/dev/null || { echo "gh (GitHub CLI) is needed"; exit 1; }
  [ "$(git rev-parse --abbrev-ref HEAD)" = main ] || { echo "Switch to main first: git checkout main && git pull"; exit 1; }
  [ -z "$(git status --porcelain)" ] || { echo "main has uncommitted changes"; exit 1; }
  git fetch -q origin --tags
  [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || { echo "main is not the same as origin/main: git pull (or push) first"; exit 1; }
  ! git rev-parse -q --verify "refs/tags/v$v" >/dev/null || { echo "Tag v$v already exists"; exit 1; }
  ! gh release view "v$v" >/dev/null 2>&1 || { echo "A release v$v already exists on GitHub"; exit 1; }
  echo "Checking that main is release $v:"; check "$v" || { echo "Not releasing: merge the $v changes into main first."; exit 1; }
  notes=$(mktemp)
  awk -v v="$v" 'index($0, "## " v " ") == 1 {f=1; next} /^## / && f {exit} f' CHANGELOG.md > "$notes"
  gh release create "v$v" --target "$(git rev-parse HEAD)" --title "SubjectsPlus $v" --notes-file "$notes"
  rm -f "$notes"
  echo "Release v$v created. The release workflow now builds the archives and attaches them:"
  echo "  gh run list --workflow release.yml --limit 1"
  ;;
esac
