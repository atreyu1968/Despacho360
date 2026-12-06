#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y clamav clamav-freshclam
# Do not activate if the signatures have not been downloaded yet or the scanner fails.
sample=$(mktemp)
trap 'rm -f -- "$sample"' EXIT
printf 'Despacho360 antivirus check\n' > "$sample"
chmod 0644 "$sample"
if ! runuser -u www-data -- timeout --kill-after=5s 45s /usr/bin/clamscan --no-summary --alert-exceeds-max=yes -- "$sample"; then
 echo 'El antivirus no está listo. Compruebe las firmas y el servicio clamav-freshclam; no se ha habilitado el modo obligatorio.'
 exit 1
fi
install -m 0644 -o root -g root /dev/null /etc/despacho360/scan-required
echo 'Análisis obligatorio habilitado. Ante cualquier fallo se bloquean las cargas. Compruebe periódicamente la actualización de firmas y los recursos del contenedor.'
