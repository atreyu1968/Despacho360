#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
umask 077
exec 9>/run/lock/despacho360-maintenance.lock
flock -n 9 || { echo 'Otra operación de mantenimiento está activa.'; exit 1; }
source /opt/despacho360/ops/sqlite-backup.sh
install -d -m 0700 /var/backups/despacho360
dest="/var/backups/despacho360/despacho-$(date +%Y%m%d-%H%M%S)-$$.sqlite"
sqlite_verified_backup /var/lib/despacho360/despacho.sqlite "$dest"
sha256sum "$dest" > "$dest.sha256"
echo "Copia verificada: $dest"
echo 'Incluye documentos en SQLite; no incluye claves API ni contraseña de administrador.'
