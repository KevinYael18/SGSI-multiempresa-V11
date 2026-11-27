# Registro de decisiones arquitectónicas (ADR) — Plataforma multiempresa

> Complemento de [diseno-arquitectonico-multiempresa.md](diseno-arquitectonico-multiempresa.md). Fecha: 2026-11-25.
> **Estados:** *Propuesta* · *Aceptada* · *Reemplazada*. **Revisión 1.1 (2026-11-25):** el responsable del proyecto **aprobó el enfoque** y resolvió P-1…P-7. Todas las decisiones pasan a **Aceptada (diseño)**: aprobadas, **todavía no implementadas**.
> **Revisión 1.2 (2026-11-26):** decisiones del preflight de la F1 ([preflight-fase-1.md](preflight-fase-1.md)): **P-8** (ADR-24, opción A de IF-07), **P-9** (ADR-25, `RESTRICT` en `accesos_soporte`) y **P-10** (APK fuera de prioridades, en ADR-20). Se actualizan las consecuencias de ADR-02, ADR-03, ADR-05 y ADR-07. Total: ADR-01…25, todas *Aceptada (diseño)*.
> Las decisiones iniciales del responsable del proyecto se formalizan aquí. Cuando una decisión **choca** con la arquitectura real, se documenta el conflicto y no se cambia en silencio (ver ADR-15 y ADR-16).

---

## ADR-01 · Base de datos compartida con aislamiento organizacional en capas
- **Contexto:** Laravel 12 + MySQL 8 en un solo contenedor. Hay catálogos globales (ISO, CVE), usuarios que pertenecerán a varias organizaciones, 63 tablas (conteo corregido el 2026-11-26), y ya existen `organizaciones`, `organizacion_marcas` y `organizacion_modulos` con `organizacion_id`.
- **Problema:** cómo separar los datos de varias organizaciones en la misma instalación.
- **Decisión:** **una base de datos compartida.** Cada tabla de datos organizacionales lleva `organizacion_id BIGINT UNSIGNED NOT NULL`. El aislamiento se garantiza con **cinco capas** (contexto en el servidor, trait de modelo *fail-closed*, restricciones de base de datos, autorización y verificación automática); no depende de una sola.
- **Alternativas:** (B) una base de datos por organización: aislamiento físico, pero migraciones N veces, conexión dinámica en peticiones, colas y scheduler, identidad central separada y un backup por tenant. (C) esquemas separados: en MySQL un esquema **es** una base de datos, así que hereda los costos de (B).
- **Consecuencias:** una sola migración, backups y CI sencillos, catálogos sin duplicar y usuarios multiorganización naturales. **A cambio**, el aislamiento depende del código y exige pruebas obligatorias. Restaurar una sola organización requiere exportar por `organizacion_id`.
- **Riesgos:** una consulta cruda o un `withoutGlobalScopes` olvidado. Se mitigan con las capas 3 (FK compuestas) y 5 (detector de consultas sin organización en la CI).
- **Condiciones de seguridad (obligatorias):** las 5 capas implementadas; ninguna tabla organizacional con `organizacion_id` *nullable* al terminar la fase 4; la matriz de aislamiento en verde en la CI.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-02 · Identidad global de usuario y membresías por organización
- **Contexto:** `usuarios` tiene `email` único, contraseña, 2FA y un único `rol_id`.
- **Problema:** una persona debe poder trabajar en varias organizaciones con roles distintos.
- **Decisión:** `usuarios` queda como **identidad global** (credenciales, 2FA, perfil). La pertenencia vive en la tabla nueva **`organizacion_membresias`** (`UNIQUE(organizacion_id, usuario_id)`), con su rol y su estado. `usuarios.rol_id` se conserva **solo como compatibilidad** durante la transición y deja de usarse para autorizar al terminar la fase 2.
- **Alternativas:** duplicar la cuenta por organización (contraseñas y 2FA duplicados, mala experiencia); tabla pivote sin estado (no permite invitación, suspensión ni revocación).
- **Consecuencias:** un usuario, N membresías y una organización activa por sesión. Las invitaciones no revelan si la cuenta ya existe.
- **Etapas (revisión 1.2, ADR-24):** la tabla de membresías se crea en la F1 con la FK de rol **simple**; durante la F1, `usuarios.rol_id` sigue autorizando y se sincroniza con la membresía de la org 1 en la misma transacción. Las invitaciones se crean en la F2.
- **Estado:** Aceptada (diseño) — 2026-11-25; etapas añadidas el 2026-11-26.

