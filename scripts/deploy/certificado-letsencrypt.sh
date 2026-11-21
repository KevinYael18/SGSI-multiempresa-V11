#!/usr/bin/env bash
# ============================================================================
# SGSI UPTex — Certificado TLS real con Let's Encrypt (reto HTTP-01, webroot)
#
#   scripts/deploy/certificado-letsencrypt.sh obtener   # primera vez
#   scripts/deploy/certificado-letsencrypt.sh renovar   # lo llama cron
#
# Requisitos: el DNS del dominio ya apunta a este servidor, el puerto 80 está
# abierto y el proxy está levantado (sirve /.well-known/acme-challenge/).
# El certificado se copia a docker/nginx-proxy/certs/sgsi.{crt,key}, que es lo
# que ya lee nginx, así que la configuración del proxy no cambia.
#
# Primera vez sin certificado: el proxy necesita uno para arrancar; este script
# crea uno autofirmado temporal y lo reemplaza en cuanto Let's Encrypt responde.
# ============================================================================
set -euo pipefail
cd "$(dirname "$0")/../.."

ACCION="${1:-}"
[ -f .env ] || { echo "Falta .env" >&2; exit 1; }
set -a; source .env; set +a

DOMINIO="${APP_URL#https://}"; DOMINIO="${DOMINIO%%/*}"; DOMINIO="${DOMINIO%%:*}"
[[ "$DOMINIO" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "APP_URL no tiene un dominio público válido: $APP_URL" >&2; exit 1; }
[ -n "${LETSENCRYPT_EMAIL:-}" ] && [[ "$LETSENCRYPT_EMAIL" != *"<"* ]] || { echo "Defina LETSENCRYPT_EMAIL en .env" >&2; exit 1; }

CERTS=docker/nginx-proxy/certs
WEBROOT=docker/certbot/www
LE=docker/certbot/conf
mkdir -p "$CERTS" "$WEBROOT" "$LE"

certbot() {
    docker run --rm \
        -v "$(pwd)/$LE:/etc/letsencrypt" \
        -v "$(pwd)/$WEBROOT:/var/www/certbot" \
        certbot/certbot:v3.1.0 "$@"
}

instalar_en_proxy() {
    local origen="$LE/live/$DOMINIO"
    # cp -L: los archivos de "live" son enlaces simbólicos a "archive".
    cp -L "$origen/fullchain.pem" "$CERTS/sgsi.crt.nuevo"
    cp -L "$origen/privkey.pem" "$CERTS/sgsi.key.nuevo"
    chmod 600 "$CERTS/sgsi.key.nuevo"
    mv -f "$CERTS/sgsi.crt.nuevo" "$CERTS/sgsi.crt"
    mv -f "$CERTS/sgsi.key.nuevo" "$CERTS/sgsi.key"
    docker compose exec -T proxy nginx -t && docker compose exec -T proxy nginx -s reload
    echo "==> Certificado de $DOMINIO instalado en el proxy."
}

case "$ACCION" in
    obtener)
        if [ ! -s "$CERTS/sgsi.crt" ]; then
            echo "==> Certificado autofirmado temporal (solo para que el proxy arranque)"
            openssl req -x509 -nodes -newkey rsa:2048 -days 2 -subj "/CN=$DOMINIO" \
                -keyout "$CERTS/sgsi.key" -out "$CERTS/sgsi.crt" 2>/dev/null
            chmod 600 "$CERTS/sgsi.key"
        fi
        docker compose up -d proxy
        echo "==> Solicitando certificado a Let's Encrypt para $DOMINIO"
        certbot certonly --webroot -w /var/www/certbot -d "$DOMINIO" \
            --email "$LETSENCRYPT_EMAIL" --agree-tos --no-eff-email --non-interactive \
            ${LE_STAGING:+--staging}
        instalar_en_proxy
        echo "Programe la renovación (crontab -e del usuario que despliega):"
        echo "  17 3 * * * cd $(pwd) && scripts/deploy/certificado-letsencrypt.sh renovar >> backups/certbot.log 2>&1"
        ;;
    renovar)
        certbot renew --webroot -w /var/www/certbot --quiet
        # Se reinstala siempre: si no hubo renovación, copia el mismo archivo.
        instalar_en_proxy
        ;;
    *)
        echo "Uso: $0 obtener|renovar   (LE_STAGING=1 para probar sin límite de emisiones)" >&2
        exit 2
        ;;
esac
