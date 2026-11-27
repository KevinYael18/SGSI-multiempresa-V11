# Plan de implementación — Plataforma multiempresa

> Especificación: [diseno-arquitectonico-multiempresa.md](diseno-arquitectonico-multiempresa.md) · Decisiones: [ADR](decisiones-arquitectonicas-multiempresa.md).
> **Estado: F1 cerrada (2026-11-26); F2 implementada en local (2026-11-27, [resultados](resultados-fase-2.md)), pendiente de autorizar su intervención en el entorno activo; F3 y siguientes no iniciadas.** **Revisión 1.1 (2026-11-25):** diseño aprobado; decisiones P-1…P-7 incorporadas. **Revisión 1.2 (2026-11-26):** resultado del [preflight](preflight-fase-1.md): P-8 (membresía con FK de rol simple en la F1 y compuesta en la F2; invitaciones a la F2), P-9 (`RESTRICT` en `accesos_soporte`; MT-13 en la F9b), P-10 (APK fuera de prioridades), 63 tablas ([línea base](linea-base-uptex.md)). La F1 comienza solo cuando se cumplan los [criterios de inicio](#criterios-para-autorizar-el-inicio-de-la-fase-1).
> **Reglas que aplican a todas las fases:**
> - sin commit, push ni despliegue sin autorización;
> - sin dependencias nuevas (todo con Laravel nativo);
> - backup antes de cualquier migración;
> - cada fase termina con la suite completa en verde (hoy 373 Pest y 127 Vitest) **sin cambiar expectativas funcionales existentes**;
> - **no se crea una segunda organización real antes de cerrar la fase 10**;
> - **la APK no forma parte del alcance (P-10):** no se firma, reconstruye, distribuye ni prueba, y no se tocan archivos de Android salvo una dependencia indispensable de la web, informada antes. Las validaciones manuales son en web y PWA.

## Grafo de dependencias

```mermaid
flowchart LR
    F0[F0 Aprobación y línea base] --> F1[F1 Organizaciones, membresías, contexto]
    F1 --> F2[F2 Roles, permisos, operador, 2FA, suspensión]
    F2 --> F3[F3 Infraestructura de aislamiento - inactiva]
    F3 --> F4[F4 Migración de datos UPTex]
    F4 --> F5[F5 Aislamiento de módulos]
    F5 --> F6[F6 Archivos]
    F5 --> F7[F7 Caché, jobs, notificaciones, bitácora, IP y proxies]
    F7 --> F8[F8 IA]
    F5 --> F8
    F2 --> F9[F9 Panel de plataforma + acceso de soporte]
    F5 --> F9
    F7 --> F9
    F6 --> F10[F10 Pruebas de seguridad y aislamiento]
    F8 --> F10
    F9 --> F10
    F10 --> F11[F11 Documentación y despliegue]
```

---

## F0 · Aprobación del diseño y línea base
- **Objetivo:** decisiones aprobadas y un punto de restauración verificado.
- **Requisitos previos:** ninguno.
- **Componentes y archivos:** solo documentos; `scripts/backup.sh`; consultas de solo lectura.
- **Cambios en BD:** ninguno.
- **Checklist:**
  - [x] ADR-01…25 revisadas y *Aceptadas (diseño)*; P-1…P-10 resueltas (diseño §39).
  - [ ] Origen de las 13 migraciones ajenas y de las tablas CVE confirmado por escrito (de las 16 sin archivo, 3 ya están explicadas: las genera el esqueleto de Laravel al construir la imagen; [preflight](preflight-fase-1.md) §6.1). Se exige antes de la F3.
  - [ ] Intento de recuperar los 7 archivos faltantes de UPTex; resultado documentado.
  - [x] Línea base de anomalías de archivos documentada: [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) (A1–A7, B1–B7, C1), capturada el 2026-11-26 03:05 UTC.
  - [x] Esa línea base aprobada por el responsable el 2026-11-26, tras las correcciones de redacción (IF-04; revisión 1.1 del documento, §9).
  - [x] Backup completo (BD + `storage_data` con `APP_KEY` + código + secretos) fuera del proyecto y restaurado en una pila desechable con la suite en verde (IF-05, [preflight](preflight-fase-1.md) §3).
  - [x] Línea base guardada en [linea-base-uptex.md](linea-base-uptex.md): conteo por tabla (63), `CHECKSUM TABLE` por tabla y versión del esquema. Los SHA-256 de los archivos y la lista de anomalías (ids y rutas de los 7 archivos) están en [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) (IF-06).
- **Pruebas:** restauración + suite completa sobre la restauración.
- **Criterio de aceptación:** las ADR *Aceptadas* (hecho el 2026-11-25), la restauración reproducible y las líneas base (datos y anomalías) firmadas por el responsable. Equivale a cumplir IF-01…IF-11.
- **Rollback:** no aplica.
- **Resultado esperado:** autorización para la fase 1.

## F1 · Organizaciones, membresías y contexto
- **Estado: CERRADA (2026-11-26).** Implementada en `feature/multiempresa-f1`, aplicada al entorno activo local con autorización (respaldo verificado, MT-01 y MT-04 en el lote 12, solo `sgsi-uptex-app` recreado) y validada con la prueba manual del responsable en web y PWA ([resultados](resultados-fase-1.md) §9 y §10). Sin push.
- **Objetivo:** organización activa resuelta y validada en el servidor, **sin cambiar todavía** la autorización, los roles ni los datos de dominio.
- **Requisitos previos:** F0 (IF-01…IF-11).
- **Decisión que la condiciona:** P-8 / ADR-24. La relación membresía–rol es **simple** en esta fase. La F1 no toca `roles` (MT-03 es de la F2) ni crea invitaciones (MT-05 es de la F2).
- **Componentes:**
  - **BD:** MT-01 (estados y trazabilidad de `organizaciones`) y MT-04 (`organizacion_membresias` con `rol_id` FK **simple** a `roles(id)` RESTRICT; `usuario_id` y `*_por` FK a `usuarios` RESTRICT; `UNIQUE(organizacion_id, usuario_id)` y `UNIQUE(organizacion_id, id)`; backfill de las 9 membresías, incluida la suspendida con borrado lógico).
  - **Código:** `App\Support\ContextoOrganizacion`; middleware `ResolverOrganizacionActiva`, aplicado **por grupo de rutas en `routes/api_v1.php`** (versionado), no en `bootstrap/app.php`, que genera el `Dockerfile` (riesgo R-5 del preflight); `POST /api/v1/contexto/organizacion`; `GET /api/v1/me` con membresías (el diseño lo llama `/auth/me`; la ruta real es `/api/v1/me`); login con la regla de una o varias membresías; detección de `X-Organizacion-Esperada` → 409; selector en la SPA (`stores/organizacion.js`, vista nueva).
  - **Sincronización de roles:** el alta de usuario y el cambio de rol de la gestión de cuentas actual escriben `usuarios.rol_id` **y** la membresía de la org 1 en la misma transacción.
- **Archivos:** `database/migrations/*_organizaciones_estado.php`, `*_create_organizacion_membresias.php`, `app/Models/Membresia.php` (nombre definitivo al implementar), `app/Support/ContextoOrganizacion.php`, `app/Http/Middleware/ResolverOrganizacionActiva.php`, `app/Http/Controllers/Api/V1/AuthController.php`, `app/Services/GestionCuentasService.php` (sincronización), `routes/api_v1.php`, `app/Services/Organizacion/OrganizacionService.php` (`actual()` delega en el contexto), `frontend/src/stores/organizacion.js`, `frontend/src/api/http.js` (cabecera esperada), `frontend/src/router/index.js`. **No** se modifican `app/Models/Rol.php`, `AuthServiceProvider`, las Policies ni archivos de Android.
- **Cambios en BD:** MT-01, MT-04 (aditivos y reversibles). **Ninguno** en `roles`, `usuarios` ni en las tablas de dominio.
- **Riesgos:** romper el login; contexto residual; desincronización de rol entre `usuarios` y la membresía.
- **Checklist:**
  - [x] Nombres de las migraciones nuevas comprobados contra las 62 registradas (0 choques).
  - [x] Cada migración ensayada **antes** sobre una copia restaurada del volcado real (procedimiento del preflight §3.2), no solo sobre la BD de pruebas, cuyo esquema no tiene 13 tablas de producción.
  - [x] Línea base y respaldo **recapturados** inmediatamente antes de la primera migración; diferencias solo en las clases U y V ([linea-base-uptex.md](linea-base-uptex.md) §6).
  - [x] 9 membresías = 9 usuarios (incluido el suspendido con borrado lógico), cada una con `rol_id = usuarios.rol_id` (suspendidos → `suspendida`).
  - [x] `UNIQUE(organizacion_id, usuario_id)` creada y probada.
  - [x] Ninguna FK nueva hacia `usuarios` con `SET NULL` o `CASCADE` (ADR-25).
  - [x] Con una sola organización, el login de UPTex no cambia para el usuario (activación automática).
  - [x] Pruebas nuevas: ACC-01…04, CTX-01…05, MEM-02, MEM-04, MEM-06, MEM-07 (con dos organizaciones de **fábrica**, nunca reales).
  - [x] Suite base sin cambios de expectativas (R-01).
- **Criterio de aceptación:** suite completa en verde, matriz F1 en verde, invariante de membresías (9 = 9, mismo rol) y prueba manual de login en **web y PWA**. Para la prueba manual hay que reconstruir la imagen activa desde la rama de la F1, lo que **cambia el entorno activo y requiere autorización en ese momento**.
- **Rollback:** quitar el middleware de las rutas (despliegue anterior); `migrate:rollback` de MT-04 y MT-01 (tablas y columnas nuevas, sin datos de dominio).
- **Resultado esperado:** la sesión conoce su organización; todo lo demás sigue igual.

### Dependencias entre F1 y F2 (P-8)

| La F2 necesita de la F1 | La F1 **no** necesita de la F2 |
|-------------------------|--------------------------------|
| la tabla de membresías con las 9 filas y su rol (MT-04) | `roles.organizacion_id` ni `clave_sistema` (MT-03) |
| el invariante `membresía.rol_id = usuarios.rol_id` verificado | la FK compuesta (MT-03B) |
| el contexto organizacional (`ContextoOrganizacion`) para que `tienePermiso()` resuelva contra la membresía | invitaciones (MT-05), operador (MT-02) ni 2FA (MT-12) |
| `UNIQUE(organizacion_id, id)` en membresías (para hijos con FK compuesta) | cambios en `Gate::before`, Policies o `AuthServiceProvider` |

Orden dentro de la F2: **MT-02 → MT-03 → MT-03B → MT-05 → MT-12**. MT-03B no se ejecuta si la verificación previa encuentra alguna membresía con un rol de otra organización.

## F2 · Roles, permisos y operador de plataforma
- **Estado (2026-11-27):** **implementada y verificada en local** en `feature/multiempresa-f2` ([resultados](resultados-fase-2.md)). No está desplegada en el entorno activo, porque eso requiere una autorización independiente.
- **Objetivo:** que la autorización dependa de la membresía activa; administrador de plataforma separado.
- **Requisitos previos:** F1.
- **Componentes:**
  - MT-02 (`operadores_plataforma`), MT-03 (`roles.organizacion_id`, `clave_sistema`, `UNIQUE(org, id)`, `UNIQUE(org, nombre)`), **MT-03B** (conversión de la FK de rol de la membresía a compuesta; ADR-24), **MT-05** (`organizacion_invitaciones` con FK compuesta), MT-12 (`organizaciones.politica_2fa`, `solicitudes_recuperacion_2fa`);
  - flujo de invitación (crear, aceptar con el mismo correo, revocar) con respuesta indistinguible (MEM-01);
  - `PlantillasRoles`; `Usuario::tienePermiso()` contra la membresía; nuevo `Gate::before`; sustitución de las comparaciones por nombre de rol (diseño §12);
  - middleware `EsOperadorPlataforma` y comando `sgsi:crear-operador` (exige 2FA confirmada);
  - **P-1:** suspensión, reactivación y revocación de **membresías** por el admin de la org (el endpoint actual pasa a la membresía) y suspensión **global** solo en `/plataforma/usuarios/{uuid}/suspender` (diseño §11.4);
  - **P-7:** middleware `ExigirDosFactores` (contexto de enrolamiento), política por org y recuperación asistida (`solicitudes_recuperacion_2fa`: correo, atestación, 24 h, operador); retiro de `PATCH /usuarios/{u}/2fa/restablecer` (I-03).
- **Archivos:** `app/Models/Usuario.php`, `app/Models/Rol.php`, `app/Providers/AuthServiceProvider.php`, `app/Policies/*`, `app/Models/Activo.php` (`visiblePara`), `app/Services/AI/AIAccessControl.php`, `app/Http/Controllers/Api/V1/{RolController,UsuarioController,CatalogoController,DashboardController}.php`, `app/Services/{GestionCuentasService,InventarioService,DashboardService}.php`, `app/Console/Commands/`.
- **Cambios en BD:** MT-02, MT-03, MT-03B, MT-05, MT-12 (en ese orden).
- **Riesgos:** bloquear a los administradores de UPTex (4 sin 2FA hoy); escalada de privilegios; único operador sin forma de recuperar su 2FA (PD-02).
- **Requisito previo adicional:** PD-02 resuelta. **Resuelta el 2026-11-26:** mínimo 2 operadores, más el comando de consola auditado `sgsi:recuperar-2fa-operador`.
- **Checklist:**
  - [x] Invariante de la F1 verificado **antes** de MT-03: 9 = 9 membresías y `rol_id = usuarios.rol_id`.
  - [x] Los 6 roles de UPTex con `organizacion_id = 1` y `clave_sistema` asignada; `role_permission` = 80 filas sin cambios.
  - [x] MT-03B: 0 membresías con rol de otra org antes de convertir; FK compuesta presente después; reversión ensayada sobre una copia (MEM-08).
  - [x] 0 apariciones de `rol->nombre ===` y `rol?->nombre ===` en `app/` (comprobado con grep en la CI).
  - [x] Pruebas ROL-01…04, MEM-01, MEM-03, MEM-04 (con el endpoint de revocación), MEM-05, MEM-08, R-03, PLT-02.
  - [x] Pruebas SUSM-01…04, SUSG-01…03, MULTI-01…03.
  - [x] Pruebas 2FA-01…05, R2FA-01…05; 2FA-03 sobre una copia de UPTex: los 3 admins activos (el 4.º está suspendido) pueden enrolarse y recuperan todo. 2FA-06 corresponde a la F9b.
  - [ ] Aviso a los administradores de UPTex de que deberán activar la 2FA en su siguiente inicio de sesión (**pendiente**: acción del responsable antes de desplegar).
- **Criterio de aceptación:** los admins de UPTex conservan todas sus capacidades (R-03); un admin de org no supera `plataforma.*`.
- **Rollback:** restaurar `AuthServiceProvider` y `tienePermiso` anteriores (`usuarios.rol_id` sigue existiendo).
- **Resultado esperado:** permisos por membresía; operador separado.

## F3 · Infraestructura de aislamiento (inactiva)
- **Objetivo:** construir y probar las herramientas **antes** de tocar los datos.
- **Requisitos previos:** F2.
- **Componentes:** trait `PerteneceAOrganizacion` + `OrganizacionScope` (*fail-closed*); reglas `ExisteEnOrganizacion`, `UnicoEnOrganizacion` y `MiembroDeOrganizacion`; `CacheOrganizacion`; trait de job `ConContextoOrganizacional` + job middleware; comando de solo lectura `sgsi:verificar-aislamiento` (nulos, relaciones cruzadas, polimórficas, prefijos de archivo); detector de consultas para `testing`; reglas Pest `arch()` (sin `withoutGlobalScope` fuera de `App\Plataforma`, sin `CacheVersionado::clave` en el dominio).
- **Archivos:** `app/Models/Concerns/PerteneceAOrganizacion.php`, `app/Models/Scopes/OrganizacionScope.php`, `app/Rules/*`, `app/Support/CacheOrganizacion.php`, `app/Jobs/Middleware/RestablecerContextoOrganizacional.php`, `app/Console/Commands/VerificarAislamientoCommand.php`, `tests/Aislamiento/*`, `tests/Arch/*`.
- **Cambios en BD:** ninguno.
- **Riesgos:** ninguno en producción (todo inactivo).
- **Checklist:**
  - [ ] El trait probado sobre un modelo de prueba: scope, `creating`, `updating` inmutable, excepción sin contexto.
  - [ ] El comando de integridad corre en la CI sobre la BD de pruebas.
  - [ ] Pruebas JOB-04 (contexto residual) e INT-01 sobre los modelos de prueba.
- **Criterio de aceptación:** herramientas con cobertura propia y sin efecto sobre los módulos.
- **Rollback:** no aplica (código no usado).
- **Resultado esperado:** caja de herramientas verificada.

## F4 · Migración de datos de UPTex
- **Objetivo:** que todas las filas organizacionales tengan `organizacion_id = 1`, con restricciones activas.
- **Requisitos previos:** F3 + un backup nuevo justo antes.
- **Componentes:** MT-06 (columnas *nullable* + índices, en orden de FK), MT-07 (backfill por lotes), MT-08 (`activity_log` ámbito y origen, `tamano_bytes`), MT-09 (`organizacion_controles`), MT-10 (`NOT NULL`, `UNIQUE(org, id)`, únicos por org, FK compuestas).
- **Archivos:** `database/migrations/*` (≥ 5 archivos, uno por grupo de tablas).
- **Riesgos:** filas sin organización, duplicados, migración parcial.
- **Checklist** (bloqueante; diseño §20):
  - [ ] Ensayo completo sobre una copia restaurada **antes** del entorno real.
  - [ ] `sgsi:verificar-aislamiento` = 0 nulos, 0 cruces y 0 duplicados.
  - [ ] Conteos = línea base en las 63 tablas; `CHECKSUM TABLE` igual en las tablas sin columnas nuevas.
  - [ ] 93 filas en `organizacion_controles` con el mismo estado que `controles_iso`.
  - [ ] Nombres de migración distintos a las 62 registradas (incluidas las 16 sin archivo en el repositorio).
  - [ ] R-02 en verde.
  - [ ] Línea base de anomalías **recalculada** inmediatamente antes; diferencias = 0 respecto a [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) (si no, se detiene).
  - [ ] MT-08: `documento_version.hash_sha256`, `mime_type` y `tamano_bytes` rellenados solo para archivos presentes; A4–A6 quedan `NULL`.
- **Criterio de aceptación:** todos los criterios de bloqueo en 0 y la suite completa en verde.
- **Rollback:** MT-10 → quitar restricciones; MT-06…09 → `migrate:rollback`; si hay discrepancia → `scripts/restore.sh` con el backup previo.
- **Resultado esperado:** datos de UPTex asignados y protegidos por la BD.

## F5 · Aislamiento de módulos operativos
- **Objetivo:** activar el trait y las Policies por organización, módulo por módulo.
- **Requisitos previos:** F4.
- **Orden** (de menos a más dependencias): unidades, ubicaciones, edificios y laboratorios → activos → inventario → riesgos y matriz → incidentes → auditorías, NC y acciones → documentos → controles (`organizacion_controles`, `ComplianceCalculator`) → configuración y parámetros → búsqueda y catálogos → dashboard e indicadores → reportes y exportaciones → comentarios y timeline. Además, `TieneUuidPublico` en `Riesgo`, `Auditoria`, `NoConformidad`, `AccionCorrectiva`, `Laboratorio`, `Edificio` y `Ubicacion`.
- **Archivos:** `app/Models/*` (trait), `app/Policies/*` (comparar la org), `app/Http/Requests/*` (reglas nuevas en lugar de `exists:` y `unique:`), `app/Services/*` (inventario de `DB::table` y `selectRaw`), `ReporteService`, `BusquedaGlobalService`, `CatalogoController`, `ControlIsoService`.
- **Riesgos:** consultas crudas sin organización; rutas que cambian de id a uuid (la SPA ya usa los valores que le da la API).
- **Checklist por módulo:**
  - [ ] Trait aplicado y Policy compara la org.
  - [ ] FormRequests con reglas por org.
  - [ ] Pruebas de la matriz del módulo (ACT, RIE, INC, AUD, CTL, DOC, UNI, REP, API-01).
  - [ ] El detector de consultas no reporta nada nuevo.
  - [ ] Suite completa en verde.
- **Criterio de aceptación:** API-01 (barrido de todas las rutas `GET` con ids de otra org) da 404 o 403 en el 100 % de los casos.
- **Rollback:** por módulo (quitar el trait de ese modelo: los datos ya tienen org, así que no se pierde nada).
- **Resultado esperado:** datos operativos aislados.

## F6 · Archivos y evidencias
- **Objetivo:** archivos privados con prefijo por organización y descarga validada.
- **Requisitos previos:** F5.
- **Componentes:** `EvidenciaUploader`, `DocumentoService`, `EvidenciaController` (verificación del prefijo), `PerfilService` (foto privada + endpoint autenticado), `AIKnowledgeBase` (rutas), comando `sgsi:migrar-archivos-organizacion` (copiar → hash → actualizar ruta; tabla de equivalencias), exclusión de la nueva ruta de foto en `frontend/public/sw.js`.
- **Riesgos:** archivos perdidos; foto rota en la SPA o la PWA (la APK queda fuera del alcance, P-10).
- **Checklist:**
  - [ ] Línea base recalculada antes de copiar; 0 diferencias.
  - [ ] Hash de cada archivo copiado = hash de la línea base (B1; B2–B7 se verifican en su lugar).
  - [ ] Informe de migración: «7 anomalías preexistentes (A1–A7), 0 nuevas»; A1–A7 conservan su `path_storage` original.
  - [ ] ANO-01…06 en verde (con una copia de UPTex y anomalías inyectadas).
  - [ ] Decisión PD-03 aplicada al huérfano C1 (sin borrarlo).
  - [ ] 0 archivos faltantes adicionales.
  - [ ] Originales conservados.
  - [ ] Pruebas EVI-01…03, DOC-01, ARC-01, ARC-02; foto visible en web y PWA (R-04).
- **Criterio de aceptación:** ninguna ruta de `public/` contiene datos de usuarios u organizaciones.
- **Rollback:** restaurar `path_storage` desde la tabla de equivalencias.
- **Resultado esperado:** almacenamiento aislado.

## F7 · Caché, jobs, notificaciones y bitácora
- **Objetivo:** que ningún proceso transversal mezcle organizaciones.
- **Requisitos previos:** F5.
- **Componentes:**
  - **P-4:** `activity_log` con `ambito`, `origen`, `acceso_soporte_id` y `contexto`; `activity_log_red` con la IP; comando `sgsi:purgar-ip-bitacora` (retención PD-01);
  - **ADR-22 (cambio de configuración, requiere autorización en ese momento):** `TRUSTED_PROXIES` con el CIDR de `sgsi_network` en lugar de `*` (Dockerfile y Compose), y nginx `X-Forwarded-For $remote_addr`;
  - claves de caché por org (`DashboardService`, `MarcaService`, `ModuloService`, `ParametrosSistema`); `GeneraNotificacion::organizacionId()` y `destinatarios()` por membresías; `notificaciones.organizacion_id` en la interfaz; scheduler por organización; listeners de bitácora con org, ámbito y origen; vista de bitácora por ámbito.
- **Archivos:** `app/Events/*`, `app/Listeners/*`, `app/Notifications/*`, `app/Jobs/*`, `routes/console.php`, `app/Support/Bitacora.php`, `app/Http/Controllers/Api/V1/BitacoraController.php`, `app/Services/NotificacionService.php`.
- **Riesgos:** jobs sin contexto que fallen después del despliegue (los encolados antes).
- **Checklist:**
  - [ ] La cola se vacía antes de desplegar.
  - [ ] Pruebas CAC-01, CAC-02, JOB-01…04, NOT-01, NOT-02, REP-02.
  - [ ] 0 claves de caché de dominio sin org (regla `arch`).
  - [ ] Pruebas IP-01…04 y PRX-01…04.
  - [ ] Aviso de privacidad de la org actualizado con la finalidad y la retención de la IP (lo entrega el responsable).
- **Criterio de aceptación:** las notificaciones de un evento de B llegan solo a miembros de B.
- **Rollback:** por componente.
- **Resultado esperado:** procesos asíncronos aislados.

## F8 · IA multiempresa
- **Objetivo:** el asistente solo recibe datos de la org activa.
- **Requisitos previos:** F5 y F7.
- **Componentes:** `organizacion_id` en conversaciones, análisis, documentos y fragmentos de conocimiento y registros de uso (incluido en MT-06/07); `AIKnowledgeBase::buscar()` por org; cuota por org; `AIOrganizationContext` y `MarcaService` desde el contexto; caché `ia-doc-texto` por org.
- **Archivos:** `app/Services/AI/*`, `app/Http/Controllers/Api/V1/Ia*.php`.
- **Riesgos:** fuga por RAG o por historial.
- **Checklist:**
  - [ ] Pruebas IA-01…05, capturando el prompt con `Http::fake` y buscando por contenido los datos espejo de B.
  - [ ] Las suites de IA existentes siguen en verde.
- **Criterio de aceptación:** 0 apariciones de datos de B en cualquier prompt generado desde A.
- **Rollback:** por componente (las columnas ya están migradas).
- **Resultado esperado:** IA aislada.

## F9 · Panel de plataforma (9a) y accesos de soporte (9b, **obligatorio por P-3**)
- **Objetivo:** el operador gestiona organizaciones sin ver datos operativos.
- **Requisitos previos:** F2 (operador y 2FA), **F5** (el solo lectura se apoya en módulos ya aislados) y F7 (bitácora con `acceso_soporte_id` e IP); PD-04 y PD-05 resueltas.
- **Componentes 9a:** rutas `/api/v1/plataforma/*` (organizaciones: alta en `en_configuracion`, activar, suspender y desactivar con motivo; estadísticas agregadas; primera membresía de administrador; límites; bitácora de plataforma); vistas de plataforma en la SPA.
- **Componentes 9b:**
  - **MT-13** `accesos_soporte` (diseño §30.1): `solicitado_por`, `aprobado_por` y `revocado_por` → `usuarios` **RESTRICT**, `CHECK` contra la autoaprobación y FK `activity_log.acceso_soporte_id` (ADR-25);
  - revocación automática de los accesos vigentes cuando el aprobador o el solicitante dejan de estar vigentes (diseño §30.1.1);
  - flujo solicitud (operador) → aprobación (admin de la org con 2FA; `aprobado_por ≠ solicitado_por`) → inicio (sesión regenerada) → uso de **solo lectura** ≤ **2 h** → fin, expiración o revocación;
  - middleware `ContextoSoporte` que verifica en **cada petición** la expiración, el estado, el método, el módulo y la lista de denegación;
  - `incluye_descargas`; banner en la SPA; notificaciones a los admins; bitácora en la org (con IP) y en la plataforma;
  - comando programado que solo actualiza estados y notifica.
- **Riesgos:** exposición administrativa.
- **Checklist:**
  - [ ] Pruebas PLT-01…03, SUS-01, SUS-02.
  - [ ] PD-06 (seudonimización) resuelta.
  - [ ] Pruebas SOP-01…14; SOP-05 con reloj simulado (2 h + 1 s con la sesión abierta); SOP-08 con 0 cambios en la BD (conteos y checksums antes y después).
  - [ ] Ninguna respuesta de `/plataforma/*` contiene registros operativos (prueba por contenido).
- **Criterio de aceptación:** el operador no puede leer ni un activo sin un acceso aprobado por la org; con acceso, no puede escribir nada; a las 2 h pierde el acceso aunque la sesión siga abierta; una revocación surte efecto en la siguiente petición.
- **Rollback:** desactivar las rutas de plataforma.
- **Resultado esperado:** administración global separada.

## F10 · Pruebas de seguridad, aislamiento y regresión
- **Objetivo:** demostrar el aislamiento con 3 organizaciones de prueba.
- **Requisitos previos:** F6, F8 y F9a.
- **Componentes:** escenario de fábricas A, B y C (diseño §34); toda la matriz; `sgsi:verificar-aislamiento`; detector de consultas sobre toda la suite; revisión de seguridad del diff (OWASP ASVS en control de acceso).
- **Checklist:**
  - [ ] 100 % de la matriz en verde en la CI (`.github/workflows/ci.yml` con un job `aislamiento`).
  - [ ] INT-01 = 0 e INT-02 = 0.
  - [ ] R-01…R-04 en verde.
  - [ ] Informe de revisión de seguridad con hallazgos cerrados o aceptados por escrito.
- **Criterio de aceptación:** diseño §35 completo.
- **Rollback:** no aplica (solo pruebas).
- **Resultado esperado:** **solo aquí** puede afirmarse que el sistema es multiempresa funcional, y desde aquí puede crearse una segunda organización real.

## F11 · Documentación y preparación del despliegue
- **Objetivo:** documentar la operación y desplegar con autorización.
- **Requisitos previos:** F10.
- **Componentes:** actualizar `docs/plataforma/*` (arquitectura, guía y pruebas); procedimiento de alta de organización; herramienta de exportación por organización (para restaurar una sola); actualización de `scripts/deploy/desplegar.sh` (vaciar la cola, backup y verificación de aislamiento posterior al despliegue).
- **Checklist:**
  - [ ] Ensayo del despliegue sobre una copia.
  - [ ] Ventana acordada.
  - [ ] Comunicación a los usuarios de UPTex (deberán iniciar sesión de nuevo).
  - [ ] Despliegue **solo con autorización expresa**.
- **Criterio de aceptación:** despliegue ensayado, rollback probado y documentación actualizada.
- **Rollback:** commit anterior + `scripts/restore.sh` con el backup de la ventana.
- **Resultado esperado:** plataforma multiempresa en producción.

---

## Resumen de verificaciones por fase

| Fase | Evidencia obligatoria para cerrar |
|------|-----------------------------------|
| F0 | Restauración probada, línea base firmada, ADR aceptadas |
| F1 | 9 = 9 membresías con el mismo rol que `usuarios`; ACC, CTX, MEM-02/04/06/07 en verde; FK de rol **simple** · **cerrada el 2026-11-26** |
| F2 | R-03 en verde; 0 comparaciones por nombre de rol; FK de rol **compuesta** (MT-03B) con MEM-03 y MEM-08 en verde; SUSM, SUSG, MULTI, 2FA y R2FA en verde · **verificado en local el 2026-11-27** |
| F3 | Herramientas con pruebas propias |
| F4 | `verificar-aislamiento` = 0; conteos = línea base; anomalías = A1–A7 exactas |
| F5 | API-01 al 100 % |
| F6 | Hashes iguales; 0 archivos públicos de usuarios u orgs (salvo C1 según PD-03); ANO en verde |
| F7 | NOT-01, JOB-04, IP y PRX en verde; `TRUSTED_PROXIES` sin `*` |
| F8 | 0 datos ajenos en prompts |
| F9 | Operador sin lectura operativa; SOP-01…14 en verde; FK de `accesos_soporte` hacia `usuarios` en `RESTRICT` |
| F10 | Matriz completa + revisión de seguridad |
| F11 | Despliegue ensayado y autorizado |

---

## Criterios para autorizar el inicio de la Fase 1

La F1 se autoriza solo cuando **todos** estén cumplidos y verificados. Cada criterio tiene su evidencia.

| Id | Criterio | Evidencia | Estado al 2026-11-26 |
|----|----------|-----------|----------------------|
| IF-01 | ADR-01…25 en estado *Aceptada (diseño)* | [decisiones-arquitectonicas-multiempresa.md](decisiones-arquitectonicas-multiempresa.md) (revisión 1.2) | **Cumplido** |
| IF-02 | P-1…P-10 incorporadas en el diseño, las ADR, el plan, las pruebas y los criterios, con trazabilidad | diseño §39–§41; comprobación automática de trazabilidad ([preflight](preflight-fase-1.md) §12) | **Cumplido** |
| IF-03 | Diagramas Mermaid válidos | 9 de 9 válidos con Mermaid 11.4.1 tras la revisión 1.2 ([preflight](preflight-fase-1.md) §12) | **Cumplido** |
| IF-04 | Línea base de anomalías de archivos **aprobada por el responsable** | [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) rev. 1.1, §9 (aprobada el 2026-11-26) | **Cumplido** |
| IF-05 | Backup completo (BD + `storage_data` + `APP_KEY`) tomado y **restaurado** en una pila desechable, con la suite completa en verde sobre la restauración | [preflight](preflight-fase-1.md) §3 | **Cumplido** |
| IF-06 | Línea base cuantitativa de datos: conteo exacto de las **63** tablas + `CHECKSUM TABLE` | [linea-base-uptex.md](linea-base-uptex.md) | **Cumplido** |
| IF-07 | Comprobación de que las migraciones nuevas no coinciden con los nombres de las 62 registradas (incluidas las 16 sin archivo) **y de que el orden y las restricciones de las migraciones de la F1 son ejecutables en MySQL 8.0.46**. Confirmar el origen de las 13 ajenas se exige antes de F3. | [preflight](preflight-fase-1.md) §6 (0 choques; T1–T7) y §11 (ensayo del diseño corregido) | **Cumplido** (tras P-8 y P-9) |
| IF-08 | Suite base en verde en el punto de partida: Pest 373 (5 omitidas) y Vitest 127 | [preflight](preflight-fase-1.md) §5 | **Cumplido** (se repite al iniciar la F1) |
| IF-09 | **Punto de partida de código definido** | commit `09e5708` = `v10/main`; 112/112 huellas ([preflight](preflight-fase-1.md) §7) | **Cumplido** (las correcciones documentales del 2026-11-26 siguen sin commit; su tratamiento se decide con IF-11) |
| IF-10 | Entorno local apto: Docker operativo, ≥ 10 GB libres en disco y `scripts/pruebas/backend-aislado.sh` funcional | [preflight](preflight-fase-1.md) §8 | **Cumplido** |
| IF-11 | **Autorización escrita** del responsable para iniciar la F1 en local (crear código y migraciones; sin desplegar, sin commit ni push salvo que se autoricen) | mensaje del responsable | **Pendiente**: es el único criterio sin cumplir |

**No son requisito para la F1** (se exigen más adelante): PD-02 (antes de F2), confirmación del origen de las 13 migraciones ajenas (antes de F3), PD-01 (antes de F7), PD-03 (antes de F6), PD-04 y PD-05 (antes de F9), PD-06 (antes de F9b).