## ADR-03 · Roles pertenecientes a la organización y plantillas en código
- **Contexto:** `roles.nombre` es único global, la autorización compara **nombres** (`'Administrador'`, `'Consulta'`) y `Gate::before` concede todo al nombre «Administrador».
- **Decisión:** cada rol pertenece a una organización (`roles.organizacion_id NOT NULL`, `UNIQUE(organizacion_id, nombre)`). Los roles predeterminados son **plantillas definidas en código** que se copian al crear la organización, con `clave_sistema` estable (`administrador_organizacion`, `responsable_sgsi`, `auditor`, `director`, `responsable_activo`, `consulta`). Las reglas de negocio usan `clave_sistema`, nunca el nombre visible. `permisos` sigue siendo un catálogo global.
- **Alternativas:** roles globales con alcance (más simple, pero un cambio en un rol afectaría a todas las organizaciones); `organizacion_id` *nullable* para plantillas (en MySQL, `UNIQUE` admite varios `NULL`: se duplicarían plantillas).
- **Consecuencias:** cada organización personaliza sus roles sin afectar a otras. Los 6 roles de UPTex pasan a la organización 1 con su `clave_sistema`. **(Revisión 1.2)** Esto ocurre en la F2 (MT-03), que además crea `UNIQUE(organizacion_id, id)` en `roles`, requisito de MySQL para la FK compuesta de las membresías (MT-03B, ADR-24).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-04 · Operador de plataforma separado de toda organización
- **Decisión:** el administrador global es el **operador de plataforma**, un atributo de la identidad (tabla `operadores_plataforma`) y **no** un rol de organización. No tiene membresías por el hecho de ser operador. Requiere **2FA obligatoria** (ADR-21). Sus permisos (`plataforma.*`) se evalúan con un middleware y Gates propios; **nunca** pasan por `Gate::before` organizacional. El rol «Administrador» actual se convierte en **administrador de la organización** UPTex, no de la plataforma.
- **Consecuencias:** un administrador de organización no puede crear organizaciones ni ver otras; el operador no ve datos operativos (ADR-05).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-05 · Sin acceso automático del operador a datos operativos; acceso de soporte excepcional (P-3, P-6 aprobadas)
- **Decisión (del responsable del proyecto):** el operador **no** accede a activos, riesgos, incidentes, evidencias, documentos, conversaciones de IA ni registros internos. Se **implementa** (ya no es opcional) un acceso de soporte excepcional con estas reglas obligatorias:
  1. **Autorización explícita** de un administrador **con membresía activa y 2FA** en la organización afectada. **Nunca la otorga el propio solicitante**: si `aprobado_por = solicitado_por`, se rechaza aunque el operador también sea administrador de esa organización.
  2. **Una sola organización** por acceso.
  3. **Solo lectura**:
     - el middleware rechaza todo método distinto de GET/HEAD/OPTIONS;
     - las Policies niegan `create`, `update`, `delete` y las capacidades operativas;
     - lista de denegación explícita de GET con efectos: análisis y chat de IA, generación de QR con registro, marcar notificaciones;
     - **descargas de archivos y exportaciones**: denegadas salvo que la autorización marque `incluye_descargas` (decisión de diseño: siguen siendo lectura, pero sacan datos del sistema).
  4. Motivo obligatorio (≥ 20 caracteres) y alcance por módulo.
  5. Registro de quién solicita, quién aprueba, quién usa (el operador), y de la autorización, el inicio, la expiración, el fin y la revocación.
  6. **Duración máxima de 2 horas desde el inicio (P-6)**. Una autorización no usada caduca a las 24 h (parámetro de plataforma).
  7. **Revocación inmediata** por el administrador de la org o por el operador. **Expiración automática** verificada en **cada petición** por el middleware (no depende del scheduler): se corta aunque la sesión siga abierta. El scheduler solo cambia el estado a `expirado` y notifica.
  8. Sin acceso permanente: nunca se renueva; un nuevo acceso exige una nueva solicitud y aprobación.
  9. Cada acción queda en la bitácora de la organización (`ambito = soporte`, `acceso_soporte_id`) **y** en la de plataforma (metadatos, sin datos operativos).
  10. El contexto de soporte es **distinto** del contexto de membresía: entrar en soporte termina el contexto anterior, y al salir la sesión se regenera.
