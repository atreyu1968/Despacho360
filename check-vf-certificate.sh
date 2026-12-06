#!/usr/bin/env bash
# Offline inspection of a public PEM certificate; never reads a private key or contacts AEAT.
set -euo pipefail
[[ $# -eq 1 && -f "$1" ]] || { echo 'Uso: bash check-vf-certificate.sh certificado-publico.pem'; exit 1; }
if grep -q 'PRIVATE KEY' "$1"; then
    echo 'Utilice únicamente el certificado público PEM, sin clave privada.'
    exit 1
fi
openssl x509 -in "$1" -noout -checkend 0 >/dev/null || { echo 'Certificado no válido o caducado.'; exit 1; }
openssl x509 -in "$1" -noout -dates -fingerprint -sha256
if ! openssl x509 -in "$1" -noout -checkend 2592000 >/dev/null; then
    echo 'Aviso: el certificado caduca en menos de 30 días.'
fi
echo 'Inspección local de caducidad y huella. No verifica cadena de confianza, revocación, representación ni autenticación ante AEAT.'
