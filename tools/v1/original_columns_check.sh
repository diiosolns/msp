#!/usr/bin/env bash
# Phase 8: after an upgrade, every row of every table of <source_db> must be unchanged in <upgraded_db>, compared on
# the source's own columns (new columns, tables and indexes are ignored). Only the catalogue tables listed in
# APPEND_ONLY may gain rows, and there the rows that already existed must still be identical.
#
#   tools/v1/original_columns_check.sh <source_db> <upgraded_db>
set -euo pipefail
SRC=${1:?source database}; DST=${2:?upgraded database}
APPEND_ONLY=" migrations sys_permissions sys_role_permissions sys_user_permissions "
q() { mariadb -N "$@"; }
digest() { # db table columns where
  q "$1" -e "SET SESSION group_concat_max_len=1073741824; SELECT COUNT(*), MD5(GROUP_CONCAT(MD5(CONCAT_WS('|',$3)) ORDER BY MD5(CONCAT_WS('|',$3)) SEPARATOR '')) FROM \`$2\` WHERE $4"
}
fail=0; tables=0
for t in $(q -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$SRC' ORDER BY 1"); do
  tables=$((tables+1))
  cols=$(q -e "SELECT GROUP_CONCAT(CONCAT('\`',column_name,'\`') ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema='$SRC' AND table_name='$t'")
  where=1
  if [[ "$APPEND_ONLY" == *" $t "* ]]; then
    max=$(q "$SRC" -e "SELECT COALESCE(MAX(id),0) FROM \`$t\`"); where="id<=$max"
  fi
  a=$(digest "$SRC" "$t" "$cols" 1); b=$(digest "$DST" "$t" "$cols" "$where")
  if [ "$a" != "$b" ]; then echo "CHANGED $t: $a -> $b"; fail=1; fi
  if [[ "$APPEND_ONLY" == *" $t "* ]]; then
    added=$(( $(q "$DST" -e "SELECT COUNT(*) FROM \`$t\`") - $(q "$SRC" -e "SELECT COUNT(*) FROM \`$t\`") ))
    echo "appended $t: $added row(s)"
  fi
done
echo "$tables tables compared on their original columns"
[ $fail -eq 0 ] && echo "ORIGINAL ROWS UNCHANGED" || { echo "ORIGINAL ROWS CHANGED"; exit 1; }