- **Alternativas:** suplantación libre (descartada: acceso oculto) o ningún soporte (descartada por la decisión P-3).
- **Consecuencias:** tabla `accesos_soporte` con estados (diseño §30.1), creada en la F9b por MT-13, con FK `RESTRICT` hacia `usuarios` (ADR-25); middleware `ContextoSoporte`; aviso permanente en la interfaz; notificación a los administradores de la org al iniciar y al terminar.
- **Riesgos:** un endpoint GET con efectos secundarios no listado. Se mitiga con la prueba SOP-08, que recorre todas las rutas de la API con el contexto de soporte.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-06 · Organización activa resuelta y validada en el servidor
- **Decisión:**
  - La organización activa se guarda en la **sesión del servidor** (`organizacion_activa_id`). El middleware `ResolverOrganizacionActiva` la valida en **cada petición**: membresía `activa`, organización operable y cuenta activa.
  - El cliente **solo** puede pedir un cambio (`POST /api/v1/contexto/organizacion`). Al cambiar se regenera la sesión.
  - La cabecera `X-Organizacion-Esperada` **no** fija el contexto: solo detecta un contexto cambiado en otra pestaña y devuelve `409 CONTEXTO_CAMBIADO` sin ejecutar nada.
- **Alternativas:** organización en la URL (`/org/{slug}/…`): rehace todas las rutas de la API y la SPA. Organización en una cabecera confiable: manipulable.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-07 · Trait de modelo *fail-closed* y FK compuestas donde MySQL lo permite
- **Decisión:**
  - Trait `PerteneceAOrganizacion`: *global scope* por organización, asignación en `creating`, bloqueo de cambios de `organizacion_id` en `updating`, y **excepción** si se consulta sin contexto (nunca «todo»).
  - En la base de datos: FK compuestas `(organizacion_id, x_id) → padre(organizacion_id, id)` en las relaciones `RESTRICT`/`CASCADE`.
  - En las relaciones `SET NULL` (MySQL no admite `SET NULL` sobre `organizacion_id NOT NULL`): FK simple + validación de servicio + comando de integridad.
  - **(Revisión 1.2)** Una FK compuesta solo puede crearse cuando el padre ya tiene `organizacion_id` y el índice `(organizacion_id, id)` (MySQL: ERROR 3734 y 1822, comprobados en el preflight). Mientras tanto se usa una FK simple que se convierte después (ADR-24).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-08 · Únicos por organización, analizados uno por uno
- **Decisión:** los únicos de datos organizacionales pasan a `(organizacion_id, …)` (lista en el diseño §19). Quedan globales los identificadores aleatorios (`uuid`), la identidad (`usuarios.email`), los catálogos de referencia (`permisos.clave`, `clausulas_iso.numero`, `controles_iso.codigo`, `cves.cve_id`) y los técnicos (`personal_access_tokens.token`, `push_suscripciones.endpoint_hash`).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-09 · Estado de cumplimiento ISO por organización
- **Contexto:** `controles_iso.estado_implementacion` mezcla el catálogo global con el estado de UPTex.
- **Decisión:** `controles_iso` queda como catálogo global de solo lectura. El estado pasa a `organizacion_controles(organizacion_id, control_id, estado_implementacion, justificacion, responsable_id, actualizado_por, timestamps)`, con `UNIQUE(organizacion_id, control_id)`. La columna antigua se conserva sin uso hasta validar.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-10 · Archivos privados por defecto con prefijo por organización
- **Decisión (del responsable del proyecto):**
  - Todo archivo organizacional va en el disco privado, bajo `orgs/{org_uuid}/…`.
  - La foto de perfil (identidad global) se mueve del disco *public* al privado, en `identidades/{usuario_uuid}/foto/…`, y se sirve por un endpoint autenticado.
  - La descarga valida la organización, la Policy **y el prefijo de la ruta**.
  - Los archivos existentes se **copian**, se verifican por SHA-256 y solo entonces se actualiza la ruta. Los originales se conservan hasta cerrar el periodo de rollback.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-11 · Contexto organizacional explícito en procesos asíncronos
