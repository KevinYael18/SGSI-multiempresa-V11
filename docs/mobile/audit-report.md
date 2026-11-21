# SGSI UPTex — Informe de auditoría inicial (Fase 0)

> **Fecha:** 2026-11-16
> **Alcance:** inspección de solo lectura del proyecto para planear la PWA y las apps Android (WebView) e iOS (WKWebView).
> **Cambios hechos al proyecto:** ninguno. Este documento es el único archivo nuevo. No se cambió de rama, no se ejecutaron migraciones ni pruebas y no se tocó `.env`.

---

## 0. Hallazgos que requieren decisión antes de continuar

| # | Hallazgo | Impacto | Qué se necesita |
|---|----------|---------|-----------------|
| D1 | La carpeta de trabajo es **`SGSI UPTex V8`**, no `V7`. La carpeta `V7` ya no existe (solo `SGSI UPTex V7.zip`). Los contenedores `sgsi-uptex-*` que están corriendo se levantaron desde la ruta `…/Downloads/SGSI UPTex V7` (etiqueta de Docker Compose), así que la carpeta probablemente se renombró después. `SGSI UPTex V6` sigue existiendo aparte. | Hay que trabajar sobre la carpeta correcta. | Confirmar que **V8** es la copia para el desarrollo móvil y que **V6** (o el zip de V7) es el original protegido. |
| D2 | La rama actual es **`main`** (sigue a `v8/main`, último commit `aac9bb0`, árbol limpio). **`feature/mobile-pwa` no existe** ni en local ni en los remotos. | Las reglas piden trabajar en una rama aparte. | Autorizar `git switch -c feature/mobile-pwa` (no destructivo; este informe sin rastrear pasa a la nueva rama). |
| D3 | **Xcode no está instalado.** No está en `/Applications` y Spotlight no lo encuentra. `xcode-select` apunta a `/Library/Developer/CommandLineTools`. | La Fase 4 (iOS) no se puede compilar ni ejecutar en el simulador. | Instalar Xcode completo desde la App Store y luego ejecutar `sudo xcode-select -s /Applications/Xcode.app/Contents/Developer` y `sudo xcodebuild -license accept`. |
| D4 | La carpeta **`public/` de la raíz no se publica**. El Dockerfile copia el build de Vite (`frontend/dist`) a `public/` dentro de la imagen; el `public/images/logo-uptex.png` del repo no llega al contenedor (verificado con `ls public` en el contenedor en ejecución). | El enunciado pide `public/manifest.webmanifest`; ahí **no se serviría**. | Aprobar que el manifest, los iconos y el Service Worker vayan en **`frontend/public/`** (carpeta estándar de Vite, hoy no existe), que Vite copia a la raíz del build. |
| D5 | El backend **no versiona el esqueleto de Laravel** (`config/session.php`, `config/sanctum.php`, `config/cors.php`, `bootstrap/app.php`, `artisan`). Se generan en el `docker build` y se ajustan con `sed`. | Cualquier ajuste de sesión/cookies se hace con **variables de entorno** que pasa `docker-compose.yml`, o con un nuevo paso del Dockerfile. Las dos opciones modifican Docker. | Las cambios a Docker se pedirán por separado en la Fase 5 y la Fase 8. Para el desarrollo local **no hacen falta** (ver §4.4). |

---

## 1. Arquitectura actual

```
             Navegador (SPA Vue 3)
                     │  HTTP :8080  (mismo origen para SPA y API)
                     ▼
  ┌──────────── sgsi-uptex-proxy (nginx:alpine) ────────────┐
  │ cabeceras de seguridad (CSP, HSTS, XFO, COOP…), gzip,   │
  │ 25 MB por petición, timeout 180 s para /api/v1/ia/      │
  └──────────────────────────┬──────────────────────────────┘
                             ▼
  ┌──────────── sgsi-uptex-app (php:8.4-apache) ────────────┐
  │ Apache  → public/index.html + public/assets/* (Vite)    │
  │         → public/index.php  (Laravel 12, /api/*, /sanctum/*)
  │ supervisord: apache + queue:work + schedule:work        │
  │ volúmenes: storage/app (evidencias, fotos), storage/logs│
  └──────────────────────────┬──────────────────────────────┘
                             ▼
              sgsi-uptex-mysql (MySQL 8.0, volumen mysql_data)
              sgsi-uptex-mailpit (SMTP de pruebas, solo 127.0.0.1:8025)
```

