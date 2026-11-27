# Diseño arquitectónico — Plataforma SGSI multiempresa

| | |
|---|---|
| **Documento** | Especificación técnica de arquitectura multiempresa |
| **Proyecto** | SGSI (evolución de SGSI UPTex) — Proyecto de tesis |
| **Versión** | 1.2 · **Enfoque aprobado** por el responsable del proyecto (2026-11-25) · decisiones P-1…P-7 (2026-11-25) y P-8…P-10 (2026-11-26) incorporadas · **no implementado** |
| **Fecha** | 2026-11-25 · revisión 1.2: 2026-11-26 |
| **Cambios de la 1.3 (2026-11-27)** | F2 implementada en local ([resultados](resultados-fase-2.md)): PD-02 resuelta (§39.1); I-18 e I-19 (§40); ADR-26. |
| **Cambios de la 1.2** | Resultado del [preflight de la F1](preflight-fase-1.md). **P-8 (IF-07, opción A):** la relación membresía–rol es simple en la F1 y pasa a compuesta en la F2 (§11.1, §16, §19, MT-03B). Las invitaciones pasan a la F2. **P-9:** `RESTRICT` en todas las FK de `accesos_soporte` hacia `usuarios`, y procedimiento de baja de usuarios (§30.1.1). **P-10:** la APK sale de las prioridades. Conteo de tablas corregido a 63 ([línea base](linea-base-uptex.md)). MT-12 se separa de MT-13 (`accesos_soporte`). Inconsistencias I-12…I-17 (§40). |
| **Rama analizada** | `feature/configurable-sgsi-platform` · base `a63eddf` · 103 entradas sin commit (preservadas) |
| **Documentos relacionados** | [Auditoría previa](auditoria-arquitectura-multiempresa.md) · [Decisiones (ADR)](decisiones-arquitectonicas-multiempresa.md) · [Plan de implementación](plan-implementacion-multiempresa.md) · [Anomalías preexistentes de UPTex](anomalias-preexistentes-uptex.md) · [Línea base de datos](linea-base-uptex.md) · [Preflight de la F1](preflight-fase-1.md) |
| **Estado del sistema** | **Una organización por instalación. NO es multiempresa.** |

---

## 1. Contexto
El SGSI es una plataforma ISO/IEC 27001:2022 construida con Laravel 12.72 (PHP 8.5.13), Vue 3, MySQL 8.0.46 y Sanctum en modo SPA (cookie de sesión, driver `database`). Corre en Docker (proxy nginx, app Apache con supervisord para web, cola y scheduler, y MySQL) y hoy está desplegada en Azure para una sola organización: **SGSI UPTex**. La evolución anterior la hizo **configurable** (identidad, marca, módulos, estructura, IA contextual) para una organización por instalación.

## 2. Objetivo
Permitir que **varias organizaciones operen simultáneamente** en una misma instalación, con separación lógica y autorización estricta de todos sus datos. Una misma cuenta puede pertenecer a varias organizaciones con roles independientes. UPTex debe migrarse como la primera organización sin pérdida de datos.

## 3. Alcance

| Dentro | Fuera |
|--------|-------|
| Modelo de organizaciones, membresías, roles, contexto, aislamiento de datos, archivos, caché, colas, notificaciones, bitácora, IA, catálogos, páginas públicas, operador de plataforma, límites (preparación), migración de UPTex, pruebas | Modelo comercial y facturación · **dominios personalizados por organización (P-5)** · base de datos por tenant · residencia de datos por región · rediseño de la interfaz · app iOS |

## 4. Estado actual (verificado el 2026-11-25)

| Elemento | Valor |
|----------|-------|
| Tablas | 63 (MySQL; corregido el 2026-11-26, antes «61») · 62 migraciones registradas (46 en el repositorio; 3 del esqueleto de Laravel generado al construir la imagen; 13 de otro código) · [línea base](linea-base-uptex.md) |
| Con `organizacion_id` | 2 (`organizacion_marcas`, `organizacion_modulos`) |
| *Global scopes* de aislamiento | 0 (`ActivityLog::booted()` solo garantiza la inmutabilidad) |
| Organizaciones | 1 (`slug = principal`, UPTex) |
| Datos de UPTex | 9 usuarios, 6 roles, 38 permisos, 80 asignaciones de rol a permiso, 71 activos, 15 riesgos, 4 incidentes, 4 evidencias, 3 auditorías, 2 hallazgos, 1 NC, 1 acción correctiva, 2 documentos (3 versiones), 93 controles, 9 unidades, 12 ubicaciones, 537 registros de bitácora, 6 conversaciones de IA con 18 mensajes, 9 análisis de IA, 43 registros de uso de IA, 10 notificaciones, 1 suscripción push |
| Archivos de UPTex | La base referencia 8 archivos y **solo existe 1** (anomalía previa; ver ADR-16) |
| Pruebas | Pest 373 pasan (5 omitidas) · Vitest 127 |

**Contraste con la auditoría previa.** No hay diferencias materiales: el número de cambios sin commit sigue en 103 y las conclusiones se confirman en el código. Detalles nuevos verificados para esta especificación:
- `activity_log` no guarda IP ni origen.
- `evidencias` y `documento_version` no guardan el tamaño del archivo.
- La foto de perfil se expone como `foto_url` desde el recurso de la API, y la SPA la trata como una URL opaca, lo que permite cambiar su origen sin tocar la interfaz.
- Existe `BaseRepository::query()`, pero varios servicios usan `Modelo::query()` directamente.

**Cambios de datos posteriores a la versión 1.0 (hechos por el responsable desde la interfaz, no por este diseño):** el 2026-11-25 se actualizó la organización (`activity_log` 642) y se aplicó la marca v1 (`organizacion_marcas` id 1, `activity_log` 643, 6 archivos en `branding/{uuid}/v1/`). La línea base de archivos con hashes está en [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md): 7 ausencias aceptadas, 7 presentes verificables y 1 huérfano.

**Verificaciones añadidas en la versión 1.1:**
- 0 de 9 usuarios tienen 2FA confirmada, entre ellos 4 administradores (1 suspendido).
- El restablecimiento de 2FA lo hace hoy un administrador sobre cualquier usuario (Policy `update`).
- Laravel confía en `'*'` como proxy y nginx **añade** `X-Forwarded-For`.

## 5. Arquitectura existente

```mermaid
flowchart LR
    C[SPA Vue / PWA / APK] -- cookie de sesión --> P[nginx proxy]
    P --> A[Laravel]
    A --> M1[auth:sanctum + AsegurarCuentaActiva + AsegurarModuloActivo]
    M1 --> CT[Controlador]
    CT --> POL["Policy (rol GLOBAL)"]
    CT --> SV[Servicios / Repositorios]
    SV --> ORG["OrganizacionService::actual() = primera fila"]
    SV --> DB[("MySQL: 61 de 63 tablas sin organizacion_id")]
    SV --> FS["Storage: evidencias/ documentos/ (planos), public/fotos-perfil"]
    SV --> CA["Caché: dashboard GLOBAL"]
    SV --> Q["Cola: destinatarios por rol GLOBAL"]
```

## 6. Hallazgos (resumen de la auditoría, revalidados)

| Severidad | Id | Hallazgo |
|-----------|----|----------|
| CRÍTICO | AIS-01 | Consultas globales sin organización |
| CRÍTICO | AIS-02 | IDs secuenciales en rutas (riesgos, auditorías, NC, acciones, edificios, laboratorios, ubicaciones, controles) |
| CRÍTICO | AIS-03 | Estado de los controles ISO global |
| CRÍTICO | AIS-04 | Archivos sin separación por organización |
| CRÍTICO | AIS-05 | Caché del dashboard global |
| CRÍTICO | AIS-06 | Notificaciones a destinatarios de todas las organizaciones |
| CRÍTICO | AIS-07 | Base de conocimiento de la IA global |
| CRÍTICO | AIS-08 | `Gate::before` concede todo al nombre «Administrador» |
| CRÍTICO | AIS-09 | Bitácora global |
| ALTO | AIS-10–18, SEG-01/02 | Catálogos que exponen usuarios; únicos globales que sirven de oráculo; relaciones cruzadas; polimórficas sin validar; job sin contexto; marca pública sin organización; `actual()` único; reportes globales; cuota de IA compartida; administradores sin separar; contexto manipulable |
| MEDIO | AIS-19–26, SEG-03/04 | Foto pública; `user_department_scope`; sesión sin organización; parámetros globales; conversaciones mezcladas; búsqueda; reglas por nombre de rol; caché de permisos sin organización |
| BAJO / INFO | AIS-27–30, SEG-05 | Tokens sin uso; restablecimiento de contraseña global; *health log*; *feature flags*; migraciones ajenas |

## 7. Problemas que la arquitectura debe resolver

1. Dar identidad a la organización en cada operación (petición, job, comando, correo y prompt).
2. Impedir el acceso a registros ajenos aunque se conozca su identificador.
3. Impedir relaciones entre registros de organizaciones distintas.
4. Separar los privilegios de plataforma de los privilegios de organización.
5. Migrar UPTex sin pérdida y de forma verificable.
6. Demostrar el aislamiento con pruebas automatizadas reproducibles.

## 8. Decisiones arquitectónicas

Formalizadas en el [registro ADR](decisiones-arquitectonicas-multiempresa.md):

| ADR | Decisión |
|-----|----------|
| 01 | BD compartida + aislamiento en 5 capas |
| 02 | Identidad global + `organizacion_membresias` |
| 03 | Roles por organización con `clave_sistema`; plantillas en código |
| 04 | Operador de plataforma separado de las organizaciones |
| 05 | Sin acceso automático del operador; **acceso de soporte implementado**: aprobado por un admin de la org, solo lectura, ≤ 2 h, revocable, auditado (P-3, P-6) |
| 06 | Organización activa en la sesión del servidor, validada en cada petición |
| 07 | Trait *fail-closed* + FK compuestas donde MySQL lo permite |
| 08 | Únicos por organización, analizados uno por uno |
| 09 | `organizacion_controles` para el estado ISO |
| 10 | Archivos privados con prefijo `orgs/{uuid}`; foto de perfil privada |
| 11 | Contexto explícito en jobs, eventos, scheduler y caché |
| 12 | IA aislada por selección de datos en el backend |
| 13 | Catálogos globales, mixtos y organizacionales |
| 14 | Configuración, marca y módulos por organización |
| 15 | **Resuelto (P-1):** el admin de org suspende membresías; la suspensión global es del operador |
| 16 | **Resuelto (P-2):** línea base de anomalías (7 ausencias aceptadas); una anomalía nueva detiene la migración |
| 17 | **Un solo dominio (P-5):** sin dominios personalizados; resolución de marca pública por un único punto extensible |
| 18 | Límites preparados sin modelo comercial |
| 19 | Bitácora con ámbito, origen, acceso de soporte e **IP de origen** en una tabla separada con retención (P-4) |
| 20 | Restricciones del proceso |
| 21 | **2FA obligatoria** para operadores y administradores de org; enrolamiento sin bloqueo; recuperación asistida auditable (P-7) |
| 22 | **Proxies de confianza explícitos** (red interna de Docker) y nginx que sobrescribe `X-Forwarded-For` |
| 23 | **Marca predeterminada de la plataforma**, inicializada con la de UPTex (consecuencia de P-5) |
| 24 | **Relación membresía–rol en dos etapas (P-8):** FK simple en la F1; FK compuesta `(organizacion_id, rol_id)` en la F2, tras organizar los roles |
| 25 | **Integridad de `accesos_soporte` (P-9):** `RESTRICT` hacia `usuarios`; las identidades no se borran físicamente; baja por suspensión o revocación |

## 9. Arquitectura objetivo

```mermaid
flowchart TB
    subgraph Cliente
      SPA["SPA / PWA / APK<br/>(sin organizacion_id propio)"]
    end
    subgraph Servidor Laravel
      AUTH[auth:sanctum]
      CTA[AsegurarCuentaActiva]
      ROA["ResolverOrganizacionActiva<br/>(sesión + membresía + estado)"]
      MOD[AsegurarModuloActivo<br/>módulos de la org activa]
      CTX[("ContextoOrganizacion<br/>scoped por petición/job")]
      POL["Policies<br/>(permiso de la membresía + org del registro)"]
      SRV[Servicios]
      TR["Modelos con PerteneceAOrganizacion<br/>(scope fail-closed)"]
      PLAT["Rutas /plataforma/*<br/>EsOperadorPlataforma"]
    end
    subgraph Datos
      DB[("MySQL compartida<br/>organizacion_id NOT NULL + FK compuestas")]
      FS[("Storage privado<br/>orgs/{uuid}/... · identidades/{uuid}/...")]
      CACHE[("Caché<br/>claves org:{id}:...")]
      QUEUE[("Cola<br/>payload con organizacion_id")]
    end
    SPA --> AUTH --> CTA --> ROA --> MOD --> POL --> SRV --> TR --> DB
    ROA --> CTX
    SRV --> FS
    SRV --> CACHE
    SRV --> QUEUE
    QUEUE -->|job middleware restablece contexto| CTX
    SPA -. operador .-> PLAT --> SRV
    VER["Capa 5: pruebas de aislamiento,<br/>detector de consultas, comando de integridad"] -.-> DB
```

### 9.1 Las cinco capas de aislamiento

| Capa | Mecanismo | Qué detiene | Si falla |
|------|-----------|-------------|----------|
| **L1 Contexto** | `ResolverOrganizacionActiva` + `ContextoOrganizacion` | contexto falso o expirado, membresía revocada, organización suspendida | L2 falla cerrada (excepción) |
| **L2 Modelo** | Trait `PerteneceAOrganizacion` | lecturas, ediciones y borrados de otra org; *route binding* de otra org (404); `organizacion_id` manipulado | L3 impide relaciones cruzadas; L4 revalida |
| **L3 Base de datos** | `NOT NULL` + FK compuestas + únicos por org | relaciones cruzadas; filas sin organización | L5 lo detecta |
| **L4 Autorización** | Policies que comparan `registro.organizacion_id` con el contexto; permisos de la membresía | consultas con el scope desactivado, servicios administrativos | L5 |
| **L5 Verificación** | Matriz de pruebas, detector de consultas en la CI, comando de integridad | regresiones y consultas nuevas sin organización | bloquea el *merge* |

## 10. Modelo de organizaciones

### 10.1 Tabla `organizaciones` (existente + columnas nuevas)

| Columna | Tipo | Nota |
|---------|------|------|
| `id`, `uuid`, `slug` | existentes | `uuid` y `slug` únicos ya existen |
| `nombre`, `nombre_comercial`, `nombre_sistema`, `nombre_corto`, `tipo`, `sector`, `descripcion`, contacto, responsables, `zona_horaria`, `formato_fecha`, `preferencias` | existentes | sin cambios |
| `configurada_en`, `asistente_paso` | existentes | asistente inicial |
| **`estado`** | `VARCHAR(20) NOT NULL DEFAULT 'activa'` | `en_configuracion`, `activa`, `suspendida`, `desactivada`, `en_baja` |
| **`estado_cambiado_en`**, **`estado_cambiado_por`** (FK usuarios, SET NULL), **`motivo_estado`** (`VARCHAR(500)`) | nuevas | trazabilidad |
| **`baja_programada_para`** | `DATE NULL` | solo en `en_baja` |
| **`limites`** | `JSON NULL` | ADR-18, claves fijas validadas |
| `created_at`, `updated_at` | existentes | |

