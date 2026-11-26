# Auditoría arquitectónica para la evolución multiempresa

> **Tipo de trabajo:** análisis, diagnóstico y propuesta. **No se modificó código, configuración, base de datos ni contenedores**; solo se creó este documento.
> **Fecha:** 2026-11-25 · **Rama:** `feature/configurable-sgsi-platform` (base `a63eddf`) · 103 archivos con cambios sin commit (64 modificados, 39 nuevos) que **se preservan**.
> **Fuentes:** código del repositorio; esquema y conteos reales de MySQL por consultas de solo lectura (`information_schema` y `SELECT COUNT(*)`); suite de pruebas existente.
> **Convención:** **[V]** = verificado en el código o la base de datos · **[I]** = inferido del diseño, requiere confirmarse al implementar.

---

## 1. Resumen ejecutivo

**La plataforma NO es multiempresa.** Hoy es una instalación para **una** organización, con configuración dinámica (identidad, marca, módulos, estructura). La última evolución dejó preparados algunos cimientos (`organizaciones`, `organizacion_id` en marca y módulos, un punto único `OrganizacionService::actual()`), pero el **aislamiento de datos no existe** en ninguna capa:

- **61 de 63 tablas** no tienen `organizacion_id` [V]. *(Conteo corregido el 2026-11-26: la versión anterior decía «59 de 61» por un error de conteo; ver [linea-base-uptex.md](linea-base-uptex.md) §3.)* Solo `organizacion_marcas` y `organizacion_modulos` lo tienen.
- **No hay ningún *global scope* de aislamiento** [V]; el único `booted()` (`ActivityLog`) protege la inmutabilidad, no el aislamiento.
- **La autorización es por rol global**: `usuarios.rol_id` es único, `roles.nombre` es único global, y `Gate::before` concede todo al rol llamado «Administrador» [V].
- **Hay mecanismos transversales globales**: caché del dashboard, destinatarios de notificaciones elegidos por rol en toda la base, base de conocimiento de la IA, bitácora, catálogos y estado de los controles ISO [V].

Activar varias organizaciones sobre el código actual expondría de inmediato los datos de una a otra. Los hallazgos **CRÍTICOS** son de diseño, no de un defecto puntual: requieren **membresías, contexto organizacional obligatorio y aislamiento en varias capas** antes de crear una segunda organización.

**Recomendación:** base de datos **compartida** con `organizacion_id` obligatorio, aplicado en **cuatro capas independientes**:
1. contexto resuelto en el servidor;
2. *global scope* más asignación automática;
3. claves foráneas compuestas e índices únicos por organización;
4. políticas y pruebas de aislamiento.

La implementación sería **incremental en 9 fases**, con UPTex migrada como organización 1 y una verificación cuantitativa en cada paso.

| Severidad | Hallazgos |
|-----------|-----------|
| CRÍTICO | 9 (AIS-01 a AIS-09) |
| ALTO | 11 (AIS-10 a AIS-18, SEG-01, SEG-02) |
| MEDIO | 10 (AIS-19 a AIS-26, SEG-03, SEG-04) |
| BAJO | 4 (AIS-27 a AIS-30) |
| INFORMATIVO | 1 (SEG-05) |

---

## 2. Estado actual del sistema

| Elemento | Estado real |
|----------|-------------|
| Backend | Laravel 12.72, PHP 8.5.13 (Docker), Sanctum SPA (cookies de sesión, driver `database`), cola `database`, `schedule:work` |
| Frontend | Vue 3 + Pinia + Vite, SPA servida desde el mismo origen. Stores `auth` y `organizacion`. |
| Base de datos | MySQL 8.0.46, **63 tablas** (corregido el 2026-11-26; antes «61»), 62 migraciones registradas (46 en el repositorio; 16 provienen de otro código, ver auditorías anteriores) |
| Datos reales de UPTex | 9 usuarios, 71 activos, 15 riesgos, 4 incidentes, 3 auditorías, 2 documentos (3 versiones), 4 evidencias, 93 controles, 537 registros de bitácora, 6 conversaciones de IA con 18 mensajes, 9 análisis de IA, 9 unidades, 6 roles, 38 permisos |
| Pruebas | Pest: 32 archivos de feature, 283 bloques `it()` (373 ejecuciones con datasets; 373 pasan, 5 omitidas) · Vitest: 127 |
| Organizaciones | 1 fila (`slug = principal`, UPTex) |

## 3. Arquitectura actual

```
Navegador / PWA / APK ──cookie de sesión──► proxy nginx ─► app (Apache + PHP)
                                                       │
            Sanctum (sesión) ─► AsegurarCuentaActiva ─► AsegurarModuloActivo ─► Controlador ─► Policy (rol global)
                                                       │                                  │
                                         OrganizacionService::actual() ──► SIEMPRE la primera fila (orderBy id)
                                                       │
                     Modelos Eloquent SIN scope de organización ─► MySQL (tablas sin organizacion_id)
                     Storage local: evidencias/, documentos/, branding/<uuid>/, public/fotos-perfil/
                     Caché database: claves globales (dashboard) y por org (marca, módulos)
                     Cola: notificaciones (destinatarios elegidos por rol en toda la base)
```

| Componente | ¿Preparado para multiempresa? | Evidencia |
|------------|-------------------------------|-----------|
| `organizaciones`, `organizacion_marcas`, `organizacion_modulos` | **Parcial**: tablas y FK listas | Índices únicos `(organizacion_id, version)` y `(organizacion_id, clave)` [V] |
| `OrganizacionService::actual()` | **Parcial**: punto único, pero resuelve siempre la primera organización | `orderBy('id')->value('id')` [V] |
| `MarcaService`, `ModuloService` | **Parcial**: consultan por `organizacion_id` y cachean con el id en la clave | `"activa-{$orgId}"`, `"org-{$orgId}"` [V] |
| `AIOrganizationContext` | **Parcial**: depende de `actual()` | [V] |
| Usuarios, roles y permisos | **No**: rol único por usuario y roles globales | `usuarios.rol_id`, `roles(nombre)` único [V] |
| Datos de dominio | **No** | sin `organizacion_id` [V] |
| Archivos | **No**: rutas planas sin organización | `putFile('evidencias')`, `putFile('documentos')` [V] |
| Notificaciones | **No**: destinatarios globales por rol | `RiesgoCriticoDetectado::destinatarios()` [V] |
| Caché del dashboard | **No**: clave global | `CacheVersionado::clave('dashboard-kpis', 'generales')` [V] |
| IA: base de conocimiento | **No**: compartida | `AIKnowledgeBase::buscar()` sin filtro de dueño [V] |
| Endpoints públicos de marca | **No**: no saben a qué organización pertenece la visita | `/organizacion/publica` → `actual()` [V] |