Datos clave:

- **SPA y API en el mismo origen.** Apache sirve `index.html` y `assets/*` como archivos estáticos; cualquier otra ruta GET cae en `routes/web.php` (fallback que devuelve `index.html`, o un 404 JSON si es `/api/*`). Para las apps móviles esto ayuda mucho: un WebView que abre la URL del servidor queda en el mismo origen y las cookies son *first-party*.
- **Build reproducible en 3 etapas** (`Dockerfile`): (1) Node 20 compila Vue; (2) `composer create-project laravel/laravel:^12` + `install:api` + el código de dominio encima + parches con `sed` (`statefulApi()`, `trustProxies('*')`, zona horaria, provider `Usuario`); (3) imagen final Apache + PHP 8.4.
- **El entrypoint** espera a MySQL, conserva un `APP_KEY` estable en el volumen, ejecuta `migrate --force` (no destructivo), cachea la configuración y crea `storage:link`.
- **No hay `.github/`** en el repo, aunque el Dockerfile menciona un CI (`.github/workflows/ci.yml`).

## 2. Tecnologías detectadas

| Capa | Tecnología y versión |
|------|---------------------|
| Backend | PHP 8.4 (imagen) / `^8.2` (composer), **Laravel 12.72.0** (en ejecución), Sanctum `^4.4`, dompdf `^3.1`, PhpSpreadsheet `^5.11`, simple-qrcode `^4.2`, l5-swagger `^11.3` (bloqueado en nginx) |
| Pruebas backend | Pest `^3.8` + PHPUnit `^11.5`, base de datos `sgsi_uptex_testing` (MySQL) con `RefreshDatabase` |
| Frontend | Vue `^3.5.45`, vue-router `^4.3`, Pinia `^2.1`, Axios `^1.7`, Chart.js `^4.4`, Vite `^5.2`, `@vitejs/plugin-vue ^5` |
| Pruebas frontend | Vitest `^1.6`, @vue/test-utils, jsdom (9 specs). **`frontend/node_modules` no está instalado.** |
| Infraestructura | Docker Compose (`name: sgsi-uptex`): nginx, app, mysql 8.0, mailpit v1.27 |
| IA | Google Gemini desde el servidor (`app/Services/AI`); la clave vive solo en `.env` del servidor |
| Correo | SMTP (Gmail en el `.env` actual, Mailpit para desarrollo) |
| Herramientas en la Mac | PHP y Composer (Homebrew), Node 24.14.1, Android Studio + SDK (platforms 34 y 37, emulador `Pixel_8`, `adb` en `~/Library/Android/sdk/platform-tools`, fuera del PATH), JBR 21. **Sin Xcode** (D3). |

> Nota: hay otros contenedores ajenos a este proyecto corriendo (`sgsi-pruebas-*` en 127.0.0.1:8090, `elk_*`, `laravel_app`). No se tocaron.

## 3. Módulos existentes

Vue Router (`frontend/src/router/index.js`) y la API `/api/v1` (`routes/api_v1.php`):