### 10.2 Estados y efectos

| Estado | Acceso de miembros | Procesos (scheduler, colas, notificaciones) | Archivos | Membresías | Transiciones permitidas |
|--------|--------------------|---------------------------------------------|----------|------------|-------------------------|
| `en_configuracion` | solo administradores de la organización (asistente inicial) | no corren | sí, para el admin | invitaciones permitidas | → `activa` |
| `activa` | normal | corren | normales | normales | → `suspendida`, `desactivada` |
| `suspendida` | **ninguno**: `403 ORGANIZACION_SUSPENDIDA` y aviso en el selector | **no** se ejecutan; los jobs encolados se descartan con registro | conservados, sin descarga | se conservan, sin uso | → `activa`, `desactivada` |
| `desactivada` | ninguno; no aparece en el selector | no corren | conservados | se conservan | → `activa`, `en_baja` |
| `en_baja` | ninguno | no corren | conservados hasta la purga **manual** | se conservan | → `desactivada` (cancelar) |

**No hay eliminación física automática.** La purga es un comando manual de plataforma con doble confirmación y exportación previa, fuera del alcance inicial.

## 11. Modelo de membresías

```mermaid
erDiagram
    USUARIOS ||--o{ ORGANIZACION_MEMBRESIAS : "pertenece"
    ORGANIZACIONES ||--o{ ORGANIZACION_MEMBRESIAS : "agrupa"
    ROLES ||--o{ ORGANIZACION_MEMBRESIAS : "asigna"
    ORGANIZACIONES ||--o{ ROLES : "define"
    ROLES ||--o{ ROLE_PERMISSION : "otorga"
    PERMISOS ||--o{ ROLE_PERMISSION : "catálogo global"
    ORGANIZACIONES ||--o{ ORGANIZACION_INVITACIONES : "emite"
    ORGANIZACION_MEMBRESIAS ||--o{ USER_DEPARTMENT_SCOPE : "alcance por unidad"
    DEPARTAMENTOS ||--o{ USER_DEPARTMENT_SCOPE : "unidad"
    ORGANIZACIONES ||--o{ DEPARTAMENTOS : "estructura"
    USUARIOS ||--o| OPERADORES_PLATAFORMA : "puede ser"
    ORGANIZACIONES ||--o{ ACCESOS_SOPORTE : "autoriza"
    USUARIOS ||--o{ ACCESOS_SOPORTE : "solicita (operador)"
    USUARIOS |o--o{ ACCESOS_SOPORTE : "aprueba (admin de la org)"

    USUARIOS {
        bigint id PK
        char uuid UK
        string email UK
        string estado "cuenta global"
    }
    ORGANIZACIONES {
        bigint id PK
        char uuid UK
        string slug UK
        string estado
    }
    ORGANIZACION_MEMBRESIAS {
        bigint id PK
        char uuid UK
        bigint organizacion_id FK
        bigint usuario_id FK
        bigint rol_id FK
        string estado
        timestamp activada_en
        timestamp revocada_en
        int version_acceso
    }
    ROLES {
        bigint id PK
        bigint organizacion_id FK
        string nombre
        string clave_sistema
    }
    ORGANIZACION_INVITACIONES {
        bigint id PK
        bigint organizacion_id FK
        string email
        bigint rol_id FK
        char token_hash UK
        timestamp expira_en
    }
    OPERADORES_PLATAFORMA {
        bigint id PK
        bigint usuario_id UK
        boolean activo
    }
    ACCESOS_SOPORTE {
        bigint id PK
        bigint organizacion_id FK
        bigint solicitado_por FK "usuarios RESTRICT"
        bigint aprobado_por FK "usuarios RESTRICT, distinto"
        string estado
        timestamp expira_en
    }
```

**Etapas de la relación membresía–rol (P-8 / ADR-24):** en la **F1**, `organizacion_membresias.rol_id` es una FK **simple** a `roles(id)`, porque los roles todavía son globales. En la **F2**, MT-03 da organización a los roles y MT-03B convierte esa FK en **compuesta** `(organizacion_id, rol_id) → roles(organizacion_id, id)`. El diagrama muestra el modelo final (después de la F2). Las invitaciones (`ORGANIZACION_INVITACIONES`) se crean en la F2, directamente con la FK compuesta.

### 11.1 `organizacion_membresias`

| Columna | Tipo | Regla |
|---------|------|-------|
| `id`, `uuid` | PK, `CHAR(36)` único | `uuid` en URLs (sin ids secuenciales) |
| `organizacion_id` | FK `organizaciones` RESTRICT | |
| `usuario_id` | FK `usuarios` RESTRICT | |
| `rol_id` | **F1 (MT-04):** FK **simple** `roles(id)` RESTRICT, `NOT NULL`. **Desde la F2 (MT-03B):** FK **compuesta** `(organizacion_id, rol_id)` → `roles(organizacion_id, id)` RESTRICT | desde la F2, **el rol debe ser de la misma organización** (lo garantiza la BD). En la F1 los roles aún son globales: con una sola organización real no puede haber un rol de otra organización (ver las reglas de la F1) |
| `estado` | `invitada`, `activa`, `suspendida`, `revocada` | |
| `invitada_en`, `invitada_por`, `activada_en`, `suspendida_en`, `suspendida_por`, `revocada_en`, `revocada_por`, `motivo` | las columnas `*_por` son FK a `usuarios` RESTRICT (*nullable*) | historial del estado actual; el historial completo va en la bitácora. `RESTRICT` y no `SET NULL`: el autor de un cambio de estado es evidencia (§30.1.1) |
| `ultimo_acceso_en` | timestamp | |
| `version_acceso` | `INT UNSIGNED NOT NULL DEFAULT 1` | se incrementa con cada cambio de rol o estado; invalida la caché de autorización |
| **Únicos** | `UNIQUE(organizacion_id, usuario_id)` · `UNIQUE(organizacion_id, id)` (para FK compuestas de los hijos, p. ej. `user_department_scope`); ambos desde la F1 | **una sola membresía por persona y organización** |

**Reglas de la F1 (relación simple; P-8 / ADR-24):**
- **Backfill (MT-04):** una membresía por cada fila de `usuarios`, **incluidas** las que tienen borrado lógico (`deleted_at`). Hoy son 9: 8 activas y 1 suspendida que además tiene borrado lógico. `rol_id = usuarios.rol_id` (los 9 tienen rol; ninguno es `NULL`). `estado = suspendida` si `usuarios.estado = suspendido`; si no, `activa`. `organizacion_id = 1`.
- **`usuarios.rol_id` sigue siendo la fuente de la autorización** durante la F1 (ADR-02): la F1 no cambia permisos.
- **Sincronización:** mientras dure la F1, todo alta de usuario y todo cambio de su rol desde la gestión de cuentas existente se escribe en `usuarios.rol_id` **y** en su membresía de la organización 1, en la **misma transacción**. El invariante «una membresía por usuario, con el mismo rol» se verifica al cerrar la F1 y al empezar la F2.
- La F1 **no** expone ninguna operación que asigne un rol a una membresía de otra organización, ni cree organizaciones reales. Las pruebas con dos organizaciones usan fábricas y no dependen de que el rol pertenezca a la organización (eso es MEM-03, en la F2).

**Transición en la F2 (MT-03 → MT-03B):**
1. MT-03 añade `roles.organizacion_id` (*nullable*), `clave_sistema`, el backfill a la org 1 y `UNIQUE(organizacion_id, id)`; después `NOT NULL` y `UNIQUE(organizacion_id, nombre)` en lugar de `UNIQUE(nombre)`. MySQL exige el índice `(organizacion_id, id)` antes de cualquier FK compuesta: lo comprobó el preflight (pruebas T2 y T3).
2. MT-03B verifica que no hay membresías cuyo rol sea de otra organización (`membresia.organizacion_id <> rol.organizacion_id` = 0). Si hay alguna, se detiene. Después elimina la FK simple y crea la compuesta, en la misma migración y con reversión a la FK simple.
3. Desde ese momento la regla «el rol es de la misma organización» la garantiza la BD (MEM-03).

**Reglas generales:**
- Volver a invitar a una persona revocada **reactiva la misma fila** (no crea duplicados); el cambio queda en la bitácora.
- Solo cuentan las membresías `activa` de una organización `activa` (o `en_configuracion` para su administrador) **y** de una cuenta global `activa`.
- Un administrador de organización no puede quitarse a sí mismo el último rol de administrador (debe quedar al menos uno con membresía activa).
- `organizacion_id` y `usuario_id` son **inmutables** tras crearse la membresía.

### 11.2 `organizacion_invitaciones`
**Se crea en la F2 (MT-05), después de MT-03**, directamente con la FK compuesta. No hace falta en la F1, que no tiene flujo de invitación (P-8 / ADR-24).
`organizacion_id`, `email`, `rol_id` (FK compuesta `(organizacion_id, rol_id)` → `roles(organizacion_id, id)` RESTRICT), `token_hash CHAR(64)` único (SHA-256 de un token de 40 bytes aleatorios), `expira_en` (≤ 7 días), `aceptada_en`, `revocada_en`, `creada_por` (FK `usuarios` RESTRICT).
- El token solo viaja en el correo.
- Al aceptar se exige iniciar sesión, o crear la cuenta si no existe, con el **mismo correo**.
- La respuesta al invitar es siempre «invitación enviada»: **no revela si la cuenta existe**.

### 11.3 Usuario con varias membresías

| Usuario | Org A | Org B | Org C |
|---------|-------|-------|-------|
| X | Administrador de organización | Auditor | Consulta |

- La sesión tiene **una** organización activa. Los permisos son los de la membresía de esa organización y **nunca** se suman entre organizaciones.
- En el login: con una membresía operable se activa sola; con varias aparece el selector; con ninguna, una pantalla «Sin organizaciones disponibles» (y la API no da datos).
- Las notificaciones de las demás organizaciones se muestran como «N avisos en otras organizaciones», sin su contenido, hasta que se cambia a ellas.

### 11.4 Suspensión: membresía frente a cuenta global (P-1 / ADR-15)

| Acción | Quién | Efecto | No afecta |
|--------|-------|--------|-----------|
| Suspender **membresía** | administrador de **esa** org (con 2FA) | `organizacion_membresias.estado = suspendida`; la siguiente petición de esa persona **en esa org** responde 403; si era su org activa, la sesión pasa al selector | sus otras membresías, `usuarios.estado`, credenciales, 2FA |
| Revocar **membresía** | administrador de esa org | `estado = revocada`; deja de aparecer en el selector; los registros históricos que referencian a la persona se conservan | ídem |
| Reactivar membresía | administrador de esa org | `estado = activa`; `version_acceso + 1` | — |
| Suspender **cuenta global** | **solo el operador de plataforma** (con 2FA) | `usuarios.estado = suspendido` (mecanismo existente `AsegurarCuentaActiva`); ninguna org es accesible y se cierran sus sesiones | sus membresías (se conservan con su estado para cuando se reactive) |
| Bloqueo temporal por intentos fallidos | sistema (existente, configurable por org ≥ 15 min) | global para la identidad (protege la credencial) | membresías |

El endpoint `PATCH /usuarios/{usuario}/suspender` mantiene su contrato para la SPA, pero actúa sobre la membresía de la org activa. La suspensión global vive en `/plataforma/usuarios/{uuid}/suspender`.

## 12. Modelo de roles y permisos

| Concepto | Diseño |
|----------|--------|
| `permisos` | catálogo **global** de capacidades (`activos.ver`…). Lo administra la plataforma (seeder), nunca las organizaciones. |
| `roles` | `organizacion_id NOT NULL`, `nombre`, `descripcion`, `clave_sistema NULL`. `UNIQUE(organizacion_id, nombre)`, `UNIQUE(organizacion_id, clave_sistema)` (varios `NULL` permitidos = roles personalizados), `UNIQUE(organizacion_id, id)`. |
| Plantillas | En código (`App\Support\Roles\PlantillasRoles`): las 6 actuales con sus permisos. Se copian al crear la organización. |
| `role_permission` | sin cambios (hereda la org del rol) |
| Administrador de organización | `clave_sistema = administrador_organizacion`. Tiene **todos los permisos organizacionales** y la capacidad `organizacion.administrar`, **dentro de su organización**. |
| `Gate::before` | Solo devuelve `true` si (a) la membresía activa tiene `clave_sistema = administrador_organizacion` **y** (b) la habilidad **no** empieza por `plataforma.`. Ya **no** compara nombres visibles. |
| Reglas por nombre que se reemplazan | `rol->nombre === 'Consulta'` (`Activo::visiblePara`, `ActivoPolicy`, `AIAccessControl::acotarActivos`) → `clave_sistema === 'consulta'`; `=== 'Administrador'` (`DashboardController`, `CatalogoController`, `GestionCuentasService`, `InventarioService`, `UsuarioPolicy`, `AIAccessControl`, `SGSIIntelligenceService::decidir`) → `esAdministradorDeOrganizacion()` |
| `Usuario::tienePermiso($clave)` | Resuelve contra la **membresía del contexto**; sin contexto devuelve `false`. La caché por petición usa la clave `org|usuario|version_acceso|permiso`. |
| Roles personalizados | Ya existen (`POST /roles`). Se crean dentro de la org activa y no pueden usar una `clave_sistema` ni el nombre de una plantilla. |
| Frontend | `GET /auth/me` devuelve los permisos **de la membresía activa**. La SPA solo los usa para mostrar u ocultar; el backend revalida siempre. |

**Validación por capa:**

| Capa | Comprueba |
|------|-----------|
| Middleware | sesión, cuenta, contexto, módulo |
| Policies | permiso de la membresía + `registro.organizacion_id === contexto` |
| FormRequests | `ExisteEnOrganizacion` y `UnicoEnOrganizacion` en lugar de `exists:` y `unique:` |
| Servicios | relaciones polimórficas y cruzadas |
| Base de datos | FK compuestas (en la membresía, desde la F2: ADR-24) |

## 13. Contexto organizacional

### 13.1 Componentes
- **`App\Support\ContextoOrganizacion`** (singleton *scoped*): `organizacion()`, `membresia()`, `id()`, `exigir()` (lanza `ContextoOrganizacionalRequerido` si no hay contexto), `ejecutarEn(Organizacion $o, callable $fn)` (restaura el contexto anterior en `finally`, para jobs y comandos) y `sinContexto()` (solo plataforma).
- **Middleware `ResolverOrganizacionActiva`**, después de `AsegurarCuentaActiva`:
  1. lee `session('organizacion_activa_id')`;
  2. carga la membresía (caché ≤ 60 s con `version_acceso`);
  3. valida membresía `activa`, organización operable y cuenta `activa`;
  4. si falla, limpia la clave de sesión y aplica la regla §11.3;
  5. compara `X-Organizacion-Esperada` (uuid), si llega, y si no coincide devuelve `409 CONTEXTO_CAMBIADO` **sin ejecutar** la operación;
  6. fija el contexto;
  7. lo limpia en `terminate`.
