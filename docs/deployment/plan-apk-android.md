# SGSI UPTex — Plan de la APK Android

> Estado: **la app existe y está probada en el emulador** (`android/`, Kotlin nativo + WebView). Falta lo que depende del servidor: la URL HTTPS de producción, el almacén de claves institucional y las pruebas en un teléfono real.
> Detalle técnico previo (arquitectura, seguridad, pruebas E1–E5): `docs/mobile/android-implementation.md` y `docs/mobile/architecture.md`. Este documento no los reemplaza; resume y decide.

---

## 1. Opciones evaluadas para SGSI UPTex

Criterios que vienen del propio sistema: autenticación con **cookies de sesión** (Sanctum SPA), descargas autenticadas de PDF y Excel, subida de evidencias y fotos, Web Push (V9), sin funciones de cámara obligatorias (el QR solo se genera; no hay escáner) y el requisito de **no recompilar la APK en cada actualización web**.

| Opción | Actualizaciones sin recompilar | Sesión por cookies | Descargas autenticadas | Subir archivos y cámara | Web Push | Control de la experiencia | Esfuerzo restante |
|--------|-------------------------------|--------------------|------------------------|------------------------|----------|---------------------------|-------------------|
| **WebView nativo (ya construido)** | ✔ carga el dominio remoto | ✔ first-party (`CookieManager`) | ✔ resueltas en la app (`MediaStore`) con la cookie, sin exponerla | ✔ selector, Photo Picker y «Tomar foto» sin permiso `CAMERA` | ✖ el WebView no implementa Push API | **Total**: splash, pantalla sin conexión, botón atrás, lista de dominios permitidos, enlaces externos | **Bajo**: URL y firma |
| Trusted Web Activity (TWA, Chrome) | ✔ | ✔ (Chrome) | ✔ (gestor de Chrome) | ✔ | **✔** | Media: depende de Chrome y de `assetlinks.json`; si la verificación falla, muestra la barra de URL | Medio: proyecto nuevo + `/.well-known/assetlinks.json` en el dominio |
| PWA instalada desde Chrome | ✔ | ✔ | ✔ | ✔ | ✔ | Media; no es una APK ni se distribuye como archivo | **Ninguno**: ya funciona con HTTPS |
| Capacitor o Cordova | ✖ si se empaqueta el `dist/`; ✔ solo con `server.url` remoto | ⚠ con `dist/` local el origen es `https://localhost` y la sesión pasa a ser *cross-site* | Requiere plugins | Plugins | Requiere FCM | Alta | Alto, y **duplica** lo que ya hace la app nativa |
| Reescritura nativa | ✖ | — | — | — | — | Alta | Muy alto; descartado (duplicaría el sistema) |

## 2. Recomendación

**Mantener la app nativa con WebView que ya existe como APK oficial** y apuntarla al dominio de producción.

1. Ya cumple los requisitos de experiencia: icono, inicio de marca, sin barra de navegador, sin conexión nativo, atrás que cierra modales y menús, descargas al sistema, apertura de PDF con el visor del teléfono, cámara sin permisos peligrosos y barra de estado según el tema. Está probada: 43 unitarias, 22 instrumentadas en debug y QA (R8) y 7 orquestadas, según `docs/mobile`; hoy se volvieron a ejecutar las 43 unitarias y el lint.
2. **Las actualizaciones web llegan solas**: la app carga `https://<dominio>/` y la SPA se actualiza con el Service Worker. Solo hay que recompilar si:
   - cambia el dominio;
   - cambia el código nativo;
   - Google Play exige un `targetSdk` nuevo (una vez al año, si se publica en Play).
3. Seguridad: sin puente JavaScript, solo HTTPS en release (el build **se detiene** si la URL no es `https://`; verificado hoy), sin certificados de usuario ni copia de seguridad, y depuración solo en debug.
4. La APK **no contiene secretos**: solo la URL pública. Las credenciales del servidor, la `APP_KEY` y el `.env` nunca entran en `android/`.

