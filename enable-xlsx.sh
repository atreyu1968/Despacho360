#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y python3-openpyxl
/usr/bin/python3 -c 'import openpyxl; print("Excel XLSX disponible")'
