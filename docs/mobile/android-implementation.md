# SGSI UPTex — Aplicación Android (Fase 3)

> **Parte A — Arquitectura: APROBADA** (2026-11-16) con las decisiones D1–D5 de §A13 (definitivas en §B1).
> **Parte B — Implementación, pruebas y APK: COMPLETADA, pendiente de tu revisión.**
> Base: `architecture.md` (aprobado) y la PWA de la Fase 2 (aprobada, punto de recuperación verificado).

---

# Parte A — Arquitectura y decisiones

## A1. Objetivo y alcance

Cliente móvil oficial de SGSI UPTex para Android. Una sola `Activity` con un `WebView` que carga **el mismo origen** que la web y la PWA, y aporta lo que un navegador no da:
- marca e inicio nativos;
- errores y estado sin conexión nativos;
- descargas seguras al almacenamiento del teléfono;
- selector de archivos y cámara;
- botón atrás;
- navegación restringida al dominio autorizado.

**No contiene lógica de negocio.** Usuarios, permisos, validaciones y datos siguen 100 % en Laravel. Las Policies del backend autorizan cada acción exactamente igual que en la web.

**Fuera de alcance:** iOS (Fase 4), notificaciones push, biometría, modo offline con datos y publicación en Google Play (se documentará en la Fase 8).

## A2. Herramientas y versiones (tomadas de esta Mac, no supuestas)

| Componente | Versión | Fuente de la decisión |
|------------|---------|----------------------|
| Android Studio | 2026.1 (JBR 25) | Instalado |
| Gradle Wrapper | **9.6.0** | El que usa tu Android Studio en proyectos nuevos y ya está en la caché local |
| Android Gradle Plugin | **9.4.1** | Ídem (incluye soporte de Kotlin integrado: no hace falta el plugin `kotlin-android`) |
| Lenguaje | Kotlin (el integrado en AGP 9), Java 17 | Plantilla oficial de tu Studio |
| `compileSdk` / `targetSdk` | **37** | Plataforma instalada (`android-37.0`) |
| `minSdk` | **29 (Android 10)** — ver decisión D1 | |
| Emulador | AVD `Pixel_8`, API 37.2, arm64 | Ya creado |

**Dependencias:** solo bibliotecas oficiales de Google/AndroidX, con la versión exacta fijada en `gradle/libs.versions.toml`.

| Biblioteca | Uso | ¿Imprescindible? |
|------------|-----|------------------|
| `androidx.core:core-ktx` | Utilidades Kotlin y `WindowInsets` | Sí |
| `androidx.appcompat:appcompat` | `AppCompatActivity`, temas | Sí |
| `androidx.activity:activity` | `OnBackPressedDispatcher`, `ActivityResultContracts` (selector de archivos y fotos) | Sí |
| `androidx.webkit:webkit` | API segura y compatible de WebView (oscurecimiento algorítmico, Safe Browsing, política del Service Worker) | Sí |
| `androidx.core:core-splashscreen` | Splash oficial (Android 12+ y compatibilidad hacia atrás) | Sí |
| `com.google.android.material:material` | Indicador de progreso, botones, Snackbar, diálogos | Sí (coherencia visual) |
| *Pruebas:* `junit`, `androidx.test.ext:junit`, `espresso-core`, `espresso-web` | Unitarias e instrumentadas | Solo `test` / `androidTest` |

**Las versiones de las bibliotecas que todavía no están en la caché** (`webkit`, `core-splashscreen`, `material`, `espresso-web`) **se tomarán de la última versión estable publicada en Google Maven** al implementar, y quedarán documentadas.

**Descartado:**
- *Jetpack Compose*: el `WebView` es una `View` clásica y Compose añadiría peso y una capa intermedia sin beneficio.
- *Capacitor/Cordova*: empaquetan otro origen (`https://localhost`) y añaden puentes JS.
- *OkHttp/Retrofit*: `HttpURLConnection` es suficiente para las descargas.
- *`androidx.browser` (Custom Tabs)*: los enlaces externos se abren en el navegador del sistema con un `Intent`, sin dependencia extra.

## A3. Estructura del proyecto

Proyecto Gradle **independiente** en `android/`. Nada se mezcla con Laravel ni con `frontend/`.

```
android/
├── settings.gradle.kts · build.gradle.kts · gradle.properties
├── gradle/libs.versions.toml · gradle/wrapper/ (9.6.0) · gradlew
├── sgsi-server.properties          ← ÚNICO lugar con las URLs (versionado, sin secretos)
├── .gitignore                      ← build/, .gradle/, local.properties, *.jks, keystore.properties,
│                                     sgsi-server.local.properties
└── app/
    ├── build.gradle.kts            ← lee la URL, genera BuildConfig, valida HTTPS en release
    ├── proguard-rules.pro
    └── src/
        ├── main/
        │   ├── AndroidManifest.xml
        │   ├── java/com/uptex/sgsi/
        │   │   ├── MainActivity.kt              orquesta splash, WebView y estados de pantalla
        │   │   ├── config/ServidorConfig.kt     URL y host autorizados (desde BuildConfig), validación
        │   │   ├── web/PoliticaNavegacion.kt    decide: cargar en WebView / abrir fuera / bloquear (Kotlin puro)
        │   │   ├── web/ConfiguradorWebView.kt   ajustes de seguridad del WebView en un solo lugar
        │   │   ├── web/SgsiWebViewClient.kt     navegación, errores, SSL, detección de cierre de sesión
        │   │   ├── web/SgsiChromeClient.kt      progreso, selector de archivos, permisos web (denegados)
        │   │   ├── descargas/Descargador.kt     descarga autenticada dentro de la app → MediaStore
        │   │   ├── descargas/NombreArchivo.kt   nombre seguro desde Content-Disposition (Kotlin puro)
        │   │   ├── archivos/SelectorArchivos.kt fotos, documentos y cámara a partir del atributo accept
        │   │   └── red/MonitorConexion.kt       ConnectivityManager.NetworkCallback
        │   └── res/
        │       ├── layout/activity_main.xml · layout/vista_estado.xml
        │       ├── mipmap-*/ (icono adaptable UPTex) · drawable/ (logo del splash)
        │       ├── values/ (colores institucionales, textos en español, tema claro)
        │       ├── values-night/ (tema oscuro)
        │       └── xml/network_security_config.xml · data_extraction_rules.xml · backup_rules.xml
        ├── debug/res/xml/network_security_config.xml  ← HTTP solo a localhost / 10.0.2.2
        ├── test/        ← pruebas unitarias JVM (política de navegación, nombres de archivo, config)
        └── androidTest/ ← pruebas instrumentadas en el emulador
```

## A4. URL del servidor (configuración centralizada, aprobada en la Fase 1)

```properties
# android/sgsi-server.properties
sgsi.server.url.debug=http://localhost:8080
sgsi.server.url.release=          # PENDIENTE hasta tener hosting (https://<dominio>)
```

- **Debug:** esa URL. Se puede sobrescribir **sin editar archivos versionados**:
  - con `./gradlew assembleDebug -Psgsi.server.url.debug=http://localhost:8091`;
  - o con `sgsi-server.local.properties` (ignorado por git), por ejemplo con la IP de la Mac para un teléfono físico.
- **Release:** `./gradlew assembleRelease` **se detiene con error** si la URL está vacía o no empieza por `https://`. Así es imposible generar un APK de producción con HTTP.
- `BuildConfig.SERVER_URL` y `BuildConfig.ALLOWED_ORIGIN` (esquema + host + puerto) se derivan de esa única línea. El código solo lee `ServidorConfig`.

## A5. Seguridad del WebView (decisiones concretas)