**Limitación que debes conocer: las notificaciones push no llegan a la APK.** El WebView de Android no implementa la Push API. Dentro de la app, el usuario ve sus notificaciones en el sistema (la campana consulta cada 30 s mientras la app está abierta), pero no recibe avisos con la app cerrada. Ver la decisión A3.

## 3. Problemas que resuelve la app actual (verificados en el emulador según `docs/mobile`)

| Tema | Cómo se resuelve |
|------|------------------|
| Autenticación, cookies y CSRF | Mismo origen; cookies first-party; `CookieManager.flush()` al pausar; sin cookies de terceros |
| CORS | No aplica: mismo origen |
| HTTPS | `network_security_config` de release: sin texto plano y solo CA del sistema |
| Descargas (PDF, Excel) | `DownloadListener` → descarga dentro de la app con la cookie → carpeta Descargas → «Abrir» con la app del sistema |
| PDF dentro de la página | El WebView no los muestra en `<iframe>`; se descargan y se abren con el visor |
| Subida de imágenes y documentos | `onShowFileChooser` → Photo Picker, documentos o cámara (`TakePicture`, sin permiso `CAMERA`) |
| Permisos | Solo `INTERNET` y `ACCESS_NETWORK_STATE` |
| Navegación y enlaces externos | Solo el origen exacto se abre dentro; `mailto:`, `tel:` y otros dominios van al sistema; otros esquemas se bloquean |
| Sin conexión o servidor caído | Pantalla nativa con «Reintentar» |
| Teclado, orientación, barras del sistema | `adjustResize`, orientación libre, *edge-to-edge* con áreas seguras |
| Botón atrás | Cierra modales y menú (envía `Escape`), navega por el historial y pide doble pulsación para salir |
| Batería | JavaScript en pausa en segundo plano (`pauseTimers`) |

## 4. Pasos para generar la APK de producción

Requieren el dominio definitivo con HTTPS funcionando (`plan-despliegue-web.md`).

```bash
cd android

# 1. URL de producción: el ÚNICO lugar donde se escribe
#    android/sgsi-server.properties
#      sgsi.server.url.release=https://sgsi.uptex.edu.mx
#      sgsi.server.url.qa=https://sgsi.uptex.edu.mx       # QA optimizada para probar antes

# 2. Almacén de claves de SUBIDA de la institución (una sola vez; guárdalo en lugar seguro)
keytool -genkeypair -v -keystore ~/sgsi-uptex-upload.jks -alias sgsi-uptex \
        -keyalg RSA -keysize 4096 -validity 10000
#    android/keystore.properties  (ignorado por git; chmod 600). Claves exactas que lee app/build.gradle.kts:
#      storeFile=/Users/<tú>/sgsi-uptex-upload.jks     # ruta absoluta o relativa a android/
#      storePassword=...
#      keyAlias=sgsi-uptex
#      keyPassword=...
#    OJO: sin este archivo, assembleRelease genera una APK SIN FIRMAR (no instalable) sin dar error.

# 3. Probar primero la variante QA (misma optimización R8, otro paquete) contra el servidor real
./gradlew assembleQa

# 4. Generar la versión de producción
./gradlew assembleRelease     # APK firmada  → app/build/outputs/apk/release/
./gradlew bundleRelease       # AAB para Google Play (si se publica ahí)

# 5. Verificar la firma y publicar la huella SHA-256 junto con la APK
"$ANDROID_HOME"/build-tools/*/apksigner verify --print-certs app/build/outputs/apk/release/app-release.apk
```

Política de versiones: `versionCode` +1 en cada APK publicada y `versionName` con formato semántico (`1.0.0` → `1.0.1`), en `android/app/build.gradle.kts`.

