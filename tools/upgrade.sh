#!/usr/bin/env bash
# One-command upgrade of a SubjectsPlus site (4.8.7). Run on the web server as root (sudo).
#
#   sudo bash tools/upgrade.sh check   [--site DIR]                 what would happen; changes nothing
#   sudo bash tools/upgrade.sh upgrade VERSION [--site DIR] [--zip FILE] [--repo OWNER/NAME] [--web-user USER] [--yes]
#   sudo bash tools/upgrade.sh rollback [--site DIR] [--yes]         back to the files and database before the last upgrade
#
# upgrade:
#   1. checks the site (config.php, database connection, free disk space) and that VERSION is newer
#   2. backs up the database (mysqldump) and the whole folder to /var/backups/subjectsplus/<date>-<old version>/
#   3. downloads SubjectsPlus-VERSION.zip and SHA256SUMS.txt from the GitHub release (or uses --zip) and checks the sum
#   4. unpacks it next to the site and copies what belongs to the site: config.php, .installed, subjects/.htaccess,
#      assets/users, assets/records, assets/images/{guide_thumbs,video_thumbs,collections}, your own theme folders
#      and plugin folders
#   5. swaps the folders (the old one stays as DIR-VERSION_OLD), applies the database updates and checks the schema
#   6. if any database step fails: puts the old folder and the database back, and says so
#
# Nothing is deleted: old folders and backups stay until you remove them.
set -euo pipefail

say()  { printf '\033[1m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[33m!!  %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[31mxx  %s\033[0m\n' "$*" >&2; exit 1; }

CMD=${1:-}; shift || true
VERSION=""
if [ "$CMD" = "upgrade" ]; then VERSION=${1:-}; shift || true; fi
SITE=/var/www/sp; ZIP=""; REPO=abidfakhrealam/SubjectsPlus; WEBUSER=www-data; YES=0
BACKROOT=/var/backups/subjectsplus
while [ $# -gt 0 ]; do
  case "$1" in
    --site) SITE=${2%/}; shift 2 ;;
    --zip) ZIP=$2; shift 2 ;;
    --repo) REPO=$2; shift 2 ;;
    --web-user) WEBUSER=$2; shift 2 ;;
    --backups) BACKROOT=${2%/}; shift 2 ;;
    --yes|-y) YES=1; shift ;;
    *) die "Unknown option: $1" ;;
  esac
