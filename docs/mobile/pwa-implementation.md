# SGSI UPTex — Implementación PWA (Fase 2)

> Estado: **implementada y probada en el entorno local; pendiente de tu revisión.**
> Rama `feature/mobile-pwa`, sin commits. Diseño aprobado: `architecture.md` §6.

---

## 1. Resumen

SGSI UPTex ahora:
- Se puede instalar como aplicación (Android, escritorio y, con instrucciones, iOS).
- Muestra una página propia sin datos cuando no hay conexión.
- Avisa cuando hay una versión nueva y solo la aplica si el usuario lo confirma.
- Vacía sus cachés al cerrar sesión.

**El diseño visual existente no cambió.** La comparación píxel a píxel contra la línea base dio 0 píxeles distintos (§7). Tampoco se tocaron Sanctum, sesiones, cookies, Docker, `.env`, el backend ni las dependencias.

## 2. Archivos

### 2.1 Nuevos

| Archivo | Propósito |
|---------|-----------|
| `frontend/public/manifest.webmanifest` | Nombre «SGSI UPTex», `es-MX`, `standalone`, orientación `any`, `theme_color #0A7A3D`, `start_url`/`scope` `/`, iconos `any` y `maskable` |
| `frontend/public/pwa-icons/icon-192.png`, `icon-512.png` | Iconos «any» (logotipo `logo-uptex-marca.png` sobre blanco) |
| `frontend/public/pwa-icons/icon-maskable-192.png`, `icon-maskable-512.png` | Iconos *maskable* (logotipo dentro del círculo seguro del 80 %) |
| `frontend/public/pwa-icons/apple-touch-icon.png` | Icono de pantalla de inicio iOS (180×180, opaco) |
| `frontend/public/pwa-icons/favicon-32.png` | Favicon PNG |
| `frontend/public/favicon.ico` | Favicon institucional (16/32/48). **Sustituye en la imagen al favicon de Laravel** (autorizado). |
| `frontend/public/sw.js` | Service Worker escrito a mano (§3) |
| `frontend/public/offline.html` + `offline.css` | Página sin conexión estática, sin scripts y sin datos; modo claro y oscuro |
| `frontend/src/pwa/entorno.js` | Detección de plataforma: iOS, standalone, apps nativas por marca de User-Agent |
| `frontend/src/pwa/servicio.js` | Registro del SW, actualización con confirmación, instalación, estado de conexión, limpieza de cachés |
| `frontend/src/components/pwa/PwaAvisos.vue` | Avisos: actualización, sin conexión, instalar (Android/escritorio), guía iOS |
| `frontend/src/__tests__/serviceWorker.spec.js` | 25 pruebas del `sw.js` real en un contexto aislado |
| `frontend/src/__tests__/pwa.spec.js` | 15 pruebas de entorno, registro, actualización, instalación, conexión y limpieza |
| `frontend/src/__tests__/inventarioDescarga.spec.js` | 5 pruebas de la exportación de inventario |

### 2.2 Modificados (diff total: +47 −2 líneas)

| Archivo | Cambio | Riesgo |
|---------|--------|--------|
| `frontend/index.html` | `viewport-fit=cover`; `link` a manifest, favicon y `apple-touch-icon`; metas `mobile-web-app-capable`/`apple-*`. **El script en línea no cambió**: su hash sigue siendo `sha256-Nk5aL+NHfYSQJfETmEzCvAmWJrRGa7QkoHSgu32phns=` (CSP de nginx intacta). | Bajo |
| `frontend/src/main.js` | Importa y llama `iniciarPwa()` después de `app.mount` | Bajo |
| `frontend/src/App.vue` | Monta `<PwaAvisos />` junto al `RouterView` | Bajo |
| `frontend/src/stores/auth.js` | En el `finally` de `cerrarSesion()`, llama `limpiarCachesPwa()` (no bloquea, nunca lanza error y no toca cookies) | Bajo |
| `frontend/src/api/inventario.js` | Exportación y plantilla: en la **app Android** usa un enlace directo al mismo endpoint; en navegador y PWA el flujo original **no cambia** (§5) | Bajo |

No se modificaron vistas, formularios, validaciones, permisos, rutas, estilos existentes, el backend, Docker, `.env` ni `vite.config.js`. **Sin dependencias nuevas.**

## 3. Service Worker (`public/sw.js`)