| Riesgo específico de Android WebView | Medida |
|--------------------------------------|--------|
| Ejecución remota de código vía `addJavascriptInterface` | **No se usa ningún puente JS.** La SPA y la app solo se comunican por la URL visitada y la marca de User-Agent. |
| Acceso a archivos locales desde la web | `allowFileAccess=false`, `allowContentAccess=false`. El WebView nunca carga `file://` ni `content://`. |
| Navegación a dominios ajenos dentro de la app (phishing con apariencia oficial) | `PoliticaNavegacion`: **solo** se carga en el WebView si esquema + host + puerto coinciden exactamente con `ALLOWED_ORIGIN`. Se rechazan variantes engañosas (`https://dominio.evil.com`, `https://dominio@evil.com`, otro puerto, mayúsculas/IDN). Los demás `http(s)` se abren en el **navegador del sistema**, sin cookies de la app. |
| Esquemas peligrosos (`javascript:`, `intent:`, `file:`, `content:`, `data:`, `blob:` como navegación) | **Bloqueados.** `mailto:` y `tel:` se pasan al sistema. |
| Ventanas emergentes / `target="_blank"` | `setSupportMultipleWindows(false)` y `javaScriptCanOpenWindowsAutomatically=false`: los enlaces se abren en la misma vista y pasan por la política. |
| Certificados inválidos / MITM | `onReceivedSslError` → **`cancel()` siempre**, con pantalla de error. Release: `network_security_config` sin tráfico en claro y **solo CAs del sistema** (no se confía en CAs instaladas por el usuario). |
| HTTP en producción | Release: `cleartextTrafficPermitted="false"`. Debug: HTTP **solo** a `localhost` y `10.0.2.2`. |
| Contenido mixto | `MIXED_CONTENT_NEVER_ALLOW`. |
| Robo de la cookie de sesión vía copia de seguridad (Google Drive / transferencia de dispositivo) | `allowBackup="false"` + `dataExtractionRules` que excluyen todo: las cookies del WebView no salen del teléfono. |
| Cookie de sesión expuesta a otras apps o servicios | Las descargas se hacen **dentro del proceso de la app** (`HttpURLConnection` con la cookie leída de `CookieManager` en memoria), **no** con `DownloadManager`, que guardaría la cookie en la base de datos del gestor de descargas del sistema. Solo se adjunta la cookie a URLs del origen autorizado. Nunca se registran URLs ni cookies en el log de release (los enlaces de recuperación llevan token). |
| Cookies de terceros | `setAcceptThirdPartyCookies(false)`. |
| Permisos web (cámara/micrófono/ubicación vía `getUserMedia` o geolocalización) | Denegados (`onPermissionRequest` → `deny`, geolocalización desactivada). El sistema no los usa y nginx ya envía `Permissions-Policy: camera=(), microphone=(), geolocation=()`. |
| Depuración remota del WebView | `setWebContentsDebuggingEnabled(BuildConfig.DEBUG)`: **desactivada en release**. |
| Componentes exportados | Solo la actividad de inicio (`LAUNCHER`). Sin `intent-filter` de URLs, *receivers* ni *providers* exportados. |
| Nombres de archivo maliciosos en descargas (`../`, caracteres de control) | `NombreArchivo` sanea el nombre de `Content-Disposition`. Se escribe solo vía `MediaStore`. |
| Redirecciones de una descarga hacia otro dominio | Las redirecciones se siguen manualmente y **solo dentro del origen autorizado**. Tope de tamaño configurable (por defecto 100 MB). |
| Safe Browsing | Activado (`WebSettingsCompat`). |
| Oscurecimiento forzado que altera colores institucionales | `setAlgorithmicDarkeningAllowed(false)`: la SPA ya tiene modo oscuro propio. |
| Service Worker de la PWA dentro del WebView | Se permite (compatibilidad con la PWA), con `ServiceWorkerControllerCompat` sin acceso a archivos ni a `content://`. Su caché no guarda datos privados (Fase 2). |
| Datos tras cerrar sesión | Cuando la SPA vuelve a `/login`, la app llama `webView.clearCache(true)` (caché HTTP; las cookies no se tocan, la SPA ya invalidó la sesión en el servidor) y la SPA vacía las cachés del SW (Fase 2). |
| WebView del sistema desactualizado | Al iniciar se comprueba la versión del paquete WebView (`WebViewCompat.getCurrentWebViewPackage`). Si es muy antigua se avisa al usuario para actualizar «Android System WebView». |
| Contraseñas | La app **no** lee, guarda ni autocompleta contraseñas por su cuenta. El autocompletado del sistema (Google Password Manager) funciona porque el formulario ya declara `autocomplete="username"`/`"current-password"`. |
| Capturas de pantalla y vista en «Recientes» | **Decisión D3** (`FLAG_SECURE`). |
| Ofuscación / tamaño | Release con R8 (`minify` + `shrinkResources`). No hay reflexión ni puente JS que proteger. |

## A6. Autenticación y sesión (sin cambios en el backend)

- El WebView carga `ALLOWED_ORIGIN`, y la SPA y la API son **mismo origen**: la cookie `sgsi-uptex-session` (`HttpOnly`, `SameSite=Lax`) y `XSRF-TOKEN` funcionan como en Chrome.
- **Persistencia:** la cookie tiene `Max-Age` de 120 min. `CookieManager.flush()` en `onPause`/`onStop` la guarda, de modo que la sesión sobrevive a cerrar y reabrir la app dentro de esa vigencia. Pasado ese tiempo, el backend pide iniciar sesión de nuevo (comportamiento actual, sin cambios).
- **Logout:** lo hace la SPA (`POST /api/v1/logout` invalida la sesión en el servidor). La app solo limpia la caché HTTP (A5).
- **Recuperación de contraseña:** el enlace del correo se abre en el navegador del teléfono, porque no hay App Links hasta tener un dominio verificado (Fase 8). El flujo funciona igual que hoy.
- **Desarrollo:** `adb reverse tcp:8080 tcp:8080` → la app usa `http://localhost:8080`, que ya está en `SANCTUM_STATEFUL_DOMAINS`, **sin tocar `.env`**.

## A7. Experiencia móvil

| Requisito | Diseño |
|-----------|--------|
| Icono institucional | **Icono adaptable** (Android 8+): logotipo `logo-uptex-marca.png` dentro de la zona segura (66/108 dp) sobre fondo blanco, más una variante redonda. No se crea icono monocromático temático (Android 13+), porque exigiría alterar los colores del logotipo. |
| Splash profesional | `core-splashscreen`: logotipo UPTex sobre blanco (oscuro en modo noche) y franja institucional. Se mantiene hasta la primera carga del WebView (máximo ~2.5 s) para evitar el destello blanco. |
| Pantalla completa sin barras de navegador | Sin barra de direcciones ni `Toolbar`. *Edge-to-edge* (obligatorio con `targetSdk` 35+): la app aplica los *insets* del sistema como márgenes, para que nada quede bajo la barra de estado o la de gestos. Iconos de la barra de estado según el modo claro u oscuro del sistema. |
| Indicador de carga | `LinearProgressIndicator` fino en verde `#0A7A3D`, solo en navegaciones de página completa. |
| Botón atrás | Si el WebView puede retroceder (historial de la SPA), retrocede. En la raíz (`/` o `/login`) se pide confirmar la salida: «Presiona atrás otra vez para salir» (Snackbar, 2 s), según el patrón habitual de Android. Compatible con *predictive back* (Android 14+). |
| Sin conexión | `MonitorConexion` muestra una **pantalla nativa** «Sin conexión» con «Reintentar» y recarga sola al volver la red. Se conserva la página si solo hubo un corte breve. |
| Servidor no disponible | Error de red o HTTP 5xx en la **carga principal** → pantalla nativa «No se pudo conectar con SGSI UPTex» + «Reintentar». Los errores de la API (XHR) los sigue mostrando la SPA, como hoy. |
| Error SSL | Pantalla «Conexión no segura», **sin opción de continuar**. |
| Servidor no configurado | Release sin URL válida → pantalla informativa (además, el build ya lo impide). |
| Selección de fotos y documentos | `onShowFileChooser` traduce el `accept` del `<input>`: imágenes → **Photo Picker** del sistema (sin permisos); documentos → `ACTION_OPEN_DOCUMENT` con los tipos MIME correctos. Ver D4 para la cámara. |
| Descargas PDF/Excel | `DownloadListener` → `Descargador` (A5) → `Descargas/SGSI UPTex/` mediante `MediaStore` → Snackbar «Descargado: archivo.pdf · Abrir». Cubre reportes, bitácora, evidencias e inventario (que ya usa enlace directo en Android desde la Fase 2). |
| Apertura y visualización | Imágenes y video se ven dentro de la SPA (visor de evidencias). El WebView de Android no muestra PDF: el PDF se descarga y «Abrir» lo pasa al visor del sistema con permiso de lectura temporal. |
| Enlaces externos | Navegador del sistema (fuera de la app y sin sus cookies). |
| Teléfonos y tabletas | Sin orientación fija; actividad redimensionable (multiventana/plegables). `configChanges` evita recargar la página al girar o cambiar de tamaño, para no perder formularios a medio llenar. El diseño responsive lo da la SPA existente. |
| Accesibilidad | Textos nativos en `strings.xml` (español). El zoom de texto del sistema se respeta. Los botones nativos cumplen 48 dp. |

## A8. Permisos (mínimos)

| Permiso | Motivo |
|---------|--------|
| `INTERNET` | Conectar con el servidor |
| `ACCESS_NETWORK_STATE` | Detectar conexión y desconexión |

**No se piden** almacenamiento (Android 10+ guarda en Descargas vía `MediaStore` sin permiso), cámara (D4 usa la app de cámara del sistema mediante `Intent`), notificaciones, ubicación, contactos ni micrófono.

## A9. Compatibilidad con la PWA

- La app añade `SGSIUPTex-Android/<versión>` al User-Agent. La SPA (Fase 2) **ya lo reconoce**: no ofrece «Instalar», y la exportación de inventario usa el enlace directo que la app puede descargar.
- El Service Worker funciona igual dentro del WebView. Si el servidor cae después de cargar, puede aparecer la página `offline.html` de la PWA o la pantalla nativa; las dos son correctas y ninguna muestra datos.
- No se modifica nada de la PWA, del frontend ni del backend en esta fase.

## A10. Pruebas planeadas

| Tipo | Qué se prueba | Dónde |
|------|---------------|-------|
| Unitarias JVM | `PoliticaNavegacion` (más de 30 casos de URLs legítimas y maliciosas), `NombreArchivo` (path traversal, caracteres raros, Content-Disposition RFC 5987), `ServidorConfig` (HTTPS obligatorio en release), traducción `accept` → MIME | `./gradlew test` |
| Lint de Android | Reglas de seguridad (`SetJavaScriptEnabled`, `UnsafeOptInUsage`, exportados, cleartext) | `./gradlew lint` |
| Instrumentadas (emulador Pixel 8, API 37) | Arranque y splash; carga del servidor; **login real**; persistencia de sesión tras matar el proceso; botón atrás; enlace externo fuera de la app; bloqueo de dominios ajenos; **descarga de PDF y Excel** a Descargas; pantalla sin conexión (red del emulador desactivada) y servidor caído (nginx detenido); logout | `./gradlew connectedDebugAndroidTest` contra la **pila desechable de la Fase 2** (8091) con `adb reverse` |
| Regresión web | Backend (Pest), frontend (Vitest), E2E de la PWA | Igual que en la Fase 2 |
| APK | `assembleDebug`, instalación en el emulador; `apksigner verify`; inspección del manifest final (permisos y exportados) con `aapt2 dump` | Local |

Nota: las pruebas instrumentadas usan la pila desechable (base temporal y usuario de prueba con contraseña aleatoria), **no tu entorno `sgsi-uptex-*`** ni tus datos.

## A11. Firma y distribución