## 4. Inventario de tablas

Categorías: **A** exclusiva de una organización · **B** global compartida · **C** dependiente de la organización (configuración o estado por organización) · **D** relacionada indirectamente (vía padre) · **E** requiere análisis.
*Riesgo*: probabilidad e impacto de exposición entre organizaciones si no se aísla.

### 4.1 Datos de dominio del SGSI

| Tabla (filas) | Modelo | Cat. | Relaciones y FK reales | Únicos reales | Riesgo | `organizacion_id` | Estrategia propuesta |
|---------------|--------|------|------------------------|---------------|--------|-------------------|----------------------|
| `activos` (71) | Activo (uuid) | A | departamento RESTRICT, responsable SET NULL, ubicación, versión de software | `uuid` | **Crítico** | Sí | columna + scope + FK compuesta a unidad y responsable de la misma org |
| `riesgos` (15) | Riesgo (id) | A | activo CASCADE, amenaza y vulnerabilidad RESTRICT | — | **Crítico** | Sí (desnormalizado) | columna + validar `riesgo.org = activo.org` |
| `planes_tratamiento` (0) | PlanTratamiento | D | riesgo CASCADE | — | Alto | Sí recomendado | heredado del riesgo |
| `riesgo_control` (0) | pivote | D | riesgo y control CASCADE | — | Medio | Opcional | vía riesgo (validar control global) |
| `activo_control` (0) | pivote | D | activo y control CASCADE | — | Medio | Opcional | vía activo |
| `incidentes` (4) | Incidente (uuid) | A | activo SET NULL, reportado_por RESTRICT | `uuid` | **Crítico** | Sí | columna + scope |
| `evidencias` (4) | Evidencia (uuid) | A | **polimórfica** (`evidenciable_type`), subido_por | `uuid` | **Crítico** (archivos) | Sí | columna + validar dueño + ruta de archivo por org |
| `comentarios` (4) | Comentario | A | **polimórfica** (`comentable_type`), usuario RESTRICT | — | Alto | Sí | columna + validar comentable |
| `auditorias` (3) | Auditoria (**id**) | A | auditor RESTRICT | — | **Crítico** (id secuencial) | Sí | columna + scope |
| `hallazgos` (2) | Hallazgo | D | auditoría CASCADE | — | Alto | Sí recomendado | heredado |
| `no_conformidades` (1) | NoConformidad (id) | D | hallazgo CASCADE | — | Alto (ruta por id) | Sí recomendado | heredado |
| `acciones_correctivas` (1) | AccionCorrectiva (id) | D | NC CASCADE, responsable RESTRICT | — | Alto (ruta por id) | Sí recomendado | heredado; el job programado debe filtrar |
| `documentos` (2) | Documento (uuid) | A | publicado_por | `uuid` | **Crítico** (archivos) | Sí | columna + scope |
| `documento_version` (3) | DocumentoVersion | D | documento CASCADE | `(documento_id, numero_version)` | Alto | Sí recomendado | heredado; archivos por org |
| `controles_iso` (93) | ControlIso (id) | **E** | cláusula | `codigo` | **Crítico** | **Separar** | El catálogo (código y nombre) es **B**, pero `estado_implementacion` es **C**. Nueva tabla `organizacion_controles(organizacion_id, control_id, estado…)`. |
| `clausulas_iso` (7) | ClausulaIso | B | — | `numero` | Nulo | No | global de solo lectura |
| `matriz_riesgo` (25) | MatrizRiesgo | **C** | — | `(probabilidad, impacto)` | Alto (metodología de otra org) | Sí | copiar por organización y ajustar el único a `(org, P, I)` |
| `amenazas` (31), `vulnerabilidades` (34) | Amenaza, Vulnerabilidad | **E** | relaciones por tipo de activo | — | Medio | Decidir | catálogo base global (B) y opcionalmente entradas propias por org (`organizacion_id` *nullable*: null = global) |
| `amenaza_tipo_activo`, `vulnerabilidad_tipo_activo` | — | B | catálogos | — | Bajo | No | global |
| `departamentos` (9) | Departamento | A | parent RESTRICT; FK desde activos, ubicaciones y laboratorios | **`clave` global** | **Crítico** (colisión y exposición) | Sí | `UNIQUE(org, clave)`, FK padre de la misma org |
| `ubicaciones` (12) | Ubicacion | A | departamento RESTRICT, edificio | — | Alto | Sí | columna + scope |
| `edificios` (0) | Edificio | A | — | **`clave`, `nombre` globales** | Alto (colisión) | Sí | `UNIQUE(org, clave)` y `UNIQUE(org, nombre)` |
| `laboratorios` (0) | Laboratorio | A | departamento, edificio, responsable | `(edificio_id, nombre)` | Alto | Sí | columna + FK de la misma org |
| `computadoras` (0) | Computadora (uuid) | A | activo CASCADE, laboratorio | **`numero_inventario`, `numero_serie`, `direccion_mac` globales** | Alto (colisión y oráculo de existencia) | Sí | únicos por org |
| `software_catalogo` (0) | Software | **E** | activo | `(nombre, fabricante)` global, `activo_id` | Medio | Sí (catálogo por org) | `UNIQUE(org, nombre, fabricante)` |
| `computadora_software`, `mantenimientos_equipo` | — | D | computadora CASCADE | — | Medio | Opcional | heredado |
| `user_department_scope` (0) | pivote | D | usuario y departamento CASCADE | — | Alto | Validar | unidad y membresía de la misma org |
| `exportaciones_log` (13) | ExportacionLog | A | usuario RESTRICT | — | Medio | Sí | columna |

### 4.2 Identidad, acceso y configuración

| Tabla (filas) | Cat. | Únicos reales | Riesgo | Estrategia |
|---------------|------|---------------|--------|-----------|
| `usuarios` (9) | **B** (identidad global) | `email`, `uuid` | **Crítico** si sigue con `rol_id` único | Identidad **global**; la pertenencia y el rol pasan a `organizacion_usuario`. `rol_id` queda solo como compatibilidad durante la transición. |
| `roles` (6) | **C** | **`nombre` global** | **Crítico** | `organizacion_id` *nullable* (null = plantilla de sistema), `UNIQUE(org, nombre)`; roles de sistema copiados por org |
| `permisos` (38) | B | `clave` | Bajo | global (catálogo de capacidades) |
| `role_permission` (80) | D | — | Alto | hereda la organización del rol |
| `organizaciones` (1) | B (raíz) | `slug`, `uuid` | — | añadir `estado` (activa/suspendida), dominio y límites |
| `organizacion_marcas` (0), `organizacion_modulos` (0) | C | por org [V] | Bajo | **ya aisladas** |
| `configuracion_sistema` (4) | **C** | **`clave` global** | Alto | `UNIQUE(org, clave)` o migrar a `organizaciones.preferencias` |
| `feature_flags` (4) | E | `clave` | Bajo | global de plataforma (son integraciones) o por org si se exponen |
| `sessions` (9) | E | `user_id` (sin FK) | Medio | añadir la organización activa a la sesión (no a la tabla) |
| `personal_access_tokens` (0) | E | `token` | Bajo (no se usan) | si se usan, cada token se limita a una organización (ability o columna) |
| `password_reset_tokens` (1) | B | `email` | Bajo | global (la identidad es global) |
| `push_suscripciones` (1) | B (por usuario) | `endpoint_hash` | Medio | el **contenido** enviado debe filtrarse por la org del evento |
| `notificaciones` (10) | A | — | Alto | `organizacion_id` para mostrar solo las de la org activa |