| Petición | Comportamiento |
|----------|---------------|
| Distinta de `GET`, con `Range`, de otro origen (Google Fonts) | No se intercepta |
| `/api/*`, `/sanctum/*`, `/storage/*`, `/up`, `/docs/*` | **No se intercepta ni se guarda nunca**, ni siquiera al abrirse como navegación (descargas de reportes) |
| Navegación (HTML) | Red primero; sin red → `offline.html`. **El HTML de las vistas no se guarda.** |
| `/assets/*` sin query | Caché primero (nombres con hash) y límite de 150 entradas |
| Archivos fijos (manifest, iconos, favicon, offline) | Caché con revalidación en segundo plano |

Una respuesta solo se guarda si es `200`, `type: basic` y no trae `Cache-Control: private/no-store`, `Set-Cookie` ni `Content-Disposition`.

**Ciclo de vida:**
- `install`: precarga solo el shell público.
- **Sin `skipWaiting` automático.**
- `activate`: borra las cachés `sgsi-*` de otras versiones.
- Mensajes aceptados (solo si vienen del mismo origen):
  - `SKIP_WAITING`: el usuario pulsó «Actualizar».
  - `LIMPIAR_CACHES`: cierre de sesión; vacía todo y vuelve a precargar solo el shell.

**Versión:** constante `VERSION`. **Al cambiar la lógica de `sw.js` hay que incrementarla.** Cuando solo cambia el build de Vue no hace falta: los assets nuevos tienen otros nombres y el HTML siempre se pide a la red.

**Contexto seguro:** el SW solo se registra en HTTPS o en `http://localhost`. En `http://IP:8080` la aplicación funciona igual que antes, pero sin PWA.

## 4. Instalación, actualización y conexión

- **Android, Chrome y Edge:** se intercepta `beforeinstallprompt` y, con sesión iniciada, aparece un aviso discreto: «Instalar» o «Ahora no».
- **iOS (Safari):** iOS no tiene `beforeinstallprompt`. Con sesión iniciada se muestra la guía «Compartir → Agregar a inicio».
- **Si se descarta el aviso:** se guarda solo una marca de tiempo en `localStorage` (`sgsi_pwa_aviso_instalacion`) y el aviso no vuelve en 30 días. No se guarda ningún dato del usuario.
- **Detección:** el aviso no se muestra si la PWA ya está instalada (`display-mode: standalone`) ni dentro de las apps nativas (marca `SGSIUPTex-Android` / `SGSIUPTex-iOS` en el User-Agent).
- **Pantalla de bienvenida:**
  - Android la genera a partir de `name`, `background_color` e icono del manifest.
  - iOS necesita una imagen `apple-touch-startup-image` por cada tamaño de pantalla. No se generaron (sin ellas iOS muestra una pantalla blanca breve). Se puede añadir en la Fase 6 si lo deseas.
- **Actualización:** «Hay una nueva versión de SGSI UPTex. Guarda tu trabajo antes de actualizar.» con «Más tarde» / «Actualizar». Nunca se recarga a mitad de un formulario sin que el usuario lo pida. La comprobación se hace al abrir la app y cada vez que vuelve a primer plano.
- **Sin conexión:** aviso «Sin conexión. Los cambios no se guardarán hasta que vuelvas a conectarte.» Al navegar sin servidor se muestra `offline.html`.

## 5. Exportación de inventario (cambio autorizado)

| Entorno | Comportamiento |
|---------|----------------|
| Navegador y PWA | **Idéntico al anterior:** `GET` autenticado con Axios → `blob` → `<a download>`. Los errores 403/500 siguen mostrándose con el aviso de error de la pantalla. |
| App Android (User-Agent con `SGSIUPTex-Android`) | Enlace directo a `/api/v1/computadoras/exportar.xlsx?…` o `/plantilla.xlsx`, con los **mismos parámetros** (misma serialización que Axios) y el mismo nombre en `download`. La cookie de sesión autentica; el backend aplica los mismos permisos (`inventario.ver` / `inventario.gestionar`), filtros y formato. El `DownloadListener` nativo lo guardará (Fase 3). |

Se eligió esta forma, en lugar de cambiar el enlace para todos, para **conservar exactamente** el manejo de errores actual en navegadores. Limitación: en la app Android, si el servidor respondiera con un error, no aparecería el aviso dentro de la SPA; la app nativa mostrará el resultado de la descarga (Fase 3).

## 6. Problemas encontrados y resueltos

