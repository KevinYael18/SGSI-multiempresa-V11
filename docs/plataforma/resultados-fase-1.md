# Resultados de la Fase 1 multiempresa — Organizaciones, membresías y contexto

> **Fecha:** 2026-11-26 (UTC) · **Rama:** `feature/multiempresa-f1` (local, **sin upstream y sin push**) · base `793d3f4` (commit documental) sobre `09e5708`.
> **Autorización:** IF-11, otorgada por el responsable del proyecto el 2026-11-26: F1 solo en local, commits locales en esta rama, sin push, sin despliegue y sin F2.
> **Estado: F1 CERRADA el 2026-11-26** (§10), tras la prueba manual del responsable en web y PWA. La F2 **no** está iniciada ni autorizada.
> **Referencias:** [plan](plan-implementacion-multiempresa.md) (F1 y dependencias F1–F2) · [diseño](diseno-arquitectonico-multiempresa.md) §10, §11, §13 y §34 · ADR-02, ADR-06, ADR-24 y ADR-25 · [preflight](preflight-fase-1.md).

## 1. Resultado

**Estado final (2026-11-26): F1 CERRADA.** Se cumplen todos los criterios de aceptación, incluida la prueba manual de login en web y PWA, que hizo el responsable en el entorno activo (§10). La F2 **no** se ha iniciado.

*Estado anterior (registro):* la F1 estaba implementada y verificada en local, a falta de la prueba manual en web y PWA, que requería autorización para el entorno activo. Se autorizó y se hizo según el §9 y el §10.

| Verificación | Resultado |
|--------------|-----------|
| Suite backend (Pest), aislada, imagen de `eb833c9` | **394 pasaron, 5 omitidas, 0 fallas** (1 541 aserciones). Antes de la F1: 373 + 5; las 21 nuevas son de la F1 |
| Suite frontend (Vitest), desde `git archive HEAD` | **15 archivos, 137 pasaron, 0 fallas** (127 anteriores + 10 nuevas) |
| Compilación de producción de la SPA (`vite build`) | correcta |
| Migraciones sobre una **copia restaurada** de UPTex | MT-01 y MT-04 aplicadas; 9 membresías = 9 usuarios; 0 desincronizadas; reversión exacta (§4) |
| **Pila completa desechable** (imagen final + copia de UPTex + storage restaurado) | `healthy`; `/api/health` 200; SPA 200; los 8 usuarios activos entran automáticamente a su organización; el suspendido, sin contexto |
| Base de datos activa | **sin cambios**: 63 tablas, 62 migraciones; las 2 migraciones nuevas **no** están registradas |
| Contenedores activos | sin reiniciar ni recrear (mismos `StartedAt`) |
| `main`, `feature/configurable-sgsi-platform`, remotos | sin cambios; `v10/main` sigue en `09e5708` |

## 2. Commits de la rama (locales)

| Commit | Contenido |
|--------|-----------|
| `793d3f4` | docs: preflight de la F1, línea base y decisiones P-8…P-10 (en `feature/configurable-sgsi-platform`; la rama de la F1 parte de aquí) |
| `bc49838` | MT-01, MT-04, modelo `Membresia`, enums y sincronización de la membresía principal |
| `f8cfee9` | contexto organizacional en el servidor (contexto, selector, middleware, endpoint, login y `/me`) + 21 pruebas Pest |
| `eb833c9` | SPA: store, cabecera `X-Organizacion-Esperada`, selector, guard y menú + 10 pruebas Vitest |
| (este) | documentación de resultados |

Cada commit se probó antes de hacerse (§5). Ninguno contiene archivos de Android, PWA, manifest, `Dockerfile`, Compose, `.env` ni secretos (comprobado con `git diff --name-only`).

## 3. Cambios realizados