- **Debug:** firmado con la clave de depuración de Android Studio (`~/.android/debug.keystore`). Solo sirve para pruebas.
- **Release:** **no se firmará con claves de prueba.** `build.gradle.kts` lee la firma de `android/keystore.properties` (ignorado por git), que **tú** crearás cuando decidas publicar. Sin ese archivo, `assembleRelease` genera un APK sin firmar (o falla por la URL pendiente).
- Publicación (Play Console, App Bundle, ficha): se documentará en la Fase 8, sin ejecutarla.

## A12. Riesgos y limitaciones conocidas

| Riesgo | Mitigación / estado |
|--------|--------------------|
| Las pruebas de teléfono físico necesitan la IP de la Mac en `SANCTUM_STATEFUL_DOMAINS` | Se documentará el paso; lo haces tú en tu `.env` si quieres probar en un teléfono real. En el emulador no hace falta. |
| El WebView del sistema depende de las actualizaciones de Google Play | Aviso si la versión es muy antigua (A5) |
| Los archivos descargados quedan en `Descargas/`, accesibles para otras apps con permiso de archivos | Es una acción explícita del usuario, igual que en un navegador. Se documentará como recomendación de uso (y MDM institucional si aplica). |
| Si la API devuelve un error en una descarga directa (403/500), el aviso lo da la app nativa y no la SPA | Snackbar «No se pudo descargar (código)» |
| Sin App Links, los enlaces de correo abren el navegador | Fase 8 (requiere dominio y `assetlinks.json`) |

## A13. Decisiones que necesito de ti

| # | Decisión | Recomendación |
|---|----------|---------------|
| **D1** | `minSdk` | **29 (Android 10).** Permite descargas sin permiso de almacenamiento (`MediaStore.Downloads`), almacenamiento con alcance limitado y un WebView moderno. Cubre la gran mayoría de los teléfonos en uso. La alternativa, 26 (Android 8), exigiría el permiso de almacenamiento en Android 8–9. |
| **D2** | Mecanismo de descarga | **Dentro de la app** (`HttpURLConnection` → `MediaStore`), para que la cookie de sesión no salga del proceso. La alternativa, `DownloadManager`, es más simple y muestra la notificación del sistema, pero la cookie queda guardada en la base del gestor de descargas. |
| **D3** | `FLAG_SECURE` (impide capturas y oculta el contenido en «Recientes») | Activarlo **solo en release**, configurable en `sgsi-server.properties`. Protege información confidencial en pantalla, a cambio de que los usuarios no puedan hacer capturas (por ejemplo, para documentar un incidente). **Tú decides si lo activo.** |
| **D4** | Opción «Tomar foto» con la cámara al adjuntar imágenes (evidencias, foto de perfil) | **Sí**, con `ActivityResultContracts.TakePicture` (abre la app de cámara del sistema; **no** requiere el permiso `CAMERA`). La foto temporal vive en la caché privada de la app y se borra después de adjuntarla. |
| **D5** | Salida desde la pantalla raíz | «Presiona atrás otra vez para salir» (Snackbar). La alternativa es un diálogo de confirmación. |

Con tu aprobación de esta Parte A y las respuestas a D1–D5, implementaré el proyecto `android/`, ejecutaré las pruebas, generaré el APK de depuración y completaré la Parte B de este documento.

---

# Parte B — Implementación y resultados

## B1. Decisiones definitivas (aprobadas)

| # | Decisión aprobada | Implementación |
|---|-------------------|----------------|
| D1 | Android 10 (API 29) como mínimo | `minSdk = 29`, `targetSdk = compileSdk = 37` (verificado en el APK: `minSdkVersion:'29'`) |
| D2 | Descargas dentro de la app | `DescargaHttp` + `GestorDescargas`: progreso, nombre, tamaño, Abrir, Compartir, Reintentar, Cancelar, errores e interrupciones |
| D3 | **Capturas permitidas** | **No** se usa `FLAG_SECURE` |
| D4 | Tomar fotografía / galería / cancelar | `SelectorArchivos` con cámara del sistema (`TakePicture` + `FileProvider`), Photo Picker y selector de documentos. Sin el permiso `CAMERA` |
| D5 | Doble pulsación para salir | Atrás navega dentro de la SPA; en la raíz, «Presiona atrás nuevamente para salir» y el contador se reinicia a los 2 s |

## B2. Archivos creados (todo en `android/`; ningún archivo existente se modificó)

| Ruta | Contenido |
|------|-----------|
| `settings.gradle.kts`, `build.gradle.kts`, `gradle.properties`, `gradle/libs.versions.toml`, `gradle/wrapper/*`, `gradlew*` | Proyecto Gradle 9.6.0 / AGP 9.4.1, versiones fijadas |
| `sgsi-server.properties` | **Único** lugar con las URLs (debug `http://localhost:8080`; release PENDIENTE) |
| `.gitignore` | Excluye `build/`, `.gradle/`, `local.properties`, `keystore.properties`, `*.jks`, `sgsi-server.local.properties` |
| `app/build.gradle.kts` | Lee la URL, genera `BuildConfig.SERVER_URL`, **bloquea release sin HTTPS**, R8 en release, firma solo con `keystore.properties` del usuario |
| `app/proguard-rules.pro` | Elimina logs de depuración en release |
| `app/src/main/AndroidManifest.xml` | 2 permisos, sin copia de seguridad, NSC, FileProvider no exportado, sin métricas del WebView |
| `app/src/main/java/com/uptex/sgsi/MainActivity.kt` | Splash, pantalla completa (*edge-to-edge* + teclado), estados, botón atrás, conexión, logout |
| `…/config/ServidorConfig.kt` | `Origen` (esquema+host+puerto), validación HTTPS en release |
| `…/web/PoliticaNavegacion.kt` | INTERNA / DESCARGA / EXTERNA / SISTEMA / BLOQUEADA |
| `…/web/ConfiguradorWebView.kt` | Ajustes de seguridad del WebView en un solo lugar |
| `…/web/SgsiWebViewClient.kt` | Navegación, SSL (`cancel()` siempre), errores, ruta visitada, recuperación del renderizador |
| `…/web/SgsiChromeClient.kt` | Progreso, selector de archivos, `alert`/`confirm` nativos, permisos web denegados |
| `…/descargas/DescargaHttp.kt` | Descarga autenticada en el proceso (Kotlin puro, probada en la JVM) |
| `…/descargas/GestorDescargas.kt` | MediaStore (`Descargas/SGSI UPTex`), panel, abrir y compartir |
| `…/descargas/NombreArchivo.kt` | Nombre seguro (Content-Disposition RFC 6266/5987, anti path traversal) |
| `…/archivos/SelectorArchivos.kt`, `TiposAceptados.kt` | Cámara, galería y documentos según `accept` |
| `…/red/MonitorConexion.kt` | Conexión a Internet (`NetworkCallback`) |
| `app/src/main/res/**` | Icono adaptable, splash, logotipo, franja, colores claro/oscuro, textos en español, layouts, NSC, reglas de copia de seguridad, rutas de FileProvider |
| `app/src/debug/res/xml/network_security_config.xml` | HTTP **solo** a `localhost`/`127.0.0.1`/`10.0.2.2`, solo en debug |
| `app/src/test/**` | 5 clases de pruebas unitarias (37 pruebas) |
| `app/src/androidTest/**` | 4 clases de pruebas instrumentadas + utilidades (18 normales + 7 orquestadas) |
| `scripts/pruebas-orquestadas.sh` | Ejecuta las pruebas que necesitan acciones del host |

Iconos y splash: generados desde `frontend/src/assets/logo-uptex-marca.png` **sin alterar el logotipo**. Solo se escaló y se centró, igual que en la Fase 2.

## B3. Hallazgos durante la implementación (resueltos)

| # | Hallazgo | Causa | Solución |
|---|----------|-------|----------|
| H1 | Las exportaciones de activos, riesgos e indicadores se **registran en `exportaciones_log`**. Una descarga «ingenua» (el WebView pide el archivo y la app lo vuelve a pedir) habría **duplicado el registro de auditoría**. | El `DownloadListener` del WebView se dispara **después** de que el WebView ya hizo la petición | Toda navegación del origen autorizado a `/api/*` se intercepta en `shouldOverrideUrlLoading` **antes** de la petición y la app descarga una sola vez. **Verificado:** 1 descarga de PDF = 1 registro. El `DownloadListener` queda como respaldo. |
| H2 | Todas las descargas nativas fallaban con **401 aunque la sesión estaba activa** | Sanctum (modo SPA, `statefulApi`) solo carga la sesión si la petición trae `Referer`/`Origin` de un dominio de `SANCTUM_STATEFUL_DOMAINS`, como hace el navegador | La descarga envía `Referer` = la página actual del WebView, **solo si es del mismo origen**; si no, el origen autorizado en forma canónica (sin `:443`, para que coincida con el dominio de Sanctum en producción). **Sin cambios en Laravel ni en Sanctum.** Pruebas de regresión unitarias añadidas. |
| H3 | Con el Service Worker de la PWA instalado, si el servidor cae, aparece la página `offline.html` de la PWA en vez de la pantalla nativa | El SW responde a la navegación antes de que falle el WebView | Comportamiento previsto (§A9): las dos pantallas son correctas y ninguna muestra datos. Se prueban por separado. |

Problemas de las pruebas (no del sistema), documentados para quien las mantenga:
- Chromium ignora para «atrás» las entradas de historial creadas por JavaScript **sin gesto del usuario**. Por eso las pruebas navegan con toques reales en pantalla.
- La SPA exige fotos de al menos 64×64 px.
- La app borra al iniciar las fotos temporales de sesiones anteriores, así que la imagen de prueba debe crearse después del arranque.

## B4. Resultados de las pruebas

Entorno: emulador **Pixel 8, Android 17 (API 37)**, WebView 157.0.8103.38. Backend: **pila desechable** (imagen `sgsi-uptex-pruebas:fase2`, MySQL en memoria, nginx con la CSP real) en `localhost:8091` vía `adb reverse`. **Tu entorno `sgsi-uptex-*` no se usó para escribir datos.**

