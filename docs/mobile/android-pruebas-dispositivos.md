# SGSI UPTex — Android: compatibilidad y pruebas en dispositivos reales

> **Diagnóstico y procedimiento. PENDIENTE DE AUTORIZACIÓN.** No se ha ejecutado ninguna prueba de esta fase, no se cambió ninguna configuración y no se generó ningún APK nuevo.
> Numeración: el responsable llama a esta etapa **«Fase 4 (Android)»**. La Fase 4 de iOS sigue **pausada** (`ios-implementation.md`); en el seguimiento se distinguen como **4-A (Android)** y **4-B (iOS, pausada)**.
> Objetivo: determinar si SGSI UPTex funciona como app Android en **dispositivos físicos**, no solo en el emulador.

---

## 1. Evaluación del estado actual (2026-11-16)

| Elemento | Estado |
|----------|--------|
| App Android | Fases 3 y E1–E5 terminadas. 43 pruebas unitarias, 22 instrumentadas (debug y QA con R8) y 7 orquestadas en el emulador **Pixel 8, Android 17 (API 37)** |
| APK disponibles | `app-debug.apk` (`com.uptex.sgsi`) y `app-qa.apk` (`com.uptex.sgsi.qa`, no distribuible). **Ambos apuntan a `http://localhost:8080`** |
| Dispositivos conectados | **Ninguno** (`adb devices` vacío). Emulador apagado. |
| Emulador | AVD `Pixel_8` (API 37) disponible. **No hay imagen de Android 10** instalada. |
| Disco | **11 GB libres** (95 %) |
| Android Studio | Cerrado. Abierto en paralelo provocó reinicios del servidor `adb` durante pruebas largas (Parte D). |
| HiSuite / HONOR Suite | No instalado (bien: puede competir con `adb`) |
| Servidor de pruebas | Imagen `sgsi-uptex-pruebas:fase2` (frontend con PWA y backend sin cambios) disponible para la **pila desechable** (`pila.sh`). Ya validada en las fases 2 y 3. |
| Tu entorno local (`sgsi-uptex-*`, puerto 8080) | Frontend **anterior a la Fase 2**. `.env` con `APP_ENV=production` y **SMTP real** (`MAIL_HOST` definido). Su base podría contener datos reales; no se consultó. **No se usará para pruebas.** |
| Backend en la pila desechable | `MAIL_MAILER=log` (no envía correos), `GEMINI_API_KEY` vacía (la IA no responde), `APP_ENV=production` (solo se crea el Administrador; los demás roles se crean en la prueba) |
| Roles del sistema | Administrador, Auditor, Responsable SGSI, Responsable de Activo, Director, Consulta |

### 1.1 Lo que todavía no se sabe (y esta fase debe responder)

1. Si la app funciona en el **WebView, la cámara, el selector de archivos, el visor de PDF y los gestos de un fabricante real** (HONOR / MagicOS), no solo en la imagen de Google del emulador.
2. Si funciona en **Android 10**, el mínimo declarado.
3. Si la **conexión al servidor** es viable desde un teléfono físico sin debilitar la seguridad.
4. Si los artefactos de dibujado vistos en el emulador (GPU por software) aparecen también en hardware real (se espera que **no**).

## 2. Principio rector: ninguna prueba toca datos reales

| Regla | Cómo se garantiza |
|-------|-------------------|
| **Servidor:** siempre la **pila desechable** (MySQL en memoria, red Docker propia, credenciales aleatorias). Se destruye al terminar. | `pila.sh up e2e-fase2 sgsi-uptex-pruebas:fase2 8091` |
| **Nunca** el entorno de 8080 (posibles datos reales, SMTP real) ni un servidor de producción (no existe todavía) | Los APK de prueba se compilan apuntando a **`localhost:8091`** (§3.3), de modo que **no pueden** llegar al 8080 aunque se equivoque el cable o el puerto |
| Correos | `MAIL_MAILER=log`: la recuperación de contraseña escribe el enlace en el log del contenedor desechable; **no sale ningún correo** |
| IA | Sin clave de Gemini en la pila desechable: no se envían datos a Google (§P6) |
| Teléfono personal (Honor 50) | No se ejecutan las pruebas orquestadas (desactivan Wi-Fi y datos y borran datos de apps). Las fotos de la galería deben ser **de prueba**, no personales (§6.4). Al terminar se desinstala la app y se borran `Descargas/SGSI UPTex`. |
| Cuentas | Usuarios creados **dentro de la base desechable** con contraseñas aleatorias de prueba |

