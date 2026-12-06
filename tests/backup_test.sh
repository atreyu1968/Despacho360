#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
source "$root/ops/sqlite-backup.sh"
dir=$(mktemp -d)
trap 'rm -rf -- "$dir"' EXIT
sqlite3 "$dir/live.sqlite" 'PRAGMA foreign_keys=ON; CREATE TABLE parent(id INTEGER PRIMARY KEY); CREATE TABLE child(id INTEGER PRIMARY KEY,parent_id INTEGER REFERENCES parent(id)); INSERT INTO parent VALUES(1); INSERT INTO child VALUES(1,1);' >/dev/null
sqlite_verified_backup "$dir/live.sqlite" "$dir/copy.sqlite"
[[ $(stat -c %a "$dir/copy.sqlite") == 600 ]]
[[ $(sqlite3 "$dir/copy.sqlite" 'SELECT count(*) FROM child;') == 1 ]]
sqlite3 "$dir/live.sqlite" 'DELETE FROM child;'
[[ $(sqlite3 "$dir/copy.sqlite" 'SELECT count(*) FROM child;') == 1 ]]
if sqlite_verified_backup "$dir/live.sqlite" "$dir/copy.sqlite"; then exit 1; fi
sqlite3 "$dir/live.sqlite" 'PRAGMA foreign_keys=OFF; INSERT INTO child VALUES(2,999);'
if sqlite_verified_backup "$dir/live.sqlite" "$dir/invalid.sqlite"; then exit 1; fi
[[ ! -e "$dir/invalid.sqlite" ]]
echo 'OK: copia SQLite independiente, permisos privados, protección contra sobrescritura y detección de referencias inválidas.'
