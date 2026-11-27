# Resultados de la Fase 2 multiempresa — Roles, permisos, operador y 2FA

> **Fecha:** 2026-11-27 · **Rama:** `feature/multiempresa-f2` (local, **sin upstream y sin push**), derivada de `feature/multiempresa-f1` en `720a292` (cierre de la F1).
> **Autorización:** implementación local de la F2, concedida por el responsable del proyecto. **No** incluye despliegue, cambios en el entorno activo, F3 ni fases posteriores.
> **Decisión previa resuelta:** **PD-02**, por el responsable el 2026-11-26: se exige un **mínimo de 2 operadores** y se añade además el **comando de consola auditado** como último recurso.
> **Referencias:** [plan](plan-implementacion-multiempresa.md) F2 · [diseño](diseno-arquitectonico-multiempresa.md) §11, §12, §30 · ADR-02, 03, 04, 15, 21, 24, 25 y 26 · [resultados de la F1](resultados-fase-1.md).

## 1. Resumen ejecutivo

La F2 está **implementada y verificada en local**. La autorización ya depende de la **membresía activa**, y no del rol global.

- **Roles:** pertenecen a cada organización e identifican las plantillas por `clave_sistema`.
- **Membresía → rol:** la base de datos garantiza con una FK compuesta que el rol de una membresía es de su misma organización.
- **Gestión de personas:** el administrador gestiona personas y roles **solo** de su organización, y suspende, reactiva o revoca **membresías** (P-1).
- **Operador de plataforma:** existe separado de las organizaciones y es el único que suspende cuentas globales.
- **2FA (P-7):** es obligatoria para administradores, con un contexto de enrolamiento que no bloquea la cuenta, y tiene recuperación asistida. Se retiró el restablecimiento de 2FA por un administrador (I-03).
- **Invitaciones (MT-05):** funcionan y no revelan si una cuenta existe.

| Verificación | Resultado |
|--------------|-----------|
| Pest (aislado, imagen de `da7e424`) | **451 pasaron, 5 omitidas, 0 fallas**. Antes de la F2: 394 + 5 |
| Pruebas nuevas de la F2 | 58: MultiempresaF2Test (33), MultiempresaF2DosFactoresTest (15) y MultiempresaF2InvitacionesTest (10) |
| Vitest | **15 archivos, 139 pasaron, 0 fallas** (2 nuevas) · `vite build` correcto |
| Pint en los archivos nuevos | 29 de 29 correctos |
| Comparaciones por nombre de rol en `app/` | **0** (antes 14) |
| Migraciones sobre una **copia real de UPTex** (estado F1) | 5 aplicadas. Los 6 roles quedan en la org 1 con su clave; `role_permission` igual (80 filas, mismo CHECKSUM); 0 membresías con rol de otra org; FK compuesta y 2 CHECK creados |
| **Rollback** sobre la copia | las 5 se revierten; el esquema vuelve **exactamente** a la huella de la F1 (`4e371da0…`) y los datos quedan idénticos en todas las tablas; la segunda ejecución es idempotente |
| Regresión con los 9 usuarios reales × 12 rutas (copia) | **sin cambios** para los 5 no administradores y para el suspendido; los **3 administradores activos** pasan a **enrolamiento** (P-7, esperado) y, al confirmar la 2FA, recuperan **todas** sus capacidades (2FA-03) |
| Entorno activo | **sin cambios** (§13) |

## 2. Rama y commits (locales)

| Commit | Contenido |
|--------|-----------|
| `8430ed4` | Esquema: MT-02, MT-03, MT-03B, MT-05 y MT-12; `PlantillasRoles`; `Rol` con organización |
| `3a3fca7` | Autorización por membresía, P-1 (membresías), operador de plataforma y comandos |
| `409f821` | P-7: 2FA obligatoria y recuperación asistida; retiro del restablecimiento (I-03) |
| `b4c1d0d` | Invitaciones (MT-05) |
| `da7e424` | SPA: roles por clave, membresías, enrolamiento, recuperación e invitaciones |
| (este) | Documentación de la F2 |

