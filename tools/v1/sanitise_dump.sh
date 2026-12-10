#!/usr/bin/env bash
# Usage: tools/v1/sanitise_dump.sh <export.sql> <scratch_db> [mysql client args...]
# Restores the export into a NEW scratch database and masks it. Refuses to reuse a database.
set -euo pipefail
dump="$1"; db="$2"; shift 2
[[ "$db" =~ ^msp_[a-z0-9_]+$ ]] || { echo "scratch db name must match msp_*" >&2; exit 1; }
mariadb "$@" -e "CREATE DATABASE \`$db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb "$@" "$db" < "$dump"
hash=$(php -r 'echo password_hash(getenv("MSP_DEV_PASSWORD") ?: "Password@123", PASSWORD_BCRYPT, ["cost"=>12]);')
sed "s#^SET @dev_hash = .*#SET @dev_hash = '${hash}';#" "$(dirname "$0")/sanitise_dump.sql" | mariadb "$@" "$db"
echo "sanitised $db"