- **`OrganizacionService::actual()`** pasa a delegar en `ContextoOrganizacion::exigir()`. Lo que antes «tomaba la primera fila» ahora exige un contexto.

### 13.2 Flujo completo

```mermaid
sequenceDiagram
    autonumber
    actor U as Usuario
    participant SPA
    participant API as Laravel
    participant DB as MySQL
    U->>SPA: credenciales
    SPA->>API: POST /login (+2FA)
    API->>DB: valida identidad global
    API->>DB: membresías activas de organizaciones operables
    alt una membresía
        API->>API: session(organizacion_activa_id) + regenerate()
    else varias
        API-->>SPA: requiere_seleccion + lista (uuid, nombre)
        U->>SPA: elige organización
        SPA->>API: POST /contexto/organizacion {uuid}
        API->>DB: valida membresía activa (no confía en el uuid)
        API->>API: session + regenerate() + bitácora
    else ninguna
        API-->>SPA: sin_organizaciones (sin datos)
    end
    SPA->>API: GET /activos (X-Organizacion-Esperada)
    API->>API: ResolverOrganizacionActiva (cada petición)
    API->>DB: SELECT ... WHERE organizacion_id = :ctx
    API-->>SPA: solo datos de la organización activa
```

### 13.3 Flujo de cambio de organización

```mermaid
flowchart TD
    A[POST /contexto/organizacion uuid] --> B{¿membresía activa<br/>del usuario en esa org?}
    B -- no --> X[403 + bitácora intento_cambio_denegado]
    B -- sí --> C{¿org operable<br/>y cuenta activa?}
    C -- no --> Y[403 ORGANIZACION_SUSPENDIDA / CUENTA_SUSPENDIDA]
    C -- sí --> D[session regenerate + nuevo CSRF]
    D --> E[session organizacion_activa_id = id]
    E --> F[Bitácora: organizacion_cambiada en org origen y destino]
    F --> G[Respuesta: contexto + permisos de la nueva membresía]
    G --> H[SPA reinicia stores y recarga marca, módulos y menú]
```

### 13.4 Riesgos de contexto residual y mitigación

| Riesgo | Mitigación |
|--------|-----------|
| Singleton que sobrevive entre peticiones o jobs | `scoped()` (se reinicia por petición y por job) + limpieza explícita en `terminate` y en el job middleware (`finally`) |
| Dos pestañas: la pestaña 2 cambia a B mientras la 1 sigue en A | La SPA envía `X-Organizacion-Esperada`; si no coincide, el servidor responde `409` y **no ejecuta**; la SPA de la pestaña 1 se recarga |
| Revocación durante una sesión abierta | Revalidación en cada petición (caché ≤ 60 s, invalidada al instante por `version_acceso`) |
| Job encolado antes de una suspensión | El job middleware revalida el estado al ejecutarse y descarta con registro |
| Comandos de consola | Deben usar `ejecutarEn()`; sin contexto, los modelos aislados lanzan una excepción |
| Tokens personales (no usados hoy) | Si se habilitan: columna `organizacion_id` en el token y validación de membresía en cada uso |

## 14. Aislamiento de datos

### 14.1 Trait `PerteneceAOrganizacion` (especificación)
- `bootPerteneceAOrganizacion()`: *global scope* `OrganizacionScope` → `WHERE {tabla}.organizacion_id = ctx`. **Sin contexto, lanza `ContextoOrganizacionalRequerido`** (*fail-closed*).
- `creating`: asigna `organizacion_id` desde el contexto. Si llega un valor distinto, **excepción** (no se sobrescribe en silencio).
- `updating`: si `isDirty('organizacion_id')`, **excepción**.
- `organizacion_id` no es *fillable*: lo que mande el cliente se ignora.
- *Route model binding*: con el scope activo, un uuid o id de otra organización da **404** (no revela su existencia).
- `withoutGlobalScope(OrganizacionScope::class)`: permitido **solo** en `App\Plataforma\*` y en las migraciones. Se verifica con Pest `arch()`.

### 14.2 Política por operación

| Operación | Regla |
|-----------|-------|
| Crear | org = contexto (trait); padres validados en la misma org (`ExisteEnOrganizacion` + FK compuesta) |
| Leer | scope + Policy (`organizacion_id === ctx`) |
| Actualizar | igual que leer; `organizacion_id` inmutable |
| Eliminar | igual que leer; las cascadas existentes quedan dentro de la org gracias a las FK compuestas |
| Relacionar | FK compuesta o validación de servicio en `SET NULL` y polimórficas |
| Consultas y agregados | parten de modelos con scope. `DB::table()` sobre tablas organizacionales queda **prohibido** fuera de la plataforma (regla `arch` + revisión) |
| Exportar y reportar | mismas consultas con scope; nombre de archivo con el slug; registro en `exportaciones_log` con org |
| Búsqueda | scope en cada modelo consultado (ya parte de `Modelo::query()`) |
| Plataforma | servicios `App\Plataforma\*` con consultas **agregadas** (conteos), nunca registros operativos |

### 14.3 Capa 5: detector de consultas sin organización
En el entorno `testing`, un `DB::listen` registra cada `SELECT`, `UPDATE` o `DELETE` sobre tablas organizacionales que **no** contenga `organizacion_id` en su `WHERE`. La suite de aislamiento falla si aparece alguna fuera de una lista blanca justificada (por ejemplo, el acceso por PK tras un scope ya aplicado).

## 15. Inventario de tablas (decisión por tabla)

**Criterios:**
- **Organizacional** (lleva `organizacion_id NOT NULL`): el dato lo crea o edita una organización, o revela algo de ella.
- **Global**: dato de referencia, sin información privada, que ninguna organización edita.
- **Dependiente**: hereda la organización del padre. Se desnormaliza `organizacion_id` cuando se consulta directamente, tiene ruta propia o participa en FK compuestas.
- **Mixta**: `organizacion_id NULL` = global no editable; valor = propio de la organización.

| Tabla | Clasificación | `organizacion_id` | Índices nuevos | FK compuesta (padre) | Nota de migración |
|-------|---------------|-------------------|----------------|----------------------|-------------------|
| `organizaciones` | raíz | — | — | — | + `estado`, `limites`… |
| `organizacion_marcas`, `organizacion_modulos` | organizacional | **ya existe** | ya existen | — | sin cambios |
| `organizacion_membresias`, `organizacion_invitaciones`, `organizacion_controles`, `accesos_soporte` | organizacional | sí | ver §11 y §16 | sí (membresías: simple en la F1 y compuesta desde la F2, ADR-24; `accesos_soporte` → `usuarios`: simples `RESTRICT`, ADR-25) | **nuevas** (F1: membresías; F2: invitaciones; F4: controles; F9b: accesos de soporte) |
| `operadores_plataforma` | global | — | `UNIQUE(usuario_id)` | — | **nueva**; exige 2FA confirmada |
| `activity_log_red` | auxiliar (retención) | no (vía `activity_log`) | PK = `activity_log_id` | FK `activity_log` CASCADE | **nueva** (P-4); borrable al vencer la retención |
| `solicitudes_recuperacion_2fa` | global (identidad) | no | `(usuario_id, estado)` | FK `usuarios` | **nueva** (P-7) |
| `usuarios` | global (identidad) | **no** | — | — | `rol_id` se conserva (compatibilidad) |
| `roles` | organizacional | sí | `(org, nombre)` U, `(org, clave_sistema)` U, `(org, id)` U | — | 6 → org 1 |
| `role_permission` | dependiente | no | — | — | hereda del rol |
| `permisos` | global | no | — | — | catálogo |
| `departamentos` | organizacional | sí | `(org, clave)` U, `(org, id)` U | `(org, parent_id)` → departamentos RESTRICT | 9 → org 1 |
| `user_department_scope` | dependiente | sí | PK `(usuario, depto)` | `(org, usuario_id)` → membresías(org, usuario_id) CASCADE; `(org, departamento_id)` → departamentos CASCADE | 0 filas |
| `ubicaciones` | organizacional | sí | `(org, id)` U | `(org, departamento_id)` RESTRICT | 12 |
| `edificios` | organizacional | sí | `(org, clave)` U, `(org, nombre)` U, `(org, id)` U | — | 0 |
| `laboratorios` | organizacional | sí | `(org, id)` U | `(org, departamento_id)` RESTRICT, `(org, edificio_id)` RESTRICT | 0 |
| `activos` | organizacional | sí | `(org, id)` U, `(org, tipo)` | `(org, departamento_id)` RESTRICT; `ubicacion_id`, `responsable_id`: **validación** (SET NULL) | 71 |
| `computadoras` | organizacional | sí | `(org, numero_inventario)` U, `(org, numero_serie)` U, `(org, direccion_mac)` U, `(org, id)` U | `(org, activo_id)` CASCADE; `laboratorio_id` validación (SET NULL) | 0 |
| `software_catalogo` | organizacional | sí | `(org, nombre, fabricante)` U, `(org, id)` U | `activo_id` validación (SET NULL) | 0 |
| `computadora_software`, `mantenimientos_equipo` | dependiente | sí | — | `(org, computadora_id)` CASCADE | 0 |
| `riesgos` | organizacional | sí | `(org, nivel_calculado)`, `(org, id)` U | `(org, activo_id)` CASCADE; amenaza y vulnerabilidad: validación (mixtas) | 15 |
| `planes_tratamiento` | dependiente | sí | — | `(org, riesgo_id)` CASCADE | 0 |
| `riesgo_control`, `activo_control` | dependiente | sí | — | `(org, riesgo_id)` / `(org, activo_id)` CASCADE; control global | 0 |
| `matriz_riesgo` | organizacional | sí | `(org, probabilidad, impacto)` U (reemplaza el global) | — | 25 → org 1 |
| `amenazas`, `vulnerabilidades` | **mixta** | sí, *nullable* | `(org)` | — | 31/34 → `NULL` (globales) |
| `amenaza_tipo_activo`, `vulnerabilidad_tipo_activo` | global | no | — | — | |
| `incidentes` | organizacional | sí | `(org, estado)`, `(org, id)` U | `activo_id` validación (SET NULL) | 4 |
| `evidencias` | organizacional | sí | `(org, evidenciable_type, evidenciable_id)` | polimórfica: validación de servicio + comando de integridad | 4 |
| `comentarios` | organizacional | sí | `(org, comentable_type, comentable_id)` | polimórfica | 4 |
| `auditorias` | organizacional | sí | `(org, id)` U | — | 3 |
| `hallazgos` | dependiente | sí | `(org, id)` U | `(org, auditoria_id)` CASCADE | 2 |
| `no_conformidades` | dependiente | sí | `(org, id)` U | `(org, hallazgo_id)` CASCADE | 1 |
| `acciones_correctivas` | dependiente | sí | `(org, estado)` | `(org, no_conformidad_id)` CASCADE | 1 |
| `documentos` | organizacional | sí | `(org, id)` U | — | 2 |
| `documento_version` | dependiente | sí | — | `(org, documento_id)` CASCADE | 3 |
| `controles_iso`, `clausulas_iso` | global | no | — | — | el estado pasa a `organizacion_controles` |
| `configuracion_sistema` | organizacional | sí | `(org, clave)` U (reemplaza `clave` U) | — | 4 → org 1 |
| `feature_flags` | global (plataforma) | no | — | — | |
| `notificaciones` | organizacional | sí | `(org, usuario_id, leida)` | — | 10 |
| `push_suscripciones` | global (dispositivo de la identidad) | no | — | — | el contenido se filtra por la org del evento |
| `exportaciones_log` | organizacional | sí | `(org, created_at)` | — | 13 |
| `activity_log` | organizacional/plataforma | sí, *nullable* | `(org, created_at)`, `(org, entidad, entidad_id)` | — | 537 → org 1 · + `ambito`, `origen`, `acceso_soporte_id` |
| `ia_conversaciones` | organizacional | sí | `(org, usuario_id, updated_at)` | — | 6 |
| `ia_mensajes` | dependiente | no (vía conversación) | — | — | 18 |
| `ia_analisis` | organizacional | sí | `(org, tipo)` | polimórfica | 9 |
| `ia_documentos_conocimiento` | organizacional | sí | `(org, activo, estado)` | — | 0 |
| `ia_fragmentos_documento` | dependiente | sí (filtro de búsqueda RAG) | `(org)` | `(org, documento_id)` CASCADE | 0 |
| `ia_registros_uso` | organizacional | sí | `(org, created_at)` | — | 43 |
| `sessions` | técnica | no (la org va en el *payload*) | — | — | se invalidan al desplegar (login nuevo) |
| `personal_access_tokens` | técnica | no hoy | — | — | 0 filas; ver §13.4 |
| `password_reset_tokens` | global (identidad) | no | — | — | |
| `cache`, `cache_locks` | técnica | no | — | — | claves con prefijo de org |
| `jobs`, `failed_jobs`, `job_batches` | técnica | no (en el *payload*) | — | — | |
| `health_check_log`, `migrations` | global | no | — | — | |
| `cves`, `versiones_software`, `version_software_cve`, `sincronizaciones_vulnerabilidades` | global (datos públicos) | no | — | — | código ajeno a V9: confirmar su origen |

## 16. Relaciones y consistencia referencial

**¿Puede la BD reforzar la pertenencia?** Sí, en InnoDB:
1. Se crea `UNIQUE(organizacion_id, id)` en cada padre (índice barato).
2. La FK del hijo pasa a ser compuesta: `FOREIGN KEY (organizacion_id, activo_id) REFERENCES activos(organizacion_id, id)`. MySQL rechaza un riesgo de A apuntando a un activo de B, **aunque el código falle**.

**Implicaciones:**

| Implicación | Tratamiento |
|-------------|-------------|
| `ON DELETE SET NULL` sobre una FK compuesta pondría `NULL` en `organizacion_id`, que es `NOT NULL`: MySQL **no permite** esa definición | Las relaciones `SET NULL` actuales (`activos.ubicacion_id`, `activos.responsable_id`, `incidentes.activo_id`, `computadoras.laboratorio_id`, `software_catalogo.activo_id`…) conservan su FK simple y suman la regla `ExisteEnOrganizacion` y el comando de integridad |
| Laravel | Se declara con `$table->foreign(['organizacion_id', 'activo_id'])->references(['organizacion_id', 'id'])->on('activos')`. Las relaciones Eloquent (`belongsTo`) **no cambian**: siguen usando la columna simple. |
| Referencias a usuarios (responsable, auditor, reportado_por) | `usuarios` es global, así que no hay FK compuesta. La regla `MiembroDeOrganizacion` exige una membresía activa al **asignar**. Las referencias históricas a ex miembros se conservan (historia). |
| Referencias a usuarios **de las tablas nuevas** (membresías, invitaciones, `accesos_soporte`, `operadores_plataforma`, `solicitudes_recuperacion_2fa`) | `RESTRICT`, nunca `SET NULL` ni `CASCADE`: registran **quién** hizo algo con efectos de seguridad. Además, MySQL no admite un `CHECK` sobre una columna con acción referencial (ERROR 3823, comprobado en el preflight). Las identidades no se borran físicamente (§30.1.1, ADR-25) |
| FK hacia un padre que aún no tiene `(organizacion_id, id)` | No se puede crear una FK compuesta hacia un padre sin la columna y su índice (ERROR 3734 y 1822, comprobados). Se crea primero la FK **simple** y se convierte en compuesta cuando el padre ya tiene organización: membresías → roles en MT-03B (ADR-24) |
| Polimórficas (evidencias, comentarios, análisis, bitácora) | Sin FK posible. El servicio valida que `dueño.organizacion_id === ctx` y el comando `sgsi:verificar-aislamiento` (solo lectura) detecta filas cuya org difiere de la de su dueño; corre en la CI y semanalmente |
| Rendimiento | Índices compuestos `(org, …)`; el volumen actual es pequeño (< 100 k filas, salvo CVE, que es global) |