## 3. Conexión al servidor Laravel: emulador y teléfono físico

### 3.1 Por qué `localhost:8080` no sirve tal cual en un teléfono

En un teléfono, `localhost` es **el propio teléfono**, no la Mac. Sin un mecanismo intermedio, la app no encontraría el servidor y mostraría «No se pudo conectar con SGSI UPTex». Además, la configuración de depuración solo permite HTTP hacia `localhost`/`127.0.0.1`/`10.0.2.2`, y Sanctum solo reconoce como SPA los dominios de `SANCTUM_STATEFUL_DOMAINS`.

### 3.2 Opciones evaluadas

| Opción | Emulador | Teléfono físico | Cambios necesarios | Sanctum / cookies / CSRF | Riesgo | Recomendación |
|--------|----------|-----------------|--------------------|--------------------------|--------|---------------|
| **A. `adb reverse` por USB** (el teléfono ve la Mac como su `localhost:<puerto>`) | ✔ (ya usado) | ✔ con cable de datos | **Ninguno** en el código, `.env` o Docker | Mismo origen `http://localhost:<puerto>`, que coincide con `SANCTUM_STATEFUL_DOMAINS` de la pila; cookie `HttpOnly`/`SameSite=Lax` de primera parte; el `Referer` de la descarga coincide | Mínimo: el tráfico va por el cable de `adb`, no por la red | **Recomendada** |
| **B. `adb reverse` con depuración inalámbrica** (Android 11+, `adb pair` / `adb connect`) | — | ✔ (Honor 50 con Android 11 o superior; verificar) | Ninguno | Igual que A | Bajo: el canal `adb` va cifrado y emparejado; mismo Wi-Fi | Alternativa sin cable |
| C. IP de la Mac en la red local (`http://192.168.x.x:8080`) | — | Posible | `.env` (`SANCTUM_STATEFUL_DOMAINS`), **configuración de red de la app** (HTTP solo permite `localhost`) y firewall de macOS | Tendría que añadirse el dominio a Sanctum; HTTP en claro por Wi-Fi | Medio-alto: tráfico y cookie de sesión en claro por la red | **No recomendada** (requiere cambios no autorizados) |
| D. Túnel HTTPS público (p. ej. `cloudflared`) | — | Posible | `.env` (`APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_SECURE_COOKIE`) y URL de la app | Requiere `Secure` y el dominio del túnel | **Alto:** expone el sistema local a Internet | **No** (decisión para la fase de hosting) |

### 3.3 Configuración concreta propuesta (sin modificar archivos del repositorio)

Para pruebas, el APK se compila apuntando a la **pila desechable** con un parámetro de Gradle, igual que en las fases anteriores. **No se edita `sgsi-server.properties`**: el APK resultante es un artefacto de prueba.

```bash
cd android
./gradlew assembleDebug -Psgsi.server.url.debug=http://localhost:8091          # APK de pruebas (debug)
./gradlew assembleQa    -Psgsi.server.url.qa=http://localhost:8091             # APK de pruebas (QA, R8)
adb -s <dispositivo> reverse tcp:8091 tcp:8091                                 # emulador o teléfono
```

| Escenario | URL dentro de la app | Cómo llega a la Mac | Origen que ve Sanctum |
|-----------|----------------------|---------------------|-----------------------|
| Emulador Pixel 8 (API 37) | `http://localhost:8091` | `adb reverse` | `localhost:8091` (en `SANCTUM_STATEFUL_DOMAINS` de la pila) |
| Emulador Android 10 | Igual | Igual | Igual |
| Honor 50 por USB | Igual | `adb reverse` por el cable | Igual |
| Honor 50 inalámbrico | Igual | `adb reverse` por depuración inalámbrica | Igual |