## 3. Arquitectura anterior y nueva

| Aspecto | Antes (F1) | Después (F2) |
|---------|------------|--------------|
| Fuente de la autorización | `usuarios.rol_id` (rol global) | rol de la **membresía activa** (`ContextoOrganizacion`) |
| Roles | globales, `UNIQUE(nombre)` | de cada organización: `organizacion_id` + `clave_sistema`, `UNIQUE(org, nombre)`, `UNIQUE(org, clave)` y `UNIQUE(org, id)` |
| Membresía → rol | FK simple | **FK compuesta** `(organizacion_id, rol_id) → roles(organizacion_id, id)` |
| Administrador | nombre «Administrador» en `Gate::before` | `clave_sistema = administrador_organizacion` de la org activa; **nunca** `plataforma.*` |
| Suspensión por el admin | cuenta global | **membresía** en su organización |
| Suspensión global | administrador | **solo el operador de plataforma**, con 2FA |
| 2FA | opcional; un admin podía quitarla a otro | obligatoria para admins (y operadores) con enrolamiento; recuperación asistida |
| `usuarios.rol_id` | fuente de verdad | **espejo heredado** de la membresía en la org principal (solo para rollback) |

## 4. Migraciones (creadas y ensayadas; **no** ejecutadas en la BD activa)

| Migración | Efecto | Reversión |
|-----------|--------|-----------|
| `2026_11_26_000003_create_operadores_plataforma_table` (MT-02) | tabla nueva; `usuario_id` único, RESTRICT | se elimina la tabla |
| `2026_11_26_000004_add_organizacion_to_roles_table` (MT-03) | `organizacion_id` (backfill a la única organización; aborta si hay ≠ 1) y `clave_sistema` por plantilla; NOT NULL + FK; únicos por organización en lugar de `UNIQUE(nombre)` | vuelve `UNIQUE(nombre)` (se niega si hay nombres repetidos entre organizaciones) |
| `2026_11_26_000005_composite_rol_fk_on_organizacion_membresias` (MT-03B) | verificación previa (0 roles de otra org) y FK compuesta | vuelve la FK simple (y retira el índice que MySQL creó: corrección hecha durante el ensayo) |
| `2026_11_26_000006_create_organizacion_invitaciones_table` (MT-05) | tabla nueva con FK compuesta al rol | se elimina la tabla |
| `2026_11_26_000007_add_politica_2fa_and_solicitudes_recuperacion_2fa` (MT-12) | `organizaciones.politica_2fa` (`administradores`) y `solicitudes_recuperacion_2fa`, con CHECK de que quien atestigua o ejecuta no es el solicitante | se eliminan la tabla y la columna |

**Ensayo:** volcado de solo lectura del estado actual en `~/Respaldos/SGSI-UPTex/f2-ensayo-20261126T052407Z/`, restaurado en un MySQL desechable con red `--internal`. El primer rollback no fue exacto por un índice residual; se corrigió `down()` de MT-03B y el ensayo se repitió con éxito.

## 5. Roles y permisos

- **`PlantillasRoles`:** las 6 plantillas, cada una con su `clave_sistema` estable y sus permisos (los mismos que asignaba el seeder).
- **`InstaladorRolesOrganizacion`:** copia las plantillas a una organización. Es idempotente; lo usan las pruebas y lo usará el alta de organizaciones (F9a).
- **`Rol`:** el servidor fija `organizacion_id` y `clave_sistema`, que son inmutables. Un rol personalizado no puede usar el nombre de una plantilla.
- **`RolController`:** solo trabaja con los roles de la organización activa. Un rol de otra organización responde **404**, aunque quien lo pida sea administrador. No se gestionan por permisos el rol de administrador ni los roles de sistema.
- **`Usuario::tienePermiso()`:** consulta los permisos del rol de la membresía activa, memorizados por instancia de membresía. Un cambio de permisos surte efecto en la siguiente petición. Sin contexto devuelve **false** (*fail-closed*).
- **14 comparaciones por nombre** sustituidas por clave en: `Activo::visiblePara`, `ActivoPolicy`, `CatalogoController`, `DashboardController`, `DashboardService`, `GestionCuentasService`, `InventarioService`, `AIAccessControl` (2), `SGSIIntelligenceService`, `UsuarioPolicy`, `RolController`, `RiesgoCriticoDetectado` y `CrearAdministradorCommand`. `NuevaVersionCreada` pasa a usar los permisos de la membresía.