### 4.3 IA

| Tabla | Cat. | Riesgo | Estrategia |
|-------|------|--------|-----------|
| `ia_conversaciones` (6), `ia_mensajes` (18) | A | Alto (la propiedad es por usuario, pero un usuario de 2 orgs mezclaría contextos) | `organizacion_id` en la conversación; consultarla por `(usuario, org activa)` |
| `ia_analisis` (9) | A | Alto (`entidad_tipo`/`entidad_id` polimórficos) | columna + validar la entidad |
| `ia_documentos_conocimiento` (0), `ia_fragmentos_documento` (0) | A | **Crítico** (RAG compartido) | columna en ambas; `buscar()` filtrado por org |
| `ia_registros_uso` (43) | A | Medio (cuota global compartida) | columna; cuota por org además de la global |

### 4.4 Infraestructura

| Tabla | Cat. | Riesgo | Estrategia |
|-------|------|--------|-----------|
| `activity_log` (537) | A | **Crítico** (la bitácora de A visible para el admin de B) | `organizacion_id` *nullable* (null = evento de plataforma); inmutabilidad ya garantizada |
| `cache` (41), `cache_locks` | E | **Crítico** (KPIs globales) | claves con prefijo de organización |
| `jobs`, `failed_jobs`, `job_batches` | E | Alto | cargar el contexto de org en cada job (payload) |
| `health_check_log` (3758) | B | Nulo | global (crece sin límite: pendiente C-6 anterior) |
| `migrations` | B | — | — |
| `cves`, `versiones_software`, `version_software_cve`, `sincronizaciones_vulnerabilidades` | B / E | Bajo | Datos públicos (NVD), fuera del código V9 salvo `activos.version_software_id`; confirmar su origen antes de migrar |

## 5. Inventario de módulos y exposición

| Módulo | Endpoints | Resolución de registros | Exposición en multiempresa |
|--------|-----------|-------------------------|---------------------------|
| Activos | apiResource, QR, ficha | `{activo}` por **uuid** [V] | Lectura y modificación de otra org conociendo el uuid; el listado devuelve todos |
| Riesgos | apiResource | `{riesgo}` por **id** secuencial [V: `Riesgo` no usa `TieneUuidPublico`] | **Enumerable** (1, 2, 3…) |
| Incidentes y evidencias | CRUD, descarga y verificación | uuid [V] | descarga de archivos de otra org |
| Auditorías, NC y acciones | CRUD y cierre | **id** secuencial [V] | enumerable |
| Documentos | CRUD y versiones | uuid [V] | archivos de otra org |
| Controles ISO | listar, cambiar estado | **id**; estado global [V] | A **modifica el cumplimiento de B** |
| Inventario | 30+ rutas | id (laboratorio, edificio, ubicación, software) y uuid (computadora) | enumerable y colisión de claves |
| Reportes y exportaciones | PDF/XLSX | consultas `::query()` globales | **reportes con datos de todas las orgs** |
| Dashboard | KPIs, matriz, gráficas | consultas globales + caché global | **cifras mezcladas y cacheadas** |
| Búsqueda | `/busqueda` | `::query()` global | resultados de otras orgs |
| Catálogos | `/catalogos/*` | `Usuario::query()`, `Departamento`… globales [V] | **enumeración de usuarios y unidades de otras orgs** |
| Usuarios, roles y bitácora | admin | `Usuario::query()->paginate()` y `ActivityLog::query()` globales [V] | el admin de B ve y gestiona a los usuarios de A |
| Comentarios y timeline | `/{tipo}/{id}/…` | resolución polimórfica | acceso por id |
| Notificaciones | propias del usuario | `usuario_id` [V] | correcto por usuario; los **destinatarios** de los eventos son globales |
| IA | chat, análisis, conocimiento | conversación por (uuid, usuario) [V]; RAG global | ver §17 |
| Organización y marca | públicos y admin | `actual()` | sin resolución de organización por visita |

## 6. Riesgos de aislamiento (matriz)

