#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
[[ -f /opt/despacho360/backup.sh ]] || exit 1
cat > /etc/systemd/system/despacho360-backup.service <<'EOF'
[Unit]
Description=Despacho360 - copia SQLite verificada
[Service]
Type=oneshot
User=root
ExecStart=/bin/bash /opt/despacho360/backup.sh
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
TimeoutStartSec=30min
EOF
cat > /etc/systemd/system/despacho360-backup.timer <<'EOF'
[Unit]
Description=Copia diaria Despacho360
[Timer]
OnCalendar=*-*-* 03:00:00 Atlantic/Canary
Persistent=true
[Install]
WantedBy=timers.target
EOF
systemctl daemon-reload
systemctl enable --now despacho360-backup.timer
echo 'Copia diaria a las 03:00 hora canaria. No se eliminan copias automáticamente: supervise espacio, cifrado externo y retención.'