## 6. Membresías y personas (P-1)

- **`MembresiaService`**, punto único de cambio:
  - alta, cambio de rol (solo con un rol de la misma organización), suspensión, reactivación y revocación;
  - nunca deja una organización sin administrador activo (MEM-05) y nadie puede suspender ni revocar su propia membresía;
  - escribe el espejo `usuarios.rol_id` en la misma transacción;
  - el estado de la membresía es **independiente** de la cuenta global.
- **`UsuarioController`:**
  - lista solo a los miembros de la organización activa; una persona ajena responde 404;
  - `PATCH /usuarios/{u}/suspender` actúa sobre la **membresía**, y se añade `PATCH /usuarios/{u}/revocar`;
  - **la identidad global (nombre, correo y contraseña) no se puede editar si la cuenta pertenece a otras organizaciones** (ADR-26).
- **Requests:** `rol_id` debe existir **en la organización activa**; si no, 422.
- **Transición de la fuente de verdad:**
  - se retiró la sincronización usuario → membresía de la F1;
  - el espejo deja de usarse cuando se elimine la columna `usuarios.rol_id` tras la F10, con autorización;
  - una prueba (espejo heredado) detecta discrepancias.

## 7. Operador de plataforma (ADR-04, PD-02)

- `operadores_plataforma` y `Usuario::esOperadorPlataforma()`. No tiene membresías por ser operador ni ningún permiso organizacional.
- `EsOperadorPlataforma`: rutas `/api/v1/plataforma/*` solo para operadores activos **con 2FA** (si no, 403 `DOS_FACTORES_REQUERIDO`). No pasa por `Gate::before`.
- Endpoints de la F2: suspensión y reactivación **global** de cuentas; listado y ejecución de recuperaciones de 2FA.
- `sgsi:crear-operador {email}`: exige una cuenta activa con 2FA confirmada y **avisa si hay menos de 2 operadores** (PD-02).
- `sgsi:recuperar-2fa-operador {email} --motivo=… [--force]`: último recurso de PD-02. Solo para operadores, desde la consola del servidor, con motivo de al menos 20 caracteres y confirmación. Queda en la bitácora.

## 8. 2FA obligatoria y recuperación (P-7, ADR-21)

- **`ExigirDosFactores`** (después de `ResolverOrganizacionActiva`): si la membresía activa es de administrador, o la organización tiene `politica_2fa = todos`, y la persona no tiene 2FA, entra en **enrolamiento**. Solo puede usar `/perfil`, `/perfil/2fa*` y `/organizacion/contexto` (además de `/me` y `/logout`); el resto responde 403 `DOS_FACTORES_REQUERIDO`. La cuenta **no** se bloquea.
- Quien está obligado no puede desactivar su 2FA. El login y `/me` informan `dos_factores_requerido`.
- **R2FA-01:** entrar con un código de recuperación restringe la sesión hasta regenerar los códigos.
- **Recuperación asistida** (`RecuperacionDosFactoresService`):
  1. solicitud con correo y contraseña, con respuesta idéntica en todos los casos;
  2. enlace de confirmación de un solo uso (token de 32 bytes; en la BD se guarda su SHA-256);
  3. **atestación** por un administrador de una organización de la persona;
  4. **24 h** de espera desde la confirmación, con aviso y enlace para cancelar;
  5. **ejecución por un operador**.

  Nadie atestigua ni ejecuta su propia solicitud (servicio + CHECK). Cada paso queda en la bitácora: solicitada, confirmada, aviso enviado, atestada y ejecutada.
- **Retirado:** `PATCH /usuarios/{u}/2fa/restablecer` (I-03).

## 9. Invitaciones (MT-05)