| Tipo | Resultado |
|------|-----------|
| Unitarias JVM (`./gradlew testDebugUnitTest`) | **37/37** |
| Lint (`./gradlew lintDebug`) | **0 errores**, 0 avisos de seguridad. 2 avisos: existen Gradle 9.9.1 y AGP 9.5.1; se mantienen las versiones de tu Android Studio. |
| Instrumentadas (`am instrument`, sin orquestadas) | **18/18** |
| Orquestadas (`scripts/pruebas-orquestadas.sh`) | **7/7 pruebas (8 ejecuciones)**. Pasos 1–3 en la primera corrida. Los pasos de servidor caído pasaron en una segunda corrida, tras separar los casos con y sin Service Worker (H3). |
| Release sin URL / con `http://` | Build **bloqueado** con mensaje claro ✔ |
| Release con `https://` de prueba | Compila con R8, **sin firmar**. El APK de verificación se eliminó. ✔ |
| Regresión web | Frontend 98/98; la PWA de la Fase 2 está intacta (26/26 archivos idénticos al punto de recuperación); backend sin cambios |

Detalle de lo verificado:

| Requisito | Prueba | ✔ |
|-----------|--------|---|
| Inicio y cierre de sesión | Login real → `/api/v1/me` 200; la cookie de sesión no es visible para JS (HttpOnly); logout → 401 y caché del WebView limpiada | ✔ |
| Persistencia de sesión | Recrear la actividad ✔ y **matar el proceso** (`am force-stop`) → la app abre ya autenticada | ✔ |
| Expiración de sesión | Cookie vencida (Max-Age) → `/login`; sesiones **borradas en el servidor** → `/login` y descarga rechazada con «tu sesión expiró» | ✔ |
| Descargas autenticadas | PDF y Excel de riesgos, bitácora PDF y exportación de inventario. Cabecera `%PDF`/`PK` comprobada, en `Download/SGSI UPTex/`, publicado (no pendiente) | ✔ |
| Una sola petición por descarga | `exportaciones_log`: 0 → 1 tras 1 descarga de PDF | ✔ |
| Abrir y compartir | `ACTION_VIEW` con tipo y permiso de lectura temporal; `ACTION_CHOOSER` → `ACTION_SEND` con `EXTRA_STREAM` | ✔ |
| Errores de descarga | 404 → «ya no está disponible» sin crear archivos; sin sesión → «tu sesión expiró». Interrumpida, cancelada, demasiado grande y redirección externa cubiertas en las pruebas unitarias contra un servidor HTTP real | ✔ |
| Otros sitios | Descargas y enlaces externos → navegador del sistema, **sin cookies de la app** | ✔ |
| Cámara | «Tomar fotografía» → foto en la vista previa de «Mi perfil» (`foto-….jpg`) | ✔ |
| Galería | Photo Picker → imagen en la vista previa | ✔ |
| Cancelar | El campo no se bloquea; se puede volver a abrir | ✔ |
| Campos mixtos y de documentos | Evidencia de incidente: Tomar / Galería / Documento. Documentos: selector del sistema directo con los tipos MIME del `accept` | ✔ |
| Navegación interna y botón atrás | Inventario → Activos → Dashboard; en la raíz, aviso + reinicio tras 2 s + salida con doble pulsación | ✔ |
| Enlaces peligrosos | `intent:`, `file:`, `content:` bloqueados; `window.open` no carga sitios ajenos | ✔ |
| Diálogos de la SPA | `confirm()` nativo: Cancelar → `false`, Aceptar → `true` | ✔ |
| Sin conexión | Pantalla nativa «Sin conexión» → al volver la red se recupera **sola** | ✔ |
| Servidor no disponible | Pantalla nativa → «Reintentar» recupera. Con SW instalado: página offline de la PWA, sin datos | ✔ |
| Certificados SSL | Servidor con certificado **autofirmado** → «Conexión no segura», sin opción de continuar; «Reintentar» vuelve a rechazarlo | ✔ |
| Rotación | La página y el texto escrito en el formulario se conservan; la actividad **no** se recrea | ✔ |
| Marca de la app | User-Agent con `SGSIUPTex-Android/`; la SPA no ofrece «Instalar» dentro de la app | ✔ |

## B5. Limitaciones y pendientes

| # | Limitación | Estado / qué hacer |
|---|------------|-------------------|
| L1 | **No se ejecutó en un emulador con Android 10.** Tu SDK solo tiene la imagen de API 37, y la instalación de la imagen de API 29 con `sdkmanager` fue bloqueada por permisos de esta sesión. | Verificado de forma estática: lint con `minSdk 29` (sin errores `NewApi`), APIs usadas disponibles desde API 29 (`MediaStore.Downloads`, `registerDefaultNetworkCallback`) y funciones del WebView protegidas con `WebViewFeature`. **Para probarlo:** Android Studio → *Device Manager* → *Create Virtual Device* → Pixel → *Q (API 29) Google APIs arm64* → ejecutar §B7 en ese emulador. |
| L2 | Prueba en un **teléfono físico** | No se hizo (no hay dispositivo conectado). Por USB funciona igual que el emulador con `adb reverse` (§B7), sin tocar `.env`. |
| L3 | Barra de estado del sistema | Sigue el modo claro/oscuro **del sistema**, no el tema elegido dentro de la SPA (sin puente JS no se puede leer). Solo afecta al color de la franja superior. |
| L4 | Botón atrás y modales | «Atrás» navega por el historial de la SPA; los modales de la SPA no crean historial, así que atrás no los cierra. Cerrarlos requeriría un cambio en el frontend o un puente JS; no se hizo. |
| L5 | Visor de PDF dentro de la SPA | El WebView de Android no muestra PDF en `<iframe>`. En el visor de evidencias, «Descargar» o «Abrir en pestaña» lo guardan y lo abren con el visor del sistema. |
| L6 | Tu entorno en el puerto 8080 sigue con el frontend **anterior a la Fase 2** | La app funciona con él (verificado en la pantalla de login). Para la exportación de inventario en Android y la PWA hay que reconstruirlo (`docker compose up -d --build`), si lo decides. |
| L7 | Formatos de foto de la galería | Si el usuario elige HEIC, la SPA lo rechaza con su validación original (acepta JPG/PNG/WEBP). Sin cambios. |
| L8 | Icono monocromático (iconos temáticos de Android 13+) | No incluido: exigiría alterar los colores del logotipo. |
| L9 | Versión de producción | **No se generó ni se firmó.** Requiere el dominio HTTPS (Fase 8) y tu `keystore.properties`. |

## B6. APK de depuración

| Dato | Valor |
|------|-------|
| **Ubicación** | `android/app/build/outputs/apk/debug/app-debug.apk` (ruta completa: `/Users/kevinyaelcorderohernandez/Downloads/SGSI UPTex V8/android/app/build/outputs/apk/debug/app-debug.apk`) |
| Paquete / versión | `com.uptex.sgsi` · `1.0.0-debug` (versionCode 1) · minSdk 29 · targetSdk 37 |
| Servidor | `http://localhost:8080` (valor de `sgsi-server.properties`) |
| Firma | Clave de depuración de Android Studio (`CN=Android Debug`). **Solo para pruebas.** |
| SHA-256 | `65fb0913c4a0c4035de51409bd7c3d6591e800a161eba47c638fa5d94dec498e` |
| Tamaño | ~15 MB (debug, sin R8) |

La carpeta `build/` está en `.gitignore`. Para regenerarlo: `cd android && ./gradlew assembleDebug`.

## B7. Cómo instalarlo y probarlo

Requisitos: tu entorno local en marcha (`docker compose up -d`, puerto 8080) y Android Studio con un emulador, o un teléfono por USB con *Depuración USB* activada.

```bash
ADB=~/Library/Android/sdk/platform-tools/adb
# 1) El dispositivo verá tu Mac como «localhost:8080» (ya está en SANCTUM_STATEFUL_DOMAINS; sin tocar .env)
$ADB reverse tcp:8080 tcp:8080
# 2) Instalar
$ADB install -r "android/app/build/outputs/apk/debug/app-debug.apk"
# 3) Abrir «SGSI UPTex» desde el cajón de aplicaciones
```

Con un teléfono por USB, los mismos pasos funcionan (`adb reverse` usa el cable; no hace falta la IP de la Mac).

Pruebas desde Android Studio o la terminal (`cd android`; para no tocar tus datos, usa un servidor de **pruebas**):

```bash
export JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home"
./gradlew testDebugUnitTest lintDebug                         # unitarias + lint
./gradlew installDebug installDebugAndroidTest -Psgsi.server.url.debug=http://localhost:<puerto-pruebas>
adb shell am instrument -w -e usuario <usuario-pruebas> -e clave <clave-pruebas> \
  -e notAnnotation com.uptex.sgsi.Orquestada com.uptex.sgsi.test/androidx.test.runner.AndroidJUnitRunner
SGSI_USUARIO=… SGSI_CLAVE=… SGSI_PUERTO=<puerto-pruebas> scripts/pruebas-orquestadas.sh
```

Las pruebas instrumentadas **inician sesión, descargan reportes y registran exportaciones**. Ejecútalas contra una base de pruebas (ver `testing.md` §3), no contra datos reales.

## B8. Cambiar la URL del servidor

- **Desarrollo:** `android/sgsi-server.properties` → `sgsi.server.url.debug`, o sin editar ese archivo con `-Psgsi.server.url.debug=…` o `sgsi-server.local.properties`.
- **Producción (Fase 8):** `sgsi.server.url.release=https://<dominio>`. Mientras esté vacía, la versión de producción no compila.

## B9. Revisión final de seguridad (tras la aprobación, 2026-11-16)