- **Decisión:**
  - Todo job, notificación y evento de dominio **serializa `organizacion_id`**. Un *job middleware* restablece y limpia el contexto en `finally`.
  - El scheduler itera las organizaciones operables y abre un contexto por organización.
  - Las claves de caché llevan la organización (`CacheOrganizacion`).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-12 · IA aislada por selección de datos en el backend, no por el prompt
- **Decisión:** el asistente solo recibe datos obtenidos con modelos aislados y con los permisos de la membresía activa. Conversaciones, análisis, base de conocimiento (RAG), uso y cuota llevan `organizacion_id`. **Las instrucciones al modelo no son una barrera de seguridad**: la barrera es qué datos se recuperan antes de llamar al proveedor.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-13 · Catálogos globales de referencia y catálogos organizacionales
- **Decisión (del responsable del proyecto):**
  - **Globales de solo lectura** para administradores de organización: cláusulas y controles ISO, permisos, tipos y relaciones de amenazas y vulnerabilidades por tipo de activo, CVE y versiones de software.
  - **Mixtos** (`organizacion_id` *nullable*: null = global y no editable, valor = propio de la organización): `amenazas` y `vulnerabilidades`.
  - **Organizacionales:** matriz de riesgo, parámetros (`configuracion_sistema`), catálogo de software, unidades, edificios y ubicaciones.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-14 · Configuración, marca y módulos por organización
- **Decisión:** se reutilizan `organizacion_marcas` y `organizacion_modulos`, que ya están aisladas. `OrganizacionService::actual()` deja de devolver «la primera fila» y devuelve la organización del contexto. Los endpoints públicos de marca (sin sesión) muestran la **marca predeterminada de la plataforma** (ADR-23, inicializada con la de UPTex). Con sesión, la de la org activa. Sin dominios personalizados (ADR-17, P-5).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-15 · Suspensión de membresía frente a suspensión global de la cuenta (P-1 aprobada)
- **Contexto:** hoy `UsuarioController::suspender` (administrador) suspende la **cuenta global** (`usuarios.estado`); en multiempresa afectaría a todas las organizaciones de esa persona.
- **Decisión (aprobada):**
  - El **administrador de organización** suspende, reactiva o revoca solo **la membresía** en su organización (`organizacion_membresias.estado`). No toca `usuarios.estado`, ni otras membresías, ni las credenciales.
  - La **suspensión global** de la cuenta es exclusiva del **operador de plataforma**, con motivo y bitácora de plataforma (y aviso en la bitácora de cada org donde la persona es miembro, sin datos de las otras). Excepción técnica: el bloqueo temporal automático por intentos fallidos (existente) sigue siendo global, porque protege la identidad.
  - Cada membresía tiene estado y rol **independientes**.
  - El endpoint actual `PATCH /usuarios/{usuario}/suspender` pasa a operar sobre la membresía de la org activa (mismo contrato para la SPA). La suspensión global se mueve a `/plataforma/usuarios/{uuid}/suspender`.
