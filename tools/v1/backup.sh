#!/usr/bin/env bash
# V1 backup: database dump, data fingerprint and private/public uploaded files (docs/V1_OPERATIONS.md §5).
#
#   tools/v1/backup.sh [backup_root]        default backup_root: storage/app/private/backups (git-ignored)
#
# Writes <backup_root>/<UTC timestamp>/ (mode 700):
#   db.sql.gz           mariadb-dump --single-transaction (consistent for InnoDB; no downtime needed)
#   fingerprint.json    php artisan v1:fingerprint (row counts, hashes, money totals per table)
#   files.tar.gz        storage/app/private (except backups and upgrade rehearsals) and storage/app/public
#   MANIFEST            version, migrations, row counts, and sha256 of every file above
# The database password is read from the application's configuration into a temporary 0600 option file,
# never from the command line. .env (APP_KEY!) is NOT included: keep a copy of it in a separate safe place,
# because without the same APP_KEY encrypted columns (two-factor secrets, provider credentials) cannot be read.
set -euo pipefail
cd "$(dirname "$0")/../.."
ROOT=${1:-storage/app/private/backups}
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
DIR="$ROOT/$STAMP"
umask 077
mkdir -p "$DIR"
CNF=$(mktemp)
trap 'rm -f "$CNF"' EXIT
DB=$(php tools/v1/db_credentials.php "$CNF")
DUMP=$(command -v mariadb-dump || command -v mysqldump)

echo "== backup of database '$DB' to $DIR"
"$DUMP" --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers --events --hex-blob \
    --default-character-set=utf8mb4 "$DB" | gzip -6 > "$DIR/db.sql.gz"
php artisan v1:fingerprint --output="$DIR/fingerprint.json" >/dev/null
PATHS=()
for d in storage/app/private storage/app/public; do [ -d "$d" ] && PATHS+=("$d"); done
tar -czf "$DIR/files.tar.gz" --exclude='storage/app/private/backups' --exclude='storage/app/private/v1-upgrade' \
    --exclude='storage/app/private/release' "${PATHS[@]}"

{
    echo "created_utc=$STAMP"
    echo "database=$DB"
    echo "version=$(cat VERSION 2>/dev/null || echo unknown)"
    echo "commit=$(git rev-parse HEAD 2>/dev/null || cat REVISION 2>/dev/null || echo unknown)"
    echo "migrations=$(php artisan migrate:status --no-ansi 2>/dev/null | grep -c ' Ran' || true)"
    echo "tables=$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo count($j);' "$DIR/fingerprint.json")"
    (cd "$DIR" && sha256sum db.sql.gz fingerprint.json files.tar.gz)
} > "$DIR/MANIFEST"
gzip -t "$DIR/db.sql.gz"
echo "BACKUP OK: $DIR ($(du -sh "$DIR" | cut -f1)). Copy it off the server; keep .env separately."