### 3.1 Base de datos (migraciones creadas, **no ejecutadas en la BD activa**)
| Migración | Contenido | Reversión |
|-----------|-----------|-----------|
| `2026_11_26_000001_add_estado_to_organizaciones_table` (MT-01) | `organizaciones`: `estado` (`activa` por defecto, índice), `estado_cambiado_en`, `estado_cambiado_por` (FK `usuarios` SET NULL, según diseño §10.1), `motivo_estado`, `baja_programada_para`, `limites` (JSON) | `down()` elimina las columnas |
| `2026_11_26_000002_create_organizacion_membresias_table` (MT-04) | `organizacion_membresias`: `uuid`; `organizacion_id`, `usuario_id`, `rol_id` (**FK simple** a `roles(id)`) y `invitada_por`, `suspendida_por`, `revocada_por`, todas **RESTRICT**; `estado`; trazas; `version_acceso`; `UNIQUE(organizacion_id, usuario_id)`, `UNIQUE(organizacion_id, id)`, índice `(usuario_id, estado)`. **Backfill** de una membresía por usuario (incluidos los suspendidos y los de borrado lógico) con verificación del invariante; si algo no cuadra, elimina la tabla y falla sin registrarse | `down()` elimina la tabla |

No se modificaron `roles`, `usuarios` ni ninguna tabla de dominio. Los nombres no coinciden con ninguna de las 62 migraciones registradas.

### 3.2 Backend
| Archivo | Cambio |
|---------|--------|
| `app/Enums/EstadoOrganizacion.php`, `EstadoMembresia.php` | estados del diseño §10.2 y §11.1; en la F1 solo `activa` es operable |
| `app/Models/Membresia.php` | modelo nuevo; `organizacion_id` y `usuario_id` inmutables; `version_acceso + 1` al cambiar el rol o el estado |
| `app/Models/Organizacion.php` | casts de estado, `esOperable()`, `membresias()` |
| `app/Models/Usuario.php` | `membresias()`, `membresiasOperables()`, `save()` transaccional y eventos de sincronización |
| `app/Services/Organizacion/SincronizacionMembresiaPrincipal.php` | invariante de la F1: el rol y el estado de la cuenta se copian a su membresía de la organización principal **en la misma transacción**; una membresía revocada no se reactiva |
| `app/Support/ContextoOrganizacion.php` | contexto de la petición (`scoped`): `establecer`, `limpiar`, `exigir` (*fail-closed*), `ejecutarEn` (restaura el anterior aunque falle) |
| `app/Services/Organizacion/SelectorOrganizacion.php` | regla de una, varias o ninguna membresía; cambio con sesión y CSRF regenerados y bitácora; resumen para la SPA |
| `app/Http/Middleware/ResolverOrganizacionActiva.php` | valida la membresía y la organización en **cada** petición; 409 `CONTEXTO_CAMBIADO`; modo `opcional` |
| `app/Http/Controllers/Api/V1/ContextoOrganizacionController.php` | `POST /api/v1/contexto/organizacion` |
| `app/Http/Responses/RespuestaSesion.php` | respuesta de login, `/me` y cambio: los campos de siempre **más** `organizacion_activa`, `organizaciones`, `requiere_seleccion_organizacion` y `sin_organizaciones` (aditivo) |
| `app/Http/Controllers/Api/V1/AuthController.php` | activa la organización al iniciar sesión (con o sin 2FA); `/me` con contexto |
| `app/Services/Organizacion/OrganizacionService.php` | `actual()` devuelve la organización del contexto; `olvidar()` la refresca |
| `app/Providers/RepositoryServiceProvider.php` | `scoped(ContextoOrganizacion)` |
| `routes/api_v1.php` | `/logout`, `/me` y `/contexto/organizacion` en un grupo con el middleware en modo opcional; el resto de rutas autenticadas, con el middleware estricto |
| 5 excepciones nuevas | `CONTEXTO_ORGANIZACIONAL_REQUERIDO`, `SELECCION_ORGANIZACION_REQUERIDA` y `SIN_ORGANIZACIONES` (403), `ORGANIZACION_NO_DISPONIBLE` (403, sin revelar si la organización existe) y `CONTEXTO_CAMBIADO` (409) |