| ID | Severidad | Escenario concreto | Evidencia |
|----|-----------|--------------------|-----------|
| AIS-01 | **CRÍTICO** | Todas las consultas de dominio son globales: un usuario de A lista, ve, modifica o elimina registros de B | 61/63 tablas sin `organizacion_id`; sin global scopes [V] |
| AIS-02 | **CRÍTICO** | IDs secuenciales en riesgos, auditorías, NC, acciones correctivas, laboratorios, edificios, ubicaciones y controles: enumeración trivial por URL | rutas `{auditoria}`, `{no_conformidad}`… sin uuid [V] |
| AIS-03 | **CRÍTICO** | El estado de implementación de los controles ISO es una sola columna global: A cambia el cumplimiento de B | `controles_iso.estado_implementacion` [V] |
| AIS-04 | **CRÍTICO** | Archivos en carpetas planas; la descarga autoriza por módulo y rol, no por organización | `putFile('evidencias')` [V] |
| AIS-05 | **CRÍTICO** | Caché del dashboard con clave global: B ve los KPIs cacheados de A durante 10 min | `dashboard-kpis:vN:generales` [V] |
| AIS-06 | **CRÍTICO** | Notificaciones: «Riesgo crítico» de A se envía a todos los «Responsable SGSI» de la base (correo, sistema y push) | `Usuario::query()->whereHas('rol'…)` [V] |
| AIS-07 | **CRÍTICO** | La base de conocimiento de la IA es global: los documentos de A responden preguntas de B (RAG) | `AIKnowledgeBase::buscar()` [V] |
| AIS-08 | **CRÍTICO** | Rol global y `Gate::before` por nombre: un «Administrador» lo es de **todas** las organizaciones | `AuthServiceProvider` [V] |
| AIS-09 | **CRÍTICO** | Bitácora global: el admin de B consulta y exporta las acciones de A | `ActivityLog::query()` [V] |
| AIS-10 | ALTO | Catálogos (`/catalogos/usuarios`, `departamentos`) exponen nombres de usuarios y unidades de todas las orgs | `CatalogoController` [V] |
| AIS-11 | ALTO | Únicos globales (`departamentos.clave`, `edificios.clave/nombre`, `computadoras.numero_serie/mac/inventario`, `roles.nombre`, `configuracion_sistema.clave`, `matriz_riesgo(P,I)`) causan colisiones y sirven de **oráculo** («ese número de serie ya existe») | índices [V] |
| AIS-12 | ALTO | Relaciones cruzadas: un activo de A podría asignarse a una unidad, ubicación o responsable de B (las FK no validan la organización) | FK simples [V] |
| AIS-13 | ALTO | Polimórficas (`evidencias`, `comentarios`, `ia_analisis`, `activity_log`) sin FK: el dueño debe validarse a mano | [V] |
| AIS-14 | ALTO | Job programado `NotificarAccionesVencidasJob`: recorre todas las acciones sin contexto de org | [V] |
| AIS-15 | ALTO | Endpoints públicos de marca (`/organizacion/publica`, `tema.css`, logos) no saben qué organización visita: sirven siempre la primera | `actual()` [V] |
| AIS-16 | ALTO | `OrganizacionService::actual()` y su caché `organizacion:id` son únicos: no existe el concepto de «organización activa» | [V] |
| AIS-17 | ALTO | Reportes y exportaciones PDF/XLSX consultan sin filtro: un reporte de A incluiría a B | `ReporteService` [V] |
| AIS-18 | ALTO | Cuota global de la IA compartida: una org puede agotar el servicio de las demás (disponibilidad) | `tokens_diarios_global` [V] |
| AIS-19 | MEDIO | Foto de perfil en el disco **public**: URL pública sin autorización (nombre uuid, no adivinable, pero compartible) | `PerfilService` disco public [V] |
| AIS-20 | MEDIO | `user_department_scope` puede vincular una unidad de otra org | [V] |
| AIS-21 | MEDIO | `sessions` sin organización activa: el cambio de org debe invalidar o rotar la sesión | [V] |
| AIS-22 | MEDIO | `configuracion_sistema` (bloqueo y avisos) global para todas las orgs | [V] |
| AIS-23 | MEDIO | Conversaciones de IA de un usuario con membresía en A y B mezclarían contexto | `ia_conversaciones` sin org [V] |
| AIS-24 | MEDIO | Caché de texto de documentos de IA por hash de contenido (`ia-doc-texto:`): compartida, pero solo devuelve texto de un archivo idéntico que ya se posee | [V] |
| AIS-25 | MEDIO | Búsqueda global `BusquedaGlobalService` | [V] |
| AIS-26 | MEDIO | `Activo::visiblePara` y `acotarActivos` dependen del nombre de rol «Consulta» | [V] |
| AIS-27 | BAJO | `personal_access_tokens` sin uso hoy (Sanctum por cookie); si se activan, deben limitarse a una org | 0 filas [V] |
| AIS-28 | BAJO | `password_reset_tokens` por correo global: correcto si la identidad es global | [V] |
| AIS-29 | BAJO | `health_check_log` global: sin datos de organizaciones | [V] |
| AIS-30 | BAJO | `feature_flags` global: integraciones de plataforma | [V] |

## 7. Riesgos de seguridad adicionales

| ID | Severidad | Riesgo |
|----|-----------|--------|
| SEG-01 | ALTO | El administrador global y el de cada organización **no se distinguen**: con el modelo actual, el «Administrador» de una org nueva tendría poderes de plataforma |
| SEG-02 | ALTO | El contexto de organización enviado por el cliente (cabecera o parámetro) sería manipulable si se usara sin validar la membresía |
| SEG-03 | MEDIO | La caché de permisos por petición (`AIAccessControl::$cache`) usa la clave `usuario|permiso`: con orgs debe incluir la org |
| SEG-04 | MEDIO | `tienePermiso()` consulta `rol->permisos` del rol global: debe resolverse contra el rol **de la membresía activa** |
| SEG-05 | INFORMATIVO | 16 migraciones y 4 tablas (CVE) provienen de otro código: hay que confirmar su origen antes de transformar el esquema |

## 8. Dependencias

- `organizaciones` es la raíz. Para asignar `organizacion_id` hay que seguir el orden de las FK: `departamentos` → `ubicaciones` y `edificios` → `laboratorios` → `activos` → `computadoras`, `riesgos`, `incidentes`… (tabla de orden en §19).
- Roles y permisos dependen de las membresías, y las Policies dependen de roles y permisos.
- Notificaciones, reportes, dashboard, IA y job programado dependen del **contexto de organización** (fase 2 del plan).
- El frontend depende del endpoint de contexto (`/organizacion/contexto`, ya existente) y necesitará un selector de organización.

## 9. Arquitectura propuesta

### 9.1 Comparación de estrategias

| Criterio | 1. BD compartida + `organizacion_id` | 2. Una BD por organización | 3. Esquemas separados (MySQL ≈ BD separadas) |
|----------|-------------------------------------|----------------------------|----------------------------------------------|
| Aislamiento | Lógico: depende del código. Se refuerza con FK compuestas, scopes y pruebas. | Físico: muy alto | Alto |
| Riesgo de fuga por error de programación | Medio, mitigable en 4 capas | Bajo | Bajo |
| Complejidad en Laravel | Baja o media: scopes, middleware, traits | Alta: conexión dinámica por petición, colas y scheduler por tenant, migraciones N veces | Alta (en MySQL un esquema **es** una base de datos) |
| Migraciones | Una vez | N veces, con versiones divergentes | N veces |
| Usuario en varias orgs | Natural (identidad global + membresías) | Complejo (BD central de identidades + BD por tenant) | Igual que la 2 |
| Backups y restauración | Uno global; restaurar **una** org exige exportar por `organizacion_id` | Por organización, trivial | Por esquema |
| Rendimiento | Índices compuestos `(organizacion_id, …)`; suficiente para decenas o cientos de orgs pequeñas | Escala horizontal | Similar a la 2 |
| Costo y operación (Docker, un VPS) | **Bajo**: un MySQL | Alto: conexiones, monitoreo, N backups | Alto |
| Catálogos globales (ISO, CVE) | Una copia | Se duplican o requieren una BD central | Igual que la 2 |
| Encaje con el código actual | **Alto**: ya existen `organizacion_id`, `actual()` y `ModuloService` | Bajo | Bajo |

### 9.2 Recomendación

**Estrategia 1, base de datos compartida**, con aislamiento en **cuatro capas independientes** (que falle una no expone datos):

