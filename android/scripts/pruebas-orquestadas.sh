#!/usr/bin/env bash
# =============================================================================
# SGSI UPTex (Android) — Pruebas instrumentadas que requieren acciones del host
# entre pasos (OrquestadasTest): matar el proceso, cortar la red, detener el
# servidor, borrar sesiones y certificado inválido.
#
# Requisitos: emulador/dispositivo conectado (adb), app y APK de pruebas instalados
#   ./gradlew installDebug installDebugAndroidTest -Psgsi.server.url.debug=http://localhost:$SGSI_PUERTO
#
# Variables:
#   SGSI_USUARIO, SGSI_CLAVE   usuario de PRUEBAS (obligatorias; nunca uno real de producción)
#   SGSI_PUERTO                puerto local del servidor (por defecto 8080)
#   SGSI_CMD_BORRAR_SESIONES   (opcional) comando del host que borra las sesiones del servidor
#                              de PRUEBAS, p. ej.: docker exec <contenedor> php artisan tinker --execute='...'
#   SGSI_SSL_PUERTO            (opcional) puerto local de un servidor HTTPS con certificado
#                              INVÁLIDO (autofirmado) para comprobar que la app lo rechaza
#
# ADVERTENCIA: usa `pm clear` (borra los datos de la app en el dispositivo) y desactiva
# Wi-Fi/datos del dispositivo temporalmente. Úsalo en un emulador, no en tu teléfono personal.
# =============================================================================
set -uo pipefail
: "${SGSI_USUARIO:?Define SGSI_USUARIO}" "${SGSI_CLAVE:?Define SGSI_CLAVE}"
PUERTO="${SGSI_PUERTO:-8080}"
ADB="${ADB:-$HOME/Library/Android/sdk/platform-tools/adb}"
APP=com.uptex.sgsi
RUNNER=com.uptex.sgsi.test/androidx.test.runner.AndroidJUnitRunner
DIR_ANDROID="$(cd "$(dirname "$0")/.." && pwd)"
FALLOS=0

prueba() {
  local salida
  salida=$("$ADB" shell am instrument -w -r -e usuario "$SGSI_USUARIO" -e clave "$SGSI_CLAVE" \
    -e class "$APP.OrquestadasTest#$1" $RUNNER 2>&1)
  if echo "$salida" | grep -q "^OK (1 test)"; then echo "PASS  $1"
  else FALLOS=$((FALLOS + 1)); echo "FAIL  $1  $(echo "$salida" | grep -m1 'stack=' | cut -c1-240)"; fi
}
red() { "$ADB" shell svc wifi "$1"; "$ADB" shell svc data "$1"; }

"$ADB" reverse "tcp:$PUERTO" "tcp:$PUERTO" >/dev/null

echo "== 1. La sesión persiste tras cerrar el proceso"
prueba sesion_fase1_iniciar
"$ADB" shell am force-stop $APP
prueba sesion_fase2_persiste_tras_cerrar_el_proceso

if [ -n "${SGSI_CMD_BORRAR_SESIONES:-}" ]; then
  echo "== 2. Expiración de la sesión en el servidor"
  prueba sesion_fase1_iniciar
  "$ADB" shell am force-stop $APP
  bash -c "$SGSI_CMD_BORRAR_SESIONES" >/dev/null
  prueba expiracion_en_el_servidor
else
  echo "== 2. (omitida: define SGSI_CMD_BORRAR_SESIONES)"
fi

echo "== 3. Sin conexión y reconexión automática (sin Service Worker)"
"$ADB" shell pm clear $APP >/dev/null
red disable; "$ADB" reverse --remove "tcp:$PUERTO"
( sleep 30; "$ADB" reverse "tcp:$PUERTO" "tcp:$PUERTO" >/dev/null; red enable ) &
prueba sin_conexion_y_reconexion_automatica
wait

echo "== 4. Servidor no disponible y Reintentar (sin Service Worker)"
"$ADB" shell pm clear $APP >/dev/null
"$ADB" reverse --remove "tcp:$PUERTO"
( sleep 30; "$ADB" reverse "tcp:$PUERTO" "tcp:$PUERTO" >/dev/null ) &
prueba servidor_no_disponible_y_reintentar
wait

echo "== 5. Servidor caído con el Service Worker de la PWA instalado"
"$ADB" reverse --remove "tcp:$PUERTO"
prueba servidor_caido_con_service_worker_muestra_la_pagina_offline_de_la_pwa
"$ADB" reverse "tcp:$PUERTO" "tcp:$PUERTO" >/dev/null

if [ -n "${SGSI_SSL_PUERTO:-}" ]; then
  echo "== 6. Certificado inválido (variante debug apuntando a https://localhost:$SGSI_SSL_PUERTO)"
  "$ADB" reverse "tcp:$SGSI_SSL_PUERTO" "tcp:$SGSI_SSL_PUERTO" >/dev/null
  (cd "$DIR_ANDROID" && ./gradlew -q installDebug installDebugAndroidTest "-Psgsi.server.url.debug=https://localhost:$SGSI_SSL_PUERTO")
  "$ADB" shell pm clear $APP >/dev/null
  prueba certificado_invalido_se_rechaza
  "$ADB" reverse --remove "tcp:$SGSI_SSL_PUERTO"
  # Se reinstala la variante normal.
  (cd "$DIR_ANDROID" && ./gradlew -q installDebug installDebugAndroidTest "-Psgsi.server.url.debug=http://localhost:$PUERTO")
else
  echo "== 6. (omitida: define SGSI_SSL_PUERTO)"
fi

echo "== Fallos: $FALLOS"
exit "$FALLOS"