- **Inconsistencia relacionada (I-03):** hoy un administrador de org puede **restablecer la 2FA** de otra persona (`PATCH /usuarios/{u}/2fa/restablecer`, Policy `update`), lo que afecta a una identidad global. Queda reemplazado por el procedimiento de ADR-21.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-16 · Archivos faltantes de UPTex: línea base de anomalías (P-2 aprobada con condiciones)
- **Contexto:** la BD referencia 8 archivos de dominio y solo existe 1. El criterio literal de «no continuar si faltan archivos» bloquearía la migración para siempre.
- **Decisión (aprobada con condiciones):** la línea base [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) registra:
  - **7 ausencias aceptadas** (A1–A7) con id, uuid, ruta, MIME, hash, autor, dueño y fecha;
  - **7 archivos presentes** (B1–B7) con su SHA-256;
  - **1 huérfano preexistente** (C1).

  Condiciones obligatorias:
  1. A1–A7 **no se consideran eliminados** por la migración; sus registros se conservan intactos.
  2. Evidencia documental de la anomalía: el documento citado, con la primera observación del 2026-11-21 en `docs/deployment/auditoria-estado-actual.md` §6.3.
  3. Los archivos presentes se verifican por SHA-256 antes y después de copiarlos.
  4. **Cualquier anomalía nueva detiene la migración**: ausencia adicional, hash diferente, desaparición de un archivo presente o huérfano nuevo no explicado.
  5. Nada se elimina, sobrescribe ni altera de forma irreversible: se copia, se verifica y los originales se conservan hasta cerrar el rollback.
- **Mejora derivada:** `documento_version` no guarda hash, MIME ni tamaño (A4–A6 no podrían validarse aunque se recuperaran). MT-08 los añade para el futuro.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-17 · Un solo dominio; identificación de la organización sin parámetros (P-5: sin dominios personalizados)
- **Decisión (aprobada):**
  - **Una aplicación y un dominio de despliegue.** No se implementan dominios ni subdominios por organización.
  - La organización se decide **después** de autenticar, por las membresías (selector si hay varias).
  - Las invitaciones identifican a la org por el **hash de su token**.
  - **Nunca** se identifica por `?org=` ni `?slug=`.
- **Compatibilidad futura (no bloquear):** la resolución de la marca pública pasa por un único punto (`ResolverMarcaPublica`), que hoy devuelve la marca predeterminada de la plataforma (ADR-23) y mañana podría consultar una tabla de dominios verificados sin cambiar a quienes lo usan. No se crea esa tabla ahora.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-18 · Límites preparados, sin modelo comercial
- **Decisión:** servicio `LimitesOrganizacion` con puntos de control (alta de membresía, subida de archivo, consumo de IA, exportaciones) y valores en `organizaciones.limites` (JSON validado con claves fijas). Sin límite definido = ilimitado (comportamiento actual). Se agrega `tamano_bytes` a los archivos para poder contabilizar el almacenamiento.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-19 · Bitácora multiempresa con IP de origen (P-4 aprobada)
- **Decisión:** `activity_log` suma:
  - `organizacion_id` *nullable* (null = plataforma);
  - `ambito` (`organizacion`, `plataforma`, `soporte`);
  - `origen` (`web`, `api`, `job`, `consola`, `scheduler`);
  - `acceso_soporte_id` *nullable*;
  - `contexto` (JSON acotado: ruta lógica, método, uuid de la petición).

  Ya existen el usuario, la acción, la fecha y el recurso afectado (`entidad`, `entidad_id`). **IP de origen (P-4):**
  - Se guarda en una tabla **separada** `activity_log_red(activity_log_id PK/FK, ip VARBINARY(16), created_at)`.
  - Motivo: `activity_log` es **inmutable** (`ActivityLog::booted()`), y la retención de la IP exige poder borrarla sin alterar el registro de auditoría (inconsistencia I-01, resuelta así).
  - La IP se obtiene con `Request::ip()` **solo** tras la configuración de proxies de confianza de ADR-22. En jobs, consola y scheduler queda `NULL`.
  - No se guarda el *user agent* completo.
- **Privacidad y retención:**
  - La IP es un dato personal (LFPDPPP en México).
  - Finalidad: seguridad y auditoría del SGSI (ISO 27001 A.8.15), mencionada en el aviso de privacidad de la organización.
  - Retención: **12 meses** (propuesta, pendiente PD-01). Después, un comando programado borra las filas de `activity_log_red` sin tocar `activity_log`.
  - Acceso: los administradores de la org ven las IP de su ámbito. El operador ve las IP solo de eventos de plataforma. Las exportaciones de bitácora incluyen la IP solo con el permiso `bitacora.exportar_red`.