| Módulo | Vistas | API / observaciones móviles |
|--------|--------|-----------------------------|
| Autenticación | Login, Olvidé mi contraseña, Restablecer | `/login`, `/logout`, `/me`, `/olvide-password`, `/restablecer-password[/validar]` |
| Dashboard | DashboardView + gráficas Chart.js + resumen IA | `/dashboard`, `/dashboard/matriz-riesgo`, `/dashboard/graficas` |
| Activos | Lista, Detalle, ficha técnica, QR | CRUD `apiResource`, `/activos/{id}/qr`, PDF/XLSX |
| Inventario tecnológico | Edificios, Laboratorios, Computadoras, Ubicaciones, Software | Importa/exporta XLSX (**descarga por `blob`**, ver R4) |
| Riesgos | Lista (matriz 5×5) | CRUD, sugerencia de impacto, sugerencia IA, PDF/XLSX |
| Incidentes | Lista, Detalle | Alta con **evidencias** (`.jpg,.jpeg,.png,.pdf,.mp4`), cambio de estado |
| Evidencias | Galería y visor (PDF/video/imagen) | `/evidencias/{id}/descargar` (inline o `?descargar=1`), `/verificar` (hash SHA-256) |
| Auditorías | Lista, Detalle, hallazgos, no conformidades, acciones correctivas | |
| Documentación | Lista, Detalle, versiones | Subida `.pdf,.doc,.docx,.xls,.xlsx,.xlsm` |
| Controles ISO 27001:2022 / Cumplimiento | CumplimientoView | `/controles-iso`, `/cumplimiento/resumen` |
| Reportes / Indicadores | ReportesView | PDF y XLSX con enlaces `target="_blank"` (ver R3) |
| SGSI Intelligence Assistant | AsistenteView + paneles IA en cada módulo | Chat, análisis, base de conocimiento (subida de archivos), consumo |
| Notificaciones | Campana + vista | *Polling* cada 30 s (`stores/notificaciones.js`) |
| Búsqueda global | BusquedaView | |
| Comentarios y línea de tiempo | Paneles reutilizables | `/{tipo}/{id}/comentarios`, `/timeline` |
| Mi perfil | PerfilView | Foto de perfil (`image/jpeg,png,webp`), cambio de contraseña |
| Administración (solo Administrador) | Configuración, Usuarios, Roles, Bitácora | Bitácora PDF/XLSX |

**Roles y permisos:** modelos `Rol` y `Permiso`, `Usuario::tienePermiso()`, 13 Policies y Gates en `AuthServiceProvider` (`Gate::before` para el Administrador, `ia.*`, `inventario.*`). El frontend solo oculta opciones según el rol; **toda la autorización real se hace en el backend**. Las apps móviles la heredan sin cambios.

## 4. Sistema de autenticación (flujo real)

### 4.1 Flujo

1. Al arrancar, el guard del router llama `GET /api/v1/me`. Si responde 200 hay sesión; si responde 401, se va a `/login`.
2. Antes de la primera petición POST/PUT/PATCH/DELETE, Axios llama una vez `GET /sanctum/csrf-cookie` y recibe `XSRF-TOKEN` (legible por JS) y `sgsi-uptex-session` (`HttpOnly`).
3. `POST /api/v1/login` (throttle 10/min) → `AuthService::autenticar()` → `Auth::login()` + `session()->regenerate()` (protege contra fijación de sesión).
4. Cada petición: cookie de sesión + cabecera `X-XSRF-TOKEN` (`withCredentials`, `withXSRFToken`). Middleware `auth:sanctum` + `AsegurarCuentaActiva` (una cuenta suspendida pierde la sesión en su siguiente petición).
5. `POST /api/v1/logout` → `logout()` + `session()->invalidate()` + `regenerateToken()`. La sesión se invalida en el servidor (driver `database`).
6. Recuperación de contraseña: enlace por correo construido con `APP_URL` y limitadores de intentos propios.

**No se guardan tokens en `localStorage`.** Solo se usa `localStorage` para el tema (`sgsi_tema`) y `sessionStorage` para un aviso del login. La tabla `personal_access_tokens` existe (por `install:api`), pero la SPA no emite tokens.

### 4.2 Configuración efectiva (leída en el contenedor en ejecución)

| Parámetro | Valor | Comentario |
|-----------|-------|------------|
| `sanctum.stateful` | `localhost:8080, 127.0.0.1:8080, localhost:5173` | Viene de `SANCTUM_STATEFUL_DOMAINS` del `.env` |
| `session.driver` | `database` | Sesiones compartidas por PWA, Android e iOS |
| `session.lifetime` | 120 min, `expire_on_close=false` | Cookie persistente (Max-Age 7200). Sirve en WebView. |
| `session.cookie` | `sgsi-uptex-session` | `HttpOnly`, `SameSite=Lax`, `path=/` |
| `session.secure` | `null` (sin `Secure`) | **Hay que activarlo en producción con HTTPS** (R1) |
| `session.domain` | `null` | Correcto para un solo host |
| `cors` | `allowed_origins=*`, `supports_credentials=false` | Con el mismo origen no afecta. No da acceso con credenciales a otros orígenes. No conviene tocarlo. |
| Middleware | `statefulApi()`, `trustProxies(at: '*')` | `trustProxies('*')` es aceptable mientras la app solo sea accesible a través del nginx |
| `php.ini` | `session.cookie_secure = 0` | Documentado como temporal para HTTP |