1. **Contexto** (`ContextoOrganizacion`): la organización activa se resuelve **en el servidor**, desde la sesión, y se valida contra una membresía activa y una organización no suspendida. El cliente solo *solicita* un cambio.
2. **Modelo** (trait `PerteneceAOrganizacion`): *global scope* que filtra por la org activa, asignación automática en `creating` e **impedimento** de cambiar `organizacion_id` en `updating`. Lanza una excepción si se consulta un modelo aislado **sin** contexto, en lugar de devolver todo.
3. **Base de datos**: `organizacion_id NOT NULL` + FK; **FK compuestas** `(organizacion_id, x_id)` → `(organizacion_id, id)` en las relaciones críticas (activo → unidad, riesgo → activo, evidencia → dueño validado en el servicio); índices únicos por organización.
4. **Autorización y pruebas**: Policies que comprueban `modelo.organizacion_id === contexto` (defensa en profundidad si el scope se omite con `withoutGlobalScopes`), más una suite de aislamiento obligatoria en la CI.

**Cuándo reconsiderar la estrategia 2:** si un cliente exige aislamiento físico o residencia de datos por contrato, o si alguna organización supera el volumen razonable de una sola instancia. La capa de contexto de la estrategia 1 sería la base para esa evolución.

## 10. Modelo de organizaciones

`organizaciones` (existente) + `estado` (`activa`, `suspendida`, `en_baja`), `suspendida_en`, `motivo_suspension`, `dominio` opcional (resolución por subdominio para las páginas públicas), `limites` (JSON validado: usuarios, almacenamiento, tokens de IA). `slug` ya es único. La fila actual (UPTex) se conserva con `id = 1`.

## 11. Modelo de membresías

```
usuarios (identidad global: email único, contraseña, 2FA)
   │ 1..N
organizacion_usuario  (organizacion_id, usuario_id, rol_id, estado[activa|invitada|suspendida|revocada],
                       invitado_por, invitado_en, aceptado_en, suspendido_en, revocado_en, ultimo_acceso_en)
                       UNIQUE(organizacion_id, usuario_id)
   │ N..1
roles (organizacion_id NULL = plantilla de sistema; UNIQUE(organizacion_id, nombre)) ── role_permission ── permisos (global)
organizacion_invitaciones (organizacion_id, email, rol_id, token_hash, expira_en, aceptada_en, creada_por)
user_department_scope → se valida que la unidad pertenezca a la organización de la membresía
```

- **Un rol por membresía:** es el modelo actual, trasladado a la membresía.
- **Historial:** cada cambio de membresía (alta, rol, suspensión, revocación) va a `activity_log` con la organización.
- **Suspensión** a tres niveles: de la cuenta global (`usuarios.estado`, existente, bloquea todo), de la membresía (bloquea una org) y de la organización (bloquea a todos sus miembros).
- **Invitaciones:** token aleatorio guardado como **hash**, con caducidad, de un solo uso y ligado al correo.

## 12. Contexto organizacional

| Aspecto | Diseño |
|---------|--------|
| Almacenamiento | `session('organizacion_activa_id')` (sesión de servidor, driver `database`). **Nunca** de un parámetro ni de una cabecera por sí solos. |
| Resolución | Middleware `ResolverOrganizacionActiva` después de `auth:sanctum` y `AsegurarCuentaActiva`. (1) Lee la org de la sesión. (2) Valida membresía activa + org activa + cuenta activa. (3) Si falla o no existe, usa la única membresía activa, o responde `409 ORGANIZACION_REQUERIDA` si tiene varias. (4) Registra el contexto en un singleton `ContextoOrganizacion` *scoped* por petición. |
| Cambio | `POST /api/v1/organizaciones/{uuid}/activar`: valida la membresía, **regenera el id de sesión**, renueva el token CSRF, limpia las cachés por usuario y queda en la bitácora |
| Login | Tras autenticar: con una membresía, se activa; con varias, el frontend muestra el selector |
| Revocación y suspensión | El middleware revalida en **cada petición** (cacheado ≤ 60 s con versión por membresía): el acceso se corta de inmediato o en menos de un minuto |
| Tokens (si se usan) | Cada token lleva su `organizacion_id`: un token no sirve para otra org |
| Páginas públicas (login, marca) | Org por dominio o subdominio (`organizaciones.dominio`), o marca neutral de plataforma si no hay dominio |
| Frontend | `stores/organizacion` guarda la org activa recibida del servidor (solo presentación). Al cambiar de org se reinician los stores y se recarga el contexto. **No** envía `organizacion_id` en las peticiones. |
| Manipulación | Cualquier `organizacion_id` en el cuerpo de una petición se **ignora** (no es *fillable*; lo asigna el trait) |

## 13. Aislamiento de modelos y consultas

**Riesgos de depender solo de *global scopes*:**

| Caso | Mitigación |
|------|-----------|
| `withoutGlobalScopes()` | Prohibido fuera de `App\Plataforma\*` (regla de revisión y prueba de arquitectura con Pest `arch()`) |
| `DB::table()` y consultas crudas (`selectRaw` en `DashboardService`, `AIContextBuilder`) | Esas consultas parten de modelos con scope; las de `DB::table` deben revisarse una por una (inventario en la fase 3) |
| Relaciones `belongsTo` hacia modelos aislados | El scope también se aplica; las **FK compuestas** impiden apuntar a otra org |
| Jobs y comandos sin petición | Sin contexto, el trait **lanza una excepción** (no devuelve todo); los jobs restauran el contexto desde su payload |
| *Route model binding* | El scope se aplica al resolver el modelo: un uuid o id de otra org da **404** (no se revela su existencia) |
| Validación `exists:` / `unique:` | Reglas propias `ExisteEnOrganizacion` y `UnicoEnOrganizacion` (las nativas consultan sin scope) |
| Polimórficas | Al crear una evidencia, comentario o análisis se valida `dueño.organizacion_id === contexto` |
| Agregados (conteos y KPIs) | Parten de modelos con scope y cachean con la org en la clave |
| Consultas administrativas globales | Solo desde el **panel de plataforma**, con un servicio explícito y registro en bitácora |

Transacciones: la asignación de `organizacion_id` y las validaciones cruzadas ocurren dentro de las transacciones de servicio que ya existen.

## 14. Archivos

