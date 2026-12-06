#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
umask 077
exec 9>/run/lock/despacho360-maintenance.lock
flock -n 9 || { echo 'Otra operación de mantenimiento está activa.'; exit 1; }
cd /opt/despacho360
[[ -z $(git status --porcelain) ]] || { echo 'Existen cambios locales. Actualización cancelada.'; exit 1; }
dir=/var/lib/despacho360
[[ ! -e "$dir/maintenance.flag" ]] || { echo 'Mantenimiento pendiente. Revíselo antes de actualizar.'; exit 1; }
git fetch origin main
old=$(git rev-parse HEAD); next=$(git rev-parse origin/main)
git merge-base --is-ancestor "$old" "$next" || { echo 'No se admite una actualización divergente.'; exit 1; }
stage=$(mktemp -d)
trap 'rm -rf -- "$stage"' EXIT
# Validate new files before touching the installed code or data.
git archive "$next" | tar -x -C "$stage"
find "$stage/public" -name '*.php' -print0 | xargs -0 -n1 php -l
source "$stage/ops/sqlite-backup.sh"
install -d -m 0700 /var/backups/despacho360
backup="/var/backups/despacho360/pre-actualizacion-$(date +%Y%m%d-%H%M%S)-$$.sqlite"
# Use a dedicated test database, never migrate the live database during preflight.
testdir=$(mktemp -d "$stage/validation.XXXXXXXX")
chmod 0755 "$stage"; chown www-data:www-data "$testdir"
if [[ -f "$dir/despacho.sqlite" ]]; then
    sqlite_verified_backup "$dir/despacho.sqlite" "$testdir/despacho.sqlite"
    chown www-data:www-data "$testdir/despacho.sqlite"
fi
chmod 0750 "$testdir"
# git archive extracted with restrictive umask; allow only traversal/read of staged public code.
chmod -R a+rX "$stage/public"
runuser -u www-data -- env DESPACHO_DATA_DIR="$testdir" DESPACHO_ADMIN_HASH_FILE=/etc/despacho360/admin.hash php "$stage/public/index.php" health-check
version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
fpm="php$version-fpm"
timer_active=0
systemctl is-active --quiet despacho360-mail.timer && timer_active=1
touch "$dir/maintenance.flag"
trap 'echo "Actualización interrumpida: mantenimiento activo. Revise las copias y los servicios antes de reabrir."' ERR
if (( timer_active )); then systemctl stop despacho360-mail.timer; fi
if systemctl is-active --quiet despacho360-mail.service; then
    echo 'Correo en curso: mantenimiento activo; revise tras finalizar el envío.'
    exit 1
fi
systemctl stop "$fpm"
if [[ -f "$dir/despacho.sqlite" ]]; then
    sqlite_verified_backup "$dir/despacho.sqlite" "$backup"
    sha256sum "$backup" > "$backup.sha256"
fi
umask 022
git merge --ff-only "$next"
umask 077
chmod -R a+rX /opt/despacho360/public
runuser -u www-data -- env DESPACHO_DATA_DIR="$dir" DESPACHO_ADMIN_HASH_FILE=/etc/despacho360/admin.hash php public/index.php health-check
systemctl start "$fpm"
rm -- "$dir/maintenance.flag"
if (( timer_active )); then systemctl start despacho360-mail.timer; fi
echo 'Actualización completada. Copia previa (si había datos):' "$backup"