Cabeceras observadas con `curl` en `http://localhost:8080`: `index.html` → `Cache-Control: no-cache, private`; CSP con `default-src 'self'`, `worker-src 'self' blob:`, `connect-src 'self'` y un hash para el único script en línea de `index.html`.

### 4.3 Comportamiento esperado por entorno (a verificar en la Fase 5)

| Entorno | Cookies de sesión | Observaciones |
|---------|-------------------|---------------|
| Chrome Android | Sí (first-party) | Funciona igual que en escritorio |
| Safari iOS | Sí (first-party, ITP no afecta al mismo origen) | |
| PWA Android | Comparte cookies con Chrome | Sesión común con el navegador |
| PWA iOS (pantalla de inicio) | **Almacenamiento separado de Safari** | Hay que iniciar sesión dentro de la PWA. Los enlaces `target="_blank"` se abren en Safari **sin sesión** → los reportes PDF/XLSX fallan con 401 (R3). |
| Android WebView | `CookieManager` (se deben aceptar cookies first-party y llamar `flush()` en `onPause`) | `target="_blank"`, descargas y `blob:` necesitan manejo nativo (R3, R4) |
| iOS WKWebView | `WKWebsiteDataStore.default()` (persistente) | Descargas con `WKDownload` (iOS 14.5+); `target="_blank"` con `createWebViewWith` |

**Conclusión:** como SPA y API comparten origen, **Sanctum SPA con cookies funciona en las 6 modalidades sin cambiar el sistema de autenticación**. No se recomiendan tokens Bearer para las apps nativas: aumentarían la superficie de ataque (habría que guardarlos en Keychain/Keystore) sin una ventaja real.

### 4.4 Desarrollo local sin tocar `.env`

- **iOS Simulator:** comparte la red de la Mac, así que `http://localhost:8080` ya está en `stateful`. ATS: se usará `NSAllowsLocalNetworking` solo en la configuración Debug (se valida en la Fase 4).
- **Emulador Android:** `10.0.2.2:8080` **no** está en `stateful`, y Sanctum no daría sesión a esas peticiones. Solución sin tocar `.env`: `adb reverse tcp:8080 tcp:8080`, para que el emulador use `http://localhost:8080`. Además `localhost` es un contexto seguro y permite probar el Service Worker en Chrome del emulador. El tráfico en claro se permitirá **solo en Debug** y solo para `localhost`/`10.0.2.2` (`network_security_config`).
- **Teléfonos físicos por Wi-Fi** (`http://192.168.x.x:8080`): tú tendrías que agregar esa IP a `SANCTUM_STATEFUL_DOMAINS` en tu `.env` (no lo haré yo). El Service Worker **no** funciona por HTTP fuera de `localhost`. Para probar la instalación de la PWA en un teléfono real hará falta HTTPS (opciones en la Fase 2: `mkcert` local o un túnel; el `.gitignore` ya menciona `cloudflared`).

## 5. URLs fijas y configuración centralizada

- No hay URLs de servidor fijas en el código (`grep` de `localhost`, `127.0.0.1`, `:8080` y `:8000` en `app/`, `routes/`, `config/` y `frontend/src`). Solo aparecen IPs de ejemplo en *placeholders* y un aviso del comando de diagnóstico de correo.
- El frontend ya admite `VITE_API_BASE_URL` (por defecto `/api`) y `VITE_APP_URL` (por defecto el mismo origen). Con el despliegue de mismo origen **no hace falta fijar ninguna URL en la PWA**.
- El backend usa `APP_URL` (enlaces de correo) y `SANCTUM_STATEFUL_DOMAINS`, los dos desde `.env`.
- `vite.config.js`: el proxy de `npm run dev` apunta a `127.0.0.1:8000`, pero Docker publica en `:8080`. Es incoherente, pero solo afecta al modo `npm run dev` y no al build. Se documenta y no se toca.
- **Para Android e iOS** la única URL será una constante por variante de compilación (Gradle `buildConfigField` por `buildType`/`productFlavor`; en Xcode, un `.xcconfig` por configuración leído desde `Info.plist`). La URL de producción quedará como marcador `PENDIENTE` hasta tener hosting.

