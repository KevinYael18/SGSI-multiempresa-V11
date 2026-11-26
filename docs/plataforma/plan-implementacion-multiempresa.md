# Plan de implementación — Plataforma multiempresa

> Especificación: [diseno-arquitectonico-multiempresa.md](diseno-arquitectonico-multiempresa.md) · Decisiones: [ADR](decisiones-arquitectonicas-multiempresa.md).
> **Estado: no iniciado.** **Revisión 1.1 (2026-11-25):** diseño aprobado; decisiones P-1…P-7 incorporadas. La F1 comienza solo cuando se cumplan los [criterios de inicio](#criterios-para-autorizar-el-inicio-de-la-fase-1).
> **Reglas que aplican a todas las fases:**
> - sin commit, push ni despliegue sin autorización;
> - sin dependencias nuevas (todo con Laravel nativo);
> - backup antes de cualquier migración;
> - cada fase termina con la suite completa en verde (hoy 373 Pest y 127 Vitest) **sin cambiar expectativas funcionales existentes**;
> - **no se crea una segunda organización real antes de cerrar la fase 10**.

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
  - [ ] ADR-01…20 revisadas; P-1…P-7 resueltas (diseño §39), en especial ADR-15 y ADR-16.
  - [ ] Origen de las 16 migraciones ajenas y de las tablas CVE confirmado por escrito.
  - [ ] Intento de recuperar los 7 archivos faltantes de UPTex; resultado documentado.
  - [x] Línea base de anomalías de archivos documentada: [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) (A1–A7, B1–B7, C1), capturada el 2026-11-26 03:05 UTC.
  - [ ] Esa línea base aprobada por el responsable (IF-04).
  - [ ] Backup (`db_*.sql.gz` + `storage_*.tar.gz` + `APP_KEY`) restaurado en una pila desechable con la suite en verde.
  - [ ] Línea base guardada en `docs/plataforma/linea-base-uptex.md`: conteo por tabla (61), `CHECKSUM TABLE` por tabla, SHA-256 de cada archivo existente y lista de anomalías conocidas (ids y rutas de los 7 archivos).
- **Pruebas:** restauración + suite completa sobre la restauración.
- **Criterio de aceptación:** las ADR *Aceptadas* (hecho el 2026-11-25), la restauración reproducible y las líneas base (datos y anomalías) firmadas por el responsable. Equivale a cumplir IF-01…IF-11.
- **Rollback:** no aplica.
- **Resultado esperado:** autorización para la fase 1.

## F1 · Organizaciones, membresías y contexto
- **Objetivo:** organización activa resuelta y validada en el servidor, **sin cambiar todavía** la autorización ni los datos.
- **Requisitos previos:** F0.
- **Componentes:** MT-01 (estados de organización), MT-04 (`organizacion_membresias` + backfill), MT-05 (`organizacion_invitaciones`); `App\Support\ContextoOrganizacion`; middleware `ResolverOrganizacionActiva`; `POST /api/v1/contexto/organizacion`; `GET /auth/me` con membresías; login con regla de una o varias membresías; detección de `X-Organizacion-Esperada` → 409; selector en la SPA (`stores/organizacion.js`, vista nueva).
- **Archivos:** `database/migrations/*_organizaciones_estado.php`, `*_create_organizacion_membresias.php`, `*_create_organizacion_invitaciones.php`, `app/Support/ContextoOrganizacion.php`, `app/Http/Middleware/ResolverOrganizacionActiva.php`, `app/Http/Controllers/Api/V1/AuthController.php`, `routes/api_v1.php`, `app/Services/Organizacion/OrganizacionService.php` (`actual()` delega en el contexto), `frontend/src/stores/organizacion.js`, `frontend/src/api/http.js` (cabecera esperada), `frontend/src/router/index.js`.
- **Riesgos:** romper el login; contexto residual.
- **Checklist:**
  - [ ] 9 membresías = 9 usuarios, cada una con el rol actual (suspendidos → `suspendida`).
  - [ ] `UNIQUE(organizacion_id, usuario_id)` creada y probada.
  - [ ] Con una sola organización, el login de UPTex no cambia para el usuario (activación automática).
  - [ ] Pruebas nuevas: ACC-01…04, CTX-01…05, MEM-04 (con dos organizaciones de **fábrica**, nunca reales).
- **Criterio de aceptación:** suite completa en verde, matriz F1 en verde y prueba manual de login en web, PWA y APK.
- **Rollback:** quitar el middleware de las rutas (despliegue anterior); las tablas nuevas pueden quedar sin efecto.
- **Resultado esperado:** la sesión conoce su organización; todo lo demás sigue igual.

## F2 · Roles, permisos y operador de plataforma
- **Objetivo:** que la autorización dependa de la membresía activa; administrador de plataforma separado.
- **Requisitos previos:** F1.
- **Componentes:**
  - MT-02 (`operadores_plataforma`), MT-03 (`roles.organizacion_id`, `clave_sistema`, `UNIQUE(org, nombre)`), MT-12 (`organizaciones.politica_2fa`, `solicitudes_recuperacion_2fa`);
  - `PlantillasRoles`; `Usuario::tienePermiso()` contra la membresía; nuevo `Gate::before`; sustitución de las comparaciones por nombre de rol (diseño §12);
  - middleware `EsOperadorPlataforma` y comando `sgsi:crear-operador` (exige 2FA confirmada);
  - **P-1:** suspensión, reactivación y revocación de **membresías** por el admin de la org (el endpoint actual pasa a la membresía) y suspensión **global** solo en `/plataforma/usuarios/{uuid}/suspender` (diseño §11.4);
  - **P-7:** middleware `ExigirDosFactores` (contexto de enrolamiento), política por org y recuperación asistida (`solicitudes_recuperacion_2fa`: correo, atestación, 24 h, operador); retiro de `PATCH /usuarios/{u}/2fa/restablecer` (I-03).
- **Archivos:** `app/Models/Usuario.php`, `app/Models/Rol.php`, `app/Providers/AuthServiceProvider.php`, `app/Policies/*`, `app/Models/Activo.php` (`visiblePara`), `app/Services/AI/AIAccessControl.php`, `app/Http/Controllers/Api/V1/{RolController,UsuarioController,CatalogoController,DashboardController}.php`, `app/Services/{GestionCuentasService,InventarioService,DashboardService}.php`, `app/Console/Commands/`.
- **Cambios en BD:** MT-02, MT-03.
- **Riesgos:** bloquear a los administradores de UPTex (4 sin 2FA hoy); escalada de privilegios; único operador sin forma de recuperar su 2FA (PD-02).
- **Requisito previo adicional:** PD-02 resuelta.
- **Checklist:**
  - [ ] Los 6 roles de UPTex con `organizacion_id = 1` y `clave_sistema` asignada; `role_permission` = 80 filas sin cambios.
  - [ ] 0 apariciones de `rol->nombre ===` y `rol?->nombre ===` en `app/` (comprobado con grep en la CI).
  - [ ] Pruebas ROL-01…04, MEM-02, MEM-03, MEM-05, R-03, PLT-02.
  - [ ] Pruebas SUSM-01…04, SUSG-01…03, MULTI-01…03.
  - [ ] Pruebas 2FA-01…06, R2FA-01…05; 2FA-03 sobre una copia de UPTex: los 4 admins pueden enrolarse.
  - [ ] Aviso a los administradores de UPTex de que deberán activar la 2FA en su siguiente inicio de sesión.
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
  - [ ] Conteos = línea base en las 61 tablas; `CHECKSUM TABLE` igual en las tablas sin columnas nuevas.
  - [ ] 93 filas en `organizacion_controles` con el mismo estado que `controles_iso`.
  - [ ] Nombres de migración distintos a los 16 ajenos.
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
- **Riesgos:** archivos perdidos; foto rota en la SPA, la PWA o la APK.
- **Checklist:**
  - [ ] Línea base recalculada antes de copiar; 0 diferencias.
  - [ ] Hash de cada archivo copiado = hash de la línea base (B1; B2–B7 se verifican en su lugar).
  - [ ] Informe de migración: «7 anomalías preexistentes (A1–A7), 0 nuevas»; A1–A7 conservan su `path_storage` original.
  - [ ] ANO-01…06 en verde (con una copia de UPTex y anomalías inyectadas).
  - [ ] Decisión PD-03 aplicada al huérfano C1 (sin borrarlo).
  - [ ] 0 archivos faltantes adicionales.
  - [ ] Originales conservados.
  - [ ] Pruebas EVI-01…03, DOC-01, ARC-01, ARC-02; foto visible en web, PWA y APK (R-04).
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
  - MT-12 `accesos_soporte` (diseño §30.1);
  - flujo solicitud (operador) → aprobación (admin de la org con 2FA; `aprobado_por ≠ solicitado_por`) → inicio (sesión regenerada) → uso de **solo lectura** ≤ **2 h** → fin, expiración o revocación;
  - middleware `ContextoSoporte` que verifica en **cada petición** la expiración, el estado, el método, el módulo y la lista de denegación;
  - `incluye_descargas`; banner en la SPA; notificaciones a los admins; bitácora en la org (con IP) y en la plataforma;
  - comando programado que solo actualiza estados y notifica.
- **Riesgos:** exposición administrativa.
- **Checklist:**
  - [ ] Pruebas PLT-01…03, SUS-01, SUS-02.
  - [ ] Pruebas SOP-01…11; SOP-05 con reloj simulado (2 h + 1 s con la sesión abierta); SOP-08 con 0 cambios en la BD (conteos y checksums antes y después).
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
| F1 | 9 = 9 membresías; ACC y CTX en verde |
| F2 | R-03 en verde; 0 comparaciones por nombre de rol; SUSM, SUSG, MULTI, 2FA y R2FA en verde |
| F3 | Herramientas con pruebas propias |
| F4 | `verificar-aislamiento` = 0; conteos = línea base; anomalías = A1–A7 exactas |
| F5 | API-01 al 100 % |
| F6 | Hashes iguales; 0 archivos públicos de usuarios u orgs (salvo C1 según PD-03); ANO en verde |
| F7 | NOT-01, JOB-04, IP y PRX en verde; `TRUSTED_PROXIES` sin `*` |
| F8 | 0 datos ajenos en prompts |
| F9 | Operador sin lectura operativa; SOP-01…11 en verde |
| F10 | Matriz completa + revisión de seguridad |
| F11 | Despliegue ensayado y autorizado |

---

## Criterios para autorizar el inicio de la Fase 1

La F1 se autoriza solo cuando **todos** estén cumplidos y verificados. Cada criterio tiene su evidencia.

| Id | Criterio | Evidencia | Estado al 2026-11-25 |
|----|----------|-----------|----------------------|
| IF-01 | ADR-01…23 en estado *Aceptada (diseño)* | [decisiones-arquitectonicas-multiempresa.md](decisiones-arquitectonicas-multiempresa.md) | **Cumplido** |
| IF-02 | P-1…P-7 incorporadas en el diseño, las ADR, el plan, las pruebas y los criterios, con trazabilidad | diseño §39–§41 | **Cumplido** |
| IF-03 | Diagramas Mermaid válidos | validación con Mermaid 11 (informe de la revisión 1.1) | **Cumplido** |
| IF-04 | Línea base de anomalías de archivos **aprobada por el responsable** | firma o confirmación escrita sobre [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) | Pendiente |
| IF-05 | Backup completo (BD + `storage_data` + `APP_KEY`) tomado y **restaurado** en una pila desechable, con la suite completa en verde sobre la restauración | registro del backup y salida de las pruebas | Pendiente |
| IF-06 | Línea base cuantitativa de datos: conteo exacto de las 61 tablas + `CHECKSUM TABLE` | `docs/plataforma/linea-base-uptex.md` | Pendiente |
| IF-07 | Comprobación automática de que las migraciones nuevas no coinciden con los nombres de las 62 registradas (incluidas las 16 ajenas). Confirmar el origen de las 16 se exige antes de F3. | salida de la comprobación | Pendiente |
| IF-08 | Suite base en verde en el punto de partida: Pest 373 (5 omitidas) y Vitest 127 | salida de `scripts/pruebas/backend-aislado.sh` y Vitest | Último resultado verde (2026-11-25); repetir en IF-09 |
| IF-09 | **Punto de partida de código definido:** el responsable decide qué hacer con los 103 cambios sin commit (commit en `feature/configurable-sgsi-platform`, o autorización para abrir una rama `feature/multiempresa-f1` sobre ellos), para que el diff de la F1 sea separable y revisable | commit o rama acordados (los hace o autoriza el responsable) | Pendiente |
| IF-10 | Entorno local apto: Docker operativo, ≥ 10 GB libres en disco (lección del incidente del 2026-11-25) y `scripts/pruebas/backend-aislado.sh` funcional | `df -h`, ejecución del script | Pendiente de verificar al iniciar |
| IF-11 | **Autorización escrita** del responsable para iniciar la F1 en local (crear código y migraciones; sin desplegar, sin commit ni push salvo que se autoricen) | mensaje del responsable | Pendiente |

**No son requisito para la F1** (se exigen más adelante): PD-02 (antes de F2), confirmación del origen de las 16 migraciones (antes de F3), PD-01 (antes de F7), PD-03 (antes de F6), PD-04 y PD-05 (antes de F9).