**Limitación esperada (no es un error):** si se desconecta el cable o la depuración inalámbrica, la app pierde el servidor y debe mostrar su pantalla nativa «No se pudo conectar». Eso también se prueba (§7, NET-03).

## 4. Preparación del emulador (Pixel 8, Android 17)

1. Cerrar Android Studio durante las pruebas automatizadas (evita los reinicios de `adb`).
2. `emulator -avd Pixel_8 -no-snapshot` (con ventana para pruebas manuales; sin ventana para automatizadas).
3. Comprobar: `adb shell getprop ro.build.version.release` → 17, `sdk` → 37; versión del WebView (`dumpsys webviewupdate`).
4. Levantar la pila desechable (§2) y `adb reverse tcp:8091 tcp:8091`.
5. Instalar el APK de pruebas (§3.3). El de depuración y el QA conviven.
6. Estado de partida: modo oscuro del sistema anotado, tamaño de texto 100 %, rotación automática anotada.

> Nota: en el emulador se observaron artefactos de dibujado con GPU por software. Para revisión **visual**, ejecutar con ventana (`-gpu host`) o confirmar en el teléfono físico.

## 5. Android 10 (API 29)

El Honor 50 se comercializó con **Android 11** (Magic UI 4.2) y puede tener actualizaciones posteriores. **No sirve para Android 10.** Opciones:

| Opción | Requiere | Disco | Recomendación |
|--------|----------|-------|---------------|
| **Imagen de emulador** `system-images;android-29;google_apis_playstore;arm64-v8a` (Google Play, ARM64) | Tu autorización. La instalas tú desde Android Studio → *SDK Manager*, o la instalo yo si lo autorizas. | ~1.2 GB de descarga, ~4 GB instalada, más el AVD (crece; se limita a 2 GB de datos) → quedarían ~4–5 GB libres | **Recomendada**, borrándola al terminar si prefieres recuperar el espacio |
| Teléfono físico con Android 10 | Que tengas uno | 0 | Mejor aún, si existe |
| Granjas de dispositivos en la nube | Subir el APK a un servicio externo | 0 | **No:** el APK de pruebas apunta a `localhost` y no alcanzaría la pila; además saca el APK de tu control |

Con la imagen Google APIs sin Play, el WebView de esa época (≈ Chrome 74) **no** carga la SPA (Vite exige Chrome 87+). Por eso se usa la imagen **con Play Store** y se actualiza *Android System WebView* antes de probar (`android-implementation.md` §B10).

Puntos específicos de Android 10:
- primer año del almacenamiento con alcance (`MediaStore.Downloads`);
- Photo Picker de respaldo;
- `fullBackupContent`;
- splash de compatibilidad;
- aviso de WebView antiguo;
- *tapjacking* (S5).

## 6. Honor 50: preparación del teléfono físico

### 6.1 Datos que se registran al conectar

```bash
adb devices -l
adb shell getprop ro.product.model              # NTH-NX9 (global) / NTH-AN00 (China)
adb shell getprop ro.build.version.release      # versión de Android
adb shell getprop ro.build.version.sdk
adb shell getprop ro.build.display.id           # versión de MagicOS / Magic UI
adb shell dumpsys webviewupdate | grep -i "current webview"
adb shell pm list packages | grep -iE "google.android.gms|vending"   # ¿servicios de Google?
```

- **Variante global** (con servicios de Google): WebView y Photo Picker se actualizan por Play Store.
- **Variante china** (sin Google): el WebView se actualiza por la tienda de HONOR y el Photo Picker cae al selector de documentos. La app lo contempla, pero hay que verificarlo.

### 6.2 Activar la depuración (lo haces tú en el teléfono)

