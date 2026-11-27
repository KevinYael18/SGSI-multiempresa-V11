#!/usr/bin/env bash
# ============================================================================
# SGSI multiempresa — APK PROPIA de una organización.
#
#   scripts/android/generar-apk-organizacion.sh <portal> <url-servidor> [versión] [código]
#   p. ej.: scripts/android/generar-apk-organizacion.sh ept https://sgsi-uptex.westus2.cloudapp.azure.com 1.1.0 2
#
# - Lee del SERVIDOR (datos públicos de marca) el nombre y el icono de la organización.
# - La app abre SU portal (/acceso/<portal>) y usa un paquete propio
#   (com.uptex.sgsi.<portal>): en un mismo teléfono conviven las de varias organizaciones.
# - Firma con android/keystore.properties (no se copia ni se muestra la clave).
# - Resultado: android/build/apk-organizaciones/sgsi-<portal>-<versión>.apk (+ .sha256)
#   Después se publica en el panel de plataforma (Organización → App Android).
#
# Variables opcionales: CURL_INSEGURO=1 (certificado autofirmado, p. ej. localhost).
# ============================================================================
set -euo pipefail
PORTAL="${1:?Uso: $0 <portal> <url-servidor> [versión] [código]}"
URL="${2:?Falta la URL del servidor (https://…)}"; URL="${URL%/}"
VERSION="${3:-1.1.0}"; CODIGO="${4:-2}"
[[ "$PORTAL" =~ ^[a-z0-9-]{1,60}$ ]] || { echo "Portal no válido: $PORTAL" >&2; exit 1; }
RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"; AND="$RAIZ/android"
RES="$AND/build/org-res/$PORTAL"; SALIDA="$AND/build/apk-organizaciones"
CURL=(curl -fsS --max-time 30); [ "${CURL_INSEGURO:-0}" = 1 ] && CURL+=(-k)
rm -rf "$RES"; mkdir -p "$RES/values" "$SALIDA"

echo "== Marca de «${PORTAL}» desde $URL"
PUBLICA="$("${CURL[@]}" "$URL/api/v1/organizacion/publica?portal=$PORTAL")" || { echo "No existe el portal «${PORTAL}» en $URL" >&2; exit 1; }
read -r NOMBRE_CORTO NOMBRE < <(printf '%s' "$PUBLICA" | python3 -I -c '
import json, sys, base64
d = json.load(sys.stdin)["data"]
corto = (d.get("nombre_corto") or d.get("nombre") or "SGSI").strip()
print(base64.b64encode(corto.encode()).decode(), base64.b64encode((d.get("nombre") or corto).encode()).decode())')
NOMBRE_CORTO="$(printf '%s' "$NOMBRE_CORTO" | base64 --decode)"; NOMBRE="$(printf '%s' "$NOMBRE" | base64 --decode)"
echo "   nombre: $NOMBRE_CORTO ($NOMBRE)"

# Textos: los de la app con el nombre de la organización (solo superponen a los de la instalación).
python3 -I - "$AND/app/src/main/res/values/strings.xml" "$RES/values/strings.xml" "$NOMBRE_CORTO" "$NOMBRE" <<'PY'
import sys, re
from xml.sax.saxutils import escape
origen, destino, corto, completo = sys.argv[1:5]
s = open(origen, encoding="utf-8").read()
s = s.replace("SGSI UPTex", escape(corto)).replace("Universidad Politécnica de Texcoco", escape(completo))
open(destino, "w", encoding="utf-8").write(s)
PY

# Icono desde el logo de la organización (si no tiene, se conserva el de la instalación).
TMPICON="$(mktemp -d)"; trap 'rm -rf "$TMPICON"' EXIT
if "${CURL[@]}" "$URL/api/v1/organizacion/icono/512?portal=$PORTAL" -o "$TMPICON/icono.png" 2>/dev/null; then
  echo "== Icono propio de la organización"
  for par in mdpi:108 hdpi:162 xhdpi:216 xxhdpi:324 xxxhdpi:432; do
    mkdir -p "$RES/mipmap-${par%%:*}"
    sips -s format png -z "${par##*:}" "${par##*:}" "$TMPICON/icono.png" --out "$RES/mipmap-${par%%:*}/ic_launcher_foreground.png" >/dev/null
  done
  mkdir -p "$RES/drawable-xxxhdpi" "$RES/drawable-nodpi"
  cp "$TMPICON/icono.png" "$RES/drawable-xxxhdpi/splash_logo.png"
  cp "$TMPICON/icono.png" "$RES/drawable-nodpi/logo_uptex.png"
else
  echo "== Sin logo propio: se usa el icono de la instalación"
fi

# JDK de Android Studio si no hay JAVA_HOME.
if [ -z "${JAVA_HOME:-}" ]; then
  for jdk in "$HOME"/Library/Java/JavaVirtualMachines/jbr-*/Contents/Home "/Applications/Android Studio.app/Contents/jbr/Contents/Home"; do
    [ -x "$jdk/bin/java" ] && export JAVA_HOME="$jdk" && break
  done
fi

echo "== Compilando (release firmada)"
(cd "$AND" && ./gradlew -q assembleRelease \
  -Psgsi.org.slug="$PORTAL" -Psgsi.org.recursos="$RES" -Psgsi.org.nombre="$NOMBRE_CORTO" -Psgsi.server.url.release="$URL" \
  -Psgsi.version.name="$VERSION" -Psgsi.version.code="$CODIGO")

APK="$SALIDA/sgsi-$PORTAL-$VERSION.apk"
cp "$AND/app/build/outputs/apk/release/app-release.apk" "$APK"
APKSIGNER="$(ls -d "${ANDROID_HOME:-$HOME/Library/Android/sdk}"/build-tools/*/apksigner 2>/dev/null | sort -V | tail -1)"
if [ -n "$APKSIGNER" ]; then
  "$APKSIGNER" verify "$APK" >/dev/null && echo "== Firma verificada"
fi
shasum -a 256 "$APK" | tee "$APK.sha256"
echo "Listo: $APK"
echo "Publícala en el panel de plataforma → «${NOMBRE_CORTO}» → App Android."
