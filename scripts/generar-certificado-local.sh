#!/usr/bin/env bash
# Genera un certificado TLS AUTOFIRMADO para desarrollo/pruebas en red local.
# Producción: NO usar este script; coloque un certificado real (Let's Encrypt
# o institucional) en docker/nginx-proxy/certs/sgsi.crt y sgsi.key.
#
# Uso: ./scripts/generar-certificado-local.sh [IP_o_dominio_extra ...]
#   Ej.: ./scripts/generar-certificado-local.sh 192.168.1.50 sgsi.uptex.local
#
# El navegador mostrará una advertencia hasta que se confíe en el certificado.
# En macOS (una sola vez, pide la contraseña del equipo):
#   sudo security add-trusted-cert -d -r trustRoot \
#     -k /Library/Keychains/System.keychain docker/nginx-proxy/certs/sgsi.crt
set -euo pipefail
cd "$(dirname "$0")/.."

readonly DESTINO="docker/nginx-proxy/certs"
readonly DIAS_VIGENCIA=825   # máximo que aceptan Safari/Chrome para certificados de servidor

if [ -f "$DESTINO/sgsi.crt" ] && [ "${FORZAR:-0}" != "1" ]; then
    echo "Ya existe $DESTINO/sgsi.crt. Para regenerarlo: FORZAR=1 $0 $*"
    exit 0
fi

command -v openssl >/dev/null || { echo "ERROR: se requiere openssl." >&2; exit 1; }

nombres="DNS:localhost,IP:127.0.0.1"
for extra in "$@"; do
    if [[ "$extra" =~ ^[0-9]+(\.[0-9]+){3}$ ]]; then
        nombres+=",IP:${extra}"
    elif [[ "$extra" =~ ^[A-Za-z0-9.-]+$ ]]; then
        nombres+=",DNS:${extra}"
    else
        echo "ERROR: nombre no válido: '$extra'" >&2
        exit 1
    fi
done

mkdir -p "$DESTINO"
umask 077
openssl req -x509 -newkey rsa:2048 -sha256 -nodes \
    -days "$DIAS_VIGENCIA" \
    -keyout "$DESTINO/sgsi.key" -out "$DESTINO/sgsi.crt" \
    -subj "/CN=SGSI UPTex (local)" \
    -addext "subjectAltName=${nombres}" \
    -addext "extendedKeyUsage=serverAuth" 2>/dev/null
chmod 644 "$DESTINO/sgsi.crt"
chmod 600 "$DESTINO/sgsi.key"   # nginx la lee como root al arrancar

echo "Certificado generado en $DESTINO/ (válido para: ${nombres})."
echo "Reinicie el proxy: docker compose up -d proxy"