## 6. Archivos, evidencias e IA

- **Almacenamiento:** disco `local` (`FILESYSTEM_DISK=local`) en el volumen `storage_data`. Las evidencias se guardan con `putFile` y hash SHA-256. Las fotos de perfil usan visibilidad `public` (`storage:link`).
- **Descarga de evidencias:** autorizada con `Gate::authorize('view', …)`, `Content-Disposition` inline/attachment, soporta `Range` (video en Safari), `Cache-Control: private, max-age=3600`. El Service Worker **nunca** debe interceptar estas respuestas para guardarlas (§8).
- **Límites:** nginx 25 MB, PHP `upload_max_filesize=25M`/`post_max_size=30M`. Las fotos de cámaras modernas (HEIC/JPEG de 4–12 MB) caben, pero **HEIC no está en el `accept`** de las evidencias de incidentes. iOS convierte HEIC a JPEG al elegir desde la fototeca cuando el `accept` lo pide; se comprobará en la Fase 6.
- **IA:** todas las llamadas a Gemini salen del servidor, con timeout de 180 s en nginx para `/api/v1/ia/`. Para el móvil importa: (a) el WebView no debe cortar peticiones largas y (b) el Service Worker no debe guardar en caché `/api/v1/ia/*`.

## 7. Diseño responsive actual

El sistema **ya tiene diseño móvil**:

- `BottomNav.vue` (≤640 px, 4 módulos + «Más»), `Sidebar` tipo *drawer*, `AppModal` tipo *bottom sheet*, toasts sobre la barra inferior.
- Uso de `env(safe-area-inset-*)` en Topbar, BottomNav, AppModal, toasts, campana y `AuthMarco`; `100dvh`.
- `AppTable` con `overflow-x: auto` (las tablas se desplazan, no se cortan).
- Modo oscuro con `[data-theme]`, aplicado antes del primer pintado por un script en línea cuyo hash está en la CSP de nginx.
- Animaciones y `prefers-reduced-motion` ya contemplados.
- Colores institucionales: verde UPTex `#0A7A3D` (`--c-primary`, `theme-color`), franja `#7AB51D / #C8102E / #9AA2A8`.

Problemas detectados:

- **`<meta name="viewport">` no incluye `viewport-fit=cover`.** Sin eso, en iOS (Safari, PWA y WKWebView) todos los `env(safe-area-inset-*)` valen **0**, y el diseño ya preparado para el *notch* y la barra de inicio no se activa.
- No hay `manifest`, iconos `apple-touch-icon` ni Service Worker.
- El `favicon.ico` que se publica es el **del esqueleto de Laravel**, no el de UPTex.
- Logotipos disponibles: `logo-uptex.png` (1536×1024), `logo-uptex-completo.png` (720×462), `logo-uptex-marca.png` (480×223, letras «UPTex»). **Ninguno es cuadrado.** Los iconos se generarán colocando el logotipo existente, sin alterarlo, sobre un lienzo cuadrado con margen de seguridad (y fondo blanco para el *maskable*). No se diseñará otro logotipo.

## 8. Riesgos técnicos

