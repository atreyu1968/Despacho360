#!/usr/bin/env bash
# Source-only utility. SQLite online backup includes committed WAL data.
sqlite_verified_backup() {
    local source="$1" destination="$2" tmp integrity foreign
    [[ -f "$source" && ! -e "$destination" ]] || return 1
    # Paths are passed via SQLite's command line; reject unsafe metacharacters.
    [[ "$source" != *"'"* && "$destination" != *"'"* && "$source" != *$'\n'* && "$destination" != *$'\n'* ]] || return 1
    tmp=$(mktemp "$(dirname "$destination")/.backup.XXXXXXXX") || return 1
    chmod 0600 "$tmp"
    if ! sqlite3 -batch -bail "$source" ".timeout 10000" ".backup '$tmp'" ||
       ! integrity=$(sqlite3 -batch -bail "$tmp" 'PRAGMA integrity_check;') || [[ "$integrity" != ok ]] ||
       ! foreign=$(sqlite3 -batch -bail "$tmp" 'PRAGMA foreign_key_check;') || [[ -n "$foreign" ]]; then
        rm -f -- "$tmp"
        return 1
    fi
    mv -- "$tmp" "$destination"
}