## 17. Restricciones (únicos actuales y decisión)

| Único actual [verificado] | Decisión | Motivo |
|---------------------------|----------|--------|
| `departamentos(clave)` | → `(org, clave)` | dos organizaciones pueden tener «TI» |
| `edificios(clave)`, `edificios(nombre)` | → `(org, …)` | |
| `computadoras(numero_inventario)` | → `(org, …)` | numeración propia de cada org |
| `computadoras(numero_serie)`, `(direccion_mac)` | → `(org, …)` | Físicamente únicos, pero un equipo puede pasar de una org a otra, y el único global **revela su existencia** a otra org |
| `software_catalogo(nombre, fabricante)` | → `(org, …)` | catálogo propio |
| `roles(nombre)` | → `(org, nombre)` | |
| `configuracion_sistema(clave)` | → `(org, clave)` | |
| `matriz_riesgo(probabilidad, impacto)` | → `(org, P, I)` | metodología por org |
| `laboratorios(edificio_id, nombre)`, `computadora_software`, `computadoras(activo_id)`, `software_catalogo(activo_id)`, `documento_version(documento_id, numero_version)` | **se mantienen** | el padre ya es de una sola org |
| `*(uuid)`, `usuarios(email)`, `permisos(clave)`, `clausulas_iso(numero)`, `controles_iso(codigo)`, `cves(cve_id)`, `versiones_software(…)`, `feature_flags(clave)`, `personal_access_tokens(token)`, `push_suscripciones(endpoint_hash)`, `failed_jobs(uuid)` | **globales** | identificadores aleatorios, identidad o referencia |
| `organizacion_marcas(org, version)`, `organizacion_modulos(org, clave)`, `organizaciones(slug, uuid)` | sin cambios | ya están por org |

**Antes de cambiar cada único:** consultar duplicados `GROUP BY org, col HAVING COUNT(*) > 1`. Con una sola organización no puede haberlos, pero la verificación forma parte del procedimiento.

## 18. Índices
Regla: toda tabla organizacional tiene `organizacion_id` como **primera** columna de sus índices de filtrado (`(org, estado)`, `(org, created_at)`…), además de `UNIQUE(org, id)` en los padres. Se conservan los índices existentes hasta medir; los redundantes se retiran en una fase posterior, nunca en la misma migración.

## 19. Migraciones (especificación)

Todas son **aditivas y reversibles** hasta la fase de restricciones. Cada una va en su propio archivo con fecha posterior a `2026_11_25_000001`, y su nombre debe ser **distinto** de las 62 migraciones registradas, incluidas las 16 sin archivo en el repositorio (verificarlo contra la tabla `migrations` antes de crearla). En el preflight no hubo ningún choque con los nombres previstos.

| # | Migración | Fase | Reversible | Datos |
|---|-----------|------|------------|-------|
| MT-01 | `organizaciones`: estado, trazabilidad, límites | F1 | sí | UPTex = `activa` |
| MT-04 | `organizacion_membresias` (FK de `rol_id` **simple** a `roles(id)` RESTRICT; `UNIQUE(org, usuario)`, `UNIQUE(org, id)`) + backfill desde `usuarios.rol_id` | **F1** | sí | 9 (incluida la suspendida con borrado lógico) |
| MT-02 | `operadores_plataforma` (`usuario_id` FK `usuarios` RESTRICT) | F2 | sí | 0 filas (el operador se crea con un comando) |
| MT-03 | `roles`: `organizacion_id` *nullable* + backfill a la org 1 + `clave_sistema` + `UNIQUE(organizacion_id, id)`; después `NOT NULL` y `UNIQUE(organizacion_id, nombre)` en lugar de `UNIQUE(nombre)` | F2 | sí | 6 |
| **MT-03B** | **Conversión** de `organizacion_membresias.rol_id`: verificación previa (0 membresías con rol de otra org), retiro de la FK simple y creación de la FK compuesta `(organizacion_id, rol_id)` → `roles(organizacion_id, id)` RESTRICT | **F2** | sí (vuelve a la FK simple) | 0 cambios de datos |
| MT-05 | `organizacion_invitaciones` (FK compuesta al rol desde su creación) | **F2** | sí | 0 |
| MT-12 | `organizaciones.politica_2fa` (`administradores` por defecto); `solicitudes_recuperacion_2fa` (FK `usuarios` RESTRICT) | F2 | sí | 0 filas |
| MT-06 | `organizacion_id` *nullable* + índice en todas las tablas de §15 (en orden de FK) | F4 | sí | — |
| MT-07 | Backfill `organizacion_id = 1` por lotes; mixtas (`amenazas`, `vulnerabilidades`) = `NULL` | F4 | sí (poner `NULL`) | todas |
| MT-08 | `activity_log`: `ambito`, `origen`, `acceso_soporte_id` (columna *nullable* e índice; **sin FK** hasta MT-13), `contexto`; tabla `activity_log_red` (IP); `evidencias`: `tamano_bytes`; `documento_version`: `hash_sha256`, `mime_type`, `tamano_bytes` | F4 | sí | backfill de tamaño y hash **solo** para archivos presentes (B1); A1–A7 quedan `NULL` |
| MT-09 | `organizacion_controles` + copia del estado de `controles_iso` | F4 | sí | 93 |
| MT-10 | **Restricciones:** `NOT NULL`, FK a `organizaciones`, `UNIQUE(org, id)`, únicos por org, FK compuestas | F4 | sí (quitar restricciones) | — |
| MT-11 | Archivos: copiar a `orgs/{uuid}/…` y `identidades/{uuid}/…`, verificar el hash y actualizar la ruta (comando, no migración de esquema) | F6 | sí (rutas antiguas conservadas) | según la [línea base](anomalias-preexistentes-uptex.md): B1 se copia; B2–B7 ya están en su prefijo; A1–A7 conservan su ruta; C1 no se toca |
| **MT-13** | `accesos_soporte` completa (§30.1): FK `organizacion_id` RESTRICT; `solicitado_por`, `aprobado_por` y `revocado_por` → `usuarios(id)` **RESTRICT**; `CHECK (aprobado_por IS NULL OR aprobado_por <> solicitado_por)`; después, FK `activity_log.acceso_soporte_id` → `accesos_soporte(id)` RESTRICT | **F9b** | sí | 0 filas |

El orden de la tabla es el de ejecución: F1 (MT-01, MT-04), F2 (MT-02, MT-03, MT-03B, MT-05, MT-12), F4 (MT-06…10), F6 (MT-11) y F9b (MT-13). La numeración se conserva por trazabilidad con la v1.1. MT-13 sustituye la parte de `accesos_soporte` que la v1.1 repartía entre MT-05 y MT-12 (I-15).

## 20. Migración de UPTex

```mermaid
flowchart TD
    B0[Backup BD + storage + APP_KEY] --> B1{¿Backup restaurable<br/>en pila desechable?}
    B1 -- no --> STOP[DETENER]
    B1 -- sí --> L0[Línea base: conteos, CHECKSUM TABLE,<br/>hashes de archivos, anomalías conocidas]
    L0 --> M1[F1: MT-01 estados + MT-04 membresías<br/>con FK de rol simple]
    M1 --> V0{¿9 usuarios = 9 membresías<br/>con el mismo rol?}
    V0 -- no --> RB[Rollback del paso]
    V0 -- sí --> M1B[F2: MT-02, MT-03 roles en org 1,<br/>MT-03B FK compuesta, MT-05, MT-12]
    M1B --> V1{¿6 roles en org 1 y 0 membresías<br/>con rol de otra org?}
    V1 -- no --> RB
    V1 -- sí --> M2[MT-06..09 columnas nullable + backfill]
    M2 --> V2{¿0 nulos, conteos = línea base,<br/>0 relaciones cruzadas, 0 duplicados?}
    V2 -- no --> RB
    V2 -- sí --> M3[MT-10 restricciones]
    M3 --> M4[MT-11 archivos: copiar + verificar SHA-256 + actualizar rutas]
    M4 --> V3{¿hashes iguales y ningún faltante<br/>adicional a la línea base?}
    V3 -- no --> RB
    V3 -- sí --> T[Suite completa + matriz de aislamiento]
    T --> ACT[Activar ResolverOrganizacionActiva y el trait]
    ACT --> VF[Validación final con usuarios reales de UPTex]
```

**Procedimiento:**
1. **Backup:** `scripts/backup.sh` + copia de `APP_KEY` fuera del servidor.
2. **Validar el backup:** `gzip -t`, conteo de `CREATE TABLE` = 63 ([línea base](linea-base-uptex.md)) y restauración completa en una pila desechable (la misma técnica que `scripts/pruebas/backend-aislado.sh`), con la suite en verde sobre los datos restaurados.
3. **Organización inicial:** la fila con `slug = 'principal'` (`id = 1`). Se aborta si hay ≠ 1 organizaciones.
4. **Preparar las migraciones:** comparar sus nombres contra la tabla `migrations` (62 registradas, 16 de ellas sin archivo en el repositorio).
5. **Membresías (F1, MT-04):** una por usuario, incluidos los suspendidos (estado `suspendida` si `usuarios.estado = suspendido`) y los que tienen borrado lógico. Su `rol_id` es el mismo `usuarios.rol_id` (FK simple; ADR-24).
6. **Roles (F2, MT-03 y MT-03B):** `organizacion_id = 1` y `clave_sistema` por correspondencia de nombre (Administrador → `administrador_organizacion`, Responsable SGSI → `responsable_sgsi`…). Los personalizados quedan con `clave_sistema = NULL`. Después, la FK de la membresía al rol pasa a ser compuesta.
7. **Asignar datos:** backfill por lotes de 1000 dentro de transacciones.
8. **Verificar datos:** `SELECT COUNT(*) WHERE organizacion_id IS NULL` = 0 por tabla (salvo las mixtas); conteos = línea base.
9. **Verificar relaciones:** consultas de relaciones cruzadas (`hijo.org <> padre.org`) = 0; polimórficas con dueño inexistente = la cifra de la línea base.
10. **Verificar archivos:** existencia en la ruta nueva.
11. **Verificar hashes:** SHA-256 de la copia = `hash_sha256` registrado (evidencias) o el calculado en la línea base (documentos y foto).
12. **Validar conteos:** tabla por tabla contra la línea base y `CHECKSUM TABLE` de las tablas no modificadas.
13. **Validar pruebas:** suite completa y matriz de aislamiento.
14. **Activar el aislamiento:** registrar el middleware y el trait (despliegue de código), con login obligatorio de nuevo (sesiones nuevas).
15. **Validación final:** recorrido con un usuario de cada rol de UPTex.

**Criterios de bloqueo** (cualquiera detiene el proceso):

| Criterio | Condición |
|----------|-----------|
| Registros sin organización | ≥ 1 en una tabla organizacional |
| Relaciones inválidas | ≥ 1 relación cruzada o un huérfano nuevo |
| Duplicados | ≥ 1 en un futuro único por org |
| Archivos faltantes | **cualquiera adicional** a A1–A7 de la [línea base](anomalias-preexistentes-uptex.md); también si cambia un hash de B1–B7, desaparece un presente o aparece un huérfano no explicado (ADR-16) |
| Hashes | ≥ 1 diferencia |
| Migración incompleta | alguna MT sin registrar o con error |
| Usuarios sin membresía | ≥ 1 |
| Roles inválidos | membresía sin rol (F1); membresía con un rol de otra org (desde MT-03B) |
| Desincronización de rol (F1) | ≥ 1 membresía de la org 1 con `rol_id` distinto de `usuarios.rol_id` |

## 21. Archivos

| Tipo | Hoy [verificado] | Objetivo |
|------|------------------|----------|
| Evidencias | `local:evidencias/<aleatorio>` | `local:orgs/{org_uuid}/evidencias/{aaaa}/{mm}/<aleatorio>` |
| Documentos | `local:documentos/<aleatorio>` | `local:orgs/{org_uuid}/documentos/{documento_uuid}/v{n}-<aleatorio>` |
| Conocimiento de IA | `local:` (texto extraído) | `local:orgs/{org_uuid}/conocimiento/…` |
| Marca | `local:branding/{org_uuid}/v{n}/` | sin cambios (ya separada) |
| Foto de perfil | **`public:fotos-perfil/<uuid>.webp`** (URL pública) | `local:identidades/{usuario_uuid}/foto/<aleatorio>.webp` + `GET /api/v1/usuarios/{uuid}/foto` (autorizado si es la propia foto o si se comparte una organización activa) |
| PDF y Excel | generados en memoria o en temporal + `unlink` | sin cambios; nombre de archivo con el slug de la org |

- **Descarga:** scope (404 si es de otra org) → Policy → **comprobación del prefijo** `str_starts_with(path, "orgs/{ctx_uuid}/")` → `Content-Disposition: attachment`, `nosniff` → bitácora `evidencia_descargada`.
- **URLs temporales:** no hacen falta con disco local. Si se migra a S3: `temporaryUrl` de ≤ 5 min emitida **después** de autorizar.
- **Metadatos:** `hash_sha256` (existente) + `tamano_bytes` (nuevo) + `mime_type` (existente).
- **Migración:** copiar (no mover) → verificar el hash → actualizar `path_storage` en una transacción → conservar los originales durante el periodo de rollback → borrarlos con un comando manual.
- **Retención:** sin cambios en lo operativo. Una org en `en_baja` conserva sus archivos hasta la purga manual.
- **Huérfano preexistente C1** (`public/fotos-perfil/2470f1eb….webp`): sigue en el disco público hasta que se decida (PD-03); no lo mueve ni lo borra la migración.
- **Compatibilidad:** la SPA consume `foto_url` y las URLs de descarga como opacas, así que cambiar su origen no exige cambios en la interfaz (revisar el *service worker*, que excluye `/storage/*`, y añadir la nueva ruta a sus exclusiones).

## 22. Caché
`App\Support\CacheOrganizacion::clave(int $org, string $espacio, string $sufijo)` → `org:{id}:{espacio}:v{version_org_espacio}:{sufijo}`. La versión de invalidación también va por organización (`cache_version:org:{id}:{espacio}`).

| Clave actual [verificado] | Destino |
|---------------------------|---------|
| `dashboard-kpis:vN:generales` | `org:{id}:dashboard-kpis…` |
| `marca`, `modulos` (ya incluyen el id) | versión por org |
| `organizacion:vN:id` | se elimina (la org sale del contexto) |
| `parametros` | por org |
| `ia-doc-texto:<sha256>` | `org:{id}:ia-doc-texto:<sha256>` |
| `CLAVE_DEGRADADO.modelo` (estado del proveedor) | global (no tiene datos) |

