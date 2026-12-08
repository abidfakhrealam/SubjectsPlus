#!/usr/bin/env bash
# Scheduled backups of a SubjectsPlus site (4.8.8): the database and the site's own files, kept for a number of days
# and weeks, optionally copied to another server. Admin → Site Health shows when the last backup ran.
#
#   sudo bash tools/backup.sh [--site DIR] [--dest DIR] [--keep-daily N] [--keep-weekly N] [--copy-to TARGET] [--db-only]
#
#   --site         the SubjectsPlus folder (default: the folder this script is in)
#   --dest         where backups go (default /var/backups/subjectsplus/scheduled)
#   --keep-daily   daily backups to keep (default 7); --keep-weekly  Sunday backups to keep (default 4)
#   --copy-to      also copy each backup with rsync, e.g. backup@nas:/backups/sp/ (key-based ssh)
#   --db-only      only the database (no files)
#
# Nightly with cron (as root), e.g. /etc/cron.d/subjectsplus-backup:
#   30 2 * * * root bash /var/www/sp/tools/backup.sh --site /var/www/sp >> /var/log/subjectsplus-backup.log 2>&1
#
# Files kept: control/includes/config.php, .installed, .htaccess files, assets/users, assets/records,
# assets/images (thumbnails, covers, uploads), your own themes and plugins. The program files are not kept: they come
# from the release. Restore: gunzip -c database.sql.gz | mysql DB; tar -xzf files.tar.gz -C <site folder>
set -euo pipefail

say() { printf '%s  %s\n' "$(date '+%F %T')" "$*"; }
die() { say "ERROR: $*" >&2; exit 1; }

SITE=$(cd "$(dirname "$0")/.." && pwd); DEST=/var/backups/subjectsplus/scheduled; DAILY=7; WEEKLY=4; COPY=""; DBONLY=0
while [ $# -gt 0 ]; do
  case "$1" in
    --site) SITE=${2%/}; shift 2 ;;
    --dest) DEST=${2%/}; shift 2 ;;
    --keep-daily) DAILY=$2; shift 2 ;;
    --keep-weekly) WEEKLY=$2; shift 2 ;;
    --copy-to) COPY=$2; shift 2 ;;
    --db-only) DBONLY=1; shift ;;
    -h|--help) sed -n '2,19p' "$0"; exit 0 ;;
    *) die "Unknown option: $1" ;;
  esac
done
[[ "$DAILY" =~ ^[0-9]+$ && "$WEEKLY" =~ ^[0-9]+$ && "$DAILY" -ge 1 ]] || die "--keep-daily (1 or more) and --keep-weekly must be numbers."
[ -f "$SITE/control/includes/config.php" ] || die "$SITE/control/includes/config.php not found (use --site)."
for c in php mysqldump gzip tar; do command -v $c >/dev/null || die "$c is not installed"; done

STATUS=$SITE/assets/cache/backup-status.json
status() { # result, message, folder: read by Admin → Site Health
  mkdir -p "$(dirname "$STATUS")"
  php -r 'echo json_encode(array("at" => date("c"), "result" => $argv[1], "message" => $argv[2], "folder" => $argv[3], "size" => (int) $argv[4]));' -- "$1" "$2" "$3" "${4:-0}" > "$STATUS.tmp" && mv "$STATUS.tmp" "$STATUS"
  chmod 644 "$STATUS"
}
trap 'status failed "The backup stopped with an error (see the cron log)." "" 0' ERR

# the database settings, read the way the application reads them (environment variables first)
eval "$(cd "$SITE" && php -r '
  error_reporting(0); include "control/includes/config.php";
  foreach (array("SP_DB_HOST" => "hname", "SP_DB_PORT" => "db_port", "SP_DB_NAME" => "dbName_SPlus", "SP_DB_USER" => "uname", "SP_DB_PASSWORD" => "pword") as $env => $var) {
    $v = getenv($env) !== false ? getenv($env) : (isset($$var) ? $$var : "");
    echo "DB_" . strtoupper($var) . "=" . escapeshellarg((string) $v) . "\n";
  }')"
MYCNF=$(mktemp); chmod 600 "$MYCNF"; trap 'rm -f "$MYCNF"' EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "$DB_HNAME" "${DB_DB_PORT:-3306}" "$DB_UNAME" "${DB_PWORD//\"/\\\"}" > "$MYCNF"

STAMP=$(date +%Y%m%d-%H%M%S)
KIND=daily; [ "$(date +%u)" = 7 ] && KIND=weekly
OUT=$DEST/$STAMP-$KIND
mkdir -p "$OUT"; chmod 700 "$DEST" "$OUT"
say "Backing up $SITE (database $DB_DBNAME_SPLUS) to $OUT"
mysqldump --defaults-extra-file="$MYCNF" --single-transaction --routines --triggers --no-tablespaces "$DB_DBNAME_SPLUS" | gzip > "$OUT/database.sql.gz"
gunzip -t "$OUT/database.sql.gz"
if [ "$DBONLY" = 0 ]; then
  list=()
  for p in control/includes/config.php control/includes/.installed .htaccess subjects/.htaccess assets/users assets/records assets/images; do
    [ -e "$SITE/$p" ] && list+=("$p")
  done
  for d in "$SITE"/subjects/themes/*/; do
    t=$(basename "$d"); case "$t" in base|mosaic|atlas|ledger|commons|verdigris|jgu|splux) ;; *) list+=("subjects/themes/$t") ;; esac
  done
  for d in "$SITE"/plugins/*/; do [ -d "$d" ] && list+=("plugins/$(basename "$d")"); done
  tar -czf "$OUT/files.tar.gz" -C "$SITE" "${list[@]}"
fi
grep -F sp_version "$SITE/control/includes/version.php" > "$OUT/version.txt" || true
( cd "$OUT" && sha256sum ./* > SHA256SUMS.txt )
SIZE=$(du -sb "$OUT" | cut -f1)
say "Done: $(du -sh "$OUT" | cut -f1)"

# keep the newest N daily and N weekly backups
prune() { { ls -1d "$DEST"/*-"$1" 2>/dev/null || true; } | sort -r | tail -n +"$(( $2 + 1 ))" | while read -r old; do say "Removing old backup $old"; rm -rf "$old"; done; }
prune daily "$DAILY"
prune weekly "$WEEKLY"

if [ -n "$COPY" ]; then
  command -v rsync >/dev/null || die "rsync is not installed (needed for --copy-to)"
  say "Copying to $COPY"
  rsync -a --delete "$DEST"/ "$COPY" || { status warning "Backup made, but the copy to $COPY failed." "$OUT" "$SIZE"; die "rsync to $COPY failed"; }
fi
trap - ERR
status ok "Database$([ "$DBONLY" = 0 ] && echo ' and files')$([ -n "$COPY" ] && echo ", copied to $COPY")" "$OUT" "$SIZE"