Revisión del código Android de `android/app/src/main` con búsquedas dirigidas y lectura de cada punto crítico. **Resultado: ninguna vulnerabilidad ni problema reproducible. No se modificó código.**

| Área | Verificado | Resultado |
|------|-----------|-----------|
| Cookies | Solo de primera parte (`setAcceptThirdPartyCookies(false)`). La cookie de sesión es `HttpOnly`: no es visible para JavaScript (probado). Las descargas la leen de `CookieManager` en memoria y la envían **solo** al origen autorizado, también en redirecciones. Nunca se escribe en logs ni en servicios del sistema. | ✔ |
| Persistencia de sesión | Las cookies viven en el almacenamiento privado del WebView. `allowBackup=false` + `dataExtractionRules`/`fullBackupContent` excluyen todo, así que no hay copia en la nube ni transferencia entre dispositivos. `flush()` en `onPause`. Expiración y logout controlados por el servidor. | ✔ |
| Descargas autenticadas | Origen validado antes de conectar. Redirecciones manuales solo dentro del origen (prueba unitaria). Tope de 100 MB. Archivo oculto (`IS_PENDING`) hasta estar completo y borrado si falla o se cancela. Nombre saneado (path traversal probado). `Referer` solo del mismo origen. | ✔ |
| Validación SSL | Sin `TrustManager`/`HostnameVerifier` propios ni `SslErrorHandler.proceed()`. `onReceivedSslError` → `cancel()`. NSC de release: solo CAs del sistema y sin HTTP. Probado con certificado autofirmado. | ✔ |
| Navegación WebView | Sin `addJavascriptInterface`. `allowFileAccess`/`allowContentAccess` en `false`, también en el Service Worker. Contenido mixto prohibido. Sin ventanas múltiples. `javascript:`/`intent:`/`file:`/`content:`/`data:` bloqueados (prueba unitaria + instrumentada). Única llamada a `loadUrl` con la URL de `BuildConfig`. | ✔ |
| Enlaces externos | Solo `http(s)` de otros orígenes, `mailto:` y `tel:` salen con `ACTION_VIEW` + `CATEGORY_BROWSABLE`. Se abren en apps del sistema **sin** las cookies de la app. | ✔ |
| Archivos temporales | Solo las fotos de la cámara, en `cache/camara/` (privada). FileProvider no exportado y limitado a esa carpeta. Permiso de escritura temporal solo para la app de cámara. Se borran al iniciar la app. | ✔ |
| Permisos | `INTERNET`, `ACCESS_NETWORK_STATE` y el permiso interno de firma de AndroidX. Sin cámara, almacenamiento, ubicación ni notificaciones. Componentes exportados: lanzador y `ProfileInstallReceiver` (protegido con `DUMP`). | ✔ |
| Información privada | Sin `Log`, `println` ni `SharedPreferences`. Métricas del WebView desactivadas. Safe Browsing activo. R8 en release. Capturas permitidas por decisión D3. | ✔ |

Observaciones residuales (sin cambio de código; recomendaciones):

| # | Observación | Riesgo | Recomendación |
|---|-------------|--------|---------------|
| S1 | El **APK de depuración** es `debuggable=true`, permite inspeccionar el WebView y admite HTTP a `localhost`. Con `adb` se podrían leer sus datos (incluida la cookie). | Alto **si se distribuyera** | **Nunca** entregar el APK debug a usuarios finales. Solo versiones release (HTTPS, sin depuración) — Fase 8. |
| S2 | Android **no** llama a `shouldOverrideUrlLoading` en navegaciones **POST**. | Bajo | Ya mitigado: la SPA no usa `<form action>` (todo es Axios) y nginx envía `form-action 'self'` y `frame-src 'self'` en la CSP. **El hosting de producción debe conservar esa CSP** (se anotará en `deployment.md`). |
| S3 | Una foto tomada con la cámara (p. ej. evidencia) queda en la caché privada hasta el siguiente arranque. | Bajo | Inaccesible para otras apps y excluida de copias. Mejora opcional futura: limpiarla también al cerrar sesión. |
| S4 | Los archivos descargados quedan en `Descargas/SGSI UPTex` (acción explícita del usuario). | Medio (dispositivo perdido o compartido) | Política institucional: bloqueo de pantalla y, si se usa MDM, perfil de trabajo. |
| S5 | En Android 10–11 una app con superposición podría intentar *tapjacking* sobre diálogos (Android 12+ lo bloquea por defecto). | Bajo | Mejora opcional futura: `filterTouchesWhenObscured` en los botones de diálogos. |
| S6 | Si el renderizador del WebView falla repetidamente, la app se reconstruye cada vez. | Bajo (disponibilidad) | Mejora opcional futura: limitar los reintentos. |
| S7 | La SPA (Vite 5) necesita **Chrome/WebView 87 o superior**. La app avisa si el WebView es menor que 120. | Medio en dispositivos sin Play Store | En teléfonos con Google Play el WebView se actualiza solo. Ver §B10. |

## B10. Prueba pendiente en Android 10 (API 29)

**Estado: PENDIENTE.** No se instaló ningún componente (requiere tu autorización).

### Imagen necesaria

Disponible en el repositorio oficial de Google (consultado el 2026-11-16, solo lectura):

| Imagen | Paquete del SDK | Tamaño aprox. | Recomendación |
|--------|-----------------|---------------|---------------|
| **Android 10 · Google Play · ARM 64** | `system-images;android-29;google_apis_playstore;arm64-v8a` (rev. 9) | ~1.2 GB | **Recomendada.** Tu Mac es Apple Silicon (ARM). Incluye Play Store, así que se puede actualizar «Android System WebView» como en un teléfono real (ver S7). |
| Android 10 · Google APIs · ARM 64 | `system-images;android-29;google_apis;arm64-v8a` (rev. 13) | ~1.2 GB | No recomendada: su WebView es de la época de Chrome 74 y no se puede actualizar sin Play Store; la SPA (requiere Chrome 87+) no cargaría. |

### Pasos (con Android Studio, sin terminal)

1. Android Studio → **More Actions / Tools → Device Manager → + (Create Virtual Device)**.
2. **Phone → Pixel 4** (o Pixel 3a) → *Next*.
3. **System Image:** pestaña *Recommended* u *Other Images* → **Q · API 29 · arm64-v8a · Android 10.0 (Google Play)** → *Download* (acepta la licencia) → *Next* → nombre `SGSI_Android10` → *Finish*.
4. Inicia el emulador. En **Play Store**, con una cuenta de prueba, actualiza **Android System WebView** y **Chrome**. Comprueba la versión en *Ajustes → Apps → Android System WebView* (debe ser 120 o superior).
5. Instala y prueba:
   ```bash
   ADB=~/Library/Android/sdk/platform-tools/adb
   $ADB devices                                   # elige el emulador de API 29 (p. ej. emulator-5556)
   $ADB -s <id> reverse tcp:8080 tcp:8080
   $ADB -s <id> install -r "android/app/build/outputs/apk/debug/app-debug.apk"
   ```
6. **Prueba manual mínima en Android 10:**
   - abrir la app (splash → login);
   - iniciar sesión;
   - descargar el PDF de Riesgos → Abrir y Compartir;
   - adjuntar una foto con la cámara en «Mi perfil»;
   - pulsar atrás en la raíz (doble pulsación);
   - modo avión → pantalla «Sin conexión» → desactivarlo → se recupera sola.
7. **Pruebas automatizadas** (contra un servidor de **pruebas**, como en §B7): con el emulador de API 29 conectado, `./gradlew installDebug installDebugAndroidTest …` y el mismo `am instrument`.
8. Registrar el resultado en `testing.md` §3.

Puntos específicos de Android 10 a observar:
- **Descargas:** `MediaStore.Downloads` (disponible desde API 29).
- **Selector de fotos:** en API 29 el Photo Picker usa el selector de respaldo del sistema o de Google Play.
- **Copias de seguridad:** se aplica `fullBackupContent`; `dataExtractionRules` solo aplica en Android 12+.
- **Splash:** compatibilidad de `core-splashscreen`.
- **Otros:** aviso de WebView antiguo y *tapjacking* (S5).

---

# Parte C — Evaluación: qué falta para considerar Android listo (2026-11-16)

> Solo evaluación. **No se modificó código, no se instaló nada y no se borró nada.**
> Contexto: la Fase 4 (iOS) está **pausada** por espacio en disco (11 GB libres). La prioridad pasa a ser terminar y preparar Android.

## C1. Restricciones de esta etapa

- Disco: **11 GB libres**. No se borran cachés de Gradle, imágenes Docker ni el AVD `Pixel_8`.
- Recursos disponibles **sin instalar nada**:
  - emulador `Pixel_8` (API 37) con su cámara virtual, Photo Picker, app Archivos y Chrome;
  - Gradle y SDK ya en caché;
  - imágenes `sgsi-uptex-pruebas:*` para la pila desechable;
  - Playwright en el scratchpad.
- **No** se modifican Laravel, Sanctum, Docker, `.env` ni la PWA. Sin commits.

## C2. Clasificación de las actividades

Leyenda:
- 🟢 se puede hacer **ahora** con lo instalado;
- 🟡 requiere tu **autorización** (instalar o cambiar código);
- 📱 requiere un **teléfono físico**;
- 🔒 bloqueada por **hosting o cuentas** (Fase 8).