**Copia de seguridad del almacén de claves:** sin él no se pueden publicar actualizaciones con el mismo paquete (`com.uptex.sgsi`). Guárdalo junto con su contraseña en el gestor de contraseñas institucional. Si se usa Google Play App Signing, Google custodia la clave de firma y la institución solo guarda la de subida.

## 5. Distribución

| Canal | Recomendado para | Notas |
|-------|------------------|-------|
| **APK directa** (sitio institucional, Drive institucional o MDM) | Arranque rápido con un grupo cerrado | El usuario permite «instalar apps desconocidas». Las actualizaciones nativas son manuales, pero casi nunca hacen falta (§2). Publicar la huella SHA-256 para evitar APK falsas. |
| **Google Play: prueba interna o cerrada** | Uso institucional formal | Pago único de la cuenta de desarrollador (≈ US$ 25). Mejor a nombre de la UPTex: las cuentas personales nuevas deben pasar una prueba cerrada con varios testers durante días antes de publicar (**verifica las reglas vigentes**). Requiere una política de privacidad y el formulario *Data safety*. |
| Google Play administrado (privado) | Si la UPTex usa Google Workspace o un EMM | Solo visible para la organización |

## 6. Decisiones que necesito de ti

| # | Decisión | Opciones | Recomendación |
|---|----------|----------|---------------|
| A1 | Dominio definitivo | Ver `plan-despliegue-web.md` D2 | Subdominio institucional. **Decidirlo antes de compilar.** |
| A2 | Canal de distribución | APK directa · Play interna o cerrada · Play administrado | Empezar con APK directa para el piloto y pasar a Play si se adopta |
| A3 | ¿Notificaciones push en el teléfono con la app cerrada? | (a) No por ahora: solo dentro de la app · (b) Indicar a quien las necesite que instale la **PWA** desde Chrome (ya soporta push) · (c) Variante **TWA** (proyecto pequeño + `assetlinks.json`) · (d) FCM nativo en la app (cambios en el backend + proyecto Firebase) | **(a) + (b)** para el lanzamiento. Valorar (c) si los usuarios lo piden. (d) es lo más costoso. |
| A4 | `FLAG_SECURE` (impide capturas de pantalla en release) | Activar · No activar | Pendiente desde `docs/mobile` D3. Protege la información en pantalla, pero impide documentar incidentes con capturas. |
| A5 | Quién custodia el almacén de claves | — | Un responsable de TI de la UPTex, no una cuenta personal |

## 7. Hallazgo de esta auditoría: pruebas locales de la app contra V9

La actualización V9 cambió el proxy local a **solo HTTPS**: `http://localhost:8080` ahora redirige a `https://localhost:8443`, con un certificado autofirmado. La variante debug de la app apunta a `http://localhost:8080`, así que tras la redirección el WebView **cancela la conexión por el certificado** (comportamiento correcto y seguro). **La APK de depuración ya no sirve para probar contra el entorno local V9 tal como está.**

No afecta a producción (certificado real). Para probar en un teléfono **antes** de tener el servidor, hay dos alternativas, ninguna aplicada todavía:
1. **Recomendada:** probar la variante QA contra el servidor real en cuanto exista (`sgsi.server.url.qa`). Sin cambios de código.
2. Añadir **solo en debug** confianza en el certificado local (`src/debug/res/raw` + `network_security_config` de debug) y apuntar debug a `https://localhost:8443` con `adb reverse tcp:8443 tcp:8443`. Cambia código Android de depuración; requiere tu autorización.

## 8. Pruebas pendientes en Android
- Teléfono físico (cámara real, apps reales para abrir PDF y Excel, gestos del fabricante) y Android 10 (API 29): ver `docs/mobile/android-pruebas-dispositivos.md`.
- Contra el servidor real: login con 2FA, sesión tras matar el proceso, descarga de reportes PDF y Excel, subida de evidencia desde la cámara, cierre de sesión que limpia la caché, sin conexión y vuelta a la red.
