# SGSI UPTex — Arquitectura multiplataforma (Fase 1)

> Estado: **propuesta para aprobación**. Ningún punto de este documento se ha implementado todavía.
> Base: `docs/mobile/audit-report.md` (Fase 0) y la línea base de `docs/mobile/testing.md` §1.

---

## 1. Principio rector

**Un solo sistema y una sola fuente de verdad.** Laravel sigue siendo el único backend y la SPA Vue la única interfaz. Las tres modalidades son **formas de abrir el mismo origen HTTPS**, no tres aplicaciones distintas:

```
                    Laravel 12 + Vue 3 (compilado) + MySQL 8
                    ─ usuarios, roles, permisos, Policies
                    ─ sesiones (driver database) + Sanctum SPA
                    ─ módulos, reglas de negocio, API /api/v1
                    ─ evidencias y documentos (storage)
                                   │
                    https://<SERVIDOR>  ← un único origen, configurable
                                   │
           ┌───────────────────────┼────────────────────────┐
           │                       │                        │
     PWA (navegador)        Android (Kotlin)            iOS (Swift)
     manifest + SW          Activity + WebView          UIKit + WKWebView
     sin URL propia:        URL por variante de         URL por configuración
     usa el origen          compilación (Gradle)        (.xcconfig)
```

Lo que **no** se crea: una segunda base de datos, una API «móvil» paralela, módulos duplicados, tokens propios de las apps ni lógica de negocio en Kotlin o Swift.

## 2. Decisiones técnicas

| # | Decisión | Alternativa descartada | Motivo |
|---|----------|------------------------|--------|
| A1 | Las apps nativas cargan la **SPA existente** desde el servidor | Reescribir pantallas en nativo; empaquetar el `dist/` dentro de la app | Cero duplicación. Un cambio en el sistema llega a las tres modalidades sin publicar nuevas versiones en las tiendas. Con el `dist/` empaquetado, la app tendría otro origen (`file://` o `capacitor://`) y la autenticación pasaría a ser *cross-site*. |
| A2 | **Sanctum SPA con cookies** en las tres modalidades | Tokens Bearer para las apps | Con el mismo origen las cookies son *first-party* en WebView y WKWebView. Los tokens obligarían a guardar credenciales de larga duración en el dispositivo y a cambiar el flujo de autenticación. La regla 4 de la Fase 5 lo desaconseja. |
| A3 | **Sin puente JavaScript ↔ nativo** (`addJavascriptInterface` / `WKScriptMessageHandler`) | Puente para descargas, logout, etc. | Reduce la superficie de ataque. Todo lo nativo se resuelve con APIs del propio WebView: selector de archivos, descargas, URL visitada y nuevas ventanas. |
| A4 | **Service Worker escrito a mano** en `frontend/public/sw.js` | `vite-plugin-pwa` / Workbox | Sin dependencias nuevas ni cambios en `vite.config.js`. Las reglas de qué **no** se guarda en caché quedan explícitas y auditables (aprobado). |
| A5 | Archivos PWA en `frontend/public/` | `public/` de la raíz | La raíz `public/` no llega a la imagen. Vite copia `frontend/public/*` a `dist/` y el Dockerfile copia `dist/` a `public/` del contenedor (aprobado). |
| A6 | Registro del SW desde un módulo de Vite | Script en línea en `index.html` | La CSP de nginx solo autoriza **un** hash de script en línea. Un módulo externo cumple `script-src 'self'` sin tocar nginx. |
| A7 | URL del servidor **una vez por plataforma**, por variante de compilación | URL escrita en varias clases o pantallas | Requisito de configuración centralizada. El dominio de producción queda **PENDIENTE** (sin inventar). |
| A8 | Release exige HTTPS; HTTP solo en Debug y solo hacia `localhost`/`10.0.2.2` | Permitir cleartext global | Requisito de seguridad. La compilación Release **falla** si la URL no es `https://` o está vacía. |

## 3. Configuración centralizada de la URL

### 3.1 PWA