| Problema | Causa | Solución |
|----------|-------|----------|
| Los iconos en `/icons/*` respondían **404** (página de error de Apache) y, por eso, **el SW no se instalaba** (`cache.addAll` falla si falta un archivo) | La imagen `php:8.4-apache` (Debian) trae activo `mod_alias` con `Alias /icons/ "/usr/share/apache2/icons/"` | Carpeta renombrada a **`/pwa-icons/`**, sin tocar Docker. Una prueba de regresión impide volver a usar `/icons/`. |
| Las pruebas iniciales de E2E se colgaban esperando `serviceWorker.ready` | Consecuencia del punto anterior | Resuelto con lo mismo |

## 7. Validación

### 7.1 Pruebas automatizadas

| Suite | Línea base | Fase 2 |
|-------|-----------|--------|
| Backend (Pest, MySQL desechable) | 196 ✓ · 5 omitidas | **196 ✓ · 5 omitidas** (sin cambios) |
| Frontend (Vitest) | 53 ✓ | **98 ✓** (53 originales intactas + 45 nuevas) |
| Build de Vite | Correcto | **Correcto**; `dist/` incluye `manifest.webmanifest`, `sw.js`, `offline.*`, `favicon.ico`, `pwa-icons/*` |

### 7.2 E2E en Chromium contra una pila desechable (41/41)

Pila: imagen `sgsi-uptex-pruebas:fase2` + MySQL en memoria + **nginx con el `default.conf` real** (misma CSP), en `127.0.0.1:8091`. Al terminar se eliminó. Tu entorno `sgsi-uptex-*` no se tocó.

- Manifest válido (`application/manifest+json`). Los 4 iconos responden 200 con las dimensiones correctas, igual que `apple-touch-icon`, `favicon.ico` (institucional), `offline.*` y `sw.js`.
- SW registrado y `activated` con alcance `/`. **Chromium la considera instalable** (`getInstallabilityErrors` vacío; manifest sin errores).
- Login con SW activo y recorrido por Activos, Riesgos, Incidentes, Documentos, Auditorías, Cumplimiento, Inventario, Usuarios, Bitácora y Perfil.
- **Caché tras el recorrido: 86 entradas, todas `/assets/*` con hash o el shell público.** Cero entradas de `/api`, `/sanctum` o `/storage` y cero HTML de vistas.
- `localStorage` sin credenciales ni tokens. La cookie de sesión sigue `HttpOnly` y `SameSite=Lax`.
- Aviso de sin conexión. Con el servidor caído (nginx detenido) aparece la página offline, sin datos del sistema. Al reconectar, la sesión sigue activa.
- Logout: de 79 assets en caché solo quedaron los 4 que se pidieron después para pintar el login (públicos). `/api/v1/me` → **401**, así que la sesión se invalida en el servidor.
- **Sin errores de consola ni violaciones de CSP**, salvo los 401 esperados de `/me` sin sesión.
- Actualización: se publicó una versión nueva de `sw.js` → apareció el aviso → **no se activó ni recargó sola** → al pulsar «Actualizar» hubo una sola recarga y se borraron las cachés de la versión anterior.
- Guía de iOS (Safari iPhone emulado): se muestra y no reaparece tras cerrarla.
- **Comparación visual contra la línea base** en escritorio (1366×900) y Android (Pixel 7): login, dashboard, riesgos y riesgos en modo oscuro → **0 píxeles distintos en las 8 capturas.**

> Nota de método: en una ejecución salió un 0.5 % de diferencia **solo en el trazo de texto**. La causa era la carga asíncrona de Google Fonts en el momento de la captura, no un cambio de diseño. Esperando `document.fonts.ready`, el resultado fue 0 píxeles en dos ejecuciones seguidas.

### 7.3 No verificado todavía (requiere hardware o Xcode)

| Punto | Motivo | Cuándo |
|-------|--------|--------|
| Instalación real en Android (Chrome) | Necesita el emulador con `adb reverse` | Fase 3 |
| PWA en iOS (Safari, standalone, áreas seguras con `viewport-fit=cover`) | **Xcode/Simulator no instalado.** La emulación de Chromium no reproduce WebKit. | Cuando instales Xcode |
| Prueba en el entorno `sgsi-uptex-*` (puerto 8080) | Tu contenedor sigue con la imagen anterior. Para verla hay que reconstruirlo con `docker compose up -d --build` (no lo hice: cambia tu entorno en ejecución). | Cuando lo decidas |