- **Visibilidad:** el administrador de organización solo ve su ámbito. El operador ve la bitácora de plataforma, que no contiene datos operativos.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-20 · Restricciones del proceso (del responsable del proyecto)
- **Decisión:**
  - UPTex es la organización 1 y no se borra ningún dato existente.
  - No se crea una segunda organización real hasta cerrar las fases fundamentales.
  - Sin cambios destructivos, despliegues, commits ni pushes sin autorización.
  - Sin dependencias nuevas sin justificación previa: el diseño **no requiere** paquetes externos de *tenancy*, se hace con Laravel nativo.
  - **P-10 (2026-11-26):** la **APK** queda fuera de las prioridades. No se firma, mantiene, reconstruye, distribuye ni prueba. No se modifican archivos de Android, firma ni distribución móvil, salvo una dependencia directa e indispensable de la web multiempresa, que se informa antes. Las validaciones manuales se hacen en **web y PWA**.
- **Estado:** Aceptada como restricción del proyecto (P-10 añadida el 2026-11-26).

## ADR-21 · 2FA obligatoria para operadores y administradores de organización (P-7 aprobada)
- **Contexto:** la 2FA TOTP ya existe (`DosFactoresService`, códigos de recuperación de un solo uso). Hoy **0 de 9** usuarios de UPTex la tienen activa, entre ellos los 4 con rol Administrador (uno suspendido).
- **Decisión:**
  1. **Obligatoria** para (a) todo operador de plataforma y (b) toda membresía cuyo rol tenga `clave_sistema = administrador_organizacion`.
  2. **Aplicación sin bloqueo** (inconsistencia I-06): quien tiene la obligación y no tiene 2FA confirmada entra en un **contexto restringido de enrolamiento**. Solo puede llegar a `/perfil/2fa*`, `/logout` y `/auth/me`; el resto responde `403 DOS_FACTORES_REQUERIDO`. Así ningún administrador de UPTex queda bloqueado al activarse la regla. El operador no puede usar `/plataforma/*` sin 2FA.
  3. Asignar el rol de administrador a alguien **sin** 2FA es posible, pero su membresía queda en enrolamiento hasta confirmarla.
  4. **Preparado para extenderse a todos:** `organizaciones.politica_2fa` (`administradores` por defecto; `todos` en el futuro) y una política de plataforma (`administradores`). La regla se evalúa en el middleware `ExigirDosFactores` según el rol de la membresía activa y la política.
  5. **Recuperación segura y auditable** (sin mecanismos inseguros):
     - **Vía 1 (autoservicio):** códigos de recuperación de un solo uso (existentes, guardados como hash). Usar uno queda en la bitácora y obliga a generar códigos nuevos.
     - **Vía 2 (asistida):** solicitud `solicitudes_recuperacion_2fa`. La verifica **solo un operador de plataforma**: es una identidad global, nunca la verifica un administrador de org. Pasos:
       1. verificación de identidad por un **segundo canal** registrado (correo de la cuenta con un enlace de un solo uso, más una confirmación por un administrador de alguna organización de la persona, que **atestigua** sin poder ejecutar);
       2. **espera obligatoria de 24 h**, con aviso por correo a la cuenta y posibilidad de cancelarla;
       3. ejecución por el operador, que solo desactiva la 2FA y obliga a enrolarse en el siguiente login.
     - Todo queda en la bitácora de plataforma.
     - **Prohibido:** preguntas de seguridad, envío del secreto o de códigos por correo, restablecimiento inmediato, y que un administrador de org restablezca la 2FA de otra persona (reemplaza el endpoint actual, I-03).