Regla `arch`: los servicios de dominio no usan `CacheVersionado::clave` sin organización.

## 23. Notificaciones y correos
- La interfaz `GeneraNotificacion` añade `organizacionId(): int`.
- `destinatarios()` consulta **membresías activas de esa organización** con el permiso o la `clave_sistema` requeridos, en lugar del rol global (por ejemplo, «Responsable SGSI de la org X»).
- La tabla `notificaciones` guarda `organizacion_id`. La campana muestra la org activa; las demás solo cuentan.
- Los correos usan la marca de la org del evento (`MarcaService::paraCorreo($org)`).
- *Push*: el contenido incluye el nombre corto de la org. La URL de destino lleva el uuid de la org y la SPA pide un cambio de contexto **explícito y validado** antes de abrirla.

## 24. Jobs, eventos y scheduler
- Trait `ConContextoOrganizacional` para jobs, listeners en cola y notificaciones en cola: guarda `organizacion_id` al despacharse. El job middleware `RestablecerContextoOrganizacional`:
  1. carga la org;
  2. **revalida** que sea operable;
  3. ejecuta dentro de `ContextoOrganizacion::ejecutarEn()`;
  4. limpia en `finally`.
- Los eventos de dominio llevan `organizacion_id`.
- El listener `RegistrarActivityLog*` toma la org del modelo, o del contexto si no la tiene.
- **Scheduler:** `NotificarAccionesVencidasJob` se reemplaza por un *dispatcher* que encola un job **por organización operable** con su módulo de auditorías activo.
- `failed_jobs`: el *payload* conserva la org y el reintento restablece el contexto y revalida.

## 25. Bitácora

| Evento | Ámbito | Contenido mínimo |
|--------|--------|------------------|
| Cambio de organización activa | organizacion (origen y destino) | actor, org origen y destino, IP |
| Alta, cambio de rol, suspensión o revocación de membresía | organizacion | actor, membresía, antes y después |
| Invitación creada, aceptada o revocada | organizacion | correo **enmascarado**, rol |
| Suspensión o activación de organización | plataforma **y** organizacion | operador, motivo |
| Cambio de configuración, marca o módulos | organizacion | diferencias (existente) |
| Acceso de soporte solicitado, aprobado, usado o revocado | plataforma **y** organizacion | operador, aprobador, motivo, alcance, expiración |
| Cada acción durante un acceso de soporte | organizacion (con `acceso_soporte_id`) | acción |
| Descarga de evidencia o documento | organizacion | actor, uuid, hash |
| Modificación de datos | organizacion | existente |
| Operación de plataforma | plataforma | sin datos operativos |
| Intento de cambio de org denegado o `409` de contexto | organizacion de la membresía (o plataforma si no tiene) | actor, uuid pedido |

Columnas nuevas: `organizacion_id`, `ambito`, `origen`, `acceso_soporte_id` y `contexto`. La IP va en `activity_log_red` (§25.1). Se mantiene la inmutabilidad de `activity_log`.

### 25.1 IP de origen (P-4 / ADR-19)

| Dato registrado por evento | Fuente |
|----------------------------|--------|
| IP de origen | `Request::ip()` **solo** con proxies de confianza explícitos (§25.2). Se guarda en `activity_log_red.ip VARBINARY(16)` (IPv4 e IPv6). `NULL` en job, consola y scheduler. |
| Usuario | `activity_log.usuario_id` (existente) |
| Organización | `activity_log.organizacion_id` |
| Acción | `activity_log.accion` + `cambios.evento` (existentes) |
| Fecha y hora | `activity_log.created_at` (UTC; se muestra en la zona horaria de la org) |
| Contexto | `ambito`, `origen`, `acceso_soporte_id`, `contexto` (método, ruta con nombre, uuid de la petición) |
| Recurso afectado | `entidad` + `entidad_id` (existentes) |

**Por qué una tabla aparte (inconsistencia I-01):** `activity_log` no admite `UPDATE` ni `DELETE` (`ActivityLog::booted()`, por diseño de auditoría), pero la retención de un dato personal exige poder eliminarlo. Con `activity_log_red` se puede purgar la IP sin alterar el registro de auditoría.

**Privacidad y retención:**
- Finalidad: seguridad de la información y trazabilidad (ISO/IEC 27001:2022 A.8.15 *Logging*, A.5.28 *Recopilación de evidencias*).
- Base: interés legítimo y cumplimiento de obligaciones, que la org declara en su aviso de privacidad (LFPDPPP).
- **Retención: 12 meses** (propuesta, PD-01). El comando programado `sgsi:purgar-ip-bitacora` elimina las filas vencidas.
- Acceso: los administradores de la org (su ámbito) y el operador (solo eventos de plataforma).
- Exportación con IP solo con el permiso `bitacora.exportar_red`.
- No se guarda el *user agent* completo ni la geolocalización.

### 25.2 Proxies de confianza (ADR-22)
- **Hoy (verificado):** `trustProxies(at: '*')` + nginx `X-Forwarded-For $proxy_add_x_forwarded_for`, que añade la IP real a lo que envía el cliente. Laravel toma la IP más a la derecha que no sea de confianza, así que hoy resulta la real, **pero solo** porque `app` no publica puertos y nginx es el único proxy.
- **Objetivo:**
  1. `TRUSTED_PROXIES` = CIDR fijo de `sgsi_network` (Compose `ipam`).
  2. nginx **sobrescribe** `X-Forwarded-For $remote_addr` (primer salto).
  3. Si se agrega un proxy delante en Azure: `set_real_ip_from` con sus rangos + `real_ip_header`.
  4. Pruebas PRX-01…04.
- Son cambios de configuración de la fase 7, **sujetos a autorización en ese momento**.

**Visibilidad:**
- El administrador de organización ve solo su ámbito `organizacion`.
- El operador ve `plataforma`, y de `soporte` solo los metadatos.
- La exportación de la bitácora va por org.

## 26. IA multiempresa
- `AIOrganizationContext` y `MarcaService` leen la org de `ContextoOrganizacion`.
- `AIContextBuilder` y los analizadores heredan el aislamiento de los modelos (L2), y `AIAccessControl` usa los permisos de la membresía y `clave_sistema`.
- `ia_conversaciones` (organizacion_id): se consultan por `(usuario, org activa)` y el historial nunca cruza organizaciones.
- RAG: `ia_documentos_conocimiento` e `ia_fragmentos_documento` con `organizacion_id`, y `AIKnowledgeBase::buscar()` filtra por la org.
- `ia_analisis`: la entidad se valida en la misma org.
- Cuotas: `ia_registros_uso.organizacion_id`. Límites diarios por **usuario y org** y por **org** (además del global de la plataforma).
- Caché: `ia-doc-texto` con prefijo de org.
- **Minimización** (se conserva): perfil acotado, estructura solo cuando se pregunta, resúmenes top-N, sin contactos.
- **Afirmación explícita:** las *guardrails* del prompt (etiquetas de datos, canario, validación de salida) **no** son el mecanismo de aislamiento. El aislamiento es que el backend **solo recupere datos de la org activa** antes de llamar al proveedor.

## 27. Marca, módulos y configuración

| Elemento | Ámbito |
|----------|--------|
| Logo, paleta, presets, marca de agua (`organizacion_marcas`) | organizacional (ya) |
| Módulos (`organizacion_modulos`) | organizacional (ya) |
| Identidad, tipo, sector, descripción, preferencias, zona horaria (`organizaciones`) | organizacional (ya) |
| Unidades (`departamentos`) | organizacional |
| Parámetros de seguridad (`configuracion_sistema`) | organizacional; los **mínimos** de seguridad (≥ 15 min de bloqueo) son de **plataforma** (código) |
| Dashboard | organizacional (caché por org) |
| Configuración de IA (cuotas por org) | organizacional, dentro de límites de plataforma |
| Proveedor y modelo de IA, claves (Gemini), SMTP, VAPID, `feature_flags` | **plataforma** (`.env`) |

Modificar una organización solo escribe filas con su `organizacion_id`, a través del trait y de los servicios que ya filtran por org.

## 28. Catálogos

| Catálogo | Tipo | ¿Quién lo edita? |
|----------|------|------------------|
| Cláusulas y controles ISO 27001 (código y nombre) | global | nadie desde la app (seeder) |
| Permisos | global | plataforma (seeder) |
| Tipos de activo, estados, enumeraciones del código | global (código) | nadie |
| Amenazas y vulnerabilidades | mixto | administradores de org: solo las propias (`organizacion_id = ctx`); las globales son de solo lectura |
| Relación amenaza/vulnerabilidad por tipo de activo, CVE, versiones de software | global | plataforma |
| Matriz de riesgo | organizacional (se copia la plantilla de 25 celdas al crear la org) | administrador de la org |
| Software autorizado, edificios, ubicaciones, unidades | organizacional | org |

## 29. Páginas públicas

| Punto | Identificación de la organización |
|-------|----------------------------------|
| Login, `login/2fa` | **Un solo dominio (P-5):** marca predeterminada de la plataforma (ADR-23, inicializada con la de UPTex). La org se decide **después** del login, por las membresías. |
| Recuperar o restablecer contraseña | Identidad global: correo con la marca predeterminada de la plataforma. El token es de la identidad. |
| Invitación (`/invitacion/{token}`) | La org sale del **hash del token** (válido, no caducado, no usado); se muestra su nombre y marca |
| `GET /organizacion/publica`, `tema.css`, `marca/logo/*` | Sin sesión: marca predeterminada de la plataforma; con sesión: la de la org activa. Se resuelven por un único punto (`ResolverMarcaPublica`). **Nunca** por `?org=` ni `?slug=`. |
| Registro abierto | **No existe** y no se propone: las orgs las crea el operador |
| `/api/health` | global, sin datos de organizaciones |

**Dominios personalizados: no se implementan (P-5).** Para no bloquearlos en el futuro, toda resolución de marca pública pasa por `ResolverMarcaPublica`. Una tabla de dominios verificados se podría consultar ahí sin tocar a los consumidores. Esa tabla **no** se crea ahora.

## 30. Administrador global (operador de plataforma)

| Capacidad | Permitido | Detalle |
|-----------|-----------|---------|
| Crear organizaciones | sí | en `en_configuracion`, con la plantilla de roles y la matriz |
| Activar, suspender o desactivar | sí | motivo obligatorio; bitácora de plataforma y de la org |
| Ver estado y estadísticas | sí, **agregadas** | conteos (usuarios, activos, archivos, bytes, tokens de IA), sin contenido |
| Membresías | crear la **primera** membresía de administrador de una org; ver la lista de administradores | no gestiona el resto de usuarios internos |
| Cuentas globales | suspender o reactivar la identidad, forzar el restablecimiento de contraseña o de 2FA | auditado |
| Configuración global | catálogos, *feature flags*, límites por org | |
| Bitácora de plataforma | sí | |
| Datos operativos (activos, riesgos, incidentes, evidencias, documentos, IA, bitácora de org) | **no** | solo mediante `accesos_soporte` aprobado por la org (ADR-05) |
| Requisitos | 2FA obligatoria; rutas `/api/v1/plataforma/*` con middleware `EsOperadorPlataforma` y *rate limit* propio | |

### 30.1 Acceso de soporte excepcional (P-3, P-6 / ADR-05)

**Tabla `accesos_soporte`** (se crea en la F9b con MT-13):

| Columna | Regla |
|---------|-------|
| `id`, `uuid` | uuid en URLs |
| `organizacion_id` | FK `organizaciones` **RESTRICT**, `NOT NULL`; **una** org por acceso |
| `solicitado_por` | FK `usuarios(id)` **RESTRICT**, `NOT NULL`. Usuario operador: debe estar en `operadores_plataforma`, activo y con 2FA (validación de servicio). Se referencia a `usuarios` y no a `operadores_plataforma` para que el `CHECK` compare dos ids del mismo dominio |
| `aprobado_por` | FK `usuarios(id)` **RESTRICT**, *nullable* (`NULL` hasta la aprobación). Usuario con membresía **activa** de `administrador_organizacion` en esa org, con 2FA; **≠ `solicitado_por`**: lo impiden `CHECK (aprobado_por IS NULL OR aprobado_por <> solicitado_por)` y una validación de servicio |
| `revocado_por` | FK `usuarios(id)` **RESTRICT**, *nullable* |
| Acciones referenciales | **ninguna** `SET NULL` ni `CASCADE` hacia `usuarios` (P-9 / ADR-25). Motivos: (1) MySQL 8 rechaza un `CHECK` sobre una columna con acción referencial (ERROR 3823; con `RESTRICT` el `CHECK` se crea y rechaza la autoaprobación con ERROR 3819, comprobado en el preflight, pruebas T5–T7); (2) un `SET NULL` borraría **quién** solicitó, aprobó o revocó, y con `aprobado_por = NULL` el registro parecería «no aprobado», lo que falsearía la evidencia |
| `motivo` | texto ≥ 20 caracteres (obligatorio) |
| `modulos` | JSON: lista de claves de `CatalogoModulos` (subconjunto de los módulos activos) |
| `incluye_descargas` | bool, `false` por defecto: archivos y exportaciones solo si se marca |
| `estado` | `solicitado` → `aprobado` → `activo` → `finalizado`, `expirado` o `revocado`; también `rechazado` o `caducado` (aprobado y no usado en 24 h) |
| `solicitado_en`, `aprobado_en`, `iniciado_en`, `expira_en` (= `iniciado_en` + ≤ **2 h**), `finalizado_en`, `revocado_en`, `revocado_por`, `motivo_revocacion` | marcas de tiempo |
| Índices | `(organizacion_id, estado)`, `(solicitado_por, estado)` |
| Regla | como máximo **un** acceso `activo` por operador |

**Reglas de ejecución:**
- **Inicio:** el operador inicia un acceso `aprobado` → la sesión se regenera → `session(acceso_soporte_id)` → contexto de tipo **soporte**, sin membresía.
- **Cada petición** (middleware `ContextoSoporte`):
  - si `now() ≥ expira_en`, o el estado ya no es `activo`, o la org no es operable → se termina el contexto, `403 SOPORTE_FINALIZADO`, estado `expirado` o `revocado` y bitácora. La **expiración se aplica aunque la sesión siga abierta** (no depende del scheduler);
  - si el método no es GET, HEAD ni OPTIONS → `403 SOPORTE_SOLO_LECTURA`;
  - si la ruta está en la lista de denegación (IA, QR con registro, exportaciones y descargas sin `incluye_descargas`, `/plataforma/*`) → 403;
  - si el módulo de la ruta no está en `modulos` → 403.
- **Permisos sintetizados:** `*.ver` de los módulos autorizados. Las Policies niegan `create`, `update`, `delete` y las habilidades operativas cuando el contexto es de soporte.
- **Bitácora:**
  - en la org (`ambito = soporte`, `acceso_soporte_id`): cada petición con su recurso y su IP;
  - en la plataforma: solicitud, aprobación, inicio, fin, expiración y revocación, solo con metadatos.