| Hoy [V] | Propuesta |
|---------|-----------|
| `evidencias/<aleatorio>` y `documentos/<aleatorio>` en el disco privado `local` | `orgs/<org_uuid>/evidencias/…`, `orgs/<org_uuid>/documentos/…` (prefijo por organización) |
| Descarga: controlador con Policy por rol | Policy de la **organización** + scope (404 si es de otra org) + **verificación del prefijo de ruta** antes de servir (defensa contra un `path_storage` manipulado) |
| Foto de perfil en el disco **public** (`fotos-perfil/<uuid>.webp`) | Moverla al disco privado y servirla con un endpoint autenticado; o aceptarla como pública por ser de la identidad global (decisión, ver §25) |
| Marca: `branding/<org_uuid>/v<n>/` [V] | Ya separada por organización ✔ |
| Base de conocimiento de IA | `orgs/<org_uuid>/conocimiento/…` |
| Exportaciones PDF/XLSX | Se generan en memoria o en un temporal y se borran (`tempnam` + `unlink`) [V]; basta con que la consulta esté aislada |
| Hash SHA-256 de las evidencias [V] | Se conserva (integridad) |
| Retención y eliminación | Eliminar una organización: soft-delete de la org, exportación previa y borrado del prefijo `orgs/<uuid>/` tras el periodo de retención |
| Archivos existentes de UPTex | **Se dejan donde están** y se migran por lotes al prefijo, actualizando `path_storage` en la misma transacción y verificando el hash (fase 6) |

## 15. Caché

| Clave [V] | Estado | Cambio |
|-----------|--------|--------|
| `dashboard-kpis:vN:generales` | **Global: fuga** | `dashboard-kpis:org{ID}:vN:generales` |
| `marca:vN:activa-{orgId}`, `modulos:vN:org-{orgId}` | Por org ✔ | Versión de invalidación también por org (hoy la versión es global: invalida todas, ineficiente pero seguro) |
| `organizacion:vN:id` | Única | Se elimina: la org sale del contexto |
| `parametros:vN:*` | Global | Por org |
| `ia-doc-texto:<sha256>` | Por contenido | Aceptable (no revela nada que no se tenga); opcionalmente prefijo de org |
| `CLAVE_DEGRADADO.modelo` (IA) | Global | Correcto (estado del proveedor) |

**Regla:** todo `Cache::remember` sobre datos de organización usa `CacheOrganizacion::clave($org, …)`. Una prueba de arquitectura prohíbe `CacheVersionado::clave` sin organización en servicios de dominio.

## 16. Procesos asíncronos

| Proceso [V] | Riesgo | Propuesta |
|-------------|--------|-----------|
| `NotificarPorEventoDominio` (en cola) | destinatarios globales | El evento lleva `organizacion_id`; `destinatarios()` consulta **membresías** de esa org con el rol o permiso pedido |
| Notificaciones en cola (5) | ejecutan sin contexto | Middleware de job que **restaura el contexto** desde `organizacion_id` serializado (patrón *tenant-aware job*) |
| `NotificarAccionesVencidasJob` (scheduler, diario) | recorre todo | Iterar organizaciones **activas** y, para cada una, establecer el contexto y respetar su módulo de auditorías |
| `WebPushChannel` | el contenido sale del evento | hereda el contexto de la notificación |
| `RegistrarActivityLog*` | sin org | añadir `organizacion_id` desde el contexto o el modelo |
| `failed_jobs` | reintentos | el payload conserva la org; el reintento restaura el contexto |
| Sesiones | org activa en la sesión | regenerar al cambiar de org |

## 17. Asistente de IA

| Aspecto | Estado actual [V] | Riesgo multiempresa | Propuesta |
|---------|-------------------|--------------------|-----------|
| Contexto de organización | `AIOrganizationContext` → `actual()` | Todas las orgs recibirían el perfil de la org 1 | Leer de `ContextoOrganizacion` |
| Datos de módulos (`AIContextBuilder`) | `::query()` globales con permiso por rol | **El modelo recibiría activos, riesgos e incidentes de otras orgs** | Al heredar los modelos con scope, se aíslan solos; además `AIAccessControl` usa el rol de la membresía |
| Base de conocimiento (RAG) | global | **CRÍTICO: documentos de A en las respuestas a B** | `organizacion_id` en documentos y fragmentos; `buscar()` filtrado |
| Conversaciones | por usuario ✔ | mezcla entre orgs del mismo usuario | `organizacion_id` en la conversación |
| Análisis | por usuario; entidad polimórfica | entidad de otra org por id | validar la org de la entidad |
| Cuota | por usuario y **global** | una org agota a todas | cuota por org |
| Prompts | instrucción armada por petición, sin caché | — | sin cambio |
| Datos a Gemini | perfil acotado, sin contactos ✔ | — | sin cambio |
| Logs | `ia_registros_uso` sin org | sin trazabilidad por org | columna |

**Conclusión:** hoy **sí** existiría riesgo de que una organización reciba contexto y datos de otra a través de la IA (RAG global y consultas sin scope). La mitigación llega sobre todo con las capas 1 y 2, más los cambios específicos del RAG y las conversaciones.

## 18. Administración global

- **Roles separados:** el *operador de plataforma* es un atributo de la **identidad** (`usuarios.es_operador_plataforma` o la tabla `operadores_plataforma`), **no** un rol de organización. `Gate::before` deja de conceder todo por el nombre «Administrador». El «Administrador» de una org solo administra su org.
- **Panel** (rutas `/api/v1/plataforma/*` con un middleware propio y 2FA obligatoria):
  - alta, edición, activación y suspensión de organizaciones (con motivo);
  - estado y estadísticas **agregadas** (conteos por org, almacenamiento y consumo de IA; sin acceder a los datos de dominio);
  - membresías (alta del primer administrador de una org);
  - límites;
  - configuraciones globales (catálogos ISO y CVE, `feature_flags`);
  - bitácora de plataforma (`activity_log` con `organizacion_id = null`).
- **Acceso de soporte** a los datos de una org: solo con «suplantación» explícita, temporal, registrada en las bitácoras de plataforma y de la org, y visible para el admin de la org. Decisión de gobierno pendiente.

## 19. Migración de UPTex

**Principio:** UPTex es la organización `id = 1` (ya existe: `slug = principal`). Ningún `id` ni `uuid` cambia. Las migraciones son **aditivas y por pasos**, cada una verificable y reversible.

### 19.1 Preparación
1. **Backups:** `scripts/backup.sh` (dump + tar de `storage_data`), comprobados con `gzip -t`, conteo de tablas y restauración de prueba en una pila desechable (`scripts/pruebas/backend-aislado.sh` ya prepara esa infraestructura). Guardar también la `APP_KEY`.
2. **Inventario de referencia:** filas por tabla (§2) y hash por tabla (`CHECKSUM TABLE`) guardados como línea base.
3. **Huérfanos antes de migrar** (consultas de solo lectura): evidencias y comentarios cuyo dueño polimórfico no existe; `activity_log.entidad_id` inexistente (aceptable: es histórico); archivos referenciados que no existen (**ya detectados: faltan 7 de 8 archivos**, ver la auditoría de despliegue); usuarios sin rol válido.