| # | Prioridad | Qué falta | Tipo | Detalle |
|---|-----------|-----------|------|---------|
| 1 | **Android 10 (API 29)** | Ejecutar la app y la prueba manual de §B10 | 📱 **o** 🟡 | **Opción A (recomendada con 11 GB): un teléfono físico con Android 10**, sin consumo de disco. **Opción B:** imagen `android-29 google_apis_playstore arm64` (~1.2 GB de descarga, ~4 GB instalada) + AVD (crece varios GB). Dejaría ~3–5 GB libres, con riesgo para Docker y Gradle; requiere autorización y, si quieres, borrarla después de la prueba. |
| 2 | **Teléfono físico** | Instalación real, cámara real, apps reales para abrir y compartir (visor de PDF, Excel/Sheets, Drive), navegación por gestos del fabricante, rendimiento, modo avión real, WebView del fabricante | 📱 | Por **USB con `adb reverse`**, sin tocar `.env` ni la configuración de red (la versión de depuración solo permite HTTP a `localhost`). Requiere activar *Opciones de desarrollador → Depuración USB*. |
| 3 | **Revisión de experiencia de usuario** | Recorrido completo de módulos en el emulador; modo oscuro; tamaño de texto del sistema; tableta simulada; multiventana; TalkBack en las pantallas nativas; posición del panel de descargas y Snackbar sobre la barra inferior de la SPA | 🟢 (+📱 para confirmar) | Tableta sin instalar nada: `adb shell wm size 1600x2560` y `wm density 320` en el emulador existente (reversible con `wm size reset`). |
| 4 | **Barra de estado sincronizada con el tema de SGSI UPTex** | Hoy sigue el tema del **sistema**, no el que elige el usuario dentro de la SPA (L3) | 🟡 código | Ver §C3. Recomendada: lectura del tema **desde la app** (sin puente JS ni cambios en el frontend). |
| 5 | **Ventanas emergentes** | El botón atrás no cierra los modales ni el menú lateral de la SPA (L4) | 🟡 código | Ver §C4. Los modales y el menú ya se cierran con `Escape`, y la app puede enviar esa tecla al WebView **sin puente JS ni cambios en el frontend**. |
| 6 | **Descargas autenticadas** | Ya verificadas en el emulador (18/18). Falta: abrir y compartir con **apps reales** (en las pruebas se simularon), archivo grande con progreso visible, **interrupción real** a mitad de descarga, comportamiento en Android 10 (primer año del almacenamiento con alcance) | 🟢 parcial · 📱 · 1 | Emulador: subir una evidencia grande a la pila desechable y descargarla limitando la red (`adb emu network speed gsm`); cortar la red a la mitad. |
| 7 | **Cámara, galería y documentos** | Verificados con *intents* simulados. Falta: cámara **real**, Photo Picker real, apertura de PDF/Excel con apps instaladas | 🟢 (cámara virtual del emulador) · 📱 (cámara real) | El emulador tiene cámara virtual y Photo Picker reales; prueba manual guiada posible ahora. |
| 8 | **Seguridad del WebView** | Revisión hecha (§B9). Falta: lista de comprobación **OWASP MASVS** (nivel L1) documentada; revisión de vulnerabilidades conocidas de las dependencias; verificar en dispositivo que no hay copia de seguridad (`adb shell bmgr`); **probar la build optimizada (R8) en un dispositivo** (§C5) | 🟢 doc · 🟡 build QA | El análisis estático con MobSF necesitaría una imagen Docker de varios GB, así que no se propone con 11 GB libres. |
| 9 | **Versión firmada de producción** | URL HTTPS de producción, almacén de claves (*keystore*) de la institución, App Bundle (AAB), firma de Play App Signing, política de privacidad, formulario *Data safety* | 🔒 | Ver §C6. **No se genera** hasta tu autorización y la existencia del hosting. |
| 10 | **Procedimiento de distribución** | Documento con canales, requisitos y pasos | 🟢 doc | Ver §C6 (borrador). El detalle final, en `deployment.md` (Fase 8). |

## C3. Barra de estado con el tema de la SPA (prioridad 4) — opciones

El tema se guarda en `localStorage` (`sgsi_tema`) y en `document.documentElement[data-theme]`. Sin puente JS, la app no recibe aviso cuando cambia.

| Opción | Cómo | Cambios en frontend o PWA | Evaluación |
|--------|------|---------------------------|------------|
| **A (recomendada)** | La app **lee** `document.documentElement.dataset.theme` con `evaluateJavascript` (lectura nativa → página, sin exponer nada a la web) al terminar cada carga, en cada cambio de ruta, al volver a primer plano y ~300 ms después de cada toque. Ajusta los iconos de la barra de estado y el color de las zonas nativas. | **Ninguno** | Pequeño (≈40 líneas Kotlin), sin superficie de ataque nueva. Retraso imperceptible tras pulsar el botón de tema. |
| B | `WebViewCompat.addWebMessageListener` limitado al origen autorizado; la SPA envía el tema | Sí (frontend) | Canal oficial y acotado, pero **toca el frontend o la PWA** (no autorizado ahora) |
| C | Mantener el estado actual (sigue el tema del sistema) | Ninguno | Ya funciona; diferencia visual menor |

## C4. Ventanas emergentes y botón atrás (prioridad 5) — propuesta

Comprobado en el código de la SPA:
- `AppModal.vue` cierra con `Escape` (escucha en `document`);
- el menú lateral (`AppShell.vue`) cierra con `Escape`;
- el menú de usuario del topbar cierra con `Escape` solo si tiene el foco.

Propuesta (sin cambios en el frontend):
1. Al pulsar atrás, la app **consulta** con una lectura `evaluateJavascript` si hay un modal abierto (`[aria-modal="true"]`) o el menú lateral abierto (`.shell--menu-abierto`).
2. Si lo hay, envía al WebView un **evento de teclado nativo** `KEYCODE_ESCAPE` (`webView.dispatchKeyEvent`), igual que un teclado físico. La SPA lo cierra con su propia lógica, así que se respetan sus validaciones.
3. Si no hay nada abierto, se mantiene el comportamiento aprobado: historial y, en la raíz, doble pulsación para salir.

Diálogos nativos (`confirm` de Inventario, selector de archivos, panel de descargas): atrás ya los cierra (comportamiento de Android). Se verificará.

## C5. Hallazgos nuevos de la evaluación (sin corregir todavía)

| # | Hallazgo | Impacto | Propuesta (requiere autorización) |
|---|----------|---------|-----------------------------------|
| E1 | `WebView.onPause()` **no pausa JavaScript** (documentación de Android). En segundo plano, la SPA sigue consultando notificaciones cada 30 s (`stores/notificaciones.js`). | Batería y datos móviles; peticiones al servidor con la app cerrada en pantalla | `webView.pauseTimers()` en `onPause` y `resumeTimers()` en `onResume` (solo hay un WebView). Verificar contando peticiones en los logs de nginx de la pila desechable. |
| E2 | La **build de release (R8: minimización + reducción de recursos)** compiló, pero **nunca se ejecutó** en un dispositivo. R8 puede romper código en tiempo de ejecución. | Riesgo de fallo solo en producción | Añadir un tipo de build **`qa`** (= release optimizada, **no** depurable, URL local, firmada con la clave de *depuración* y etiquetada «QA, no distribuir») para ejecutar toda la suite contra la build optimizada. **No es una versión de producción.** |
| E3 | El panel de descargas y la Snackbar aparecen **sobre** la barra inferior de la SPA mientras están visibles | Tapan la navegación unos segundos | Revisión de UX (§C2-3): desplazar el panel por encima de la barra o mantenerlo como está |
| E4 | La sesión dura 120 min (configuración actual de Laravel) | En móvil obliga a iniciar sesión con frecuencia | Decisión de negocio; **no** se cambia (fuera de alcance: no tocar Laravel/sesiones) |

## C6. Producción y distribución (prioridades 9–10) — requisitos y borrador

> Requisitos vigentes de Google Play a **confirmar** en el momento de publicar; las políticas cambian.

| Requisito | Estado |
|-----------|--------|
| URL HTTPS de producción en `sgsi-server.properties` | 🔒 Pendiente de hosting (el build de release lo exige) |
| **Almacén de claves de subida** (*upload keystore*) creado **por la institución**, con copia de seguridad segura y contraseñas fuera del repositorio (`keystore.properties` ya está en `.gitignore`) | 🔒 Lo creas tú; nunca se generará con claves de prueba |
| **Play App Signing** (Google custodia la clave de firma; la institución, la de subida) | Recomendado |
| Formato **AAB** (`./gradlew bundleRelease`) para Play; APK firmado para distribución directa o MDM | Preparado en Gradle (falta la firma) |
| `versionCode`/`versionName` con política de incremento | Definir (hoy 1 / 1.0.0) |
| `targetSdk` dentro del plazo exigido por Play | ✔ 37 |
| Cuenta de **Google Play Console** (pago único). Recomendada a nombre de la **organización UPTex**. Las cuentas *personales* nuevas deben hacer una **prueba cerrada con un mínimo de testers durante varios días** antes de publicar (verificar requisitos vigentes). | 🔒 Decisión institucional |
| Política de privacidad (URL), formulario **Data safety**, clasificación de contenido, ficha (capturas, icono 512, gráfico destacado) | Pendiente |
| Acceso para revisión: cuenta de demostración y servidor accesible | 🔒 Fase 8 |

Canales posibles:

| Canal | Ventajas | Consideraciones |
|-------|----------|-----------------|
| **Google Play: pruebas internas/cerradas** | Distribución controlada y actualizaciones automáticas | Requiere la cuenta de Play Console |
| Google Play: producción pública | Alcance total | Revisión de Google; el acceso real lo sigue limitando el login |
| **Google Play administrado** (app privada vía Workspace/EMM) | Solo para la organización | Requiere que la UPTex use una consola EMM o Google Workspace |
| **APK directo** (sitio institucional o MDM) | Sin tiendas | El usuario debe permitir «instalar apps desconocidas»; actualizaciones manuales; más riesgo de APK falsificados (publicar la huella SHA-256 del certificado) |

## C7. Orden propuesto