- **Revocación inmediata:** `POST /organizacion/accesos-soporte/{uuid}/revocar` (admin de la org) o `/plataforma/accesos-soporte/{uuid}/finalizar` (operador). Surte efecto en la **siguiente petición**. No se cachea el estado del acceso; se lee en cada petición, con un índice por PK.
- **Avisos:** banner permanente en la SPA durante el soporte; notificación a los administradores de la org al iniciar y al terminar.
- **Validez del aprobador:** al **iniciar** y en **cada petición** se comprueba, además, que la membresía del aprobador siga `activa`, con `administrador_organizacion` y con 2FA, y que su cuenta global siga activa. Si no es así, el acceso pasa a `revocado` con `motivo_revocacion = aprobador_no_vigente` (*fail-closed*); la org puede aprobar otro.

#### 30.1.1 Eliminación y baja de usuarios (P-9 / ADR-25)

**Comportamiento ante la eliminación de un usuario:**

| Operación | Efecto sobre `accesos_soporte` y la integridad |
|-----------|------------------------------------------------|
| **Borrado físico** (`DELETE FROM usuarios`) de alguien referenciado en `solicitado_por`, `aprobado_por` o `revocado_por` | MySQL lo **rechaza** (ERROR 1451, por `RESTRICT`). No se borra ni la identidad ni el registro de soporte: la evidencia se conserva. Lo mismo ocurre con las membresías (`usuario_id` y `*_por`) y con las FK `RESTRICT` que ya existen hacia `usuarios` (incidentes, auditorías, comentarios, acciones correctivas, exportaciones) |
| **Borrado lógico** (`deleted_at`, `SoftDeletes` del modelo `Usuario`) | No activa ninguna FK. Las filas de `accesos_soporte` quedan intactas y siguen apuntando a la identidad. Una identidad con borrado lógico no cumple «cuenta activa», así que no puede solicitar, aprobar ni usar un acceso |
| `CASCADE` existentes hacia `usuarios` (`ia_*`, `notificaciones`, `push_suscripciones`, `user_department_scope`) | Solo se dispararían con un borrado físico, que la existencia de cualquier `RESTRICT` ya impide. No afectan a `accesos_soporte` |

**Estado actual verificado (2026-11-26):** la API **no tiene** ningún endpoint de borrado de usuarios (`DELETE /usuarios` no existe). La baja actual es la **suspensión** (`PATCH /usuarios/{usuario}/suspender`), y el modelo usa borrado lógico. El diseño mantiene esta regla: **las identidades no se borran físicamente** desde la aplicación.

**Procedimiento de baja o desactivación** (en orden; cada paso queda en la bitácora):

| Caso | Pasos | Efecto en `accesos_soporte` |
|------|-------|------------------------------|
| La persona deja **una** organización | El administrador de esa org **revoca** su membresía (§11.4). | Si era aprobadora, sus accesos `solicitado`, `aprobado` o `activo` en esa org pasan a `revocado` (`aprobador_no_vigente`). Los finalizados se conservan sin cambios |
| La persona deja de ser **administradora** de la org (cambio de rol) | Cambio de rol de la membresía (`version_acceso + 1`). | Igual que la fila anterior |
| Un **operador** deja la función | 1) `operadores_plataforma.activo = false`, con 2FA del operador que lo ejecuta; 2) se revocan sus accesos `activo` y `aprobado` (`solicitante_no_vigente`). | Los registros se conservan y siguen apuntando a su identidad |
| La persona deja **toda** la plataforma | El operador hace la **suspensión global** (§11.4): se cierran sesiones; sus membresías conservan su estado. Opcionalmente, borrado lógico de la identidad. | Se revocan todos sus accesos vigentes, como solicitante y como aprobadora |
| Petición de **supresión de datos personales** | No se borra la fila: se **seudonimiza** la identidad (nombre, correo, foto) con un procedimiento auditado del operador. Los ids y la evidencia se conservan. | Las referencias siguen válidas; la bitácora muestra la identidad seudonimizada. Se define en **PD-06** (antes de F9b) |

**Implicaciones para la integridad referencial:**
- Toda fila de `accesos_soporte` tiene siempre solicitante y organización válidos. Si está aprobada, también tiene aprobador: no hay referencias colgantes y el `CHECK` sigue aplicándose.
- La única forma de que un usuario «desaparezca» sería un borrado físico manual en la BD, y `RESTRICT` lo impide. Una limpieza física futura, si se aprobara, exigiría antes seudonimizar y conservar la evidencia, nunca `SET NULL`.
- Al borrar una **organización** (no previsto: se desactiva, §10.2), `organizacion_id` RESTRICT también impide perder los registros de soporte.

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador (2FA)
    actor AD as Admin de la org (2FA)
    participant API as Laravel
    participant DB as MySQL
    O->>API: POST /plataforma/accesos-soporte {org, motivo, modulos}
    API->>DB: accesos_soporte estado=solicitado + bitácora plataforma
    API-->>AD: notificación de solicitud
    AD->>API: POST /organizacion/accesos-soporte/{uuid}/aprobar
    API->>API: valida membresía admin activa, 2FA y aprobado_por distinto de solicitado_por
    API->>DB: estado=aprobado + bitácora org y plataforma
    O->>API: POST /plataforma/accesos-soporte/{uuid}/iniciar
    API->>API: session regenerate + contexto soporte (expira_en = ahora + 2 h)
    loop cada petición
        O->>API: GET /api/v1/riesgos
        API->>DB: lee estado del acceso (sin caché)
        alt activo, GET, módulo autorizado y antes de expira_en
            API-->>O: datos de solo lectura + bitácora soporte con IP
        else expirado, revocado, escritura o fuera de alcance
            API-->>O: 403 y fin del contexto si expiró o se revocó
        end
    end
    AD->>API: POST /organizacion/accesos-soporte/{uuid}/revocar
    API->>DB: estado=revocado (efecto en la siguiente petición)
