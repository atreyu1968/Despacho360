#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
[[ $# -eq 1 ]] || { echo 'Uso: bash restore.sh /var/backups/despacho360/copia.sqlite'; exit 1; }
umask 077
src=$(realpath -e -- "$1")
[[ "$src" == /var/backups/despacho360/* && -f "$src" && -f "$src.sha256" ]] || { echo 'Seleccione una copia local con huella SHA-256.'; exit 1; }
# Compare the digest without trusting paths embedded in checksum file.
read -r expected _ < "$src.sha256"
actual=$(sha256sum "$src"); actual=${actual%% *}
[[ "$expected" == "$actual" ]] || { echo 'La huella de la copia no coincide.'; exit 1; }
source /opt/despacho360/ops/sqlite-backup.sh
exec 9>/run/lock/despacho360-maintenance.lock
flock -n 9 || exit 1
read -r -p 'La restauración sustituirá los datos actuales. Escriba RESTAURAR: ' confirm
[[ "$confirm" == RESTAURAR ]] || exit 1
dir=/var/lib/despacho360
version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
fpm="php$version-fpm"
timer_active=0
systemctl is-active --quiet despacho360-mail.timer && timer_active=1
[[ ! -e "$dir/maintenance.flag" ]] || { echo 'Ya existe un mantenimiento pendiente.'; exit 1; }
touch "$dir/maintenance.flag"
# On any failure leave maintenance active for manual recovery.
trap 'echo "Restauración interrumpida: mantenimiento activo. Revise las copias y servicios antes de reabrir."' ERR
if (( timer_active )); then systemctl stop despacho360-mail.timer; fi
if systemctl is-active --quiet despacho360-mail.service; then
    echo 'Hay un envío de correo en curso. Espere a que concluya y revise el mantenimiento.'
    exit 1
fi
systemctl stop "$fpm"
rescue="/var/backups/despacho360/pre-restauracion-$(date +%Y%m%d-%H%M%S)-$$.sqlite"
if [[ -f "$dir/despacho.sqlite" ]]; then
    sqlite_verified_backup "$dir/despacho.sqlite" "$rescue"
    sha256sum "$rescue" > "$rescue.sha256"
fi
stage=$(mktemp -d "$dir/.restore.XXXXXXXX")
chmod 0750 "$stage"; chown www-data:www-data "$stage"
sqlite_verified_backup "$src" "$stage/despacho.sqlite"
chown www-data:www-data "$stage/despacho.sqlite"
runuser -u www-data -- env DESPACHO_DATA_DIR="$stage" DESPACHO_ADMIN_HASH_FILE=/etc/despacho360/admin.hash php /opt/despacho360/public/index.php health-check
sqlite3 -batch -bail "$stage/despacho.sqlite" 'PRAGMA wal_checkpoint(TRUNCATE); PRAGMA journal_mode=DELETE;' >/dev/null
# Suspend integrations in restored database: old queued messages must not be sent.
sqlite3 -batch -bail "$stage/despacho.sqlite" "UPDATE mail_config SET enabled=0; UPDATE ai_settings SET enabled=0; UPDATE mail_outbox SET status='Revisar' WHERE status IN ('Pendiente','En proceso');"
chown www-data:www-data "$stage/despacho.sqlite"
chmod 0600 "$stage/despacho.sqlite"
rm -f -- "$dir/despacho.sqlite-wal" "$dir/despacho.sqlite-shm"
mv -- "$stage/despacho.sqlite" "$dir/despacho.sqlite"
rmdir "$stage"
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;' > "$dir/session.epoch"
chown root:www-data "$dir/session.epoch"
chmod 0640 "$dir/session.epoch"
# Revoke old PHP sessions in the dedicated session directory if configured.
if [[ -d "$dir/sessions" ]]; then find "$dir/sessions" -maxdepth 1 -type f -name 'sess_*' -delete; fi
systemctl start "$fpm"
rm -- "$dir/maintenance.flag"
# Do not restart the mail timer automatically after restoration.
echo "Restauración realizada. Resend e IA desactivados. Revise las cuentas, sesiones y cola antes de habilitar servicios."
echo "Copia previa: $rescue"