1. *Ajustes → Acerca del teléfono →* tocar 7 veces **Número de compilación** e introducir el PIN.
2. *Ajustes → Sistema y actualizaciones → Opciones de desarrollador:*
   - **Depuración USB:** activar.
   - **Permitir depuración ADB solo en modo carga:** activar si aparece (evita tener que elegir «Transferir archivos»).
   - *(Si se usará la opción B)* **Depuración inalámbrica**.
3. Conectar con un cable **de datos** → aceptar en el teléfono «¿Permitir depuración USB?» con la huella RSA de esta Mac.
4. Al instalar, MagicOS puede pedir confirmación («Instalar mediante USB» o supervisión de apps instaladas por ADB): aceptar solo la del paquete `com.uptex.sgsi`.
5. macOS no necesita controladores. No instalar HiSuite (puede competir con `adb`).

### 6.3 Conexión inalámbrica (opcional, opción B)

*Opciones de desarrollador → Depuración inalámbrica → Vincular con código* → `adb pair <ip>:<puerto>` (código de 6 dígitos) → `adb connect <ip>:<puerto>` → `adb reverse tcp:8091 tcp:8091`. Ambos equipos en la misma red Wi-Fi.

### 6.4 Protección de tus datos personales en el teléfono

- Para la galería, copiar al teléfono una **imagen de prueba** (`adb push` a `Pictures/SGSI-pruebas/`) y elegir esa, no fotos personales.
- Las fotos de la cámara se guardan solo en la caché privada de la app (no en tu galería) y se suben solo a la base desechable.
- **No** se ejecutarán en tu teléfono: las pruebas orquestadas (`svc wifi/data disable`, `pm clear`) ni `MejorasTest.e3` (cambia el modo oscuro del sistema), salvo que lo autorices (§P5).
- Al terminar: desinstalar `com.uptex.sgsi` (y `.qa`), borrar `Descargas/SGSI UPTex` y la carpeta de imágenes de prueba, `adb reverse --remove-all` y revocar la autorización USB si quieres.

## 7. Autenticación: Sanctum, cookies, CSRF y sesiones (en ambos escenarios)

Mismo origen `http://localhost:8091` en el emulador y en el teléfono (§3.3). Cada prueba se ejecuta en: **E** = emulador API 37, **Q** = emulador Android 10, **H** = Honor 50.

| ID | Prueba | Resultado esperado | Cómo se verifica |
|----|--------|--------------------|------------------|
| AUTH-01 | Login con credenciales válidas | Dashboard; `GET /api/v1/me` → 200 | UI + log del nginx desechable |
| AUTH-02 | Credenciales inválidas | Mensaje de error de la SPA; sin sesión | UI |
| AUTH-03 | La cookie de sesión no es accesible desde JS | `document.cookie` sin la cookie de sesión (`HttpOnly`) | Instrumentada (E, Q, H) |
| AUTH-04 | CSRF en mutaciones | Crear un incidente: `GET /sanctum/csrf-cookie` y luego `POST` con `X-XSRF-TOKEN` → 201 | Log del nginx (secuencia de peticiones) |
| AUTH-05 | Persistencia tras cerrar la app (deslizar en Recientes) y tras reiniciar el teléfono | Sigue autenticado dentro de los 120 min | Manual (H); `force-stop` (E/Q) |
| AUTH-06 | Expiración en el servidor | Borrar las sesiones de la BD desechable → la app vuelve a `/login`; las descargas devuelven «tu sesión expiró» | Orquestada (E/Q); manual (H) |
| AUTH-07 | Logout | `/me` → 401 y caché del WebView limpiada | Instrumentada |
| AUTH-08 | Recuperación de contraseña | Solicitud → enlace en `storage/logs` del contenedor desechable → abrir en Chrome del teléfono (`localhost:8091` vía `adb reverse`) → nueva contraseña → login en la app | Manual |
| AUTH-09 | Cuenta suspendida | El admin suspende a un usuario de prueba → su sesión en el teléfono se cierra en la siguiente petición | Manual con dos usuarios |
| AUTH-10 | Permisos por rol | Con cada rol (Auditor, Responsable SGSI, Responsable de Activo, Director, Consulta) solo se ven y ejecutan las acciones permitidas | Manual (§8, columna Rol) |
| AUTH-11 | Descargas autenticadas | Una descarga = **1 registro** en `exportaciones_log` | Consulta a la BD desechable |

