#!/usr/bin/env bash
# Only a disposable CI runner. The signature matches harmless synthetic text.
set -euo pipefail
[[ "${GITHUB_ACTIONS:-}" == true && $EUID -eq 0 ]] || exit 1
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
chmod 0755 "$tmp"
# Copy just the public PHP module; the runner home directory is intentionally private.
install -m 0644 "$root/public/security.php" "$tmp/security.php"
signature=/var/lib/clamav/despacho360-ci.hdb
[[ ! -e "$signature" ]] || exit 1
trap 'rm -f -- "$signature"; rm -rf -- "$tmp"' EXIT
printf 'Documento ficticio de prueba limpio\n' > "$tmp/clean.txt"
printf 'Marcador inofensivo de prueba Despacho360\n' > "$tmp/marker.txt"
hash=$(md5sum "$tmp/marker.txt"); hash=${hash%% *}
size=$(stat -c %s "$tmp/marker.txt")
printf '%s:%s:Despacho360-CI-Harmless-Marker\n' "$hash" "$size" > "$signature"
chmod 0644 "$signature" "$tmp/"*.txt
runuser -u www-data -- env DESPACHO_SCAN_REQUIRED=1 php -r 'require $argv[1]; scan_path($argv[2]); echo "OK: archivo limpio aceptado.\n";' "$tmp/security.php" "$tmp/clean.txt"
runuser -u www-data -- env DESPACHO_SCAN_REQUIRED=1 php -r 'require $argv[1]; try { scan_path($argv[2]); } catch (RuntimeException $e) { if ($e->getMessage()==="Archivo rechazado por el antivirus.") { echo "OK: marcador sintético detectado.\n"; exit(0); } throw $e; } exit(1);' "$tmp/security.php" "$tmp/marker.txt"
runuser -u www-data -- env DESPACHO_SCAN_REQUIRED=1 php -r 'require $argv[1]; try { scan_path($argv[2]); } catch (RuntimeException $e) { if ($e->getMessage()==="No se pudo completar el análisis antivirus. Carga bloqueada.") { echo "OK: fallo de análisis bloqueado.\n"; exit(0); } throw $e; } exit(1);' "$tmp/security.php" "$tmp/nonexistent.txt"