- **Crear:** administrador o permiso `usuarios.crear`; el rol de administrador solo lo otorga un administrador. El rol debe ser de la organización activa. La respuesta es **idéntica** exista o no la cuenta y sea o no miembro (MEM-01).
- **Token:** 40 bytes, solo por correo (SHA-256 en la BD), válido 7 días. Hay una sola invitación vigente por correo y organización, y se puede revocar. El token va siempre en el cuerpo de la petición.
- **Aceptar:** con la sesión de la **misma** cuenta, o creando la cuenta si el correo no tiene una. Una membresía revocada se **reactiva en la misma fila**.

## 10. Frontend

- `esAdministrador` por `rol_clave`; nuevo `dosFactoresRequerido`.
- **Usuarios:**
  - el estado mostrado es el de la membresía («Activo», «Suspendido aquí», «Revocado» o «Cuenta suspendida»);
  - suspender y revocar actúan en esta organización;
  - se añaden «Invitar persona» y la validación de identidad para recuperaciones de 2FA;
  - se retira «Quitar 2FA»;
  - el rol de edición se toma por `rol_id`.
- **Enrolamiento:** `DOS_FACTORES_REQUERIDO` y `dos_factores_requerido` llevan a «Mi perfil» → Verificación en dos pasos.
- **Páginas públicas nuevas:** `/recuperar-2fa`, `/recuperar-2fa/confirmar`, `/recuperar-2fa/cancelar` e `/invitacion`. En el login, enlace «¿Perdiste también tus códigos?».
- Se conservan el diseño, la identidad visual, el modo oscuro y la navegación. **Sin cambios** en PWA, manifest ni Android.

## 11. Pruebas y regresiones

- **Matriz de la F2 cubierta:** ROL-01…04, MEM-01, MEM-03, MEM-04 (con endpoint), MEM-05, MEM-08, R-03, PLT-02, SUSM-01…04, SUSG-01…03, MULTI-01…03, 2FA-01…05, R2FA-01…05, más pruebas de seguridad propias:
  - roles, personas e invitaciones de otra organización → 404;
  - rol de otra organización → 422;
  - identidad no editable si pertenece a varias organizaciones;
  - escalamiento a administrador sin serlo → 403;
  - *fail-closed* sin contexto;
  - espejo heredado;
  - permisos efectivos en la siguiente petición;
  - comandos de operador;
  - CHECK de autoatestación.
- **2FA-06** (aprobar un acceso de soporte sin 2FA) corresponde a la **F9b**, donde se crea `accesos_soporte`.
- **Pruebas existentes adaptadas** (justificadas por el diseño aprobado; ninguna para debilitar un criterio):

  | Prueba | Cambio | Motivo |
  |--------|--------|--------|
  | `SuspensionCuentaTest` (5 casos) | el actor de la suspensión global pasa a ser un operador con 2FA (`/plataforma/usuarios/...`); «el admin no puede suspender su propia cuenta» → «no se puede suspender al único administrador activo» | P-1 / ADR-15 |
  | `DosFactoresTest` | 3 casos de «restablecimiento por administrador» sustituidos por 2 que verifican que la ruta está **retirada** y la 2FA intacta; el admin del fixture parte sin 2FA | I-03 / R2FA-04 |
  | `MultiempresaF1Test` | roles de la organización de cada membresía (FK compuesta); ana sin 2FA para el login de un paso; MEM-07 «revocada» comprueba que la cuenta ya no modifica la membresía | ADR-24, P-7 |
  | Fábrica `UsuarioFactory` | membresía explícita en la organización del rol y **2FA confirmada para administradores** (precondición de P-7) | se retiró la sincronización; P-7 |
  | Vitest (`authStore`, `organizacionStore`) | administrador por `rol_clave` | ADR-03 |

## 12. Rollback

1. **Código:** volver a `feature/multiempresa-f1` (`720a292`). El esquema F2 es aditivo, y `usuarios.rol_id` sigue coherente gracias al espejo.
2. **Esquema:** `php artisan migrate:rollback --step=5` deshace MT-12 → MT-02 (ensayado: huella exacta de la F1, datos idénticos).
3. **Datos:** respaldos previos en `~/Respaldos/SGSI-UPTex/` (el más reciente del entorno activo: `f1-prueba-manual-20261126T050157Z`; volcado del ensayo F2: `f2-ensayo-20261126T052407Z`).

