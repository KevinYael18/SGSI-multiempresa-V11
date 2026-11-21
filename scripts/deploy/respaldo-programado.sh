#!/usr/bin/env bash
# ============================================================================
# SGSI UPTex — Respaldo diario con retención y copia fuera del servidor
#
# Cron (crontab -e del usuario que despliega):
#   30 2 * * * cd /opt/sgsi-uptex && scripts/deploy/respaldo-programado.sh >> backups/respaldo.log 2>&1
#
# - Usa scripts/backup.sh (dump de MySQL + archivos de storage_data).
# - Conserva RETENCION_DIAS días en el servidor (por defecto 14).
# - Si RESPALDO_DESTINO_RCLONE está definido en .env (p. ej. "b2:sgsi-respaldos"),
#   sube la copia con rclone (configúrelo antes con `rclone config`).
#
# ATENCIÓN: storage_*.tar.gz incluye storage/app/.app_key (la clave que descifra
# los secretos 2FA). Trate los respaldos como información CONFIDENCIAL.
# ============================================================================
set -euo pipefail
cd "$(dirname "$0")/../.."
set -a; source .env; set +a

DIR=./backups
RETENCION_DIAS="${RETENCION_DIAS:-14}"

echo "== $(date '+%F %T') respaldo"
scripts/backup.sh "$DIR"

ULTIMO_DB=$(ls -t "$DIR"/db_*.sql.gz | head -1)
ULTIMO_ST=$(ls -t "$DIR"/storage_*.tar.gz | head -1)
gzip -t "$ULTIMO_DB"
tar -tzf "$ULTIMO_ST" >/dev/null
TABLAS=$(gzip -dc "$ULTIMO_DB" | grep -c '^CREATE TABLE' || true)
[ "$TABLAS" -ge 40 ] || { echo "ERROR: el respaldo solo tiene $TABLAS tablas" >&2; exit 1; }
chmod 600 "$ULTIMO_DB" "$ULTIMO_ST"
echo "   verificado: $TABLAS tablas, $(du -h "$ULTIMO_DB" | cut -f1) + $(du -h "$ULTIMO_ST" | cut -f1)"

if [ -n "${RESPALDO_DESTINO_RCLONE:-}" ]; then
    rclone copy "$ULTIMO_DB" "$RESPALDO_DESTINO_RCLONE/"
    rclone copy "$ULTIMO_ST" "$RESPALDO_DESTINO_RCLONE/"
    echo "   copia externa en $RESPALDO_DESTINO_RCLONE"
else
    echo "   AVISO: sin RESPALDO_DESTINO_RCLONE, el respaldo solo existe en este servidor"
fi

find "$DIR" -maxdepth 1 \( -name 'db_*.sql.gz' -o -name 'storage_*.tar.gz' \) -mtime +"$RETENCION_DIAS" -print -delete