- **Consecuencias:** tabla `solicitudes_recuperacion_2fa`; columna `organizaciones.politica_2fa`; middleware `ExigirDosFactores`; el operador de plataforma necesita 2FA **antes** de existir como operador (el comando `sgsi:crear-operador` exige una cuenta con 2FA confirmada).
- **Riesgos:** si el **único** operador pierde su 2FA y sus códigos, no hay quién ejecute la vía 2. Mitigación: al menos **dos** operadores, o un procedimiento de consola documentado (`sgsi:recuperar-2fa-operador`) que exige acceso al servidor y deja registro. **PD-02 resuelta el 2026-11-26: ambas** (mínimo 2 operadores, con aviso de `sgsi:crear-operador`, y el comando de consola como último recurso). Implementado en la F2.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-22 · Proxies de confianza explícitos para obtener la IP real
- **Contexto (verificado):** el Dockerfile inyecta `$middleware->trustProxies(at: '*')`, y nginx envía `X-Forwarded-For $proxy_add_x_forwarded_for`, que **añade** la IP del cliente a lo que este mande. Hoy es correcto solo por topología: el contenedor `app` no publica puertos y solo nginx lo alcanza, y Laravel toma la IP más a la derecha. Pero un proxy adicional delante (balanceador de Azure, CDN) o un cambio de red lo volvería manipulable.
- **Decisión:**
  1. Laravel confía **solo** en la red interna de Docker donde vive nginx (`TRUSTED_PROXIES` = CIDR de `sgsi_network`, fijado con `ipam` en Compose) en lugar de `'*'`, con las cabeceras `X-Forwarded-For`, `X-Forwarded-Proto` y `X-Forwarded-Host`.
  2. nginx, como **primer** proxy, **sobrescribe** `X-Forwarded-For $remote_addr` en lugar de añadir. Así un cliente no puede inyectar IP en la cadena.
  3. Si en el futuro hay un proxy delante de nginx (Azure Front Door o Application Gateway), se configura en nginx `set_real_ip_from <rangos publicados del proveedor>` + `real_ip_header X-Forwarded-For` y se documenta en el despliegue.
  4. Prueba automática de no suplantación (PRX-01…04).
- **Consecuencias:** cambios de **configuración** (Dockerfile, `docker-compose.yml`, plantilla nginx) en la fase 7, con autorización en ese momento. **No** se tocan ahora.
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-23 · Marca predeterminada de la plataforma (consecuencia de P-5)
- **Inconsistencia (I-04):** con un solo dominio, el login es neutral (ADR-17). Mostrar una «marca de plataforma» genérica cambiaría el aspecto actual del login de UPTex.
- **Decisión:** la marca pública (login, recuperación, invitaciones sin token válido) es la **marca predeterminada de la plataforma**, que configura el operador. En la instalación actual se inicializa **con la identidad de UPTex**, así que el login no cambia. Tras autenticar, cada usuario ve la marca de su org activa. Si en el futuro la marca predeterminada fuera neutral, los usuarios de UPTex verían su marca solo después del login (aceptable y documentado).
- **Estado:** Aceptada (diseño) — 2026-11-25.

## ADR-24 · Relación membresía–rol en dos etapas (P-8: opción A de IF-07)
- **Contexto:** el diseño 1.1 definía `organizacion_membresias.rol_id` (y `organizacion_invitaciones.rol_id`) como FK compuesta `(organizacion_id, rol_id) → roles(organizacion_id, id)`, y las colocaba en la F1. Pero `roles.organizacion_id` y su índice llegan con MT-03, en la F2. El preflight comprobó en MySQL 8.0.46 que esa FK falla sin la columna (ERROR 3734) y sin el índice (ERROR 1822).
- **Decisión (del responsable del proyecto, 2026-11-26):**
  - **F1 (MT-04):** `rol_id` es una FK **simple** `roles(id)` RESTRICT, `NOT NULL`. La F1 **no modifica** `roles` ni la autorización: `usuarios.rol_id` sigue autorizando y se sincroniza con la membresía de la org 1 en la misma transacción.
  - **F2:** MT-03 da organización a los roles (`organizacion_id`, `clave_sistema`, `UNIQUE(organizacion_id, id)`, `UNIQUE(organizacion_id, nombre)`). MT-03B verifica que hay 0 membresías con un rol de otra organización y **convierte** la FK simple en compuesta.
  - Las **invitaciones** (MT-05) pasan a la **F2** y se crean después de MT-03, directamente con la FK compuesta. La F1 no tiene flujo de invitación.