### 3.3 Frontend
| Archivo | Cambio |
|---------|--------|
| `src/stores/organizacion.js` | `activa`, `disponibles`, `requiereSeleccion`, `sinOrganizaciones`, `puedeCambiar`, `necesitaSelector`, `aplicarSesion()`, `cambiarOrganizacion()` |
| `src/stores/auth.js` | traslada el contexto al store tras login, 2FA y `/me` |
| `src/api/http.js` | `X-Organizacion-Esperada` en cada petición; evento `sgsi:contexto-organizacion` |
| `src/api/organizacion.js` | `cambiarActiva(uuid)` |
| `src/main.js` | 409 → recarga; sin selección o sin organizaciones → selector |
| `src/router/index.js` | ruta `/seleccionar-organizacion` y guard |
| `src/views/auth/SeleccionOrganizacionView.vue` | vista nueva (selector y «Sin organizaciones disponibles»); tras elegir, recarga completa |
| `src/components/layout/Topbar.vue` | «Cambiar organización» en el menú, **solo** si hay más de una |

Con una sola organización (UPTex) no aparece ningún elemento nuevo y la navegación es la misma de antes.

### 3.4 Pruebas nuevas
- **Pest** (`tests/Feature/MultiempresaF1Test.php`, 21): ACC-01…04, CTX-01 (2), CTX-02, CTX-03 (2), CTX-04, CTX-05, MEM-02, MEM-04 (revocación de la membresía y suspensión de la organización), MEM-06, MEM-07 (2), inmutabilidad de la membresía, contexto *fail-closed* y `ejecutarEn`, `actual()` con y sin contexto, y que el contexto no pasa a la petición siguiente. Escenario de **fábrica** del diseño §34 (A, B y C suspendida; ana, beto, carla, fede y gaby).
- **Vitest** (`src/__tests__/multiempresaContexto.spec.js`, 10): una, varias o ninguna organización, compatibilidad con respuestas sin contexto, cabecera esperada, cambio de organización, eventos de los tres códigos y login con `/me`.

## 4. Ensayos sobre copias de UPTex (nunca sobre la BD activa)

Antes de los ensayos se tomó un **respaldo nuevo** fuera del proyecto: `~/Respaldos/SGSI-UPTex/f1-20261126T040718Z/` (volcado de la BD y `storage_data`, con manifiesto SHA-256). Todo se hizo en MySQL desechable (`tmpfs`, red `--internal`).

| Ensayo | Resultado |
|--------|-----------|
| `migrate` (imagen del incremento 1) | 2 migraciones pendientes → aplicadas. Solo cambian `migrations`, `organizaciones` (columnas nuevas, mismas filas) y `organizacion_membresias` (nueva). Las otras 61 tablas quedan con el mismo CHECKSUM |
| Invariante | **9 membresías, 1 suspendida, 9 usuarios, 0 con rol distinto, 0 con estado distinto, 1 organización** |
| FK de la tabla nueva | las 6 en `RESTRICT` |
| Sincronización por Eloquent en la copia | al cambiar un rol se actualiza la membresía (`version_acceso` 2); al restaurarlo, vuelve |
| `migrate:rollback --step=2` | el esquema vuelve **exactamente** a la huella de la línea base (`583e5ef0…`, `UPTEX-ESQ-62-583e5ef0`) |
| Segunda ejecución | idempotente: se aplica de nuevo sin errores |
| Pila completa con la imagen final (`eb833c9`) | el `entrypoint` aplica las 2 migraciones; `healthy`; `/api/health` 200; SPA 200; `/api/v1/me` y rutas de negocio sin sesión → 401; los 8 usuarios activos resuelven la organización `principal`; el usuario 122 (suspendido y con borrado lógico) queda sin contexto |

**Línea base al cerrar (2026-11-26 04:56 UTC):** frente a [linea-base-uptex.md](linea-base-uptex.md), la única diferencia de la BD activa es `health_check_log` (clase V, volátil: 4 123 → 4 264).

## 5. Criterios de la F1