## 8. Lista de pruebas funcionales por módulo

Leyenda de rol: **A** = Administrador; los demás, como en §7. Resultado esperado común a todas: la acción se completa **o** la SPA muestra su mensaje de error/permiso; nunca una pantalla en blanco, un cierre de la app ni un desbordamiento horizontal.

| ID | Módulo | Prueba | Rol |
|----|--------|--------|-----|
| MOD-01 | Dashboard | Indicadores, matriz de riesgo, gráficas; cambio de tema; resumen IA (degradado sin clave, §P6) | A, Director |
| MOD-02 | Asistente IA | Abrir; enviar mensaje → la app no se bloquea y muestra «no disponible» sin clave; historial | A |
| MOD-03 | Activos | Lista, filtros, búsqueda; crear, editar y eliminar; detalle y ficha técnica; **QR** (ver y escanear con la cámara del teléfono); PDF y Excel | A, Responsable de Activo, Consulta |
| MOD-04 | Inventario | Edificios y laboratorios (crear, editar, eliminar con `confirm` nativo); computadoras (alta, software, mantenimiento); ubicaciones; catálogo de software; **importar** Excel/CSV (selector de documentos) y **exportar** inventario y plantilla (descarga) | A |
| MOD-05 | Riesgos | Matriz 5×5; registrar riesgo (sugerencia de impacto; sugerencia IA degradada); editar y eliminar; PDF y Excel | A, Responsable SGSI |
| MOD-06 | Incidentes | Reportar con **evidencia** (cámara, galería, PDF, MP4); detalle; cambio de estado; visor de evidencias (imagen, video, PDF → descarga); verificación de hash; comentarios y línea de tiempo | A, Responsable de Activo |
| MOD-07 | Auditorías | Crear; registrar hallazgo; no conformidad; cerrar | A, Auditor |
| MOD-08 | Acciones correctivas | Lista y cierre | A, Auditor |
| MOD-09 | Documentos | Subir (selector de documentos: PDF/DOCX/XLSX); nueva versión; cambio de estado; descargar y abrir | A, Auditor |
| MOD-10 | Cumplimiento ISO 27001 | Controles por categoría; cambiar estado; resumen | A, Responsable SGSI |
| MOD-11 | Reportes / Indicadores | PDF y Excel de indicadores (descarga, abrir, compartir) | A, Director |
| MOD-12 | Notificaciones | Campana (contador), lista, marcar leída y todas leídas; se actualiza al volver del segundo plano (E1) | A |
| MOD-13 | Búsqueda global | Buscar desde el topbar y en la vista de búsqueda; abrir un resultado | A, Consulta |
| MOD-14 | Mi perfil | Datos; **foto** (cámara y galería; validación de 64–4096 px y 2 MB); eliminar foto; cambiar contraseña | Todos |
| MOD-15 | Configuración | Leer y guardar parámetros | A |
| MOD-16 | Usuarios | Crear usuarios de prueba de cada rol; editar; suspender y reactivar | A |
| MOD-17 | Roles y permisos | Ver; cambiar permisos de un rol de prueba y comprobar el efecto en otra sesión | A |
| MOD-18 | Bitácora | Filtros; PDF y Excel con filtros; registro de las acciones de la prueba | A |
| MOD-19 | Errores | Ruta inexistente → 404 de la SPA; acción sin permiso → 403 con mensaje | Consulta |

## 9. Capacidades nativas

