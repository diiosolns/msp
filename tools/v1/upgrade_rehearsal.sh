#!/usr/bin/env bash
# V1 upgrade rehearsal on disposable local databases (never production).
#
#   tools/v1/upgrade_rehearsal.sh <source_db> [work_dir]
#
# <source_db> is a local copy of the installation (e.g. a sanitised dump loaded with
# tools/v1/sanitise_dump.sh). It is only read. The script:
#   1. backs up <source_db> with mariadb-dump and fingerprints it;
#   2. loads the backup into msp_rehearsal_a and interrupts the upgrade twice
#      (before step N, and after step M's DDL committed but before its checkpoint),
#      checking after each interruption that no data changed;
#   3. resumes to completion, re-runs (must be a no-op), audits, and compares fingerprints;
#   4. restores the backup into msp_rehearsal_b and proves it equals the source.
# Reports and backups stay in work_dir (default storage/app/private/v1-upgrade/rehearsal), which is
# git-ignored: they contain customer data.
set -euo pipefail
SRC=${1:?source database}
WORK=${2:-storage/app/private/v1-upgrade/rehearsal}
A=msp_rehearsal_a
B=msp_rehearsal_b
cd "$(dirname "$0")/../.."
mkdir -p "$WORK"
art() { DB_DATABASE="$1" php artisan "${@:2}"; }
fresh_db() { mariadb -e "DROP DATABASE IF EXISTS \`$1\`; CREATE DATABASE \`$1\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"; }
engines() { mariadb -N -e "SELECT CONCAT(engine,'=',COUNT(*)) FROM information_schema.tables WHERE table_schema='$1' GROUP BY engine" | tr '\n' ' '; }
fks() { mariadb -N -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='$1'"; }
compare() { php artisan v1:fingerprint --compare="$1" --compare="$2" --allow='report_exports.tenant_id=bigint(20) unsigned NULL'; }

echo "== 1. backup and fingerprint $SRC"
mariadb-dump --single-transaction --routines --triggers --hex-blob "$SRC" > "$WORK/backup.sql"
sha256sum "$WORK/backup.sql" > "$WORK/backup.sql.sha256"
art "$SRC" v1:fingerprint --output="$WORK/fp_source.json" >/dev/null
echo "source: $(engines "$SRC")fks=$(fks "$SRC")"

echo "== 2. interrupted upgrade on $A"
fresh_db $A
mariadb $A < "$WORK/backup.sql"
art $A v1:schema-audit --output="$WORK/audit_before.json" | tail -n +1
if V1_UPGRADE_FAIL_AFTER_STEPS=20 art $A migrate --force >"$WORK/run1.log" 2>&1; then echo "expected interruption 1"; exit 1; fi
grep -o 'Injected interruption[^.]*' "$WORK/run1.log" | head -1
echo "after interruption 1: $(engines $A)fks=$(fks $A)"
art $A v1:fingerprint --output="$WORK/fp_interrupt1.json" >/dev/null
compare "$WORK/fp_source.json" "$WORK/fp_interrupt1.json"
if V1_UPGRADE_FAIL_AFTER_STEPS=150 V1_UPGRADE_FAIL_POINT=after_apply art $A migrate --force >"$WORK/run2.log" 2>&1; then echo "expected interruption 2"; exit 1; fi
grep -o 'Injected interruption[^.]*' "$WORK/run2.log" | head -1
echo "after interruption 2: $(engines $A)fks=$(fks $A); ledger: $(mariadb -N $A -e "SELECT GROUP_CONCAT(CONCAT(status,'=',n)) FROM (SELECT status, COUNT(*) n FROM sys_db_upgrade_steps GROUP BY status) s")"
art $A v1:fingerprint --output="$WORK/fp_interrupt2.json" >/dev/null
compare "$WORK/fp_source.json" "$WORK/fp_interrupt2.json"

echo "== 3. resume, re-run, audit, compare"
art $A migrate --force | tail -n 2
art $A v1:schema-upgrade | tail -n 1
echo "after upgrade: $(engines $A)fks=$(fks $A); ledger: $(mariadb -N $A -e "SELECT GROUP_CONCAT(CONCAT(status,'=',n)) FROM (SELECT status, COUNT(*) n FROM sys_db_upgrade_steps GROUP BY status) s")"
art $A v1:schema-audit --output="$WORK/audit_after.json"
art $A v1:fingerprint --output="$WORK/fp_upgraded.json" >/dev/null
# Since Phase 3 the upgrade adds columns, tables and catalogue rows, so the full fingerprint is expected to differ
# (listed for the record). The gate is that every original row is unchanged (Phase 8).
compare "$WORK/fp_source.json" "$WORK/fp_upgraded.json" > "$WORK/fp_upgraded_diff.txt" || true
tail -n 1 "$WORK/fp_upgraded_diff.txt"
tools/v1/original_columns_check.sh "$SRC" "$A"

echo "== 4. restore backup into $B"
sha256sum -c "$WORK/backup.sql.sha256"
fresh_db $B
mariadb $B < "$WORK/backup.sql"
art $B v1:fingerprint --output="$WORK/fp_restored.json" >/dev/null
compare "$WORK/fp_source.json" "$WORK/fp_restored.json"
echo "restored: $(engines $B)fks=$(fks $B)"
echo "REHEARSAL PASSED"
