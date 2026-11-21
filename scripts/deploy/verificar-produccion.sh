#!/usr/bin/env bash
# ============================================================================
# SGSI UPTex — Verificación EXTERNA de un despliegue (desde cualquier equipo)
#
#   scripts/deploy/verificar-produccion.sh https://sgsi.uptex.edu.mx
#
# Solo hace peticiones GET/HEAD de lectura: no inicia sesión, no crea datos.
# Para el entorno local con certificado autofirmado (NO en producción):
#   INSEGURO=1 scripts/deploy/verificar-produccion.sh https://localhost:8443
# Sale con código 1 si alguna verificación obligatoria falla.
# ============================================================================
set -uo pipefail

BASE="${1:-}"
if [[ ! "$BASE" =~ ^https://[^/]+$ ]]; then
    echo "Uso: $0 https://<dominio>   (https obligatorio, sin barra final)" >&2
    exit 2
fi
HOST_PUERTO="${BASE#https://}"
HOST="${HOST_PUERTO%%:*}"

CURL=(curl -sS --max-time 20)
[ "${INSEGURO:-0}" = "1" ] && CURL+=(-k) && echo "!! INSEGURO=1: no se valida el certificado (solo para pruebas locales)."

OK=0; FALLOS=0; AVISOS=0
ok()    { echo "  OK     $1"; OK=$((OK+1)); }
falla() { echo "  FALLA  $1"; FALLOS=$((FALLOS+1)); }
aviso() { echo "  AVISO  $1"; AVISOS=$((AVISOS+1)); }

echo "SGSI UPTex — verificación de $BASE — $(date '+%Y-%m-%d %H:%M')"

echo "[1] HTTPS y certificado"
if "${CURL[@]}" -o /dev/null "$BASE/"; then
    ok "conexión TLS válida"
else
    falla "no se pudo conectar por HTTPS o el certificado no es válido"
fi
if [ "${INSEGURO:-0}" != "1" ] && command -v openssl >/dev/null; then
    PUERTO="443"; [[ "$HOST_PUERTO" == *:* ]] && PUERTO="${HOST_PUERTO##*:}"
    FIN=$(echo | openssl s_client -servername "$HOST" -connect "$HOST:$PUERTO" 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)
    if [ -n "$FIN" ]; then
        if echo | openssl s_client -servername "$HOST" -connect "$HOST:$PUERTO" 2>/dev/null | openssl x509 -noout -checkend $((14*86400)) >/dev/null 2>&1; then
            ok "el certificado vence el $FIN (más de 14 días)"
        else
            falla "el certificado vence en menos de 14 días ($FIN): revise la renovación"
        fi
    fi
fi

echo "[2] HTTP redirige a HTTPS"
if [[ "$HOST_PUERTO" != *:* ]]; then
    DESTINO=$(curl -sS --max-time 10 -o /dev/null -w '%{http_code} %{redirect_url}' "http://$HOST/" 2>/dev/null)
    if [[ "$DESTINO" =~ ^30[18]\ https:// ]]; then ok "http://$HOST/ → ${DESTINO#* }"; else falla "http://$HOST/ no redirige a https (obtuvo: ${DESTINO:-sin respuesta})"; fi
else
    aviso "puerto no estándar: se omite la prueba de http:// (en producción use 443)"
fi

echo "[3] Salud de la aplicación"
SALUD=$("${CURL[@]}" "$BASE/api/health" 2>/dev/null)
if echo "$SALUD" | grep -q '"estado_bd":"ok"'; then ok "base de datos"; else falla "base de datos (respuesta: ${SALUD:0:120})"; fi
if echo "$SALUD" | grep -q '"estado_cola":"ok"'; then ok "cola de trabajos"; else falla "cola de trabajos"; fi
if echo "$SALUD" | grep -q '"estado_storage":"ok"'; then ok "almacenamiento"; else falla "almacenamiento"; fi

echo "[4] Cabeceras de seguridad"
CAB=$("${CURL[@]}" -D - -o /dev/null "$BASE/" 2>/dev/null | tr -d '\r')
for h in strict-transport-security content-security-policy x-content-type-options x-frame-options referrer-policy; do
    if echo "$CAB" | grep -qi "^$h:"; then ok "$h"; else falla "falta la cabecera $h"; fi
done
if echo "$CAB" | grep -qiE '^(server: .*[0-9]|x-powered-by:)'; then falla "el servidor expone versiones (Server/X-Powered-By)"; else ok "sin versiones expuestas"; fi

echo "[5] Interfaz (SPA, PWA)"
CODIGO=$("${CURL[@]}" -o /dev/null -w '%{http_code}' "$BASE/")
[ "$CODIGO" = "200" ] && ok "página principal (200)" || falla "página principal ($CODIGO)"
CODIGO=$("${CURL[@]}" -o /dev/null -w '%{http_code}' "$BASE/manifest.webmanifest")
[ "$CODIGO" = "200" ] && ok "manifest de la PWA" || falla "manifest de la PWA ($CODIGO)"
CODIGO=$("${CURL[@]}" -o /dev/null -w '%{http_code}' "$BASE/sw.js")
[ "$CODIGO" = "200" ] && ok "service worker" || falla "service worker ($CODIGO)"

echo "[6] API y sesión"
RESP=$("${CURL[@]}" -w ' %{http_code}' -H 'Accept: application/json' "$BASE/api/v1/me")
[[ "$RESP" == *" 401" ]] && ok "/api/v1/me sin sesión → 401" || falla "/api/v1/me sin sesión debería dar 401 (obtuvo: ${RESP: -3})"
RESP=$("${CURL[@]}" -o /dev/null -w '%{http_code}' "$BASE/api/v1/reportes/activos.pdf")
[ "$RESP" = "401" ] && ok "descarga sin sesión → 401 (no 500)" || falla "descarga sin sesión → $RESP"
COOKIES=$("${CURL[@]}" -D - -o /dev/null "$BASE/sanctum/csrf-cookie" 2>/dev/null | tr -d '\r' | grep -i '^set-cookie:')
if [ -z "$COOKIES" ]; then
    falla "/sanctum/csrf-cookie no entregó cookies"
else
    SESION=$(echo "$COOKIES" | grep -i 'session')
    if echo "$SESION" | grep -qi 'secure' && echo "$SESION" | grep -qi 'httponly'; then ok "cookie de sesión Secure + HttpOnly"; else falla "la cookie de sesión no es Secure + HttpOnly"; fi
    if echo "$COOKIES" | grep -qi 'samesite=lax\|samesite=strict'; then ok "SameSite en las cookies"; else aviso "sin SameSite explícito"; fi
fi

echo "[7] Información que NO debe ser pública"
for ruta in /.env /api/documentation /docs /storage/logs/laravel.log /.git/config /composer.json; do
    CODIGO=$("${CURL[@]}" -o /tmp/sgsi-verif.$$ -w '%{http_code}' "$BASE$ruta")
    if [ "$CODIGO" = "200" ] && ! grep -qi '<div id="app"' /tmp/sgsi-verif.$$; then
        falla "$ruta es accesible ($CODIGO)"
    else
        ok "$ruta no se expone ($CODIGO)"
    fi
done
rm -f /tmp/sgsi-verif.$$

echo
echo "Resultado: OK=$OK  AVISOS=$AVISOS  FALLAS=$FALLOS"
[ "$FALLOS" -eq 0 ]