| ID | Área | Prueba | E | Q | H |
|----|------|--------|---|---|---|
| CAM-01 | Cámara | Perfil y evidencia → «Tomar fotografía» → app de cámara **del fabricante** → foto en la vista previa → guardar | ✔ (virtual) | ✔ | ✔ **real** |
| CAM-02 | Permiso de cámara | La app no pide `CAMERA` (usa la cámara del sistema); comprobar que MagicOS no lo exige | — | — | ✔ |
| GAL-01 | Galería | Photo Picker (o el selector de respaldo en Android 10 / sin Google) → imagen de prueba → vista previa | ✔ | ✔ | ✔ |
| GAL-02 | Formatos | Elegir una HEIC/JPG grande → la SPA aplica su validación (2 MB, dimensiones) | ✔ | ✔ | ✔ |
| DOC-01 | Selector de documentos | Documentos e inventario: el selector del sistema filtra por tipo (PDF/DOCX/XLSX/CSV) | ✔ | ✔ | ✔ (Archivos de HONOR) |
| DES-01 | Descargas | PDF/XLSX de reportes, bitácora, inventario y evidencia → panel (nombre, tamaño, progreso) → `Descargas/SGSI UPTex` | ✔ | ✔ | ✔ |
| DES-02 | Abrir | PDF con el visor instalado (Drive, WPS, visor de HONOR…); XLSX con la app instalada o mensaje «no hay app» | ✔ | ✔ | ✔ |
| DES-03 | Compartir | Hoja de compartir del sistema (Gmail/WhatsApp/Bluetooth del teléfono) | ✔ | ✔ | ✔ |
| DES-04 | Descarga interrumpida | Desconectar el cable o el Wi-Fi durante una descarga grande → «la conexión se interrumpió» + Reintentar; sin archivo a medias | ✔ (limitando la red) | ✔ | ✔ |
| NOT-01 | Notificaciones en la app | Contador de la campana; al volver de segundo plano se actualiza (E1). La app **no** tiene notificaciones push (fuera de alcance). | ✔ | ✔ | ✔ |
| NAV-01 | Atrás | Modal → menú lateral → desplegables → historial → doble pulsación (E4), con **navegación por gestos** y **por 3 botones** | ✔ | ✔ | ✔ ambos modos |
| NAV-02 | Enlaces externos | `mailto:`/`tel:`/sitio externo → app del sistema, fuera de SGSI | ✔ | ✔ | ✔ |
| NAV-03 | Rotación, multiventana, ventana flotante (MagicOS) | Sin recargas ni pérdida de formularios | ✔ | ✔ | ✔ |
| UI-01 | Modo oscuro | 4 combinaciones (sistema claro/oscuro × SPA clara/oscura): barra de estado según la SPA (E3); pantallas nativas según el sistema | ✔ | ✔ | ✔ |
| UI-02 | Recorte de pantalla (cámara perforada del Honor 50) y bordes curvos | Nada importante bajo el recorte; barra inferior visible; panel de descargas sobre ella (E5) | — | — | ✔ |
| UI-03 | Texto grande / tamaño de pantalla del sistema | Legible, sin cortes graves | ✔ | ✔ | ✔ |
| UI-04 | Rendimiento | Arranque, desplazamiento en tablas y gráficas; pantalla a 90/120 Hz | — | — | ✔ |
| NET-01 | Sin conexión | Modo avión → pantalla «Sin conexión» → al volver la red, recuperación automática | ✔ | ✔ | ✔ (modo avión real) |
| NET-02 | Servidor caído | Detener el nginx desechable → «No se pudo conectar» → Reintentar | ✔ | ✔ | ✔ |
| NET-03 | Cable desconectado | La app muestra el estado de error, no se cuelga | — | — | ✔ |
| SEG-01 | Certificado inválido | Variante debug apuntando a `https://localhost:8443` autofirmado → «Conexión no segura», sin continuar | ✔ | ✔ | Opcional |
| SEG-02 | Segundo plano | 75 s en segundo plano → 0 consultas en el nginx (E1); la gestión de batería de MagicOS no cierra la sesión | ✔ | ✔ | ✔ |

## 10. Pruebas automatizadas por dispositivo

