# SGSI UPTex — Pruebas (móvil y regresión)

Este documento crece en cada fase. La §1 es la **línea base** previa a cualquier cambio móvil; las fases siguientes se comparan contra ella.

---

## 1. Línea base (antes de cualquier modificación)

| Dato | Valor |
|------|-------|
| Fecha | 2026-11-16 |
| Rama | `feature/mobile-pwa`, creada desde `main` |
| Commit | `aac9bb0` (sin cambios en archivos versionados; solo `docs/mobile/` sin rastrear) |
| Ejecutado por | Claude (sesión de implementación móvil) |

### 1.1 Resultados

| Suite | Comando | Resultado |
|-------|---------|-----------|
| Backend (Pest/PHPUnit), 26 archivos | `php artisan test` en un contenedor efímero (§1.2) | **196 pasadas, 5 omitidas, 0 fallidas** (747 aserciones, 6.6 s) |
| Frontend (Vitest), 8 archivos | `cd frontend && npm ci && npm test` | **53 pasadas, 0 fallidas** |
| Build de producción del frontend | `cd frontend && npm run build` | **Correcto** (`dist/index.html` + `dist/assets/*`) |

Las 5 omitidas son todas de `GeminiEnVivoTest`. Se omiten a propósito: solo corren con `GEMINI_EN_VIVO=1` y una clave real, y consumen cuota del proveedor. En esta ejecución `GEMINI_API_KEY` estaba vacía, así que no salió ninguna petición a Gemini.

En la salida de Vitest aparece un `AggregateError` en `stderr` de `authStore.spec.js › cerrarSesion limpia el usuario incluso si la petición al backend falla`. **Es esperado:** esa prueba provoca a propósito un fallo de red y verifica que el usuario se limpie de todas formas. La prueba pasa.

`npm ci` informó un aviso de deprecación de `glob@10.5.0`, una dependencia indirecta de las herramientas de desarrollo. No se actualizó nada (regla: no cambiar versiones sin justificación).

### 1.2 Aislamiento de la base de datos de pruebas

Las pruebas backend usan `RefreshDatabase`, que **borra y recrea** las tablas. Por eso **no** se ejecutan en el contenedor `sgsi-uptex-app` en ejecución:

- Su configuración está cacheada (`bootstrap/cache/config.php`), y la caché hace que se ignore `DB_DATABASE=sgsi_uptex_testing` de `phpunit.xml` y que se apunte a la base real `sgsi_uptex`. `tests/TestCase.php` aborta en ese caso, pero no se confía solo en esa salvaguarda.
- El usuario `sgsi_app` solo tiene permisos sobre `sgsi_uptex`; la base de pruebas no existe en el MySQL real.

Procedimiento usado. **No modifica** `.env`, `docker-compose.yml`, `Dockerfile`, los contenedores `sgsi-uptex-*` ni sus volúmenes:

```bash
# Imagen de pruebas con OTRA etiqueta (no reemplaza sgsi-uptex-app:latest).
# .dockerignore excluye .env y backups/, así que no entra ningún secreto.
docker build -t sgsi-uptex-pruebas:baseline .

# Red y MySQL desechables: datos en RAM (tmpfs), sin volúmenes ni puertos
# publicados, credenciales aleatorias; la única base es sgsi_uptex_testing.
PW=$(openssl rand -hex 16); RPW=$(openssl rand -hex 16); KEY="base64:$(openssl rand -base64 32)"
docker network create sgsi-baseline-net
docker run -d --name sgsi-baseline-mysql --network sgsi-baseline-net --tmpfs /var/lib/mysql \
  -e MYSQL_ROOT_PASSWORD=$RPW -e MYSQL_DATABASE=sgsi_uptex_testing \
  -e MYSQL_USER=sgsi_test -e MYSQL_PASSWORD=$PW \
  mysql:8.0 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
# (esperar a que acepte conexiones)

# Contenedor efímero, sin el entrypoint (no ejecuta migrate sobre nada real).
docker run --rm --network sgsi-baseline-net --entrypoint sh \
  -e APP_ENV=testing -e APP_KEY="$KEY" -e DB_CONNECTION=mysql \
  -e DB_HOST=sgsi-baseline-mysql -e DB_PORT=3306 -e DB_DATABASE=sgsi_uptex_testing \
  -e DB_USERNAME=sgsi_test -e DB_PASSWORD=$PW -e GEMINI_API_KEY= -e TZ=America/Mexico_City \
  sgsi-uptex-pruebas:baseline -c 'cp .env.example .env; php artisan config:clear && php artisan test'

# Limpieza (solo lo creado arriba)
docker rm -f sgsi-baseline-mysql && docker network rm sgsi-baseline-net
```

