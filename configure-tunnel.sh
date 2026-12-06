#!/usr/bin/env bash
# Restrict the origin to a dedicated trusted cloudflared host. No tunnel creation.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
[[ $# -eq 2 ]] || { echo 'Uso: bash configure-tunnel.sh DOMINIO IP_IPV4_DEL_HOST_CLOUDFLARED'; exit 1; }
host=$1
proxy=$2
/usr/bin/python3 - "$host" "$proxy" <<'PY'
import ipaddress,re,sys
host,proxy=sys.argv[1:]
if len(host)>253 or not re.fullmatch(r"(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}",host):
    sys.exit("Nombre DNS inválido.")
try:
    ip=ipaddress.IPv4Address(proxy)
except ValueError:
    sys.exit("Indique una única dirección IPv4 del host cloudflared.")
if ip.is_unspecified or ip.is_multicast or ip.is_link_local or ip.is_reserved:
    sys.exit("Dirección de origen no admitida.")
PY
site=/etc/nginx/sites-available/despacho360
[[ -f "$site" && -S /run/php/despacho360.sock ]] || { echo 'Instale primero Despacho360.'; exit 1; }
exec 9>/run/lock/despacho360-maintenance.lock
flock -n 9 || exit 1
[[ ! -e /var/lib/despacho360/maintenance.flag ]] || { echo 'Mantenimiento pendiente.'; exit 1; }
echo 'Esta configuración restringe el puerto 8080 al host indicado y exige HTTPS en el extremo Cloudflare.'
echo 'El origen HTTP debe estar en una red privada aislada. Configure primero Cloudflare Access y la ruta del túnel.'
read -r -p 'Escriba CONFIGURAR para continuar: ' confirm
[[ "$confirm" == CONFIGURAR ]] || exit 1
backup=$(mktemp /etc/nginx/despacho360-before-tunnel.XXXXXXXX)
cp -p -- "$site" "$backup"
stage=$(mktemp /etc/nginx/despacho360-stage.XXXXXXXX)
trap 'rm -f -- "$stage"' EXIT
cat > "$stage" <<EOF
server {
    listen 8080;
    server_name $host;
    root /opt/despacho360/public;
    index index.php;
    client_max_body_size 6m;
    set_real_ip_from $proxy;
    real_ip_header CF-Connecting-IP;
    real_ip_recursive off;
    # Restrict the actual peer, not the rewritten visitor IP.
    if (\$realip_remote_addr != "$proxy") { return 403; }
    if (\$host != "$host") { return 403; }
    if (\$remote_addr = "$proxy") { return 403; }
    if (\$http_x_forwarded_proto != "https") { return 403; }
    add_header Strict-Transport-Security "max-age=31536000" always;
    location / { try_files \$uri \$uri/ =404; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root/index.php;
        fastcgi_param DESPACHO_HTTPS 1;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/run/php/despacho360.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
EOF
# Nginx reload is transactional at service level; restore the file on failure.
install -m 0644 "$stage" "$site"
if ! nginx -t || ! systemctl reload nginx; then
    cp -p -- "$backup" "$site"
    nginx -t && systemctl reload nginx || true
    echo 'Configuración no aplicada. Revise Nginx.'
    exit 1
fi
echo "Origen restringido a $proxy para $host. Copia anterior: $backup"
echo 'Verifique HTTPS, Access y el cortafuegos de Proxmox antes de acceder desde Internet.'