## 8. Descargas de reportes y bitácora en iOS (análisis; **sin cambios**)

Como pediste, no se modificó nada de esto. Este es el análisis y la propuesta para tu aprobación.

### 8.1 Enlaces afectados

| Vista | Enlace | Respuesta del backend |
|-------|--------|----------------------|
| Reportes | Indicadores PDF / Excel (`target="_blank"`) | `attachment` |
| Activos | Activos PDF / Excel (`target="_blank"`) | `attachment` |
| Riesgos | Riesgos PDF / Excel (`target="_blank"`) | `attachment` |
| Bitácora | Bitácora PDF / Excel con filtros (`target="_blank"`) | `attachment` |
| Evidencias (visor) | «Abrir en pestaña» (`target="_blank"`, inline) | `inline` |
| Evidencias (visor) | «Descargar» (misma ventana, `?descargar=1`) | `attachment` |

### 8.2 Comportamiento esperado por entorno

| Entorno | Esperado | Necesita cambio en el frontend |
|---------|----------|-------------------------------|
| Safari iOS (navegador) | Abre una pestaña con las mismas cookies → descarga normal | No |
| **PWA iOS instalada (standalone)** | WebKit abre los `target="_blank"` en una **vista de Safari dentro de la app** que **no comparte las cookies** de la PWA → la petición llega sin sesión → **401 en JSON** en lugar del archivo | **Sí (propuesto)** |
| App iOS (WKWebView, Fase 4) | Lo resuelve el código nativo (`createWebViewWith` + `WKDownload`) | No |
| App Android (Fase 3) | Lo resuelve el código nativo (`setSupportMultipleWindows(false)` + `DownloadListener`) | No |

> **Esto no se ha podido verificar**: sin Xcode no hay iOS Simulator y Chromium no reproduce el comportamiento de WebKit en modo standalone. Es el comportamiento documentado y reportado de WebKit, y queda como **hipótesis por confirmar**.

### 8.3 Solución propuesta (pendiente de tu aprobación)

**Solo cuando `esIOS() && esStandalone()`** (en todos los demás entornos el comportamiento seguiría idéntico):
1. Un manejador compartido intercepta el clic en esos enlaces de descarga.
2. Pide el archivo con el cliente Axios existente (`responseType: 'blob'`, con la cookie de sesión de la PWA). Es el mismo patrón que ya usa la exportación de inventario.
3. Lo entrega con la **hoja de compartir de iOS** (`navigator.share({ files })`, que permite «Guardar en Archivos» o abrir en otra app). Si no está disponible, usa `<a download>` con el `blob`.
4. Los errores (403, 500) se muestran con el aviso de error que ya existe.

Alternativa descartada: navegar en la misma ventana a la URL del archivo. En standalone no hay botón «atrás», y un PDF inline dejaría al usuario fuera de la SPA.

### 8.4 Plan de verificación (con Xcode instalado)

1. iOS Simulator → Safari → `http://localhost:8080` (con la imagen reconstruida) → «Agregar a inicio».
2. Abrir la PWA, iniciar sesión e ir a Riesgos → «Descargar PDF». Anotar el resultado (esperado: 401).
3. Repetir en Safari normal (esperado: correcto).
4. Implementar §8.3 **solo si tú lo apruebas** y repetir los pasos 2 y 3, más la regresión completa.

## 9. Cómo probar la PWA en local

1. Reconstruir tu contenedor con el frontend nuevo (opcional, cambia tu entorno en ejecución): `docker compose up -d --build`.
2. Abrir `http://localhost:8080` en Chrome → DevTools → *Application* → *Manifest* y *Service Workers*.
3. Instalar desde el aviso o desde el icono de la barra de direcciones.
4. Probar sin conexión: DevTools → *Network* → *Offline*. Para el SW, detén el proxy con `docker stop sgsi-uptex-proxy` y luego vuelve a iniciarlo con `docker start sgsi-uptex-proxy`.
5. Para regenerar los iconos (si cambia el logotipo): ver los scripts en el apéndice A.

## Apéndice A. Regenerar iconos

Los iconos se generan desde `frontend/src/assets/logo-uptex-marca.png` con un script de Swift (AppKit) que solo escala el logotipo y lo centra sobre un lienzo cuadrado: 84 % de ancho para «any», 66 % para *maskable* y 80 % para Apple. El `.ico` se arma con un script de Python (solo biblioteca estándar). Si se quieren versionar, se pueden mover a `scripts/` en una fase posterior.