No necesita URL. Usa el origen desde el que se abre. Ya existen `VITE_API_BASE_URL` y `VITE_APP_URL` (vacías = mismo origen) y **se dejan sin valor**.

### 3.2 Android: un archivo

```
android/sgsi-server.properties          ← ÚNICO lugar con URLs (versionado, sin secretos)
  sgsi.server.url.debug=http://localhost:8080
  sgsi.server.url.release=              ← PENDIENTE: https://<dominio> cuando exista hosting
```

`app/build.gradle.kts` lee el archivo y genera `BuildConfig.SERVER_URL` y `BuildConfig.ALLOWED_HOST` por `buildType`. El código Kotlin **solo** lee `BuildConfig`. Se puede sobrescribir sin editar el archivo con `./gradlew assembleDebug -Psgsi.server.url.debug=http://192.168.1.50:8080`. Si la URL de release está vacía o no es `https://`, `assembleRelease` se detiene con un error claro.

### 3.3 iOS: un archivo por configuración (Fase 4, pendiente de Xcode)

```
ios/Config/Debug.xcconfig     SGSI_SERVER_URL = http:/$()/localhost:8080
ios/Config/Release.xcconfig   SGSI_SERVER_URL =            ← PENDIENTE
```

`Info.plist` expone `SGSIServerURL = $(SGSI_SERVER_URL)` y un único `AppConfig.swift` lo lee y lo valida. Con la URL vacía o sin HTTPS en Release, la app muestra «Servidor no configurado» y no navega.

### 3.4 Backend

`APP_URL` y `SANCTUM_STATEFUL_DOMAINS` siguen en `.env`, sin cambios en esta etapa. En producción, ambos tomarán el dominio HTTPS final (ver `deployment.md`, Fase 8).

## 4. Entornos de desarrollo local (Mac)

| Cliente | URL | ¿Cambia `.env`? | Notas |
|---------|-----|-----------------|-------|
| Navegador / PWA en la Mac | `http://localhost:8080` | No | `localhost` es contexto seguro: el SW funciona por HTTP |
| Chrome y app Android en el emulador | `http://localhost:8080` + `adb reverse tcp:8080 tcp:8080` | No | Evita `10.0.2.2`, que no está en `SANCTUM_STATEFUL_DOMAINS`. Además el SW funciona en Chrome del emulador. |
| iOS Simulator (Safari / app) | `http://localhost:8080` | No | El simulador comparte la red de la Mac. ATS: excepción local solo en Debug. |
| Teléfono físico por Wi-Fi | `http://<IP-de-la-Mac>:8080` | **Sí, lo haces tú** (agregar `IP:8080` a `SANCTUM_STATEFUL_DOMAINS` y recrear el contenedor) | Sin HTTPS no hay SW ni instalación de PWA. Para la PWA en un teléfono real hará falta HTTPS de pruebas; se propondrá en la Fase 2 sin tocar la configuración productiva. |

> El `adb` del SDK está en `~/Library/Android/sdk/platform-tools/adb` (no está en el `PATH`).

## 5. Autenticación y sesión (sin cambios en el backend)

Flujo idéntico en las tres modalidades: `GET /sanctum/csrf-cookie` → `POST /api/v1/login` → cookie `sgsi-uptex-session` (`HttpOnly`, `SameSite=Lax`, 120 min) + `XSRF-TOKEN` → `POST /api/v1/logout` invalida la sesión en el servidor.

| Modalidad | Almacén de cookies | Responsabilidad propia |
|-----------|-------------------|------------------------|
| PWA | Navegador | El SW **nunca** intercepta ni guarda `/api/*` ni `/sanctum/*` |
| Android | `CookieManager` (aceptar solo first-party; `setAcceptThirdPartyCookies(false)`) | `CookieManager.flush()` en `onPause` para no perder la sesión si el sistema cierra la app |
| iOS | `WKWebsiteDataStore.default()` (persistente) | Ninguna adicional |