| Criterio (plan F1) | Estado | Evidencia |
|--------------------|--------|-----------|
| Nombres de migración comprobados contra las 62 | ✅ | §3.1; 0 registradas en la BD activa |
| Cada migración ensayada antes sobre una copia restaurada | ✅ | §4 |
| Línea base y respaldo recapturados antes de la primera migración | ✅ | respaldo `f1-20261126T040718Z`; línea base de cierre §4 |
| 9 membresías = 9 usuarios, mismo rol, suspendidos → `suspendida` | ✅ | §4 |
| `UNIQUE(organizacion_id, usuario_id)` creada y probada | ✅ | MEM-02 |
| Ninguna FK nueva hacia `usuarios` con `SET NULL` o `CASCADE` en las tablas nuevas (ADR-25) | ✅ | §4 (6 × RESTRICT). `organizaciones.estado_cambiado_por` es SET NULL por diseño §10.1: columna de trazabilidad de una tabla **existente**, fuera del alcance de ADR-25 |
| Con una sola organización el login de UPTex no cambia | ✅ | ACC-01; pila completa (§4); Vitest |
| Pruebas ACC-01…04, CTX-01…05, MEM-02, MEM-04, MEM-06, MEM-07 | ✅ | §3.4 |
| Suite base sin cambiar expectativas (R-01) | ✅ | 373 anteriores siguen en verde sin modificarse |
| **Prueba manual de login en web y PWA** | ✅ (2026-11-26) | intervención autorizada (§9) y prueba humana del responsable (§10) |

## 6. Desviaciones y precisiones respecto al plan (todas dentro del alcance de la F1)

| # | Plan o diseño | Implementación | Motivo |
|---|---------------|----------------|--------|
| D-1 | `OrganizacionService::actual()` «delega en `exigir()`» (§13.1) | usa el contexto si existe; si no, conserva el comportamiento anterior | los jobs, el scheduler, la consola y la marca pública reciben contexto hasta la F7 y la F9 (ADR-23). Exigirlo ya los rompería. Todas las rutas de negocio **sí** exigen contexto (middleware estricto) |
| D-2 | Sincronización en `GestionCuentasService` | en los eventos del modelo `Usuario`, con `save()` transaccional | cubre todos los caminos de alta y cambio (servicio, comando, seeders y factories) en la misma transacción. Se retira en la F2 |
| D-3 | Caché de membresía ≤ 60 s (§13.1) | sin caché: lectura por índice en cada petición | más estricto: una revocación o suspensión surte efecto en la siguiente petición |
| D-4 | `en_configuracion` accesible para su administrador (§10.2) | en la F1 solo `activa` es operable | identificar al administrador de una organización requiere `clave_sistema` (F2). Además, las organizaciones `en_configuracion` se crean en la F9a. Hoy no existe ninguna |
| D-5 | Regla §11.3 al fallar la validación | si la organización **guardada** en la sesión deja de ser válida, **no** se cambia sola a otra: 403 y la persona elige de nuevo | evita que una operación pensada para A se ejecute en B. La activación automática solo ocurre cuando la sesión no tenía organización (login o sesión anterior a la F1) |
| D-6 | MEM-04 «ana revoca a beto» | la prueba cambia el estado directamente | el endpoint de revocación de membresías es de la F2 (P-1); allí MEM-04 se repetirá con el endpoint |
| D-7 | `sinContexto()` (§13.1) | no implementado | solo lo usa la plataforma (F9a) |
| D-8 | `GET /auth/me` | la ruta real es `GET /api/v1/me` (sin cambios de contrato) | ya documentado en el plan |
| D-9 | Registro del middleware | en `routes/api_v1.php` (versionado), no en `bootstrap/app.php` | `bootstrap/app.php` lo genera el `Dockerfile` (R-5 del preflight) |
| D-10 | Bitácora del cambio de organización «en org origen y destino» | un evento en la organización destino con `desde_organizacion_id`; los intentos denegados, en la cuenta | `activity_log` aún no tiene `organizacion_id` (MT-08, F4) |