Verificación hecha antes de correr las pruebas: `SHOW DATABASES` en el MySQL desechable devolvió solo `information_schema`, `performance_schema` y `sgsi_uptex_testing`. La base real está en otra red Docker (`sgsi_network`) con otras credenciales, así que es inalcanzable desde este contenedor. Al terminar, los contenedores `sgsi-uptex-*` seguían `Up (healthy)`.

La imagen `sgsi-uptex-pruebas:baseline` se conserva para repetir la comparación. Se puede borrar con `docker rmi sgsi-uptex-pruebas:baseline`.

### 1.3 Cómo repetir la regresión después de cada cambio

1. `docker build -t sgsi-uptex-pruebas:<fase> .`, y el mismo procedimiento de §1.2 cambiando la etiqueta.
2. `cd frontend && npm test && npm run build`.
3. Comparar con la §1.1: **cualquier prueba que pase de ✓ a ✗ es una regresión** y detiene el trabajo.

---

## 2. Fase 2 — PWA (2026-11-16)

| Suite | Línea base (§1) | Fase 2 | Regresiones |
|-------|-----------------|--------|-------------|
| Backend (Pest) — imagen `sgsi-uptex-pruebas:fase2`, MySQL desechable (§1.2) | 196 ✓ · 5 omitidas | 196 ✓ · 5 omitidas | **Ninguna** |
| Frontend (Vitest) | 53 ✓ | 98 ✓ (53 originales + 45 nuevas) | **Ninguna** |
| Build de Vite | Correcto | Correcto | — |
| E2E PWA en Chromium (pila desechable con nginx/CSP reales) | — | **41/41** | — |
| Comparación visual píxel a píxel contra la línea base (8 capturas) | — | **0 px distintos** | **Ninguna** |

Pruebas nuevas:
- `src/__tests__/serviceWorker.spec.js` (25): ejecuta el `public/sw.js` real con `node:vm` y verifica que las rutas privadas no se interceptan ni se guardan, que las respuestas `private`/`no-store`/`Content-Disposition`/`Set-Cookie` no se almacenan, el fallback offline, la limpieza al cerrar sesión, los mensajes de otro origen y que no se usa `/icons/`.
- `src/__tests__/pwa.spec.js` (15): detección de entorno, registro solo en contexto seguro, actualización con confirmación, instalación, guía de iOS, conexión y limpieza de cachés.
- `src/__tests__/inventarioDescarga.spec.js` (5): el flujo original se conserva en el navegador y el enlace directo solo se usa en la app Android.

E2E: el script `pwa-e2e.mjs` (Playwright en el scratchpad, **no** es una dependencia del proyecto) levanta dos pilas desechables (línea base y fase 2) con `pila.sh`. El detalle de lo verificado está en `pwa-implementation.md` §7.2.

Particularidades del método (no son fallos del sistema):
- `context.setOffline()` de Playwright no afecta las peticiones del Service Worker. La caída real se simula deteniendo el nginx desechable.
- En las capturas hay que esperar `document.fonts.ready` (Google Fonts); si no, el texto puede salir con la fuente de respaldo.
- En las pilas desechables `APP_NAME` no está definido, así que la cookie se llama `laravel-session`.