- **Alternativas:** opción B, mover MT-03 a la F1 (descartada: adelanta a la F1 cambios de roles y del único global `roles(nombre)` que afectan a `RolController`, y mezcla el contexto con la autorización); mantener la FK compuesta en la F1 (imposible en MySQL).
- **Consecuencias:**
  - Durante la F1 la BD no garantiza que el rol sea de la misma organización. Riesgo aceptado: hay una sola organización real, no se crea otra hasta la F10 (ADR-20) y la F1 no asigna roles entre organizaciones.
  - Pruebas: MEM-06 y MEM-07 en la F1; MEM-03 y MEM-08 en la F2.
  - Criterio de bloqueo nuevo: la desincronización entre `usuarios.rol_id` y la membresía.
- **Riesgos:** desincronización de roles durante la F1, mitigada por la escritura en la misma transacción y por el invariante verificado al cerrar la F1 y antes de MT-03B.
- **Estado:** Aceptada (diseño) — 2026-11-26.

## ADR-25 · Integridad referencial de `accesos_soporte` y baja de usuarios (P-9)
- **Contexto:** `accesos_soporte` registra quién solicita, aprueba y revoca un acceso excepcional, y debe impedir la autoaprobación. MySQL 8 rechaza un `CHECK` sobre una columna con acción referencial `SET NULL` o `CASCADE` (ERROR 3823, comprobado). Con `RESTRICT`, el `CHECK` se crea y rechaza la autoaprobación (ERROR 3819).
- **Decisión (del responsable del proyecto, 2026-11-26):**
  - `solicitado_por`, `aprobado_por` y `revocado_por` → `usuarios(id)` **RESTRICT**; `organizacion_id` → `organizaciones` RESTRICT.
  - `CHECK (aprobado_por IS NULL OR aprobado_por <> solicitado_por)` además de la validación de servicio.
  - **Ningún `SET NULL`**: contradiría el `CHECK` y borraría la evidencia de quién autorizó.
  - El mismo criterio (`RESTRICT`) se aplica a las demás tablas nuevas que referencian a una persona con efectos de seguridad: membresías (`usuario_id`, `*_por`), invitaciones (`creada_por`), `operadores_plataforma` y `solicitudes_recuperacion_2fa`.
  - Las identidades **no se borran físicamente** desde la aplicación (hoy no existe un endpoint de borrado; el modelo usa borrado lógico). La baja se hace por revocación de membresía, retiro del operador o suspensión global. Los accesos vigentes del afectado se revocan (*fail-closed*). La supresión de datos personales se hará por **seudonimización** (PD-06).
  - Procedimiento completo en el diseño §30.1.1.
- **Alternativas:** `SET NULL` (descartada: incompatible con el `CHECK` y con la evidencia); `CASCADE` (descartada: borraría registros de auditoría); sin FK (descartada: permitiría referencias colgantes).
- **Consecuencias:** un borrado físico manual de una identidad referenciada falla (ERROR 1451), que es el comportamiento deseado. Pruebas SOP-12, SOP-13 y SOP-14. Criterio de aceptación 14 del diseño.
- **Estado:** Aceptada (diseño) — 2026-11-26.

## ADR-26 · La identidad global solo la edita una organización si la cuenta no pertenece a otras (F2)
- **Contexto:** con identidades globales (ADR-02), el administrador de B podía cambiar el correo o la contraseña de una persona que también es miembro de A. Con eso tomaba el control de su acceso a A: un escalamiento entre organizaciones que el diseño no detallaba (se detectó al implementar la F2).
- **Decisión:** en `PUT /usuarios/{u}`, el administrador de la organización activa siempre puede cambiar el **rol de la membresía** en su organización. Los datos de la **identidad** (nombre, correo y contraseña) solo los cambia si la cuenta **no** tiene membresías no revocadas en otras organizaciones; si las tiene, responde 422 y la persona los cambia desde «Mi perfil». La suspensión global sigue siendo exclusiva del operador (ADR-15).
- **Alternativas:** permitir la edición y avisar (descartada: el ataque ya habría ocurrido); que solo el operador edite identidades (descartada por ahora: exige el panel de la F9a).
- **Consecuencias:** prueba «el administrador de B no puede cambiar el correo ni la contraseña de quien también es miembro de A».
- **Estado:** Aceptada (implementación F2) — 2026-11-27.