Ninguna desviación contradice las ADR. D-1 y D-4 se resuelven en las fases indicadas.

## 7. Riesgos pendientes

| Riesgo | Situación | Mitigación o siguiente paso |
|--------|-----------|-----------------------------|
| ~~La prueba manual en web y PWA no se ha hecho~~ | **resuelto (2026-11-26):** contenedor reconstruido desde la rama y 2 migraciones aplicadas (§9); prueba humana correcta (§10) | — |
| Sesiones abiertas al desplegar | sin organización en la sesión: se activa la única membresía en la siguiente petición (D-5) | cubierto por la pila completa y ACC-01 |
| En la F1 la BD no garantiza que el rol de la membresía sea de su organización | aceptado en ADR-24 | una sola organización real; MT-03B en la F2 |
| Desincronización `usuarios` ↔ membresía | invariante por transacción, probado (MEM-07) | se verifica de nuevo antes de MT-03 (F2) |
| Escrituras directas por SQL en `usuarios.rol_id` o `estado` | no pasan por Eloquent y no se sincronizan | ninguna en el código actual (comprobado). Criterio de bloqueo §20 del diseño |
| Esquema de pruebas ≠ esquema real | 13 tablas de producción no las crean las migraciones del repositorio | los ensayos se hicieron también sobre copias reales (§4) |
| Avisos de estilo (Pint) en líneas que ya existían | `Usuario.php`, `AuthController.php`, `routes/api_v1.php` y el provider ya fallaban en `09e5708` | no se corrigieron, para no mezclar cambios ajenos a la F1 |
| El respaldo está en el mismo disco y contiene secretos | — | copia cifrada externa (recomendación del preflight) |

## 8. Cómo reproducir las verificaciones

```sh
# Pest aislado (red propia, MySQL tmpfs)
docker build -t sgsi-uptex-pruebas:f1-$(git rev-parse --short HEAD) .
scripts/pruebas/backend-aislado.sh sgsi-uptex-pruebas:f1-$(git rev-parse --short HEAD)
# Solo la F1
scripts/pruebas/backend-aislado.sh sgsi-uptex-pruebas:f1-<sha> tests/Feature/MultiempresaF1Test.php
# Vitest desde el commit
git archive HEAD frontend | tar -x -C <tmp>; docker run --rm -v <tmp>/frontend:/w -w /w node:20 sh -c 'npm ci && npx vitest run'
```

El ensayo de migraciones y la pila completa siguen el procedimiento del [preflight](preflight-fase-1.md) §3.2, sobre el volcado de `~/Respaldos/SGSI-UPTex/f1-20261126T040718Z/`.

## 9. Intervención en el entorno activo y prueba manual (2026-11-26, autorizada)

**Autorización:** prueba manual de la F1 en el entorno activo, emitida por el responsable el 2026-11-26. Alcance: respaldo, las 2 migraciones de la F1 y la recreación **solo** de `sgsi-uptex-app`. Sin push, sin `main`, sin F2 y sin APK.

