#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y php-curl
cat > /etc/systemd/system/despacho360-mail.service <<'EOF'
[Unit]
Description=Despacho360 - cola de correo
After=network-online.target
[Service]
Type=oneshot
User=www-data
Group=www-data
Environment=DESPACHO_DATA_DIR=/var/lib/despacho360
Environment=DESPACHO_ADMIN_HASH_FILE=/etc/despacho360/admin.hash
ExecStart=/usr/bin/php /opt/despacho360/public/index.php mail-worker
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
TimeoutStartSec=240
EOF
cat > /etc/systemd/system/despacho360-mail.timer <<'EOF'
[Unit]
Description=Procesar cola de correo Despacho360 cada 5 minutos
[Timer]
OnCalendar=*:0/5
Persistent=true
[Install]
WantedBy=timers.target
EOF
systemctl daemon-reload
systemctl enable --now despacho360-mail.timer
echo 'Temporizador habilitado. El envío sigue desactivado hasta configurarlo en Comunicaciones.'