**Las apps no ven ni guardan contraseñas.** Se desactiva el guardado de formularios del WebView (`saveFormData` está obsoleto y sin efecto en las APIs recientes; no se implementa autocompletado propio). El autocompletado del sistema operativo (Google o iCloud Keychain) sigue disponible para el usuario porque el formulario ya declara `autocomplete="username"/"current-password"`.

**Al cerrar sesión**, la evidencia descargada podría quedar en la caché HTTP del WebView (`Cache-Control: private, max-age=3600`). Sin puente JS, la app nativa detecta que la SPA volvió a `/login` (Android `doUpdateVisitedHistory`; iOS observando `webView.url`) y **limpia la caché HTTP del WebView sin borrar cookies**. La PWA hace lo equivalente: el store `auth` borra las cachés del SW tras `logout` (añadido mínimo en la Fase 2).

Cualquier ajuste de cookies para producción (`SESSION_SECURE_COOKIE=true`) se propondrá en la Fase 5 y requiere tu autorización, porque se pasa por `docker-compose.yml`.

## 6. PWA: estrategia de caché

| Petición | Estrategia | Se guarda |
|----------|-----------|-----------|
| Cualquier método distinto de `GET` | Solo red | Nunca |
| `/api/*`, `/sanctum/*`, `/storage/*`, `/up` | Solo red (el SW no llama `respondWith`) | **Nunca** |
| Peticiones con `Range`, o que no sean del mismo origen (Google Fonts, etc.) | Solo red | Nunca |
| Navegación (HTML) | Red primero; si no hay conexión → `offline.html` estático | Solo `offline.html` (sin datos) |
| `/assets/*` (archivos con hash de Vite) | Caché primero (inmutables por nombre) | Sí; caché versionada |
| `manifest.webmanifest`, `/pwa-icons/*`, `favicon` | Caché con revalidación | Sí |

> Los iconos están en `/pwa-icons/` y no en `/icons/`: la imagen `php:8.4-apache` reserva `/icons/` para sus propios iconos (`Alias` en `mods-available/alias.conf`). Detectado en la Fase 2, ver `pwa-implementation.md` §6.

Reglas adicionales:

- Una respuesta solo se guarda si `status === 200`, `type === 'basic'` y su `Cache-Control` no contiene `no-store` ni `private`.
- Cachés nombradas `sgsi-shell-<versión>`; en `activate` se borran las de otras versiones.
- Actualización **controlada**: la versión nueva espera (`waiting`) y la SPA muestra «Hay una actualización disponible → Actualizar». Solo entonces se envía `SKIP_WAITING` y se recarga. No se recarga a mitad de un formulario sin avisar.
- No se usa `localStorage` ni `IndexedDB` para datos. El SW no conoce al usuario.

## 7. Apps nativas: responsabilidades

| Función | Android (Kotlin) | iOS (Swift) |
|---------|------------------|-------------|
| Pantalla de inicio | `core-splashscreen` con el logotipo UPTex | `LaunchScreen.storyboard` con el logotipo |
| Contenedor | `Activity` + `WebView` a pantalla completa, sin barra de direcciones | `UIViewController` + `WKWebView` respetando áreas seguras |
| Carga | Barra de progreso fina con el color institucional `#0A7A3D` | `UIProgressView` con `estimatedProgress` |
| Error / sin red | Vista nativa «Sin conexión · Reintentar» (`ConnectivityManager`) | Vista nativa (`NWPathMonitor`) |
| Atrás | `OnBackPressedDispatcher`: `canGoBack()` → `goBack()`; en la raíz, confirmar salida | Gesto de deslizar (`allowsBackForwardNavigationGestures`) |
| Navegación permitida | Solo el `ALLOWED_HOST` exacto; otros `http(s)` → navegador externo (Custom Tabs); `tel:`/`mailto:` → intent del sistema; otros esquemas → bloqueados | `decidePolicyFor` equivalente; externos → `SFSafariViewController` |
| `target="_blank"` | `setSupportMultipleWindows(false)` (se abre en la misma vista o como descarga) | `createWebViewWith` → cargar en la misma vista si es del dominio |
| Archivos y fotos | `onShowFileChooser` → `ActivityResultContracts` (Photo Picker / documentos; cámara opcional con `FileProvider`) | Selector nativo de WKWebView (cámara y fototeca con descripciones en `Info.plist`) |
| Descargas | `DownloadListener` → `DownloadManager` con la cookie del dominio, solo para `ALLOWED_HOST`; carpeta Descargas mediante el sistema, sin permiso de almacenamiento en API 29+ | `WKDownload` (iOS 14.5+) → archivo temporal → hoja de compartir o «Guardar en Archivos» |
| PDF inline | WebView Android no muestra PDF: se ofrece descargar o abrir con una app externa | WKWebView sí lo muestra inline |
| SSL | Comportamiento por defecto: `onReceivedSslError` → `cancel()` | Por defecto: sin `didReceive challenge` permisivo |
| Depuración | `setWebContentsDebuggingEnabled(BuildConfig.DEBUG)` | `isInspectable` solo en Debug (iOS 16.4+) |
| Cleartext / ATS | `network_security_config`: Release `cleartextTrafficPermitted=false`; Debug solo `localhost`/`10.0.2.2` | ATS intacto; `NSAllowsLocalNetworking` solo en el `Info.plist` de Debug |
| Ciclo de vida | `onPause` → `CookieManager.flush()`, pausar timers del WebView | `sceneDidEnterBackground`; recarga si el proceso web termina (`webViewWebContentProcessDidTerminate`) |
| Orientación | Adaptable (no se fija) | Adaptable |