| Etapa | Hora (UTC) | Resultado |
|-------|------------|-----------|
| Respaldo previo completo | 05:01:57 | `~/Respaldos/SGSI-UPTex/f1-prueba-manual-20261126T050157Z/`: BD, `storage_data` (con `.app_key`), `logs_data`, bundle de Git, `.env` y certificados (permisos 600/700), estado de los contenedores e ID de la imagen anterior. Manifiesto SHA-256 sin fallos |
| Verificación del respaldo | 05:02 | restaurado en un entorno aislado (`--internal`, `tmpfs`): **63 tablas idénticas** (conteos y CHECKSUM), storage (12) y logs (10) idénticos archivo por archivo, y el bundle contiene `1d57a13` |
| Imagen anterior conservada | 05:02 | etiqueta `sgsi-uptex-app:pre-f1-20261126` (`ad63c807…`) para poder volver atrás; no se borró ninguna imagen |
| Imagen nueva | 05:02 | `docker compose build app` desde `1d57a13` → `1b67ad62…`; el contenedor en ejecución no se tocó |
| Verificación previa a migrar | 05:03 | las 2 migraciones de la imagen son byte a byte las del repositorio y las ensayadas (`bc49838`); `migrate:status` contra la BD activa: **solo esas 2 pendientes**. `usuarios`, `roles` y `organizaciones` iguales que en la copia ensayada |
| Migraciones | 05:03:20 | `migrate --force` con las **dos rutas explícitas** (contenedor de un solo uso sin `entrypoint`) → lote **12**. Resultado **idéntico al ensayo**: huella de esquema `4e371da0…`, CHECKSUM de `organizaciones` y `migrations` iguales a los de la copia; 9 membresías, 1 suspendida, 0 desincronizadas; 6 FK en RESTRICT. Ninguna otra tabla cambió (salvo `health_check_log`, volátil) |
| Recreación | 05:03:36 | `docker compose up -d --no-deps --no-build app`: **solo** `sgsi-uptex-app`. `entrypoint`: «Nothing to migrate»; `healthy`. Proxy, MySQL y mailpit siguen con su inicio del 2026-11-25 18:40 UTC. No se tocaron volúmenes, redes, `.env` ni secretos. nginx vuelve a resolver `app` cada 10 s, así que no hubo que reiniciarlo |

### 9.1 Pruebas

| Prueba | Método | Resultado |
|--------|--------|-----------|
| SPA y rutas (`/`, `/login`, `/seleccionar-organizacion`) | HTTPS a través del proxy | 200; el bundle servido incluye el selector y `X-Organizacion-Esperada` |
| PWA: `manifest.webmanifest`, `sw.js`, `offline.html` y assets | HTTPS a través del proxy | 200 (`application/manifest+json`); el Service Worker **nunca** guarda `/api` ni `/sanctum` (no hay contexto en la caché) |
| Marca pública (`/organizacion/publica`, `tema.css`) | HTTPS | 200 |
| CSRF y login | `csrf-cookie` 204; `POST /login` con un correo **inexistente** → 401 «Credenciales inválidas» | correcto, sin escribir nada en cuentas reales |
| Sin sesión | `/me` y `/activos` | 401 |
| **9 usuarios reales × 12 rutas habituales** (me, contexto, dashboard, activos, riesgos, incidentes, auditorías, documentos, controles, notificaciones, búsqueda, indicadores), solo GET | kernel HTTP de la aplicación en el contenedor activo, comparado con la **imagen anterior** en un contenedor efímero | **108 de 108 códigos idénticos antes y después** (permisos por rol sin cambios); identidad verificada en cada `/me`; los 8 activos con su organización asignada automáticamente |
| Usuario suspendido (u122, además con borrado lógico) | igual | **403 `CUENTA_SUSPENDIDA` en las 12 rutas**, antes y después |
| Pestaña con otra organización esperada | `X-Organizacion-Esperada` | correcta → 200; distinta → **409 `CONTEXTO_CAMBIADO`** |
| Procesos | `ps` en el contenedor | Apache, `queue:work` y `schedule:work` en ejecución; `failed_jobs` = 0 |
| Datos tras las pruebas | conteos y CHECKSUM de las 64 tablas | solo cambian `cache` (48 → 50), `health_check_log` y `sessions` (+7 sesiones **anónimas** creadas por las peticiones HTTP de la prueba, que caducan solas). **0** registros nuevos en `activity_log`; ningún dato de dominio cambió |

### 9.2 Lo que no pudo verificarse en la intervención (resuelto en el §10)
- **Login real en el navegador web y en la PWA instalada.** No hay credenciales disponibles: la contraseña de administrador del `.env` **ya no coincide** con la de su usuario (se comprobó con `Hash::check`, sin intentos de login). No se probaron contraseñas para no generar `login_fallido` ni bloqueos en cuentas reales.
- **Selección explícita de organización en la interfaz.** UPTex tiene una sola organización, así que la SPA nunca muestra el selector. Llamar al endpoint escribiría en la bitácora real. El flujo está cubierto por las pruebas automatizadas (CTX-03 y CTX-05, ACC-02 y Vitest).