| ID | Riesgo | Severidad | Mitigación propuesta |
|----|--------|-----------|----------------------|
| R1 | En producción con HTTPS la cookie de sesión saldría sin `Secure` (`session.secure=null`, `session.cookie_secure=0`). | Alta (en producción) | Pasar `SESSION_SECURE_COOKIE` desde `docker-compose.yml` (con valor por defecto que no rompa HTTP local) y documentarlo en `deployment.md`. **Requiere autorización (Docker).** |
| R2 | Un Service Worker mal diseñado podría guardar respuestas autenticadas (API, evidencias con `Cache-Control: private`, IA). | Alta | El SW solo guardará el *app shell* versionado (`/assets/*` con hash, iconos, manifest y una página offline estática). `/api/*`, `/sanctum/*`, `/storage/*`, descargas y cualquier petición que no sea GET van **siempre a la red, sin caché**. `index.html` se pide primero a la red. Las cachés se borran al cerrar sesión y al cambiar de versión. |
| R3 | Las descargas de reportes y bitácora usan `<a target="_blank">`. En la PWA de iOS se abren en Safari sin sesión (401). En los WebViews abren una «ventana nueva» que no existe. | Media | Nativo: manejar `onCreateWindow`/`createWebViewWith` y descargar con las cookies del WebView. PWA iOS: cambio mínimo en el frontend para abrir la descarga en la misma vista cuando esté en modo `standalone`. **Toca frontend; se pedirá autorización.** |
| R4 | `inventario.descargar()` crea un `blob:` y un `<a download>`. Android `DownloadManager` no puede descargar URLs `blob:`. | Media | Recomendado: que esa función use el mismo patrón de URL directa que los reportes (el backend ya autentica por cookie), lo que evita un puente JS. Alternativa: un puente JS acotado (no recomendado). **Toca frontend.** |
| R5 | Las descargas nativas en Android las hace `DownloadManager` fuera del WebView y necesitan la cookie de sesión. | Media | Pasar la cookie de `CookieManager` solo cuando la URL sea del dominio autorizado. Guardar en Descargas mediante `MediaStore`/`DownloadManager` (sin permisos de almacenamiento en API 29+). |
| R6 | Xcode no está instalado (D3). | Bloqueante para iOS | El usuario debe instalarlo. |
| R7 | Pruebas backend: `RefreshDatabase` sobre la BD MySQL `sgsi_uptex_testing`. Si se ejecutan con otra configuración podrían vaciar una base real. | Alta si se ejecuta mal | Ejecutarlas solo dentro del contenedor con el `phpunit.xml` (fuerza `DB_DATABASE=sgsi_uptex_testing`), previa autorización. No se ejecutaron en esta fase. |
| R8 | Sesión de 120 min: en el móvil habrá que iniciar sesión de nuevo con frecuencia. | Baja (UX) | Es el comportamiento actual de seguridad; **no se cambia**. Las apps mostrarán bien el 401/419 y volverán al login. |
| R9 | *Polling* de notificaciones cada 30 s aunque la app esté en segundo plano. | Baja (batería/datos) | Revisar en la Fase 6 si ya se pausa con `visibilitychange`; si no, proponerlo. |
| R10 | `Permissions-Policy: camera=()` en nginx. | Baja | No bloquea `<input type="file">` ni la cámara del selector nativo; solo `getUserMedia`. Se mantiene. |
| R11 | La CSP solo permite el hash de **un** script en línea. | Baja | Registrar el SW desde un módulo de Vite (sin JS en línea), así no hay que cambiar la CSP. `manifest-src` hereda `default-src 'self'` y `worker-src 'self'` ya permite `/sw.js`. |
| R12 | Para la PWA, `sw.js` debe servirse sin caché HTTP larga. Hoy no hay reglas específicas (Apache sin `Cache-Control` para estáticos). | Baja | Los navegadores ya revalidan el script del SW (`updateViaCache: 'none'`). Añadir `Cache-Control: no-cache` para `sw.js`/`manifest` en nginx sería opcional y **requiere autorización (Docker)**. |

Observaciones fuera del alcance móvil (solo se informan, no se cambian):

- `docker/entrypoint.sh` usa `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false` en la espera de la BD. Con un MySQL externo con TLS (TiDB) no se validaría el certificado durante esa comprobación.
- `opcache.validate_timestamps=0`: correcto en producción; obliga a reconstruir la imagen para ver cambios de PHP.
- `get-docker.sh` (instalador de Docker de terceros) está versionado en la raíz.
- El `.env` local contiene credenciales SMTP reales y la clave de Gemini. Están en `.gitignore` y `.dockerignore`. Se verificó que `.env` y `backups/` están ignorados.