done
case "$CMD" in check|upgrade|rollback) ;; *) sed -n '2,20p' "$0"; exit 2 ;; esac
[ "$CMD" != upgrade ] || [[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "Give the version to install, e.g.: upgrade 4.8.7"
[ "$(id -u)" = 0 ] || die "Run with sudo (the files belong to $WEBUSER and the backup goes to $BACKROOT)."
for c in php mysql mysqldump unzip sha256sum tar; do command -v $c >/dev/null || die "$c is not installed"; done

CONF=$SITE/control/includes/config.php
[ -f "$CONF" ] || die "$CONF not found. Use --site to point at the SubjectsPlus folder."
id "$WEBUSER" >/dev/null 2>&1 || die "Web server user $WEBUSER does not exist (use --web-user)."

# the running version and the database settings, read the way the application reads them
current() { sed -n "s/^\$sp_version = '\([^']*\)';.*/\1/p" "$1/control/includes/version.php"; }
OLD=$(current "$SITE")
eval "$(cd "$SITE" && php -r '
  error_reporting(0); include "control/includes/config.php";
  foreach (array("SP_DB_HOST" => "hname", "SP_DB_PORT" => "db_port", "SP_DB_NAME" => "dbName_SPlus", "SP_DB_USER" => "uname", "SP_DB_PASSWORD" => "pword") as $env => $var) {
    $v = getenv($env) !== false ? getenv($env) : (isset($$var) ? $$var : "");
    echo "DB_" . strtoupper($var) . "=" . escapeshellarg((string) $v) . "\n";
  }')"
MYCNF=$(mktemp); chmod 600 "$MYCNF"; trap 'rm -f "$MYCNF"' EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "$DB_HNAME" "${DB_DB_PORT:-3306}" "$DB_UNAME" "${DB_PWORD//\"/\\\"}" > "$MYCNF"
mysql --defaults-extra-file="$MYCNF" -e 'SELECT 1' "$DB_DBNAME_SPLUS" >/dev/null 2>&1 || die "Cannot connect to database $DB_DBNAME_SPLUS with the settings in config.php."

newer() { [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -1)" = "$1" ]; }
migrate() { (cd "$1" && sudo -u "$WEBUSER" php tools/migrate.php "${@:2}"); }

if [ "$CMD" = check ]; then
  say "Site $SITE: SubjectsPlus $OLD, database $DB_DBNAME_SPLUS on $DB_HNAME"
  migrate "$SITE" --preflight || true
  echo "Free space next to the site: $(df -h --output=avail "$(dirname "$SITE")" | tail -1 | tr -d ' ')"
  echo "Backups would go to: $BACKROOT"
  ls -d "$SITE"-[0-9]* 2>/dev/null | sed 's/^/Earlier folder kept: /' || true
  exit 0
fi

# put the database back exactly as dumped: tables added since (by an update) are removed first
restore_db() {
  local tables
  tables=$(mysql --defaults-extra-file="$MYCNF" -N -B -e "SELECT CONCAT('\`', table_name, '\`') FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'" "$DB_DBNAME_SPLUS" | paste -sd, -)
  [ -z "$tables" ] || mysql --defaults-extra-file="$MYCNF" -e "SET FOREIGN_KEY_CHECKS = 0; DROP TABLE $tables" "$DB_DBNAME_SPLUS"
  gunzip -c "$1" | mysql --defaults-extra-file="$MYCNF" "$DB_DBNAME_SPLUS"
}

confirm() { [ "$YES" = 1 ] && return 0; read -r -p "$1 [y/N] " a; [[ "$a" =~ ^[yY] ]] || die "Stopped; nothing changed."; }

# ---------------------------------------------------------------- rollback
if [ "$CMD" = rollback ]; then
  LAST=$(ls -1d "$BACKROOT"/*/ 2>/dev/null | sort | tail -1); LAST=${LAST%/}
  [ -n "$LAST" ] && [ -f "$LAST/info" ] || die "No backup found in $BACKROOT."
  # shellcheck disable=SC1091
  . "$LAST/info"
  [ "$B_SITE" = "$SITE" ] || die "The last backup ($LAST) is of $B_SITE, not $SITE."
  [ -d "$B_OLDDIR" ] || die "The previous folder $B_OLDDIR is gone; restore by hand from $LAST (site.tar.gz, database.sql.gz)."
  say "Back to SubjectsPlus $B_OLD: folder $B_OLDDIR and the database dump of $(basename "$LAST")"
  warn "Changes made on the site since the upgrade (guides, records, settings) are lost."
  confirm "Roll back?"
  mv "$SITE" "$SITE-rolledback-$(date +%Y%m%d%H%M%S)"
  mv "$B_OLDDIR" "$SITE"
  restore_db "$LAST/database.sql.gz"
  say "Done: $SITE is SubjectsPlus $(current "$SITE") again. Reload the web server (systemctl reload apache2 or php-fpm)."
  exit 0
fi

# ---------------------------------------------------------------- upgrade
newer "$VERSION" "$OLD" || die "The site already runs $OLD; $VERSION is not newer."
NEW_DIR=$SITE-$VERSION.new
OLD_DIR=$SITE-$OLD
[ ! -e "$NEW_DIR" ] || die "$NEW_DIR already exists (an earlier attempt?). Remove it first."
[ ! -e "$OLD_DIR" ] || die "$OLD_DIR already exists. Rename or remove it first."
need=$(( $(du -sm "$SITE" | cut -f1) * 3 + 200 ))
avail=$(df -m --output=avail "$(dirname "$SITE")" | tail -1 | tr -d ' ')
[ "$avail" -gt "$need" ] || die "Not enough disk space: $avail MB free, about $need MB needed."
say "Upgrade $SITE from SubjectsPlus $OLD to $VERSION (database $DB_DBNAME_SPLUS)"
migrate "$SITE" --preflight || die "The preflight check found a problem (above); nothing changed."
confirm "Continue?"

STAMP=$(date +%Y%m%d-%H%M%S)
BK=$BACKROOT/$STAMP-$OLD
mkdir -p "$BK"; chmod 700 "$BACKROOT" "$BK"
say "1/5 Backing up the database and the files to $BK"
mysqldump --defaults-extra-file="$MYCNF" --single-transaction --routines --triggers "$DB_DBNAME_SPLUS" | gzip > "$BK/database.sql.gz"
gunzip -t "$BK/database.sql.gz"
tar -czf "$BK/site.tar.gz" -C "$(dirname "$SITE")" "$(basename "$SITE")"
printf 'B_SITE=%q\nB_OLD=%q\nB_NEW=%q\nB_OLDDIR=%q\n' "$SITE" "$OLD" "$VERSION" "$OLD_DIR" > "$BK/info"

say "2/5 Getting SubjectsPlus $VERSION"
WORK=$(mktemp -d)
if [ -z "$ZIP" ]; then
  command -v curl >/dev/null || die "curl is not installed (or give the archive with --zip)"
  base=https://github.com/$REPO/releases/download/v$VERSION
  curl -fsSL -o "$WORK/SubjectsPlus-$VERSION.zip" "$base/SubjectsPlus-$VERSION.zip" || die "Could not download $base/SubjectsPlus-$VERSION.zip"
  curl -fsSL -o "$WORK/SHA256SUMS.txt" "$base/SHA256SUMS.txt" || die "Could not download SHA256SUMS.txt"
  (cd "$WORK" && sha256sum -c --ignore-missing SHA256SUMS.txt) || die "The download does not match SHA256SUMS.txt; nothing changed."
  ZIP=$WORK/SubjectsPlus-$VERSION.zip
else
  [ -f "$ZIP" ] || die "$ZIP not found"
  warn "Using $ZIP as given: its checksum is not checked."
fi
unzip -q "$ZIP" -d "$WORK/x"
SRC=$(find "$WORK/x" -mindepth 1 -maxdepth 1 -type d | head -1)
[ -f "$SRC/control/includes/version.php" ] || die "The archive does not look like SubjectsPlus."
[ "$(current "$SRC")" = "$VERSION" ] || die "The archive is SubjectsPlus $(current "$SRC"), not $VERSION."
mv "$SRC" "$NEW_DIR"

say "3/5 Copying this site's own files into the new version"
copy() { if [ -e "$SITE/$1" ]; then mkdir -p "$(dirname "$NEW_DIR/$1")"; rm -rf "${NEW_DIR:?}/$1"; cp -a "$SITE/$1" "$NEW_DIR/$1"; echo "    $1"; fi; }
for p in control/includes/config.php control/includes/.installed subjects/.htaccess .htaccess .user.ini \
         assets/users assets/records assets/images/guide_thumbs assets/images/video_thumbs assets/images/collections; do copy "$p"; done
for d in "$SITE"/subjects/themes/*/; do t=$(basename "$d"); [ -d "$NEW_DIR/subjects/themes/$t" ] || copy "subjects/themes/$t"; done
for d in "$SITE"/plugins/*/; do [ -d "$d" ] || continue; t=$(basename "$d"); [ -d "$NEW_DIR/plugins/$t" ] || copy "plugins/$t"; done
rm -rf "${NEW_DIR:?}"/assets/cache/sp-*
chown -R "$WEBUSER:$WEBUSER" "$NEW_DIR"

say "4/5 Switching to the new version"
mv "$SITE" "$OLD_DIR"
mv "$NEW_DIR" "$SITE"

restore() {
  warn "$1"
  warn "Putting the previous version back…"
  mv "$SITE" "$SITE-$VERSION.failed-$STAMP"
  mv "$OLD_DIR" "$SITE"
  restore_db "$BK/database.sql.gz"
  die "The site runs SubjectsPlus $OLD again with its database as it was. The failed copy is $SITE-$VERSION.failed-$STAMP."
}
say "5/5 Database updates"
migrate "$SITE" || restore "A database update failed (above)."
migrate "$SITE" --verify || restore "The database does not match SubjectsPlus $VERSION after the updates (above)."
(cd "$SITE" && sudo -u "$WEBUSER" php tools/theme-pages.php status) || warn "Theme pages: see above (your own themes may need: php tools/theme-pages.php update <theme>)."
rm -rf "$WORK"

say "Done: SubjectsPlus $VERSION. Reload the web server: systemctl reload apache2 (or php-fpm)."
echo "    Previous version: $OLD_DIR   Backup: $BK"
echo "    Undo:  sudo bash $SITE/tools/upgrade.sh rollback --site $SITE"