En ese momento la F1 no se declaró cerrada. La prueba humana se completó después (§10).

### 9.3 Rollback disponible
1. `docker compose run --rm --no-deps -T --entrypoint php app artisan migrate:rollback --step=1 --force` (deshace el lote 12: las 2 migraciones de la F1; ensayado en copia).
2. `docker tag sgsi-uptex-app:pre-f1-20261126 sgsi-uptex-app:latest && docker compose up -d --no-deps --no-build app`.
3. Si hiciera falta: restaurar desde el respaldo `f1-prueba-manual-20261126T050157Z`.

### 9.4 Observaciones
- Las excepciones de dominio esperadas (`CuentaSuspendida`, `ContextoCambiado`) se registran con nivel ERROR en `laravel.log`. Es un comportamiento anterior a la F1 (el historial tenía 53 de `CuentaSuspendida`). No se cambió.

## 10. Cierre formal de la F1 (2026-11-26)

### 10.1 Prueba manual del responsable (entorno activo, `https://localhost:8443`)

| Prueba | Resultado informado |
|--------|---------------------|
| Login web | ✅ correcto |
| Acceso directo al dashboard (sin selector) | ✅ correcto |
| Navegación por activos | ✅ correcta |
| Navegación por riesgos | ✅ correcta |
| Navegación por incidentes | ✅ correcta |
| Acceso al perfil | ✅ correcto |
| Login en la PWA | ✅ correcto |
| Navegación en la PWA | ✅ correcta |
| Selector de organizaciones | ✅ no aparece, como corresponde a una sola organización |
| Opción «Cambiar organización» en el menú | ✅ no aparece |
| Cierre de sesión | ✅ correcto |

### 10.2 Criterio de aceptación de la F1 (plan)

| Criterio | Estado | Evidencia |
|----------|--------|-----------|
| Suite completa en verde | ✅ | Pest 394 ✓ / 5 omitidas; Vitest 137 ✓ (§1) |
| Matriz F1 en verde | ✅ | ACC-01…04, CTX-01…05, MEM-02, MEM-04, MEM-06, MEM-07 (§3.4) |
| Invariante de membresías (9 = 9, mismo rol) | ✅ | ensayo (§4) y BD activa (§9) |
| Prueba manual de login en web y PWA | ✅ | §10.1 |
| Sin regresiones | ✅ | 108/108 respuestas idénticas antes y después (§9.1) y prueba humana (§10.1) |

**La F1 queda cerrada.** Resultado esperado del plan alcanzado: la sesión conoce su organización y todo lo demás sigue igual.

### 10.3 Estado al cierre
- **Código:** rama local `feature/multiempresa-f1`, sin upstream y **sin push**. `main` y `feature/configurable-sgsi-platform` sin cambios; GitHub (`v10/main`) sigue en `09e5708`.
- **Entorno activo:** `sgsi-uptex-app` con la imagen de la F1 (`1b67ad62…`); la imagen anterior está conservada como `sgsi-uptex-app:pre-f1-20261126`. BD con 64 tablas y 64 migraciones (lote 12 = MT-01 y MT-04).
- **Respaldo previo verificado:** `~/Respaldos/SGSI-UPTex/f1-prueba-manual-20261126T050157Z/`. El rollback sigue disponible (§9.3).
- **Riesgos que pasan a la F2:**
  - durante la F1 la BD no garantiza que el rol de la membresía sea de su organización (ADR-24; lo resuelve MT-03B);
  - el invariante `usuarios` ↔ membresía se verifica antes de MT-03;
  - MEM-04 se repetirá con el endpoint de revocación;
  - PD-02 debe resolverse antes de la F2.
- **Fuera de las fases:** la contraseña de administrador del `.env` no coincide con la del usuario 115 (no afecta al sistema). Las excepciones de dominio esperadas se registran con nivel ERROR (comportamiento anterior a la F1).
- **Siguiente paso:** la **F2 requiere una autorización independiente**. No se ha iniciado.