### 19.2 Orden de migraciones (cada una en su propio archivo)

| Paso | Cambio | Datos de UPTex |
|------|--------|----------------|
| M1 | `organizaciones.estado`, `dominio`, `limites` | UPTex = `activa` |
| M2 | `organizacion_usuario` + backfill: cada usuario → (org 1, `rol_id` actual, `activa`) | 9 membresías; verificar 9 = 9 |
| M3 | `roles.organizacion_id` *nullable*; roles actuales → org 1; `UNIQUE(org, nombre)` reemplaza `UNIQUE(nombre)` | 6 roles; `role_permission` intacto (80) |
| M4 | `organizacion_id` **nullable** + índice en las tablas A, D y C (orden FK: departamentos → ubicaciones, edificios → laboratorios → activos → computadoras, software → riesgos, planes → incidentes → evidencias, comentarios → auditorías → hallazgos → NC → acciones → documentos → versiones → exportaciones, notificaciones → IA → activity_log → configuración, matriz) | — |
| M5 | **Backfill** `organizacion_id = 1` por lotes (`UPDATE … WHERE organizacion_id IS NULL LIMIT 1000`) | todas las filas |
| M6 | Verificación: `COUNT(*) WHERE organizacion_id IS NULL` = 0 por tabla; conteos = línea base | — |
| M7 | `NOT NULL` + FK a `organizaciones` + únicos por org (`departamentos(org, clave)`, `edificios`, `computadoras`, `configuracion_sistema`, `matriz_riesgo`, `software_catalogo`) + FK compuestas críticas | — |
| M8 | `organizacion_controles` (org, control, estado…) + copia del `estado_implementacion` actual para org 1. La columna antigua se **conserva** (sin uso) hasta validar. | 93 filas |
| M9 | Archivos: mover a `orgs/<uuid-uptex>/…` por lotes, verificando el SHA-256 y actualizando `path_storage` | 4 evidencias, 3 versiones (solo existen 1 + 0 físicamente) |

### 19.3 Verificación y rollback
- **Después de cada paso:** conteos iguales a la línea base, 0 nulos, integridad referencial (`SELECT` de FK sin padre = 0) y suite completa en verde.
- **Prueba funcional** con los datos de UPTex restaurados en una pila desechable (como se hizo con la migración configurable).
- **Rollback:** M1–M6 tienen `down()` reversible (columnas *nullable*). M7 y M8 son reversibles quitando las restricciones. Ante cualquier discrepancia, se **restaura el backup del paso** (siempre se toma uno antes de cada despliegue con `desplegar.sh`).
- **No se borra** ninguna columna antigua (`usuarios.rol_id`, `controles_iso.estado_implementacion`) hasta que una versión posterior lo confirme.

## 20. Estrategia de pruebas (matriz de aislamiento)

Base de pruebas: dos organizaciones (A y B) con datos espejo; usuarios `a_admin`, `a_lector`, `b_admin`, `ab_miembro` (membresía en ambas), `sin_membresia` y `operador`.

| # | Escenario | Tipo | Resultado esperado |
|---|-----------|------|--------------------|
| T01 | A lista activos | + | solo los de A |
| T02 | A pide `GET /activos/{uuid-de-B}` | − | 404 (no 403: no se revela la existencia) |
| T03 | A hace `PUT` o `DELETE` sobre un activo de B | − | 404, y B sin cambios en la base |
| T04 | A descarga una evidencia de B (uuid conocido) | − | 404; ningún byte servido |
| T05 | A pide `GET /auditorias/1..N` (enumeración) | − | solo las de A; el resto 404 |
| T06 | A genera reportes PDF/XLSX | − | sin una sola fila de B (comprobado por contenido) |
| T07 | A abre una conversación de IA de B | − | 404 |
| T08 | A pregunta a la IA por datos de B (nombre de un activo de B) | − | el prompt enviado (Http::fake) no contiene datos de B; el RAG no devuelve documentos de B |
| T09 | A envía `organizacion_id` de B en el cuerpo o una cabecera | − | se ignora; el registro queda en A |
| T10 | A cambia la marca o los módulos | − | B sin cambios |
| T11 | A consulta las unidades de B (`/catalogos/departamentos`, `/organizacion/unidades`) | − | solo las de A |
| T12 | Caché: el dashboard de A y luego el de B | − | cifras distintas y correctas |
| T13 | A asigna a un activo una unidad, ubicación o responsable de B | − | 422 (validación) y la FK compuesta lo rechaza |
| T14 | `ab_miembro` cambia de A a B | + | sesión regenerada; ve solo B |
| T15 | `sin_membresia` intenta activar A | − | 403 y bitácora |
| T16 | La organización B se suspende | − | sus miembros reciben 403 en la siguiente petición |
| T17 | Se revoca la membresía de `ab_miembro` en B | − | pierde B de inmediato; conserva A |
| T18 | Riesgo crítico en A | − | notifica solo a los responsables de A (correo, sistema y push) |
| T19 | Job de acciones vencidas | − | procesa cada org con su contexto; sin cruces |
| T20 | Job reintentado (`failed_jobs`) | − | conserva la organización |
| T21 | El admin de A lista usuarios y bitácora | − | solo los de A |
| T22 | Únicos por org: misma `clave` de unidad en A y B | + | permitido |
| T23 | Modelo aislado consultado sin contexto (consola o job) | − | excepción, no datos |
| T24 | `withoutGlobalScopes` fuera del panel de plataforma | − | falla la prueba de arquitectura (Pest `arch`) |
| T25 | El operador de plataforma ve estadísticas agregadas | + | sin acceso a los registros de dominio |
| T26 | Páginas públicas por dominio de A y de B | + | cada una con su marca |
| R01 | **Regresión:** la suite completa actual (373) con UPTex como org única | + | verde sin cambiar expectativas |
| R02 | Migración sobre una copia real de UPTex | + | conteos y hashes iguales, 0 nulos y 0 huérfanos nuevos |

## 21. Plan de implementación (no ejecutado)