## 9. Compatibilidad móvil (resumen)

| Aspecto | Estado | Acción |
|---------|--------|--------|
| Layout responsive | ✅ Ya existe (BottomNav, drawer, bottom sheet, tablas con scroll) | Revisar módulo por módulo en la Fase 6 |
| Safe areas iOS | ⚠️ Preparado en CSS, pero inactivo sin `viewport-fit=cover` | Añadir `viewport-fit=cover` a `index.html` |
| Login y sesión | ✅ Cookie first-party, mismo origen | Verificar en los 6 entornos (Fase 5) |
| Gestores de contraseñas | ✅ `autocomplete="username"/"current-password"` | Ninguna (las apps no guardan contraseñas por su cuenta) |
| Subida de archivos | ✅ `<input type="file">` estándar | Nativo: `onShowFileChooser` (Android) / selector de WKWebView (iOS) |
| Descargas | ⚠️ `target="_blank"` y `blob:` | R3, R4, R5 |
| Visor de PDF y video inline | ⚠️ `<iframe>`/`<video>` con `frame-src 'self'` | Android WebView no muestra PDF inline; habrá que ofrecer descarga o abrir con una app externa (Fase 6) |
| Offline | ❌ No existe | Página offline sin datos privados (Fase 2) |
| Instalación | ❌ No existe | Manifest, iconos y guía para iOS (Fase 2) |

## 10. Archivos que sería necesario modificar (con autorización)

| Archivo | Cambio | Fase | Riesgo |
|---------|--------|------|--------|
| `frontend/index.html` | `viewport-fit=cover`, `<link rel="manifest">`, `apple-touch-icon`, metas `apple-mobile-web-app-*`. **No se toca el script en línea** (para no invalidar el hash de la CSP). | 2 | Bajo |
| `frontend/src/main.js` | Una línea para importar el registro del SW | 2 | Bajo |
| `frontend/src/stores/auth.js` | Limpiar cachés del SW al cerrar sesión (solo se añade código) | 2/5 | Bajo |
| `frontend/src/api/inventario.js` | Descarga por URL directa en lugar de `blob:` (R4) | 3/6 | Bajo-medio |
| Vistas con descargas `target="_blank"` (Reportes, Activos, Riesgos, Bitácora, EvidenciasGaleria) | Comportamiento en modo `standalone`/WebView (R3), sin quitar funciones | 6 | Medio |
| `docker-compose.yml` | Pasar `SESSION_SECURE_COOKIE` (y quizá `SESSION_SAME_SITE`) | 5/8 | Requiere autorización |
| `docker/nginx-proxy/default.conf` | (Opcional) `Cache-Control` para `sw.js` y `manifest.webmanifest` | 2 | Requiere autorización |

**No será necesario modificar:** la base de datos ni las migraciones, los modelos, controladores, Policies, roles y permisos, `AuthController`, Sanctum, `.env`, `Dockerfile` ni `vite.config.js` (Vite copia `frontend/public/` sin configuración adicional).

## 11. Archivos nuevos que sería necesario crear

```
frontend/public/manifest.webmanifest
frontend/public/sw.js
frontend/public/offline.html                 (estática, sin datos)
frontend/public/icons/icon-192.png
frontend/public/icons/icon-512.png
frontend/public/icons/icon-maskable-512.png
frontend/public/icons/apple-touch-icon-180.png
frontend/public/favicon.ico | favicon.png     (si se aprueba reemplazar el de Laravel)
frontend/src/pwa/registrarServiceWorker.js
frontend/src/pwa/instalacion.js               (beforeinstallprompt, detección standalone/iOS)
frontend/src/components/pwa/*.vue            (aviso de instalación, de actualización y de sin conexión)
frontend/src/__tests__/pwa*.spec.js
android/                                     (proyecto Gradle Kotlin independiente, com.uptex.sgsi)
ios/                                         (proyecto Xcode Swift independiente, com.uptex.sgsi)
docs/mobile/{README,architecture,pwa-implementation,android-implementation,
             ios-implementation,testing,security,deployment}.md
```