Esto aporta experiencia nativa real (inicio de marca, errores y sin conexión nativos, descargas al sistema, compartir, selector de archivos y cámara, botón atrás) sin duplicar lógica de negocio.

## 8. Cambios al frontend previstos (mínimos y por fases)

| Cambio | Por qué | Fase | Estado |
|--------|---------|------|--------|
| `index.html`: `viewport-fit=cover`, `link rel=manifest`, `apple-touch-icon`, metas `apple-mobile-web-app-*`, favicon UPTex | Activar las áreas seguras ya programadas e instalar la PWA | 2 | Autorizado (favicon y PWA) |
| `src/pwa/*` + una línea en `main.js` | Registrar el SW, aviso de actualización e instalación | 2 | Autorizado |
| `stores/auth.js`: limpiar cachés del SW tras logout | No dejar recursos tras el cierre de sesión | 2 | Se mostrará el diff |
| `api/inventario.js`: descarga por URL directa en lugar de `blob:` | `blob:` no se puede descargar desde Android WebView (R4) | 3 | **Requiere tu aprobación** |
| Descargas `target="_blank"` en la PWA iOS (`standalone`) | Safari externo no tiene la sesión de la PWA (R3) | 2/6 | **Requiere tu aprobación** tras verificarlo en el simulador |

Ninguno toca validaciones, formularios, permisos, rutas, estilos de diseño ni lógica de negocio.

## 9. Lo que requiere hosting (Fase 8, documentado, no ejecutado)

HTTPS válido (requisito de la PWA, del Release Android y de ATS en iOS), `APP_URL=https://<dominio>`, `SANCTUM_STATEFUL_DOMAINS=<dominio>`, `SESSION_SECURE_COOKIE=true`, `session.cookie_secure=1` y HSTS activo. Después, la URL de release en `android/sgsi-server.properties` y en `ios/Config/Release.xcconfig`. Es el **único** paso para pasar de local a producción en las apps.

## 10. Riesgos de esta arquitectura

| Riesgo | Mitigación |
|--------|-----------|
| Sin conexión las apps no muestran datos | Es intencional: los datos del SGSI son confidenciales y no se guardan offline. Hay pantallas claras de «sin conexión». |
| Apple puede rechazar una app que «solo envuelve una web» (guía 4.2) | La app añade funciones nativas (§7). No se afirma que esté lista para App Store sin revisar los requisitos vigentes (Fase 4). |
| Sesión de 120 min | Comportamiento actual de seguridad; no se cambia. |
| Cambiar de dominio invalida las cookies existentes | Esperado: los usuarios inician sesión una vez en el nuevo dominio. |