1. 🟢 **Ahora, sin instalar nada:** UX en el emulador (§C2-3), verificación manual de cámara virtual, Photo Picker y apertura de documentos (§C2-6/7), checklist MASVS y dependencias (§C2-8), borrador de distribución.
2. 🟡 **Con tu autorización (código Android, sin tocar el frontend):** E1 (pausar JS en segundo plano), C3-A (barra de estado), C4 (atrás cierra modales) y E2 (build `qa` para probar R8). Cada uno con pruebas y regresión.
3. 📱 **Con un teléfono:** Android 10 (si el teléfono lo tiene) y la validación física completa (§B10 y prioridades 2, 6 y 7).
4. 🔒 **Con hosting y cuentas:** URL de producción, almacén de claves, AAB firmado y publicación (Fase 8).

---

# Parte D — Validación sin código (Etapa 1) y mejoras autorizadas E1–E5 (Etapa 2) · 2026-11-16

> Autorizado: Etapa 1 (pruebas sin modificar código) y Etapa 2 (solo E1–E5 en Android).
> **Sin cambios** en Laravel, Sanctum, Vue/PWA, Docker, `.env`, `main` ni la duración de sesión. Sin commits. Sin APK de producción.
> Entorno: emulador `Pixel_8` existente (Android 17, API 37, WebView 157) y pila desechable `sgsi-uptex-pruebas:fase2` en `localhost:8091`. No se instalaron SDK ni emuladores.

## D1. Etapa 1 — Resultados sin modificar código

### D1.1 Experiencia de usuario en el emulador

| Revisión | Resultado |
|----------|-----------|
| Login, dashboard, módulos | Correctos. Conducido con toques reales (adb + árbol de accesibilidad). |
| Barra de estado | **Hallazgo confirmado:** seguía el tema del sistema; con sistema oscuro y SPA clara, barra oscura sobre página clara → **E3** |
| Panel de descargas | **Hallazgo confirmado:** tapaba por completo la barra inferior de la SPA → **E5** |
| Texto del sistema al 130 % | El WebView respeta el tamaño de texto; la SPA se adapta. Solo se recorta la etiqueta «Inventari…» de la barra inferior (estilo de la SPA, no se modifica). |
| Horizontal | Correcto; se respeta el recorte de cámara. La SPA oculta su barra inferior a > 640 px. |
| Tableta simulada (`wm size 1600x2560`, revertido) | La SPA cambia a su diseño de escritorio; correcto. |
| Artefactos (franjas oscuras, restos de dibujado) | **No son de la app:** la captura del propio motor del WebView (CDP) sale limpia. Los causa el emulador con GPU por software (`swiftshader`). Verificar en un teléfono físico. |
| Panel de descargas y Snackbars | Siguen el tema **del sistema** (pueden verse oscuros sobre la SPA clara). No estaba en el alcance de E3; mejora opcional futura. |

### D1.2 Cámara, galería y documentos con apps reales (no simuladas)

| Prueba | Resultado |
|--------|-----------|
| Mi perfil → Subir fotografía | Diálogo «Adjuntar»: Tomar fotografía · Seleccionar desde galería · Cancelar ✔ |
| **Cámara virtual del emulador** (`com.android.camera2`) | Disparo → «Done» → vista previa en la SPA (`foto-….jpg · 62 KB`) → «Guardar fotografía» → servidor: `/api/v1/perfil` 200 con `foto_url` ✔ |
| **Photo Picker real** (`com.google.android.photopicker`) | Selección → «Done» → vista previa (`26.png · 68 KB`; el selector entrega un nombre basado en el id del medio, comportamiento normal de Android) ✔ |
| Descargar PDF de Riesgos | `riesgos (1).pdf · 878 kB · Descargas/SGSI UPTex` ✔ |
| **Abrir PDF** | Visor de PDF de Google Drive (`PdfViewerActivity`) ✔ |
| **Compartir** | Selector nativo de Android (`ChooserActivity`) ✔ |
| Abrir Excel sin app instalada | Mensaje «No hay una aplicación instalada para abrir este tipo de archivo.» ✔ |

### D1.3 Verificación del mecanismo Escape (base de E4)

Con toques reales, la tecla `KEYCODE_ESCAPE` nativa y lectura del DOM vía CDP:

| Componente de la SPA | ¿Cierra con Escape? | Mecanismo usado en E4 |
|----------------------|---------------------|-----------------------|
| Modal (`AppModal`, p. ej. «Reportar incidente»), también con foco y teclado en un campo | ✔ Sí | Escape nativo |
| Menú lateral («Más») | ✔ Sí | Escape nativo |
| Menú de usuario | ✔ Sí | Activar su propio botón (cubre también este caso) |
| Panel de notificaciones | ✘ **No** | Activar su propio botón (`aria-expanded`), su cierre normal |
| Buscador del topbar | ✘ **No** | Activar su propio botón |

Conclusión: Escape **no** funciona en todos los componentes, así que E4 combina Escape (modal y menú lateral) con la activación del botón propio en los desplegables. Todo verificado y sin cambiar el frontend.

### D1.4 Revisión de dependencias

| Ámbito | Herramienta | Resultado |
|--------|-------------|-----------|
| Android: 74 artefactos de la build de release (resueltos por Gradle) | **OSV.dev** (`querybatch`, solo nombres y versiones) | **0 vulnerabilidades conocidas** |
| Frontend y PWA, dependencias de producción | `npm audit --omit=dev` | **0** |
| Frontend, herramientas de desarrollo | `npm audit` | Avisos moderados en `esbuild` (servidor `npm run dev`), `glob`, `minimatch`, `tinypool` (pruebas). **No forman parte del build publicado.** No se actualizan (no hay cambio de dependencias autorizado). |

### D1.5 Medición previa de E1

APK anterior en segundo plano durante 75 s → **2 consultas** a `/api/v1/notificaciones/no-leidas/conteo` en el nginx desechable. El problema existía.
### D1.6 Lista de verificación OWASP MASVS (v2, controles aplicables a una app WebView sin datos locales)

Leyenda: ✔ cumple (con evidencia) · ◐ cumple parcialmente / depende de producción · — no aplica.

| Control MASVS | Requisito | Estado | Evidencia |
|---------------|-----------|--------|-----------|
| **STORAGE-1** | La app almacena datos sensibles de forma segura | ✔ | No guarda datos del SGSI. La única persistencia es la cookie de sesión del WebView (almacenamiento privado) y las fotos temporales de la cámara (`cache/camara`, se borran al iniciar). Sin `SharedPreferences`, sin bases de datos propias (búsqueda en el código §B9). |
| **STORAGE-2** | Evita la fuga de datos sensibles | ✔ / ◐ | Copias de seguridad desactivadas (`allowBackup=false` + reglas de extracción). Sin `Log` en el código. Las descargas van a `Descargas/SGSI UPTex` solo por acción explícita del usuario (S4). Las capturas de pantalla están permitidas por decisión D3. |
| **CRYPTO-1/2** | Criptografía robusta y gestión de claves | — | La app no implementa criptografía propia: delega en TLS del sistema. La firma de producción con almacén de claves institucional queda para la Fase 8. |
| **AUTH-1** | Autenticación y autorización seguras | ✔ | Sanctum con cookie `HttpOnly`/`SameSite=Lax` del mismo origen. Toda la autorización en el backend (Policies). La app no ve credenciales. Probado: login, logout (401), expiración (cliente y servidor). |
| **AUTH-2/3** | Autenticación local / pasos adicionales | — | Sin biometría ni PIN local (no requeridos). |
| **NETWORK-1** | Tráfico cifrado según buenas prácticas | ✔ / ◐ | Producción: NSC sin HTTP y solo CAs del sistema, y release bloqueado sin `https://`. Debug y QA: HTTP solo a `localhost`/`10.0.2.2`. ◐ El TLS real depende del hosting (Fase 8). |
| **NETWORK-2** | Identidad del servidor (fijación) | ◐ | Validación estándar de certificados (probada con certificado autofirmado → rechazado). Sin *certificate pinning*: decisión consciente (se rompería al renovar el certificado); reevaluar en la Fase 8. |
| **PLATFORM-1** | Uso seguro de IPC | ✔ | Solo el lanzador está exportado; FileProvider no exportado y limitado a `cache/camara`; `ProfileInstallReceiver` protegido con `DUMP`. *Intents* explícitos de ver y compartir con permiso de lectura temporal. |
| **PLATFORM-2** | Uso seguro de WebViews | ✔ | Sin `addJavascriptInterface`; `file:`/`content:` desactivados; contenido mixto prohibido; navegación restringida al origen autorizado (más de 30 casos de prueba); esquemas peligrosos bloqueados; SSL siempre cancelado ante error; depuración remota solo en debug; Safe Browsing activo. Las mejoras E3/E4 solo usan `evaluateJavascript` de lectura del DOM y de cierre de ventanas emergentes (sin canal desde la web hacia la app). |
| **PLATFORM-3** | Uso seguro de la interfaz | ✔ / ◐ | Diálogos nativos para `alert`/`confirm`. ◐ *Tapjacking* en Android 10–11 (S5, mejora opcional). |
| **CODE-1** | Plataforma actualizada | ✔ | `targetSdk 37`, `minSdk 29`; aviso si el WebView del sistema es antiguo. |
| **CODE-2** | Mecanismo de actualización | ◐ | Depende del canal de distribución (Play actualiza solo; APK directo no) — Fase 8. |
| **CODE-3** | Dependencias sin vulnerabilidades conocidas | ✔ | OSV.dev: 0 vulnerabilidades en los 74 artefactos de release (§D1). `npm audit` de producción: 0. |
| **CODE-4** | Validación y saneamiento de entradas | ✔ | Nombres de archivo saneados (path traversal probado), `accept` traducido con lista blanca de tipos MIME, URLs validadas por la política. |
| **RESILIENCE-1..4** | Antimanipulación, antidepuración, ofuscación | ◐ | R8 (minimización y ofuscación) en release; QA permite probarlo (E2). No hay detección de *root* ni antimanipulación: no se consideran necesarias para un cliente sin secretos locales (la seguridad reside en el servidor). |
| **PRIVACY-1..4** | Minimización de datos, transparencia, control del usuario | ✔ / ◐ | Dos permisos; métricas del WebView desactivadas; sin SDK de analítica ni de terceros. ◐ Falta la política de privacidad y el formulario *Data safety* (Fase 8). |