Pendiente (sin hardware o herramientas): PWA en iOS (sin Xcode) e instalación real en el emulador Android (Fase 3).

---

## 3. Fase 3 — Android (2026-11-16)

| Suite | Resultado |
|-------|-----------|
| Unitarias JVM Android (`android/`: `./gradlew testDebugUnitTest`) | **37/37** |
| Lint Android | **0 errores** (2 avisos de versiones nuevas de Gradle/AGP, aceptados) |
| Instrumentadas en el emulador Pixel 8, API 37 (`AppTest`, `DescargasTest`, `ArchivosTest`) | **18/18** |
| Orquestadas (`OrquestadasTest` + `android/scripts/pruebas-orquestadas.sh`) | **7/7** (8 ejecuciones) |
| Regresión frontend (Vitest) | **98/98** (sin cambios en la Fase 3) |
| PWA de la Fase 2 | 26/26 archivos idénticos al punto de recuperación |
| Backend | Sin cambios (`git diff` vacío en `app/`, `routes/`, `database/`, `config/`, Docker) |

Backend de las pruebas Android: pila desechable `sgsi-uptex-pruebas:fase2` (MySQL en memoria, nginx con la CSP real, usuario de prueba con contraseña aleatoria) en `localhost:8091` vía `adb reverse`. Se eliminó al terminar.

Verificación de auditoría: `exportaciones_log` pasó de 0 a **1** registro tras 1 descarga de PDF desde la app, es decir, sin peticiones duplicadas.

Pendiente: ejecución en un emulador **Android 10 (API 29)** (imagen no instalada; ver `android-implementation.md` §B5-L1) y en un teléfono físico.

Detalle completo: `android-implementation.md` §B4.

---

## 4. Android — Etapas 1 y 2 (validación y mejoras E1–E5) · 2026-11-16

| Suite | Resultado |
|-------|-----------|
| Unitarias JVM (`./gradlew testDebugUnitTest`) | **43/43** |
| Lint debug y QA | **0 errores** |
| Instrumentadas debug (por clase con `suite.sh`) | **22/22** |
| Instrumentadas QA con R8 (`-Psgsi.testBuildType=qa -Psgsi.qa.paraPruebas=true`) | **22/22** (2 reintentos por pérdida de conexión de `adb`, no por fallos) |
| Orquestadas (`android/scripts/pruebas-orquestadas.sh`, con `SGSI_SSL_PUERTO` y `SGSI_CMD_BORRAR_SESIONES`) | **7/7** |
| Prueba de humo QA fiel (desde la Mac, sin código de prueba en el APK) | **12/12** |
| Frontend y PWA (Vitest) | **98/98** (sin cambios en el frontend) |
| Visual del contenido web (CDP, antes/después) | 0 px en Riesgos e Incidentes; Dashboard solo difiere en el saludo según la hora |
| Dependencias | OSV.dev: 0 vulnerabilidades (74 artefactos Android); `npm audit --omit=dev`: 0 |

Métodos nuevos de prueba, sin código adicional en la app:
- **Depuración remota del WebView vía CDP**, solo en la build de depuración: `adb forward tcp:9333 localabstract:webview_devtools_remote_<pid>` + `chromium.connectOverCDP`. Sirve para inspeccionar el DOM y tomar capturas del contenido sin los artefactos del emulador.
- **Toques reales con el árbol de accesibilidad** (`uiautomator dump`) para conducir la app desde la Mac, también la QA no depurable.
- **Color real de la barra de estado** leído de `screencap` en bruto (RGBA).
- **Consultas de red contadas en los logs del nginx desechable** (verificación de E1).

Inestabilidad del entorno observada: con Android Studio abierto, el servidor `adb` se reinició varias veces durante ejecuciones largas. Ejecutar la suite **por clase** y repetir solo ante pérdida de conexión evita falsos negativos.

Detalle completo: `android-implementation.md` Parte D.
