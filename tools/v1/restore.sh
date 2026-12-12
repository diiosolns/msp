#!/usr/bin/env bash
# V1 restore of a tools/v1/backup.sh backup into a database (docs/V1_OPERATIONS.md §5).
#
#   tools/v1/restore.sh <backup_dir> <target_db> [--replace] [--files]
#
# 1. verifies the sha256 of every file against MANIFEST (stops on any mismatch);
# 2. the target database must already exist (on cPanel it is created in "MySQL Databases"; this script never
#    creates or drops a database). It must be empty, unless --replace: then its tables and views are dropped
#    first (use only for the live database during incident recovery, after taking a fresh backup of it);
# 3. loads db.sql.gz and compares v1:fingerprint of the restored database with the backup's: must be 0 differences;
# 4. with --files, extracts files.tar.gz over storage/app (otherwise prints the command).
# Rehearse on a disposable database first, e.g. tools/v1/restore.sh <dir> msp_restore_check.
set -euo pipefail
cd "$(dirname "$0")/../.."
SRC=${1:?backup directory}
TARGET=${2:?target database}
REPLACE=0; FILES=0
for a in "${@:3}"; do case "$a" in --replace) REPLACE=1;; --files) FILES=1;; *) echo "unknown option $a"; exit 2;; esac; done
[[ "$TARGET" =~ ^[A-Za-z0-9_]+$ ]] || { echo "invalid database name"; exit 2; }
CNF=$(mktemp)
trap 'rm -f "$CNF"' EXIT
php tools/v1/db_credentials.php "$CNF" "$TARGET" >/dev/null
CLIENT=$(command -v mariadb || command -v mysql)
sql() { "$CLIENT" --defaults-extra-file="$CNF" "$@"; }

echo "== 1. verify $SRC"
[ -f "$SRC/MANIFEST" ] || { echo "REFUSED: $SRC/MANIFEST not found"; exit 1; }
LISTED=$(grep -cE '^[0-9a-f]{64}  (db\.sql\.gz|fingerprint\.json|files\.tar\.gz)$' "$SRC/MANIFEST" || true)
[ "$LISTED" = "3" ] || { echo "REFUSED: MANIFEST does not list the three backup files"; exit 1; }
if ! (cd "$SRC" && grep -E '^[0-9a-f]{64}  ' MANIFEST | sha256sum -c --quiet -); then
    echo "REFUSED: checksum mismatch"; exit 1
fi
gzip -t "$SRC/db.sql.gz" || { echo "REFUSED: db.sql.gz is damaged"; exit 1; }
echo "checksums OK"

echo "== 2. target $TARGET"
EXISTS=$(sql -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$TARGET'")
[ "$EXISTS" = "1" ] || { echo "REFUSED: database $TARGET does not exist (create it first, e.g. in cPanel)"; exit 1; }
TABLES=$(sql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$TARGET'")
if [ "$TABLES" != "0" ]; then
    if [ "$REPLACE" != "1" ]; then
        echo "REFUSED: $TARGET has $TABLES tables. Restore into an empty database, or pass --replace deliberately."; exit 1
    fi
    DROPS=$(sql -N -e "SELECT CONCAT('DROP ', IF(table_type='VIEW','VIEW','TABLE'), ' IF EXISTS \`', table_name, '\`;') FROM information_schema.tables WHERE table_schema='$TARGET'")
    printf 'SET FOREIGN_KEY_CHECKS=0;\n%s\nSET FOREIGN_KEY_CHECKS=1;\n' "$DROPS" | sql "$TARGET"
    echo "dropped $TABLES tables/views in $TARGET"
fi

echo "== 3. load and compare"
gunzip -c "$SRC/db.sql.gz" | sql "$TARGET"
CHECK=$(mktemp -d)
DB_DATABASE="$TARGET" DB_URL= php artisan v1:fingerprint --output="$CHECK/restored.json" >/dev/null
if ! php artisan v1:fingerprint --compare="$SRC/fingerprint.json" --compare="$CHECK/restored.json" > "$CHECK/compare.txt"; then
    tail -n 20 "$CHECK/compare.txt"; echo "RESTORE CHECK FAILED: the restored data differs from the backup"; exit 1
fi
tail -n 1 "$CHECK/compare.txt"
rm -rf "$CHECK"

if [ "$FILES" = "1" ]; then
    tar -xzf "$SRC/files.tar.gz" && echo "files restored under storage/app"
else
    echo "files not restored: tar -xzf $SRC/files.tar.gz   (from the application root)"
fi
echo "RESTORE OK into $TARGET"
