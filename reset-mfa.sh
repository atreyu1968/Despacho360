#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
exec 9>/run/lock/despacho360-maintenance.lock
flock -n 9 || exit 1
read -r -p 'Restablece TOTP y revoca las sesiones administrativas. Escriba RESTABLECER: ' answer
[[ "$answer" == RESTABLECER ]] || exit 1
[[ -f /var/lib/despacho360/despacho.sqlite ]] || exit 1
runuser -u www-data -- sqlite3 -batch -bail /var/lib/despacho360/despacho.sqlite ".timeout 5000" "BEGIN IMMEDIATE; UPDATE admin_mfa SET secret='',last_step=-1,revision=revision+1 WHERE id=1; INSERT INTO audit(at,action,entity,entity_id) VALUES(datetime('now'),'mfa_reset_console','security',1); COMMIT;"
echo 'Doble factor restablecido. Acceda con su contraseña y configure un nuevo autenticador.'
