#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y python3-reportlab python3-qrcode fonts-dejavu-core
/usr/bin/python3 -c 'import reportlab; print("ReportLab disponible")'
echo 'Generador PDF local habilitado. No requiere servicios externos.'
