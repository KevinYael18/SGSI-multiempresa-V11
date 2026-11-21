#!/usr/bin/env bash
# ============================================================================
# SGSI UPTex — Despliegue / actualización en el SERVIDOR de producción
#
#   scripts/deploy/desplegar.sh
#
# 1. Valida .env (sin marcadores <...>, https, APP_DEBUG=false, compose de prod).
# 2. Respalda base de datos + archivos ANTES de tocar nada (si ya hay datos).
# 3. Construye la imagen y recrea los contenedores (las migraciones las aplica
#    el entrypoint con `migrate --force`; nunca borra tablas).
# 4. Espera el healthcheck y ejecuta la verificación externa.
#
# No hace git pull: actualice el código (git pull / copia) antes de ejecutarlo.
# Para volver atrás: restaure el respaldo del paso 2 con scripts/restore.sh y
# despliegue el commit anterior.
# ============================================================================
set -euo pipefail
cd "$(dirname "$0")/../.."

fallar() { echo "ERROR: $*" >&2; exit 1; }

echo "==> 1/4 Validando .env"
[ -f .env ] || fallar "no existe .env (cp .env.production.example .env)"
[ "$(stat -c %a .env 2>/dev/null || stat -f %Lp .env)" = "600" ] || echo "!! Recomendado: chmod 600 .env"
set -a; source .env; set +a
grep -q '<[A-Z_]*>' .env && fallar "quedan marcadores <...> sin reemplazar en .env: $(grep -o '<[A-Z_]*>' .env | sort -u | tr '\n' ' ')"
[[ "${APP_URL:-}" =~ ^https://[a-z0-9.-]+$ ]] || fallar "APP_URL debe ser https://<dominio> sin puerto ni barra final"
[ "${APP_DEBUG:-}" = "false" ] || fallar "APP_DEBUG debe ser false"
[ "${APP_ENV:-}" = "production" ] || fallar "APP_ENV debe ser production"
[[ "${COMPOSE_FILE:-}" == *docker-compose.prod.yml* ]] || fallar "COMPOSE_FILE debe incluir docker-compose.prod.yml"
DOMINIO="${APP_URL#https://}"
[[ ",${SANCTUM_STATEFUL_DOMAINS:-}," == *",$DOMINIO,"* ]] || fallar "SANCTUM_STATEFUL_DOMAINS debe incluir $DOMINIO (sin esto el login falla)"
[ "${SESSION_SECURE_COOKIE:-true}" = "true" ] || fallar "SESSION_SECURE_COOKIE debe ser true"
for v in DB_PASSWORD DB_ROOT_PASSWORD; do
    valor="${!v:-}"
    [ "${#valor}" -ge 16 ] || fallar "$v debe tener al menos 16 caracteres"
done
[ -s docker/nginx-proxy/certs/sgsi.crt ] || fallar "no hay certificado: ejecute scripts/deploy/certificado-letsencrypt.sh obtener"

echo "==> 2/4 Respaldo previo"
if docker compose ps --status running --services 2>/dev/null | grep -qx mysql; then
    scripts/backup.sh
else
    echo "    (MySQL no está en ejecución: primera instalación, sin respaldo)"
fi

echo "==> 3/4 Construyendo y levantando"
docker compose build --pull app
docker compose up -d --remove-orphans

echo "==> 4/4 Esperando el healthcheck de la app"
for i in $(seq 1 40); do
    ESTADO=$(docker inspect -f '{{.State.Health.Status}}' sgsi-uptex-app 2>/dev/null || echo desconocido)
    [ "$ESTADO" = "healthy" ] && break
    sleep 5
done
[ "$ESTADO" = "healthy" ] || { docker compose logs --tail=80 app; fallar "la app no quedó saludable (estado: $ESTADO)"; }
docker compose exec -T app php artisan schedule:list

scripts/deploy/verificar-produccion.sh "$APP_URL"
echo "Despliegue completado: $APP_URL"