## 13. Entorno activo y GitHub

- **Sin cambios:**
  - la BD activa no se migró (sigue en 64 tablas y lote 12, de la F1);
  - los contenedores no se reiniciaron ni se reconstruyeron;
  - `.env`, secretos, volúmenes e imágenes quedan intactos.
- Solo se crearon imágenes **de prueba** con etiqueta propia (`sgsi-uptex-pruebas:f2-*`) y contenedores desechables, ya eliminados.
- **Sin push:** `v10/main` sigue en `09e5708`. `main`, `feature/configurable-sgsi-platform` y `feature/multiempresa-f1` sin cambios.

## 14. Riesgos y pendientes

| Riesgo o pendiente | Situación | Acción |
|--------------------|-----------|--------|
| **Al desplegar la F2, los 3 administradores activos de UPTex entrarán en enrolamiento** (hoy 0 usuarios tienen 2FA) | comprobado en la copia; pueden enrolarse y recuperan todo (2FA-03) | **avisar a los administradores antes** (checklist F2); hace falta autorización para desplegar |
| No hay operadores de plataforma | PD-02 exige al menos 2 | crearlos con `sgsi:crear-operador` (cuentas con 2FA) tras desplegar |
| Sin interfaz para el operador | las funciones de plataforma existen solo por la API | panel de plataforma en la F9a |
| Destinatarios de notificaciones por membresía de la organización actual | sin contexto (jobs) se usa la organización de la instalación | por organización en la F7 |
| Espejo `usuarios.rol_id` | se mantiene para el rollback | retirar la columna tras la F10 (autorización) |
| Los datos de dominio aún no están aislados por organización | fuera del alcance de la F2 | F3–F5 (no crear una segunda organización real antes de la F10) |
| Prueba manual en web y PWA | no hecha (requiere desplegar en el entorno activo) | pedir autorización, como en la F1 |
| Avisos de Pint en líneas que ya existían | sin cambios | no mezclar con la F2 |

## 15. Siguiente paso recomendado

1. Revisar este informe y los commits de `feature/multiempresa-f2`.
2. Si se aprueba, **autorizar por separado** una intervención en el entorno activo, como en la F1:
   - respaldo verificado;
   - las 5 migraciones de la F2;
   - recreación de `sgsi-uptex-app`;
   - prueba manual en web y PWA, con **aviso previo a los administradores** sobre la 2FA;
   - creación de 2 operadores.
3. Solo después, autorizar la F3, que construye la infraestructura de aislamiento inactiva.

## 16. Despliegue en el entorno activo (2026-11-27)

Autorizado por el usuario («te autorizo lo de el f2…»; alcance «Todo, desplegando cada fase»). El usuario avisa a los administradores sobre la 2FA.

| Paso | Resultado |
|------|-----------|
| Respaldo verificado (restauración aislada de la BD, `storage`, `logs` y repositorio) | `~/Respaldos/SGSI-UPTex/f2-despliegue-20261127T165446Z`: BD, archivos y git OK |
| Imagen anterior conservada | `sgsi-uptex-app:pre-f2-20261127` |
| Migraciones | solo las 5 de la F2 (comprobado: archivos de la imagen = repositorio; pendientes = esperadas) |
| Contenedor | solo se recreó `sgsi-uptex-app`; proxy, MySQL y Mailpit sin reinicio |
| Verificación | 6 roles de la organización 1 con su `clave_sistema`; `role_permission` 80 filas; espejo `rol_id` sin desincronizar; FK compuesta presente |
| Sondeo (9 cuentas × 12 rutas) | u115 y u121 (administradores sin 2FA) en enrolamiento; u124 (ya tenía 2FA) con acceso completo; el resto, sin cambios; u122 sigue suspendida |

Pendiente: crear los 2 operadores con `sgsi:crear-operador` (cuentas con 2FA).
