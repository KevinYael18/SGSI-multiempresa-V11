#!/usr/bin/env bash
# ============================================================================
# SGSI — Suite backend (Pest) en un entorno DESECHABLE y aislado.
#
#   scripts/pruebas/backend-aislado.sh <imagen> [argumentos de artisan test]
#   p. ej.: docker build -t sgsi-pruebas . && scripts/pruebas/backend-aislado.sh sgsi-pruebas --filter=Marca
#
# Las pruebas usan RefreshDatabase (borran y recrean tablas). Por eso NUNCA se
# ejecutan en el contenedor sgsi-uptex-app: su configuración está en caché y
# apuntaría a la base real. Aquí: red propia, MySQL con datos en RAM (tmpfs),
# sin volúmenes ni puertos publicados y credenciales aleatorias. Al terminar se
# elimina todo, pase o falle.
# ============================================================================
set -u
IMG="${1:?Uso: $0 <imagen> [args]}"; shift || true
ID="sgsi-prueba-$$"
# display_errors=stderr: php.ini de producción oculta errores; sin esto un error fatal
# al cargar las pruebas no mostraría nada.
# Argumentos citados para el sh del contenedor (p. ej. --filter='A|B' no se toma como tubería).
ARGS=""
for a in "$@"; do ARGS="$ARGS $(printf '%q' "$a")"; done
PW=$(openssl rand -hex 16); RPW=$(openssl rand -hex 16); KEY="base64:$(openssl rand -base64 32)"
limpiar() { docker rm -f "$ID-mysql" >/dev/null 2>&1; docker network rm "$ID-net" >/dev/null 2>&1; }
trap limpiar EXIT
docker network create "$ID-net" >/dev/null
docker run -d --name "$ID-mysql" --network "$ID-net" --tmpfs /var/lib/mysql \
  -e MYSQL_ROOT_PASSWORD="$RPW" -e MYSQL_DATABASE=sgsi_uptex_testing -e MYSQL_USER=sgsi_test -e MYSQL_PASSWORD="$PW" \
  mysql:8.0 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci >/dev/null
for _ in $(seq 1 60); do
  docker exec "$ID-mysql" mysql -usgsi_test -p"$PW" -e 'select 1' sgsi_uptex_testing >/dev/null 2>&1 && break; sleep 2
done
docker run --rm --network "$ID-net" --entrypoint sh \
  -e APP_ENV=testing -e APP_KEY="$KEY" -e DB_CONNECTION=mysql -e DB_HOST="$ID-mysql" -e DB_PORT=3306 \
  -e DB_DATABASE=sgsi_uptex_testing -e DB_USERNAME=sgsi_test -e DB_PASSWORD="$PW" -e GEMINI_API_KEY= -e MAIL_MAILER=array \
  -e TZ=America/Mexico_City -e SGSI_DETECTOR="${SGSI_DETECTOR:-}" "$IMG" -c "cp .env.example .env; php artisan config:clear >/dev/null && php -d display_errors=stderr artisan test ${ARGS}"