## 12. Dependencias necesarias

- **Frontend:** ninguna dependencia de producción nueva. Se propone un **Service Worker escrito a mano** (unas 150 líneas, controlable y auditable) en lugar de `vite-plugin-pwa`/Workbox, para no cambiar la configuración de Vite y tener control total de qué no se guarda en caché. Para generar los iconos basta `sips` de macOS (sin dependencias).
- **Android:** Gradle Wrapper, Android Gradle Plugin, Kotlin, AndroidX (`appcompat`, `core-ktx`, `webkit`, `activity`, `swiperefreshlayout`), Material Components y `core-splashscreen`. compileSdk/targetSdk 34 o 35 (ya instalado: 34 y 37). Versiones estables fijadas en el catálogo `libs.versions.toml`.
- **iOS:** solo frameworks del sistema (WebKit, UIKit, `UniformTypeIdentifiers`, `Network`). Sin CocoaPods ni SPM. Requiere Xcode (D3).

## 13. Pruebas

No se ejecutaron pruebas en la Fase 0, porque las pruebas backend recrean la BD `sgsi_uptex_testing` y las de frontend necesitan `npm ci`. Existentes:

- **Backend:** 19 Feature + 7 Unit (Pest). Incluye `SeguridadAuditoriaTest`, `SuspensionCuentaTest` y `RecuperacionPasswordTest`. `GeminiEnVivoTest` probablemente llama a la API real; habrá que confirmar que se omite sin clave.
- **Frontend:** 9 specs de Vitest (incluye `authStore.spec.js`).
- **Script:** `scripts/post-deploy-tests.sh` (*smoke test* posterior al despliegue).

Propuesta: antes de la Fase 2, tomar una **línea base** con (a) `docker exec sgsi-uptex-app php artisan test` (con el `phpunit.xml` que fuerza la BD de pruebas) y (b) `npm ci && npm test` en `frontend/`, para detectar después cualquier regresión.

## 14. Plan de implementación

| Fase | Entregable | Depende de | Autorizaciones necesarias |
|------|-----------|------------|---------------------------|
| 0 ✅ | Este informe | — | — |
| 0.5 | Rama `feature/mobile-pwa` + línea base de pruebas | D1, D2 | Crear rama, ejecutar pruebas |
| 1 | `architecture.md`: un backend, mismo origen, URL por variante de compilación, Sanctum SPA en todas las modalidades | Fase 0 aprobada | — |
| 2 | PWA (manifest, iconos del logo existente, SW sin caché privada, instalación, actualización, offline) | 1, D4 | Tocar `index.html`/`main.js`; opcional nginx |
| 3 | Android (`android/`), APK debug, `adb reverse` | 1 (y 2 para las descargas) | R3/R4 en frontend |
| 4 | iOS (`ios/`), simulador | 1, **Xcode instalado** | — |
| 5 | Validación de autenticación en 6 entornos; `SESSION_SECURE_COOKIE` para producción | 2–4 | Docker (compose) |
| 6 | Revisión de los módulos en móvil, ajustes CSS no invasivos | 2–5 | Cambios puntuales en el frontend |
| 7 | Pruebas de regresión, seguridad y funcionales; `testing.md`, `security.md` | 2–6 | — |
| 8 | `deployment.md`, `README.md` (sin desplegar ni inventar dominios) | 7 | — |

## 15. Decisiones que necesito de ti

1. **D1:** confirmar que trabajo en `SGSI UPTex V8`.
2. **D2:** autorizar la creación de la rama `feature/mobile-pwa` desde `main` (`aac9bb0`).
3. **D3:** instalar Xcode (puedo avanzar las Fases 1–3 mientras tanto).
4. **D4:** aprobar `frontend/public/` como ubicación del manifest, el SW y los iconos.
5. Autorizar la línea base de pruebas (backend en el contenedor contra `sgsi_uptex_testing` y frontend con `npm ci`).
6. Aprobar el Service Worker escrito a mano (sin nueva dependencia) en lugar de `vite-plugin-pwa`.
7. ¿Reemplazar el `favicon.ico` de Laravel por uno generado del logotipo UPTex?