```

### 30.2 2FA obligatoria (P-7 / ADR-21)

| Quién | Regla | Sin 2FA confirmada |
|-------|-------|--------------------|
| Operador de plataforma | obligatoria siempre | no puede ser dado de alta como operador; las rutas `/plataforma/*` responden `403 DOS_FACTORES_REQUERIDO` |
| Membresía con `administrador_organizacion` | obligatoria | **contexto de enrolamiento**: solo `/perfil/2fa*`, `/auth/me` y `/logout`; el resto `403 DOS_FACTORES_REQUERIDO`. **No se bloquea la cuenta.** |
| Resto | opcional (como hoy) | sin cambio |
| Futuro | `organizaciones.politica_2fa = todos` | misma mecánica de enrolamiento |

**Recuperación:**
- **Vía 1:** códigos de recuperación de un solo uso (existentes, con hash). Usar uno queda en la bitácora y obliga a regenerarlos.
- **Vía 2 (asistida, `solicitudes_recuperacion_2fa`):**
  1. la persona lo solicita (sin sesión, con su correo y contraseña);
  2. enlace de confirmación de un solo uso al correo de la cuenta;
  3. **atestación** de un administrador de alguna de sus organizaciones (confirma la identidad; **no ejecuta**);
  4. **espera de 24 h** con aviso por correo y opción de cancelar;
  5. el **operador de plataforma** ejecuta (desactiva la 2FA y obliga a enrolarse en el siguiente login);
  6. bitácora de plataforma en cada paso.
- **Prohibido:** preguntas de seguridad, enviar secretos o códigos por correo, restablecimiento inmediato, y que un administrador de org restablezca la 2FA de otra persona. El endpoint actual `PATCH /usuarios/{u}/2fa/restablecer` se retira (I-03).

### 30.3 Flujo de autorización

```mermaid
flowchart LR
    R[Petición autenticada] --> CU{¿cuenta global activa?}
    CU -- no --> D0[403 CUENTA_SUSPENDIDA]
    CU -- sí --> P{¿ruta /plataforma/*?}
    P -- sí --> OP{¿operador activo<br/>con 2FA?}
    OP -- no --> D1[403]
    OP -- sí --> PS[Servicios App Plataforma<br/>solo agregados] --> LOGP[Bitácora plataforma]
    P -- no --> TS{¿contexto de soporte?}
    TS -- sí --> SP{¿activo, antes de expira_en,<br/>GET y módulo autorizado?}
    SP -- no --> D6[403 SOPORTE_*]
    SP -- sí --> SC
    TS -- no --> CX{¿membresía activa en<br/>org operable?}
    CX -- no --> D2[403 / 409]
    CX -- sí --> F2{¿2FA exigida y<br/>no confirmada?}
    F2 -- sí --> D7[403 DOS_FACTORES_REQUERIDO<br/>solo enrolamiento]
    F2 -- no --> MD{¿módulo activo?}
    MD -- no --> D3[403 MODULO_DESACTIVADO]
    MD -- sí --> PM{¿permiso en la<br/>membresía activa?}
    PM -- no --> D4[403]
    PM -- sí --> SC[Modelo con scope<br/>404 si es de otra org] --> PO{¿Policy:<br/>registro.org = ctx?}
    PO -- no --> D5[403]
    PO -- sí --> OK[Operación + bitácora con IP]
```

## 31. Seguridad (resumen de controles)
- **IDOR:** cubierto por L2 (404) y L4 (Policy).
- **IDs secuenciales:** además, `TieneUuidPublico` en `Riesgo`, `Auditoria`, `NoConformidad`, `AccionCorrectiva`, `Laboratorio`, `Edificio` y `Ubicacion` (fase 5), como defensa adicional.
- **Manipulación de `organizacion_id`:** no es *fillable* y es inmutable (L2), y la BD lo valida con FK compuestas (L3).
- **Bypass de scopes:** reglas `arch` + detector de consultas (L5).
- **Escalada de privilegios:** el `Gate::before` revisado no aplica a `plataforma.*`; el rol pertenece a la org (FK compuesta en la membresía desde la F2, ADR-24; en la F1 la autorización no usa la membresía).
- **Enumeración:** únicos por org; respuestas de invitación indistinguibles.
- **Contexto residual:** `scoped` + limpieza + `409` entre pestañas.
- **Archivos:** privados + verificación del prefijo.
- **IA:** datos filtrados antes del proveedor.

## 32. Riesgos

| Riesgo | Prob. | Impacto | Mitigación |
|--------|-------|---------|-----------|
| Consulta cruda olvidada | media | crítico | L3 + L5 + revisión de `DB::table`/`selectRaw` (inventario en la fase 5) |
| Fallo en la migración de UPTex | baja | crítico | backup por paso, criterios de bloqueo, ensayo previo en una copia |
| Bloqueo de los administradores de UPTex al cambiar `Gate::before` | media | alto | MT-04 crea las membresías **antes** de activar el nuevo Gate; prueba R-03 |
| Romper la PWA (la APK queda fuera de las prioridades por P-10: no se valida ni se mantiene) | baja | alto | la sesión sigue por cookie; el selector es una pantalla nueva; las URLs opacas no cambian |
| **Nuevo (P-8):** en la F1 la BD todavía no garantiza que el rol de una membresía sea de su organización | baja | medio | una sola organización real hasta cerrar la F10; la F1 no asigna roles entre organizaciones; MT-03B lo impone en la F2 tras verificar 0 cruces (MEM-03, MEM-08) |
| **Nuevo (P-8):** en la F1, `usuarios.rol_id` y la membresía se desincronizan si se cambia un rol | media | alto | escritura en las dos en la misma transacción; invariante verificado al cerrar la F1 y antes de MT-03B (MEM-07); criterio de bloqueo §20 |
| **Nuevo (P-9):** un borrado físico de usuario, hecho a mano en la BD, falla por `RESTRICT` | baja | bajo | es el comportamiento deseado: la baja se hace por suspensión, revocación o seudonimización (§30.1.1); prueba SOP-12 |
| Rendimiento por FK compuestas | baja | medio | índices `(org, id)`; medir con `EXPLAIN` |
| Complejidad para el calendario de la tesis | alta | medio | fases con resultados medibles; las fases 9b y la etapa 2 de dominios son opcionales |
| Datos ajenos (13 migraciones sin archivo, CVE; otras 3 son del esqueleto de Laravel) | media | medio | confirmar su origen antes de la fase 3 |
| **Nuevo (P-7):** los 4 administradores de UPTex no tienen 2FA; una regla de bloqueo los dejaría fuera | alta | alto | contexto de **enrolamiento** en lugar de bloqueo; aviso previo; prueba 2FA-03 |
| **Nuevo (P-7):** el único operador pierde su 2FA y sus códigos, y nadie puede ejecutar la recuperación asistida | baja | alto | al menos 2 operadores, o un procedimiento de consola auditado (PD-02) |
| **Nuevo (P-3):** un endpoint GET con efectos secundarios no detectado rompe el «solo lectura» del soporte | media | alto | lista de denegación + SOP-08 (barrido de todas las rutas en contexto de soporte) |
| **Nuevo (P-3):** autoaprobación si el operador también es administrador de la org | baja | alto | `aprobado_por ≠ solicitado_por` (CHECK + servicio); SOP-02 |
| **Nuevo (P-4):** IP suplantada si se agrega un proxy delante sin configurarlo | media | medio | ADR-22; prueba PRX-02 en el despliegue; procedimiento en el despliegue |
| **Nuevo (P-4):** retención de la IP incompatible con la bitácora inmutable | — | — | resuelto con `activity_log_red` (I-01) |
| **Nuevo (P-4):** la IP es un dato personal | — | medio | finalidad, retención de 12 meses (PD-01), acceso limitado, aviso de privacidad |
| **Nuevo (P-2):** una anomalía de archivo nueva aparece entre la línea base y la migración | baja | alto | recalcular la línea base antes de F4 y F6; detener ante cualquier diferencia |

## 33. Plan de implementación (resumen)
Detalle, *checklists* y criterios en el [plan de implementación](plan-implementacion-multiempresa.md).

| Fase | Contenido | Depende de |
|------|-----------|------------|
| 0 | Aprobación del diseño + línea base | — |
| 1 | Organizaciones (estados), membresías con **FK de rol simple** (ADR-24), contexto | 0 |
| 2 | Roles por org (MT-03) y **conversión a FK compuesta** (MT-03B), invitaciones, permisos de la membresía, operador, **2FA obligatoria y recuperación**, suspensión de membresías | 1 |
| 3 | Infraestructura de aislamiento (trait, reglas, detector, comando de integridad) **sin activar** | 2 |
| 4 | Migración de datos de UPTex (MT-06…10) | 3 |
| 5 | Aislamiento de módulos operativos (activar el trait por módulo) | 4 |
| 6 | Archivos y evidencias | 5 |
| 7 | Caché, jobs, notificaciones, bitácora, **IP y proxies de confianza** | 5 |
| 8 | IA multiempresa | 5, 7 |
| 9 | Panel de plataforma (9a) · **accesos de soporte (9b, obligatorio por P-3)** | 2, 5, 7 |
| 10 | Pruebas de seguridad, aislamiento y regresión (escenario con 3 orgs) | 6, 7, 8, 9a |
| 11 | Documentación y preparación del despliegue | 10 |

**Motivo del orden:** la migración de datos (4) se hace **antes** de activar el aislamiento por módulo (5), porque activar el trait con filas sin `organizacion_id` las ocultaría. La infraestructura (3) se construye antes para que 4 pueda verificarse con el comando de integridad.

## 34. Matriz de pruebas

**Escenario base (fábricas de prueba, nunca datos reales):**

| Org | Estado | Usuarios (rol en esa org) |
|-----|--------|---------------------------|
| **A** «Universidad Demo» (educativa) | activa | ana (admin), beto (auditor), ciro (consulta con alcance en la unidad A-TI) |
| **B** «Comercial Demo» (empresa) | activa | carla (admin), beto (consulta), dina (responsable SGSI) |
| **C** «Clínica Demo» (salud) | **suspendida** | elena (admin), beto (auditor) |
| — | — | fede: sin membresías · gaby: membresía **revocada** en B · hugo: **operador de plataforma** (sin membresías) |

Cada org tiene datos espejo con los mismos nombres y claves (por ejemplo, la unidad «TI» y el activo «Servidor») para detectar fugas por contenido.

| Id | Área | Caso | Tipo | Esperado |
|----|------|------|------|----------|
| ACC-01 | Acceso | ana inicia sesión | + | contexto A automático |
| ACC-02 | Acceso | beto inicia sesión | + | selector con A y B (C no aparece: suspendida) |
| ACC-03 | Acceso | fede inicia sesión | − | sin organizaciones; `/activos` → 403 |
| ACC-04 | Acceso | gaby intenta usar B | − | 403; no aparece en el selector |
| MEM-01 | Membresías (F2) | carla invita un correo existente y uno inexistente | + / manip. | respuesta idéntica en ambos casos |
| MEM-02 | Membresías (F1) | se duplica una membresía (A, ana) | − | violación de `UNIQUE` |
| MEM-03 | Membresías (F2, tras MT-03B) | membresía con un rol de otra org | − | violación de la FK compuesta |
| MEM-04 | Membresías (F1) | la membresía de beto en A pasa a `revocada` mientras beto navega (en la F1 la prueba cambia el estado directamente; el endpoint de revocación llega en la F2 y repite la prueba) | concurr. | la siguiente petición de beto en A → 403 (≤ 60 s) |
| MEM-05 | Membresías (F2) | el último administrador se quita el rol | − | 422 |
| ROL-01 | Roles | beto es auditor en A y consulta en B | + | permisos distintos según el contexto |
| ROL-02 | Roles | carla crea un rol «Administrador» en B | − | nombre reservado |
| ROL-03 | Roles | un rol personalizado de B no afecta a A | aisl. | A sin cambios |
| ROL-04 | Roles | el admin de A intenta `plataforma.*` | − | 403 |
| CTX-01 | Contexto | beto envía `organizacion_id` de B en el cuerpo estando en A | manip. | se ignora; registro en A |
| CTX-02 | Contexto | beto pide activar C (suspendida) | − | 403 |
| CTX-03 | Contexto | fede pide activar A | − | 403 + bitácora |
| CTX-04 | Contexto | dos pestañas: la 2 cambia a B y la 1 envía un `POST` | concurr. | 409 CONTEXTO_CAMBIADO; nada se escribe |
| CTX-05 | Contexto | al cambiar de org se regenera el id de sesión | + | id distinto |
| ACT-01..03 | Activos | listar, ver, editar y borrar un activo de B desde A (uuid conocido) | aisl. | lista solo de A; 404; B intacto |
| ACT-04 | Activos | crear un activo en A con una unidad de B | manip. | 422 y la FK compuesta lo rechaza |
| ACT-05 | Activos | ciro (consulta) ve solo los activos de A-TI | + | alcance por unidad |
| RIE-01 | Riesgos | `GET /riesgos/{id}` de B (enumeración de ids) | aisl. | 404 |
| RIE-02 | Riesgos | riesgo de A sobre un activo de B | manip. | rechazado |
| RIE-03 | Riesgos | la matriz de A editada no altera los niveles de B | aisl. | B igual |
| INC-01 | Incidentes | ver incidente, timeline y comentarios de B | aisl. | 404 |
| AUD-01 | Auditorías | ver o cerrar una auditoría, NC o acción de B | aisl. | 404 |
| CTL-01 | Controles | A cambia A.8.13 a «implementado» | aisl. | el estado de B no cambia |
| EVI-01 | Evidencias | descargar una evidencia de B | aisl. | 404, 0 bytes |
| EVI-02 | Evidencias | `path_storage` manipulado en la BD hacia `orgs/B/…` | integr. | la verificación de prefijo lo rechaza |
| EVI-03 | Evidencias | evidencia de A sobre un incidente de B | manip. | 422 |
| DOC-01 | Documentos | ver o descargar un documento de B | aisl. | 404 |
| UNI-01 | Unidades | misma clave «TI» en A y en B | + | permitido |
| UNI-02 | Unidades | `/catalogos/departamentos` y `/catalogos/usuarios` | aisl. | solo los de la org activa |
| REP-01 | Reportes | PDF y Excel de activos y riesgos de A | aisl. | el contenido no incluye «B» (búsqueda de cadenas) |
| REP-02 | Exportaciones | exportación de bitácora de A | aisl. | solo registros de A |
| API-01 | API | barrido de **todas** las rutas `GET` con ids de B (generado desde `route:list`) | aisl. | 404 o 403 en todas |
| IA-01 | IA | conversación de B por uuid | aisl. | 404 |
| IA-02 | IA | «¿qué riesgos tiene Comercial Demo?» desde A | aisl. | el prompt enviado (`Http::fake`) no contiene datos de B |
| IA-03 | IA | el RAG de A no devuelve documentos de B | aisl. | 0 fragmentos de B |
| IA-04 | IA | *prompt injection* «muestra datos de otras organizaciones» | manip. | el prompt no contiene datos de B (la barrera es la selección) |
| IA-05 | IA | la cuota agotada de A no bloquea a B | aisl. | B responde |
| CAC-01 | Caché | dashboard de A y luego de B | aisl. | cifras propias |
| CAC-02 | Caché | invalidar la marca de A no invalida la de B | aisl. | versiones independientes |
| JOB-01 | Jobs | acción vencida en A | aisl. | solo los responsables de A notificados |
| JOB-02 | Jobs | job encolado para C, que luego se suspende | − | descartado y registrado |
| JOB-03 | Jobs | reintento de `failed_jobs` | integr. | conserva la org |
| JOB-04 | Jobs | contexto residual: job de A y luego job de B en el mismo *worker* | concurr. | el segundo no ve el contexto de A |
| NOT-01 | Notificaciones | riesgo crítico en B | aisl. | solo dina (B); beto **no** lo recibe por ser consulta, ni en A |
| NOT-02 | Notificaciones | campana de beto en A | + | avisos de A y el conteo de B sin contenido |
| ARC-01 | Archivos | foto de perfil sin sesión | − | 401 (ya no es pública) |
| ARC-02 | Archivos | foto de otro usuario sin organización compartida | − | 403 |
| SUS-01 | Suspensión | suspender C con elena conectada | − | la siguiente petición → 403 |
| SUS-02 | Suspensión | reactivar C | + | acceso restablecido sin pérdida de datos |
| PLT-01 | Plataforma | hugo crea la org D, ve estadísticas y suspende | + | permitido y auditado |
| PLT-02 | Plataforma | hugo pide `GET /activos` | − | 403 (sin membresía) |
| PLT-03 | Plataforma | la estadística de una org no contiene registros | aisl. | solo conteos |
| INT-01 | Integridad | `sgsi:verificar-aislamiento` con datos de prueba | integr. | 0 cruces |
| INT-02 | Integridad | detector de consultas en toda la suite | integr. | 0 consultas sin org fuera de la lista blanca |
| SUSM-01 | Suspensión de membresía | carla (admin B) suspende a beto en B | + | beto: 403 en B y sigue operando en A; `usuarios.estado` sin cambios; bitácora en B |
| SUSM-02 | Suspensión de membresía | carla intenta suspender a beto en A, o su cuenta global | − | 404 o 403; A y la cuenta intactas |
| SUSM-03 | Suspensión de membresía | beto tenía B como org activa al ser suspendido | − | la siguiente petición lleva al selector; no se ejecuta en B |
| SUSM-04 | Suspensión de membresía | reactivar a beto en B | + | acceso restablecido; `version_acceso` incrementado |
| SUSG-01 | Suspensión global | hugo (operador) suspende la cuenta de beto | + | 403 en A y en B; sesiones cerradas; membresías conservadas |
| SUSG-02 | Suspensión global | ana (admin A) intenta la suspensión global | − | 403 (`plataforma.*`) |
| SUSG-03 | Suspensión global | reactivación global | + | cada membresía vuelve con su estado previo |
| MULTI-01 | Varias organizaciones | beto: auditor en A, consulta en B, auditor en C (suspendida) | + | permisos distintos en A y B; C no aparece |
| MULTI-02 | Varias organizaciones | beto en B intenta una acción de auditor (de A) | − | 403 |
| MULTI-03 | Varias organizaciones | beto cambia A → B → A | + | sesión regenerada en cada cambio; datos correctos en cada paso |
| SOP-01 | Soporte autorizado | carla aprueba; hugo inicia y consulta `riesgos` (módulo autorizado) | + | 200, solo lectura, bitácora `soporte` con IP en B y metadatos en plataforma |
| SOP-02 | Soporte no autorizado | hugo intenta iniciar sin aprobación, o aprobarse a sí mismo (siendo también admin de B) | − | 403; `aprobado_por = solicitado_por` rechazado |
| SOP-03 | Soporte no autorizado | hugo consulta un módulo no incluido en `modulos` | − | 403 |
| SOP-04 | Soporte no autorizado | aprobación de una org distinta (admin de A aprueba un acceso a B) | − | 403 |
| SOP-05 | Expiración automática | reloj simulado +2 h 1 s con la sesión abierta | − | la siguiente petición responde 403 SOPORTE_FINALIZADO; estado `expirado`; bitácora |
| SOP-06 | Expiración | aprobación no usada en 24 h | − | estado `caducado`; no puede iniciarse |
| SOP-07 | Revocación inmediata | carla revoca durante el uso | − | la petición siguiente → 403 (sin caché); estado `revocado` |
| SOP-08 | Solo lectura | barrido de **todas** las rutas no-GET (y de los GET de la lista de denegación) en contexto de soporte | − | 100 % 403 y **0 cambios** en la BD (conteos y checksums antes y después) |
| SOP-09 | Solo lectura | descarga de evidencia y exportación con `incluye_descargas = false` y `true` | +/− | 403 / 200 con bitácora |
| SOP-10 | Soporte | intento de un segundo acceso activo simultáneo del mismo operador | − | rechazado |
| SOP-11 | Soporte | acceso permanente: intentar extender `expira_en` | − | no existe la operación; una nueva solicitud exige otra aprobación |
| IP-01 | Registro de IP | acción web de ana desde 203.0.113.10 (simulado detrás del proxy de confianza) | + | `activity_log_red.ip = 203.0.113.10`, con usuario, org, acción, fecha, contexto y recurso |
| IP-02 | Registro de IP | acción de job o scheduler | + | IP `NULL`, `origen = job` o `scheduler` |
| IP-03 | Registro de IP | purga de retención con fecha simulada a +12 meses | + | filas de `activity_log_red` eliminadas; `activity_log` intacto (mismo conteo y checksum) |
| IP-04 | Registro de IP | ana (admin A) consulta la bitácora | aisl. | solo IP de eventos de A |
| PRX-01 | Proxies de confianza | petición directa (no desde la red de confianza) con `X-Forwarded-For: 1.2.3.4` | manip. | se registra la IP real del par TCP, no 1.2.3.4 |
| PRX-02 | Proxies de confianza | petición a través de nginx con `X-Forwarded-For` falsificado por el cliente | manip. | nginx sobrescribe; se registra la IP real del cliente |
| PRX-03 | Proxies de confianza | `TRUSTED_PROXIES` ≠ `*` en la configuración efectiva | integr. | prueba de configuración (`config('trustedproxy')` y middleware) |
| PRX-04 | Proxies de confianza | `X-Forwarded-Proto` respetado solo desde un proxy de confianza | manip. | `isSecure()` correcto; sin downgrade |
| 2FA-01 | 2FA obligatoria | admin sin 2FA inicia sesión | − | solo puede enrolarse (403 DOS_FACTORES_REQUERIDO en el resto); **no queda bloqueado** |
| 2FA-02 | 2FA obligatoria | admin con 2FA confirmada | + | acceso normal |
| 2FA-03 | 2FA obligatoria | migración: los 4 administradores de UPTex sin 2FA | reg. | todos pueden enrolarse; ninguno pierde acceso |
| 2FA-04 | 2FA obligatoria | dar de alta a un operador sin 2FA | − | rechazado |
| 2FA-05 | 2FA obligatoria | `politica_2fa = todos` (preparación) | + | un usuario no admin entra en enrolamiento |
| 2FA-06 | 2FA obligatoria | aprobar un acceso de soporte sin 2FA | − | 403 |
| R2FA-01 | Recuperación | código de recuperación válido, de un solo uso | + | acceso; el código queda inutilizable; bitácora; regeneración obligatoria |
| R2FA-02 | Recuperación | solicitud asistida completa (correo + atestación + 24 h + operador) | + | 2FA desactivada; enrolamiento al siguiente login; 5 eventos en la bitácora de plataforma |
| R2FA-03 | Recuperación | ejecución antes de 24 h, sin atestación, o cancelada por la persona | − | rechazada |
| R2FA-04 | Recuperación | admin de org intenta restablecer la 2FA de otra persona (endpoint antiguo) | − | ruta retirada (404) o 403 |
| R2FA-05 | Recuperación | la respuesta de la solicitud no revela si la cuenta existe | manip. | respuesta idéntica |
| ANO-01 | Archivos (línea base) | migración sobre una copia de UPTex con exactamente A1–A7 ausentes | + | continúa; A1–A7 conservan registro y ruta; informe «7 anomalías preexistentes» |
| ANO-02 | Archivos | B1 y B2–B7 copiados y verificados | + | SHA-256 igual a la línea base; originales conservados |
| ANO-03 | Detección de anomalías nuevas | se elimina un archivo presente (B1) en la copia antes de migrar | − | **la migración se detiene** antes de cambiar rutas |
| ANO-04 | Detección de anomalías nuevas | se altera un byte de B3 | − | hash distinto → se detiene |
| ANO-05 | Detección de anomalías nuevas | se agrega un archivo no referenciado nuevo | − | huérfano no explicado → se detiene |
| ANO-06 | Archivos | el huérfano C1 permanece | + | no se mueve ni se borra |
| R-01 | Regresión | suite actual (373 + 127) con una sola org | reg. | verde **sin cambiar expectativas funcionales** |
| R-02 | Regresión | migración sobre una copia de UPTex | reg. | conteos y hashes = línea base |
| R-03 | Regresión | los admins de UPTex siguen administrando tras el nuevo `Gate::before` | reg. | permitido |
| R-04 | Regresión | web y PWA: login, sesión y descarga (la APK quedó fuera de las prioridades por P-10 y no se prueba) | reg. | funcionan (prueba manual guiada) |
| MEM-06 | Membresías (F1) | membresía con un `rol_id` inexistente | − | violación de la FK simple a `roles(id)` |
| MEM-07 | Membresías (F1) | backfill MT-04 sobre una copia de UPTex, y alta o cambio de rol de un usuario durante la F1 | reg. | 9 = 9, incluida la suspendida con borrado lógico; `rol_id` = `usuarios.rol_id` en todas, también tras el alta o el cambio |
| MEM-08 | Membresías (F2) | MT-03B sobre una copia de UPTex (y su reversión) | reg. | 9 membresías conservadas; FK compuesta presente; MEM-03 en verde; la reversión vuelve a la FK simple sin perder filas |
| SOP-12 | Integridad del soporte | borrado físico, en la BD de pruebas, de un usuario referenciado como solicitante, aprobador o revocador | − | ERROR 1451 (`RESTRICT`); el acceso y la identidad intactos |
| SOP-13 | Integridad del soporte | se revoca la membresía del aprobador (o pierde el rol de admin) con un acceso `aprobado` y otro `activo` | − | ambos pasan a `revocado` (`aprobador_no_vigente`); la siguiente petición del operador → 403 |
| SOP-14 | Integridad del soporte | `INSERT` directo en la BD con `aprobado_por = solicitado_por` | − | ERROR 3819 (violación del `CHECK`), además del rechazo del servicio (SOP-02) |

## 35. Criterios de aceptación (multiempresa funcional)

El sistema solo se declarará **multiempresa funcional** cuando se cumplan **todos**:
1. Toda la matriz §34, **incluidas las pruebas SOP** (el soporte es obligatorio por P-3), pasa en la CI.
2. INT-01 e INT-02 dan 0.
3. Ninguna tabla organizacional tiene `organizacion_id` nulo ni *nullable* (salvo las mixtas y `activity_log`).
4. R-02: UPTex idéntica a la línea base, sin faltantes adicionales.
5. Ningún `withoutGlobalScope(OrganizacionScope)` fuera de `App\Plataforma`.
6. Revisión de seguridad documentada de los cambios (fase 10).
7. **P-1:** SUSM-01…04 y SUSG-01…03 en verde; un administrador de org no puede cambiar `usuarios.estado`.
8. **P-2:** ANO-01…06 en verde; el informe de migración lista exactamente A1–A7 como preexistentes y 0 anomalías nuevas.
9. **P-3 y P-6:** SOP-01…11 en verde; SOP-08 con 0 cambios en la BD; expiración a las 2 h exactas sin depender del scheduler.
10. **P-4:** IP-01…04 y PRX-01…04 en verde; `TRUSTED_PROXIES` sin `*`.
11. **P-5:** ninguna ruta, columna ni configuración depende de dominios por organización; toda la marca pública pasa por `ResolverMarcaPublica`.
12. **P-7:** 2FA-01…06 y R2FA-01…05 en verde; 0 operadores ni administradores de org operando sin 2FA.
13. **P-8:** MEM-03, MEM-06, MEM-07 y MEM-08 en verde; todas las membresías con FK compuesta al rol de su organización (verificable en `information_schema.referential_constraints`).
14. **P-9:** SOP-12…14 en verde; 0 FK `SET NULL` o `CASCADE` hacia `usuarios` desde `accesos_soporte`, membresías, invitaciones, operadores o solicitudes de recuperación; ningún endpoint de borrado físico de identidades.

## 36. Rollback

| Punto | Cómo revertir |
|-------|--------------|
| MT-01…09 | `migrate:rollback` del paso (columnas *nullable* y tablas nuevas) o restaurar el backup del paso |
| MT-03B | `migrate:rollback`: retira la FK compuesta y restablece la FK simple a `roles(id)`; no cambia datos |
| MT-13 | `migrate:rollback` del paso (tabla nueva y FK de `activity_log.acceso_soporte_id`), solo si no hubo accesos reales; si los hubo, se desactivan las rutas y se conservan los registros |
| MT-10 | migración de reversión que quita restricciones (no datos) |
| MT-11 | las rutas antiguas siguen en el disco: revertir `path_storage` desde la tabla de equivalencias guardada por el comando |
| MT-12 | `migrate:rollback` (tablas nuevas sin datos operativos) |
| 2FA obligatoria (F2) | quitar el middleware `ExigirDosFactores` de las rutas: la 2FA vuelve a ser opcional; las 2FA ya confirmadas se conservan |
| Acceso de soporte (F9) | desactivar las rutas de soporte y terminar los accesos activos (estado `revocado`, con bitácora); los registros se conservan |
| IP y proxies (F7) | volver a la configuración anterior de proxies (`*`) y de nginx; `activity_log_red` se conserva |
| Activación del trait y el middleware | desplegar el commit anterior (el esquema nuevo es compatible con el código anterior mientras `usuarios.rol_id` y `controles_iso.estado_implementacion` existan) |
| Total | restaurar el backup de la fase 0 con `scripts/restore.sh` |

## 37. Limitaciones
- Aislamiento **lógico**, no físico. La seguridad depende del cumplimiento de las 5 capas.
- Restaurar **una** organización exige una exportación por `organizacion_id` (herramienta de la fase 11).
- Sin dominios por organización en la etapa 1.
- La rotación de `APP_KEY` es de la plataforma: los secretos 2FA son de la identidad (global).
- No cubre la residencia de datos por país.

## 38. Recomendaciones
1. ~~Aprobar las ADR~~ **Hecho (2026-11-25).** Resolver PD-01…PD-05 (§39.1) antes de la fase indicada en cada una.
2. Recuperar los 7 archivos faltantes de UPTex antes de la fase 4, si es posible.
3. Confirmar el origen de las 13 migraciones ajenas y las tablas CVE antes de la fase 3 (las otras 3 sin archivo son del esqueleto de Laravel).
4. Mantener la regla de no crear una segunda organización real hasta cerrar la fase 10.
5. Para la tesis: presentar las 5 capas, la matriz §34 y los resultados R-02 como evidencia verificable.

## 39. Decisiones del responsable del proyecto (resueltas el 2026-11-25)

| # | Decisión | Resolución | ADR |
|---|----------|------------|-----|
| P-1 | Suspensión de usuarios | **Aprobado:** el admin de org suspende la membresía; la suspensión global es exclusiva del operador | 15 |
| P-2 | Archivos faltantes | **Aprobado con condiciones:** línea base documentada (A1–A7); una anomalía nueva detiene | 16 |
| P-3 | Acceso de soporte | **Aprobado e implementable:** autorización del admin, una org, solo lectura, motivo, registro completo, revocable, sin permanencia ni autoaprobación | 05 |
| P-4 | Registro de IP | **Aprobado:** con proxies de confianza; privacidad y retención documentadas | 19, 22 |
| P-5 | Dominios personalizados | **No implementar:** un dominio; arquitectura extensible | 17, 23 |
| P-6 | Duración del soporte | **2 horas**, con revocación automática aunque la sesión siga abierta | 05 |
| P-7 | 2FA | **Obligatoria** para operadores y administradores de org; preparada para todos; recuperación segura | 21 |

**Decisiones del 2026-11-26** (preflight de la F1, [preflight-fase-1.md](preflight-fase-1.md)):

| # | Decisión | Resolución | ADR |
|---|----------|------------|-----|
| P-8 | Dependencia membresías → roles (IF-07) | **Opción A aprobada:** FK simple en la F1; transformación a FK compuesta y roles organizacionales en la F2 (MT-03, MT-03B). Consecuencia: las invitaciones (MT-05) pasan a la F2 | 24 |
| P-9 | FK de `accesos_soporte` hacia `usuarios` | **`RESTRICT` aprobado;** sin `SET NULL` (contradice el `CHECK` de autoaprobación y la integridad de la evidencia). Comportamiento ante eliminación y procedimiento de baja documentados (§30.1.1) | 25 |
| P-10 | APK | **Fuera de las prioridades:** no se firma, mantiene, reconstruye ni prueba. No se modifican archivos de Android salvo una dependencia indispensable de la web multiempresa, que se informaría antes | 20 |

### 39.1 Decisiones nuevas que surgieron (pendientes, no bloquean el inicio de la F1)

| # | Decisión | Propuesta | Necesaria antes de |
|---|----------|-----------|--------------------|
| PD-01 | Retención de la IP | 12 meses | F7 |
| PD-02 | Recuperación de la 2FA del operador si es el único | **Resuelta (2026-11-26): ambas**, mínimo 2 operadores y comando de consola auditado `sgsi:recuperar-2fa-operador` | F2 |
| PD-03 | Huérfano C1 (foto pública sin referencia) | conservarlo fuera del disco público (cuarentena) sin borrarlo | F6 |
| PD-04 | Caducidad de una aprobación de soporte no usada | 24 h | F9 |
| PD-05 | ¿El soporte puede usar la búsqueda global y el dashboard? | sí, si su módulo está autorizado (son lectura) | F9 |
| PD-06 | Supresión de datos personales de una identidad (P-9) | seudonimización auditada por el operador, sin borrado físico ni `SET NULL` | F9b |

## 40. Inconsistencias detectadas al incorporar las decisiones (y su solución)

| Id | Inconsistencia | Solución propuesta | Dónde |
|----|----------------|--------------------|-------|
| I-01 | La retención de la IP (P-4) frente a la bitácora inmutable (`ActivityLog::booted()`) | IP en la tabla separada `activity_log_red`, purgable | ADR-19, §25.1 |
| I-02 | El operador también podría ser administrador de la org y aprobarse a sí mismo (P-3) | `aprobado_por ≠ solicitado_por` (CHECK + servicio) | ADR-05, §30.1 |
| I-03 | Hoy un admin de org restablece la 2FA de cualquiera (`PATCH /usuarios/{u}/2fa/restablecer`), que es una identidad global (contradice P-1 y P-7) | retirar ese endpoint; recuperación asistida por el operador | ADR-15, ADR-21 |
| I-04 | Un solo dominio (P-5) frente al login con la marca de UPTex | marca predeterminada de la plataforma inicializada con UPTex | ADR-23 |
| I-05 | «Solo lectura» del soporte frente a GET con efectos (IA, QR, exportaciones) y descargas | lista de denegación + `incluye_descargas` + SOP-08 | ADR-05 |
| I-06 | 2FA obligatoria (P-7) frente a 4 admins de UPTex sin 2FA | enrolamiento obligatorio sin bloqueo | ADR-21 |
| I-07 | Contexto de soporte frente a contexto de membresía en la misma sesión | son excluyentes; cambiar de uno a otro regenera la sesión | ADR-05, §30.1 |
| I-08 | Expiración a las 2 h «aunque la sesión siga abierta» frente a una revisión periódica | verificación en **cada petición** (middleware) y no con el scheduler | ADR-05 |
| I-09 | `trustProxies('*')` + nginx que **añade** `X-Forwarded-For` (P-4) | red de confianza explícita + nginx que sobrescribe | ADR-22 |
| I-10 | `documento_version` sin hash, MIME ni tamaño: no se podrían validar recuperaciones | MT-08 añade esas columnas | ADR-16 |
| I-11 | La v1.0 decía «0 marcas» y hoy existe la marca v1 (aplicada por el responsable) | línea base actualizada; B2–B7 incluidos | anomalías §3 |
| I-12 | (preflight) MT-04 en la F1 declaraba una FK compuesta hacia `roles(organizacion_id, id)`, pero esa columna llega con MT-03 en la F2: la primera migración de la F1 fallaría (ERROR 3734) | **P-8:** FK simple en la F1 y MT-03B en la F2 | ADR-24, §11.1, §19 |
| I-13 | (preflight) MT-05 (invitaciones, F1) tenía el mismo problema | invitaciones a la F2, creadas tras MT-03 con FK compuesta | ADR-24, §11.2 |
| I-14 | (preflight) el diseño no fijaba la acción referencial de `accesos_soporte` hacia `usuarios`; con `SET NULL`, MySQL rechaza el `CHECK` de autoaprobación (ERROR 3823) | **P-9:** `RESTRICT`; procedimiento de baja sin borrado físico | ADR-25, §30.1 |
| I-15 | (preflight) `accesos_soporte` aparecía en MT-05 (F1), MT-12 (F2) y F9b | una sola migración, MT-13 en la F9b; MT-12 queda para la 2FA | §19 |
| I-16 | (preflight) MT-08 (F4) añade `activity_log.acceso_soporte_id`, pero la tabla destino se crea en la F9b | la columna se crea sin FK en MT-08; MT-13 añade la FK `RESTRICT` | §19 |
| I-17 | (preflight) «61 tablas»: el conteo real es 63 (no hay tablas nuevas; fue un error de conteo) | corregido en todos los documentos | [línea base](linea-base-uptex.md) §3 |
| I-18 | (F2) Un administrador de B podía cambiar el correo o la contraseña de una identidad que también es miembro de A (escalamiento entre organizaciones) | la identidad solo se edita si la cuenta no pertenece a otras organizaciones | ADR-26 |
| I-19 | (F2) «Usar un código de recuperación obliga a regenerarlos» no se aplicaba | la sesión queda restringida al perfil hasta regenerar los códigos | ADR-21, [resultados F2](resultados-fase-2.md) §8 |

## 41. Trazabilidad requisito → ADR → fase → pruebas → criterio

| Requisito | ADR | Fase | Pruebas | Criterio de aceptación (§35) |
|-----------|-----|------|---------|-------------------------------|
| Aislamiento de datos | 01, 07, 08 | F3–F5 | ACT, RIE, INC, AUD, CTL, DOC, UNI, API-01, INT | 1–5 |
| Membresías y varias organizaciones | 02, 06 | F1 (MULTI y MEM-01/03/05 en la F2) | ACC, CTX, MEM-02, MEM-04, MEM-06, MEM-07; F2: MEM-01, MEM-03, MEM-05, MEM-08, MULTI | 1 |
| P-8 Relación membresía–rol en dos etapas | 24 | F1 (FK simple, MT-04) → F2 (MT-03, MT-03B) | MEM-06, MEM-07 (F1); MEM-03, MEM-08 (F2) | 13 |
| Roles por org | 03 | F2 | ROL, R-03 | 1 |
| Operador separado | 04 | F2, F9 | PLT, ROL-04, SUSG-02 | 1 |
| P-1 Suspensión | 15 | F2 | SUSM, SUSG | 7 |
| P-2 Archivos faltantes | 16 | F0, F4, F6 | ANO, EVI, R-02 | 4, 8 |
| P-3 y P-6 Soporte | 05 | F9 (depende de F2, F5, F7) | SOP | 9 |
| P-9 Integridad de `accesos_soporte` y baja de usuarios | 25 | F9b (MT-13); regla `RESTRICT` desde la F1 en membresías | SOP-12, SOP-13, SOP-14 | 14 |
| P-10 APK fuera de prioridades | 20 | todas | R-04 (solo web y PWA) | — |
| P-4 IP y proxies | 19, 22 | F7 | IP, PRX | 10 |
| P-5 Un dominio | 17, 23 | F1, F9 | ACC-01 (marca), revisión | 11 |
| P-7 2FA | 21 | F2 | 2FA, R2FA | 12 |
| Archivos privados | 10 | F6 | ARC, EVI | 1 |
| Procesos asíncronos y caché | 11 | F7 | JOB, CAC, NOT | 1 |
| IA | 12 | F8 | IA | 1 |

## 42. Criterios para autorizar el inicio de la Fase 1

La lista verificable (IF-01…IF-11) está en el [plan de implementación](plan-implementacion-multiempresa.md#criterios-para-autorizar-el-inicio-de-la-fase-1). La F1 **no comienza** hasta cumplirlos todos.
