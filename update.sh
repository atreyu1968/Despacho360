#!/usr/bin/env bash
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute como root'; exit 1; }
cd /opt/despacho360
[[ -z $(git status --porcelain) ]] || { echo 'Existen cambios locales. Actualización cancelada.'; exit 1; }
install -d -m 0700 /var/backups/despacho360
backup="/var/backups/despacho360/$(date +%Y%m%d-%H%M%S).sqlite"
if [[ -f /var/lib/despacho360/despacho.sqlite ]]; then
  sqlite3 /var/lib/despacho360/despacho.sqlite ".backup '$backup'"
fi
git fetch origin main
old=$(git rev-parse HEAD)
git merge --ff-only origin/main
if ! php -l public/index.php; then
  git reset --hard "$old"
  echo 'Error de sintaxis; código anterior restaurado.'
  exit 1
fi
echo 'Actualización completada. Copia de datos (si existían):' "$backup"