## D2. Etapa 2 — Cambios E1–E5

### D2.1 Archivos

| Archivo | Cambio |
|---------|--------|
| `app/src/main/java/com/uptex/sgsi/MainActivity.kt` | E1: `pauseTimers()` en `onStop` y `resumeTimers()` en `onStart`. E3: lecturas del tema (fin de carga, cambio de ruta, `onResume`, 600 ms tras cada toque) y tema del sistema en pantallas nativas. E4: atrás → `CierreEmergentes` → después, historial y doble pulsación. E5: `margenInferiorPanel()`. QA: `PERMITE_HTTP_LOCAL`. |
| `app/src/main/java/com/uptex/sgsi/web/SincronizadorTema.kt` (**nuevo**) | E3: lee `data-theme` (solo lectura) y ajusta los iconos de las barras del sistema y el color de las zonas nativas (`#FFFFFF` / `#171B1E`, los mismos `--surface` de la SPA) |
| `app/src/main/java/com/uptex/sgsi/web/CierreEmergentes.kt` (**nuevo**) | E4: detecta modal, menú lateral o desplegable (solo lectura del DOM); Escape nativo o el botón propio del desplegable |
| `app/src/main/java/com/uptex/sgsi/descargas/GestorDescargas.kt` | E5: el panel recibe su margen inferior antes de mostrarse |
| `app/build.gradle.kts` | E2: tipo de build `qa`, `PERMITE_HTTP_LOCAL`, etiqueta por variante, `testBuildType` configurable |
| `app/proguard-qa.pro` (**nuevo**, vacío a propósito) | QA fiel = mismas reglas R8 que producción |
| `app/proguard-qa-pruebas.pro` (**nuevo**) | Solo con `-Psgsi.qa.paraPruebas=true`: excepciones que necesita el ejecutor de pruebas instrumentadas |
| `app/src/qa/res/xml/network_security_config.xml` (**nuevo**) | QA: HTTP solo a `localhost`/`10.0.2.2` (igual que debug) |
| `app/src/main/AndroidManifest.xml` | `android:label="${etiquetaApp}"` («SGSI UPTex» / «SGSI UPTex QA») |
| `sgsi-server.properties` | Clave opcional `sgsi.server.url.qa` (vacía = la de debug) |
| `app/src/test/…/web/TemaYEmergentesTest.kt` (**nuevo**) | 6 pruebas unitarias de E3/E4 |
| `app/src/androidTest/…/MejorasTest.kt` (**nuevo**) | 4 pruebas instrumentadas (E1, E3, E4, E5) |

**Sin puentes JavaScript.** E3 y E4 usan `evaluateJavascript` desde la app hacia la página, para leer un atributo y cerrar lo abierto. La web no puede invocar nada de la app.

### D2.2 E1 — JavaScript en pausa en segundo plano

- **Causa:** `WebView.onPause()` no detiene JavaScript, así que la SPA seguía consultando notificaciones cada 30 s.
- **Solución:** `pauseTimers()` al pasar a segundo plano (`onStop`) y `resumeTimers()` al volver (`onStart`). Se eligió `onStop` y no `onPause` para no pausar JavaScript mientras hay un selector de archivos o un diálogo del sistema encima.
- **Resultado** (QA fiel, nginx desechable): **0 consultas en 75 s** en segundo plano (antes, 2) y **1 consulta en 35 s** al volver. La sesión no se cierra (`/me` → 200).

### D2.3 E2 — Variante QA

| Propiedad | Valor verificado |
|-----------|------------------|
| Paquete / versión / nombre | `com.uptex.sgsi.qa` · `1.0.0-qa` · «SGSI UPTex QA» (se instala **junto** a la de depuración, sin sustituirla) |
| Optimización | R8 (minimización, ofuscación y reducción de recursos), **mismas reglas que producción**. 2.07 MB frente a 15.8 MB de debug; clases ofuscadas (`PoliticaNavegacion` → `vl`, según `mapping.txt`) |
| Depurable | **No** (sin `android:debuggable`; WebView no inspeccionable) |
| Firma | Clave de **depuración** (`CN=Android Debug`, SHA-256 del certificado `29f2e98e…e91e`). **No distribuible.** |
| Servidor | `sgsi.server.url.qa` o, si está vacía, la URL de debug (`http://localhost:8080`) |
| Producción | Sin cambios: `assembleRelease` sigue bloqueado sin URL HTTPS y release mantiene `PERMITE_HTTP_LOCAL = false` |

**Hallazgo importante de E2:** la suite instrumentada **no puede ejecutarse** sobre la build R8 tal cual. El APK de pruebas comparte Kotlin, AndroidX, `androidx.tracing` y `R.id` con la app, y R8 los elimina de la app porque ella no los usa: `NoClassDefFoundError` en el ejecutor de pruebas. **La app no fallaba:** la QA fiel arranca y funciona sin esas excepciones. Por eso hay dos niveles:

| Nivel | Cómo | Para qué |
|-------|------|----------|
| **QA fiel** (APK entregable) | `./gradlew assembleQa` | Reglas de producción; prueba de humo desde la Mac (adb + accesibilidad, sin código de prueba dentro) |
| **QA para pruebas** | `./gradlew installQa installQaAndroidTest -Psgsi.testBuildType=qa -Psgsi.qa.paraPruebas=true` | Suite instrumentada completa sobre código optimizado (con las excepciones de bibliotecas que necesita el ejecutor) |

### D2.4 E3 — Barra de estado según el tema de SGSI UPTex

La app sigue el tema **elegido dentro de la SPA**, no el del sistema. Verificado:
- SPA clara con sistema oscuro → barra clara;
- botón de tema de la SPA → barra oscura en ≤ 0.6 s;
- sistema cambiado a claro con la SPA oscura → la barra se mantiene oscura;
- en la QA fiel, el color real de la zona de la barra pasó de `(255,255,255)` a `(23,27,30)` y de vuelta;
- las pantallas nativas (sin conexión, error) usan el tema del sistema.

### D2.5 E4 — Botón atrás

Orden aplicado:
1. Modal abierto → se cierra (Escape).
2. Menú lateral → se cierra (Escape).
3. Desplegable del topbar (notificaciones, búsqueda, menú de usuario) → se cierra con su botón.
4. Si no hay nada abierto → pantalla anterior.
5. En la raíz → doble pulsación para salir (sin cambios).

Cerrar un modal con atrás equivale a su botón ✕: la SPA descarta el formulario sin enviarlo, igual que en la web. Con el teclado abierto, la primera pulsación lo oculta (comportamiento del sistema).

### D2.6 E5 — Panel de descargas

En anchos de teléfono (≤ 640 px CSS, el mismo corte que la SPA) y en vistas con sesión, el panel sube **64 dp**, la altura de la barra inferior. En tableta, en horizontal y en el login se mantiene como antes. Verificado:
- el borde inferior del panel queda por encima de la barra (QA fiel: panel hasta y=2127 px, barra desde y=2184 px);
- la barra sigue usable con el panel visible (navega a Activos).

## D3. Pruebas y resultados

| Suite | Resultado |
|-------|-----------|
| Unitarias JVM | **43/43** (37 anteriores + 6 nuevas) |
| Lint debug y QA | **0 errores**; solo los 2 avisos de versiones nuevas de Gradle/AGP |
| Instrumentadas en **debug** | **22/22** (18 anteriores sin regresión + 4 nuevas) |
| Instrumentadas en **QA para pruebas** (R8) | **22/22**. `ArchivosTest` necesitó 2 reintentos por **pérdida de conexión de `adb`** (el servidor `adb` se reinició, probablemente por Android Studio abierto en paralelo); no fueron fallos de prueba |
| Orquestadas (`scripts/pruebas-orquestadas.sh`, primera ejecución completa del script del repositorio) | **7/7** (8 ejecuciones): persistencia tras matar el proceso, expiración en el servidor, sin conexión, servidor caído con y sin Service Worker, certificado autofirmado |
| Prueba de humo de la **QA fiel** (desde la Mac) | **12/12**: login, E3 (píxeles), E4, descarga, E5, abrir PDF, E1 (0 consultas / se reanudan), doble pulsación |
| Frontend y PWA (Vitest) | **98/98**; 0 archivos del frontend distintos al punto de recuperación de la Fase 3 |
| Comparación visual del **contenido web** (capturas del motor del WebView vía CDP, antes y después) | Riesgos e Incidentes: **0 px**. Dashboard claro y oscuro: 0.44 %, solo en el saludo «Buenas **tardes**» → «Buenas **noches**» (hora del día). **E1–E5 no alteran la página.** |
| Comparación visual **nativa** | Cambios esperados y solo en zonas nativas: barra de estado clara con SPA clara (E3) y panel por encima de la barra inferior (E5) |

Problemas de las pruebas corregidos durante la etapa (no de la app):
- **Prueba E3 intermitente:** dos carreras de la prueba con la recarga de la página y con la recreación de la actividad al cambiar el modo del sistema. Corregida; estable 6/6.
- **Script de humo:** expresiones con `^…$` y el tiempo entre las dos pulsaciones de atrás.

## D4. Pendientes que siguen

| Pendiente | Requiere |
|-----------|----------|
| Android 10 (API 29) | Teléfono con Android 10 o autorización para instalar la imagen (§B10) |
| Teléfono físico (cámara real, artefactos del emulador, gestos del fabricante) | Teléfono por USB |
| Tema del panel de descargas y de las Snackbars según la SPA | Mejora opcional (no autorizada) |
| Versión firmada de producción y distribución | Hosting HTTPS, almacén de claves institucional y cuenta (Fase 8) |