| Suite | Emulador API 37 | Emulador Android 10 | Honor 50 |
|-------|-----------------|---------------------|----------|
| Unitarias + lint (Mac) | Una vez | — | — |
| Instrumentadas `AppTest`, `DescargasTest`, `ArchivosTest`, `MejorasTest` (debug) | ✔ | ✔ | ✔ **sin** `MejorasTest.e3` salvo autorización (§P5) |
| Instrumentadas sobre QA con R8 | ✔ | ✔ | Opcional |
| Orquestadas (`scripts/pruebas-orquestadas.sh`) | ✔ | ✔ | **No** (corta tu Wi-Fi y datos y borra datos de apps) |
| Prueba de humo de la QA fiel (desde la Mac) | ✔ | ✔ | ✔ (no destructiva) |

Se ejecutan **por clase**, repitiendo solo ante pérdida de conexión de `adb` (lección de la Parte D).

## 11. Evidencias y criterios de aceptación

Por cada dispositivo:
- ficha (modelo, Android, MagicOS, WebView, servicios de Google);
- resultados por ID (✔ / ✘ / N/A con motivo);
- capturas de cada pantalla clave;
- extracto de logcat si hay errores.

Todo se resume en `testing.md` §5 y en `android-implementation.md`.

**SGSI UPTex se considerará preparado para dispositivos físicos Android cuando:**
1. Honor 50: todas las pruebas AUTH, MOD (con los roles indicados) y las nativas de §9 en ✔, o con motivo justificado.
2. Android 10 (emulador o dispositivo): AUTH-01/05/07, DES-01/02, CAM-01, GAL-01, NAV-01 y NET-01 en ✔.
3. Ningún cierre inesperado (`FATAL EXCEPTION` de `com.uptex.sgsi`) en logcat.
4. Ninguna prueba alteró datos fuera de la base desechable (verificación: el entorno 8080 sin peticiones durante las pruebas, según su log de nginx).
5. Las limitaciones restantes (sin push, IA sin clave, tema de Snackbars) documentadas y aceptadas.

## 12. Limpieza al terminar

```bash
adb -s <disp> uninstall com.uptex.sgsi; adb -s <disp> uninstall com.uptex.sgsi.qa   # (y paquetes .test)
adb -s <disp> shell rm -rf "/sdcard/Download/SGSI UPTex" /sdcard/Pictures/SGSI-pruebas   # solo carpetas de prueba
adb -s <disp> reverse --remove-all
scripts: pila.sh down e2e-fase2                       # destruye la base desechable
```

El AVD `Pixel_8`, las imágenes Docker, las cachés y los puntos de recuperación **no se tocan**. La imagen de Android 10, si se instala, se conserva o se borra según decidas.

## 13. Decisiones que necesito de ti

| # | Decisión | Recomendación |
|---|----------|---------------|
| **P1** | Servidor de pruebas | **Pila desechable** en `localhost:8091` para todo. Nunca el 8080 (posibles datos reales y SMTP real). |
| **P2** | APK de pruebas apuntando a `localhost:8091` | Compilarlos con `-P` (artefactos de prueba, **sin** editar `sgsi-server.properties`) |
| **P3** | Conexión del Honor 50 | **USB + `adb reverse`** (opción A). Inalámbrica (B) como alternativa. Descartar IP local y túnel por ahora. |
| **P4** | Android 10 | Instalar la imagen **Google Play ARM64 API 29** (~4 GB instalada; quedarían ~4–5 GB libres) y crear un AVD con datos limitados; **o** que la instales tú desde Android Studio. ¿Conservarla o borrarla al terminar? |
| **P5** | Pruebas automatizadas en tu Honor 50 | Ejecutar las instrumentadas **no destructivas** (excluyendo `MejorasTest.e3`, que cambia el modo oscuro del sistema temporalmente) y **no** las orquestadas. ¿Autorizas incluir `e3`? |
| **P6** | Módulo de IA | Probar solo la **degradación** sin clave (no se envían datos a Google). Probar la IA real exigiría poner una clave de Gemini en la pila desechable (coste y envío de datos de prueba a Google): decisión aparte. |
| **P7** | Participación física | El Honor 50 requiere que **tú** conectes el cable, aceptes la depuración USB y hagas las pruebas que piden interacción física (cámara real, modo avión, gestos). Yo conduzco el resto desde la Mac y registro los resultados. |