| Fase | Objetivo | Componentes y archivos | Riesgos | Pruebas y aceptación | Rollback | Impacto en UPTex |
|------|----------|------------------------|---------|----------------------|----------|------------------|
| **0. Línea base** | Backups, inventario, huérfanos, pruebas actuales en verde | `scripts/backup.sh`, consultas de solo lectura | ninguno | restauración probada | — | ninguno |
| **1. Membresías y contexto** | `organizacion_usuario`, `ContextoOrganizacion`, middleware, selector | `app/Support/ContextoOrganizacion`, `app/Http/Middleware/ResolverOrganizacionActiva`, `AuthController`, `stores/organizacion.js`, `OrganizacionService::actual()` | romper el login | T14–T17 y R01 | quitar el middleware; la tabla puede quedar | 9 membresías creadas |
| **2. Roles por organización** | `roles.organizacion_id`, `tienePermiso` contra la membresía, operador de plataforma, `Gate::before` revisado | `Usuario`, `AuthServiceProvider`, Policies, `RolController`, `AIAccessControl` | escalada o bloqueo de admins | T15, T21, T25 y R01 | restaurar el `Gate::before` anterior | 6 roles → org 1 |
| **3. Aislamiento de datos (núcleo)** | trait `PerteneceAOrganizacion`, columnas, backfill y restricciones | todos los modelos A, C y D; migraciones M4–M7; reglas `ExisteEnOrganizacion` | consultas crudas olvidadas; `unique:` nativas | T01–T05, T11, T13, T22–T24 | M4–M6 reversibles | columna = 1 |
| **4. Catálogos y configuración** | `organizacion_controles`, matriz y configuración por org | `ControlIsoService`, `ComplianceCalculator`, `MatrizRiesgoResolver`, `ParametrosSistema` | cálculo de cumplimiento | T10 y pruebas de cumplimiento | conservar la columna antigua | copia 1:1 |
| **5. Transversales** | caché, notificaciones, jobs, bitácora y búsqueda | `CacheVersionado`, `Events/*::destinatarios`, `NotificarAccionesVencidasJob`, `Bitacora`, `BusquedaGlobalService`, `CatalogoController` | fugas en procesos asíncronos | T12, T18–T21 | por componente | ninguno |
| **6. Archivos** | prefijo por org y verificación de ruta | `EvidenciaUploader`, `DocumentoService`, `EvidenciaController`, `PerfilService` | archivos perdidos | T04 y hash antes/después | tabla de equivalencias de rutas | movimiento verificado |
| **7. IA** | RAG, conversaciones, análisis y cuota por org | `AIKnowledgeBase`, `SGSIIntelligenceService`, `AIUsageTracker`, `AIOrganizationContext` | contexto mezclado | T07–T08 | columnas *nullable* | conversaciones → org 1 |
| **8. Panel de plataforma y páginas públicas** | alta y suspensión de orgs, estadísticas, dominio | rutas `/plataforma/*`, vistas nuevas, `MarcaService::publica()` | exposición administrativa | T16, T25, T26 | desactivar las rutas | ninguno |
| **9. Validación final** | suite de aislamiento completa en CI, prueba con datos reales y revisión de seguridad | `.github/workflows/ci.yml`, `tests/Aislamiento/*` | — | T01–T26 + R01–R02 | — | verificado |

**Criterio de bloqueo:** no se crea una **segunda organización real** hasta completar las fases 1–7 con T01–T24 en verde.

## 22. Criterios de aceptación

1. Las 26 pruebas de aislamiento y las 2 de regresión pasan en la CI, con datos espejo en dos organizaciones.
2. Hay 0 consultas a modelos aislados sin contexto, garantizado por prueba de arquitectura.
3. Las tablas A, C y D tienen `organizacion_id NOT NULL` con FK, y los índices únicos son por organización.
4. Los datos de UPTex son idénticos a la línea base (conteos y hashes), con 0 huérfanos nuevos.
5. La suspensión y la revocación surten efecto en la siguiente petición o en ≤ 60 s.
6. Los procesos asíncronos conservan la organización, también en los reintentos.
7. Ningún prompt enviado a Gemini contiene datos de otra organización (verificado con `Http::fake`).

## 23. Riesgos y mitigaciones

| Riesgo | Mitigación |
|--------|-----------|
| Olvidar una consulta cruda o un `DB::table` | Inventario en la fase 3 + capa de Policy + prueba de arquitectura |
| Deshabilitar un scope «por comodidad» | `withoutGlobalScopes` solo en `App\Plataforma`, revisado |
| Migración con datos inconsistentes | Backfill nullable → verificación → NOT NULL; backup por paso |
| Rendimiento por los índices nuevos | Índices compuestos `(organizacion_id, …)`; el volumen actual es pequeño |
| Romper la app Android y la PWA | El cambio es en el servidor; la SPA solo añade el selector de org; la sesión sigue por cookie |
| Escalada de admins | El operador de plataforma se separa del rol de organización antes de crear orgs |
| Complejidad para la tesis | Implementar por fases con criterios de aceptación medibles |

## 24. Limitaciones de esta auditoría

- **No se ejecutó ninguna prueba de aislamiento**: no existe el código que probar.
- Los riesgos de §6 se basan en el código y el esquema actuales; algunos ([I]) deben confirmarse al implementar.
- No se analizó el código que creó las 16 migraciones ni las tablas CVE ajenas a V9.
- No se auditó la configuración de Azure ni la app Android más allá de su dependencia de la sesión.
- No se midió el rendimiento con varias organizaciones.

## 25. Recomendaciones

1. **No crear una segunda organización** en ningún entorno con datos reales hasta cerrar las fases 1–7.
2. Empezar por las **fases 0–2** (línea base, membresías y contexto, roles por org): es la base que vuelve medibles las demás.
3. Corregir antes de multiempresa, porque también benefician a la instalación actual:
   - recuperar o depurar los 7 archivos faltantes de UPTex;
   - mover la foto de perfil al disco privado;
   - convertir las rutas por id secuencial a uuid.
4. Decisiones de gobierno pendientes:
   - ¿el operador de plataforma puede ver los datos de una organización (suplantación auditada)?
   - ¿las fotos de perfil son públicas?
   - ¿los catálogos de amenazas y vulnerabilidades son editables por org?
   - ¿qué límites tiene cada org?
5. **Para la tesis:** presentar la arquitectura en 4 capas (contexto, modelo, base de datos, autorización y pruebas) y la matriz T01–T26 como evidencia verificable del aislamiento. No describir la plataforma como multiempresa hasta que esa matriz pase.

### Elementos que podrían comprometer la integridad de UPTex
- Un backfill que deje filas con `organizacion_id` nulo o con un valor distinto de 1.
- Cambiar los índices únicos sin verificar duplicados previos (hoy no hay duplicados: una sola org).
- Mover archivos sin verificar el hash ni actualizar `path_storage` en la misma transacción.
- Eliminar `usuarios.rol_id` o `controles_iso.estado_implementacion` antes de migrar su contenido.
- Revisar `Gate::before` sin crear antes la membresía de administrador de UPTex (bloquearía su administración).
- Las 16 migraciones ajenas: una migración nueva con el mismo nombre se consideraría ya aplicada.
