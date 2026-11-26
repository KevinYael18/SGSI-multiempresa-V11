# Preflight de la Fase 1 multiempresa — criterios IF-04 a IF-10

> **Fecha de la verificación:** 2026-11-26 03:19–03:45 UTC (2026-11-25 21:19–21:45, hora del centro de México).
> **Punto de partida verificado:** rama `feature/configurable-sgsi-platform`, `HEAD = 09e5708958aa61b70862ab5c11a1f8e638b97a07` (árbol `0f1ff06291404dcdbeb2748e182c1dc202aca89f`), árbol de trabajo **sin cambios** antes y después de la verificación.
> **Alcance:** solo verificación y preparación. **No autoriza ni inicia la Fase 1.** No se modificó código, configuración, base de datos, migraciones, contenedores activos ni documentos arquitectónicos. No hubo commit, push ni despliegue.
> **Criterios de referencia:** [plan-implementacion-multiempresa.md](plan-implementacion-multiempresa.md), sección «Criterios para autorizar el inicio de la Fase 1».
> **Revisión 2 (2026-11-26 03:40–04:10 UTC):** se incorporaron las decisiones del responsable sobre este informe (P-8, P-9 y P-10) y las correcciones documentales autorizadas. IF-04, IF-06 e IF-07 se reevaluaron (§2.6, §4.4, §6.5); los resultados nuevos están en los §11–§13. Las secciones de la revisión 1 se conservan como registro.

## 0. Resultado

**Revisión 2 (actual):** **todos los criterios IF-01…IF-10 están cumplidos.** Solo falta **IF-11**, tu autorización escrita para iniciar la F1, que se solicita en el [§13](#13-solicitud-de-autorización-if-11-e-instrucciones-de-la-rama-aislada). La F1 **no** se ha iniciado.

*Revisión 1 (registro):* la Fase 1 no estaba lista. IF-05, IF-08, IF-09 e IF-10 estaban cumplidos; IF-04 requería autorización, IF-06 estaba pendiente e IF-07 bloqueado por el orden MT-03/MT-04.

La tabla final está en el [§9](#9-tabla-final).

## 1. Qué se hizo y qué no se tocó

| Operación | Sobre qué | ¿Modifica el entorno activo? |
|-----------|-----------|------------------------------|
| `SELECT`, `information_schema`, `CHECKSUM TABLE` | MySQL activo (`sgsi-uptex-mysql`) | No (lectura; tablas pequeñas, bloqueo de lectura de milisegundos) |
| `mysqldump --single-transaction` | MySQL activo | No (lectura consistente sin bloqueo en InnoDB; las 63 tablas son InnoDB) |
| `tar` y `sha256sum` de los volúmenes montados **`:ro`** | `sgsi-uptex_storage_data`, `sgsi-uptex_logs_data` | No |
| `git bundle`, `git show`, `git ls-remote`, `git status` | repositorio | No (solo se escribe el bundle fuera del proyecto) |
| `docker build -t sgsi-uptex-pruebas:preflight-09e5708 .` | imagen **nueva** con etiqueta propia | No (los contenedores activos siguen con su imagen) |
| Pest, Vitest, pruebas de FK y CHECK en MySQL, prueba de restauración | contenedores **desechables** (red propia o `--internal`, MySQL en `tmpfs`) | No; se eliminaron al terminar |
| `tar -tzf` y `tar -xO \| shasum` | respaldos que ya existían en `backups/` | No (lectura) |

No se reiniciaron ni detuvieron contenedores, no se instalaron dependencias en el proyecto y no se cambió ninguna configuración. Los 103 cambios ya estaban en el commit `09e5708` (§7) y no se alteraron.

Archivos creados: **solo** este informe y el respaldo de §3, que está fuera del proyecto.

## 2. IF-04 · Línea base de anomalías de archivos

**Documento revisado:** [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md), sin modificarlo.

### 2.1 Comprobación del contenido
| Afirmación del documento | Verificación de hoy | Resultado |
|--------------------------|---------------------|-----------|
| 7 archivos referenciados y ausentes (A1–A7) | La BD referencia las mismas 8 rutas de dominio; en el volumen solo existe B1 de ellas | ✅ coincide |
| B1–B7 presentes con su SHA-256 | Recalculado en el volumen activo **y** en la copia restaurada | ✅ los 7 hashes coinciden |
| C1 huérfano con su SHA-256 | Recalculado | ✅ `73c2155e…9ee4e` |
| CHECKSUM de `evidencias`, `documento_version` y `usuarios` | Igual que a las 03:05 UTC | ✅ sin cambios |

### 2.2 ¿Preexistente o posterior? Evidencia nueva, más fuerte que la del documento
El documento apoya el carácter preexistente en la auditoría del 2026-11-21 (§6.3), pero esa auditoría solo da **conteos** (3 de 4, 3 de 3, 1 de 1), no rutas. Para probarlo ruta por ruta se usaron, en modo lectura, los respaldos que ya existían en `backups/`:

- `backups/db_20261121_112944.sql.gz` (tomado 11 minutos después de importar el volcado) ya referencia **exactamente** las 8 rutas de dominio: las 7 de A1–A7 y B1.
- `backups/storage_20261121_112944.tar.gz` contiene **solo** B1, C1, `.app_key` y tres `.gitignore`. Ninguno de A1–A7.
- Los tar de storage del 2026-11-21 (tres) y del 2026-11-25 13:00 son **idénticos** (mismo SHA-256): entre la importación y la configuración de la marca no apareció ni desapareció ningún archivo.
- B1 y C1 del tar del 2026-11-21 tienen el mismo hash que hoy. `.app_key` no ha cambiado desde el 2026-11-21 (se compararon solo hashes, sin leer su contenido).
- B2–B7 aparecieron el 2026-11-25 a las 16:46 (hora de México, fecha del archivo), cuando se aplicó la marca desde la interfaz. Esto es consistente con la bitácora 642 y 643.

**Conclusión:** A1–A7 son anomalías **preexistentes**: faltaban desde la importación. Ninguna se debe a cambios posteriores.

### 2.3 Ambigüedades encontradas (no se corrigieron; requieren tu decisión)
1. **Zona horaria incorrecta en la tabla A.** La columna dice «Fecha de registro (UTC)», pero MySQL usa `time_zone = SYSTEM` (CST) y la aplicación `America/Mexico_City`. Las fechas mostradas (p. ej. `2026-07-17 06:32:02`) son **hora de México (UTC−6)**, no UTC. La cabecera del documento (03:05 UTC = 21:05 México) sí es correcta.
2. **El alcance excluye archivos que sí están en el volumen.** El método cubre `storage/app/private` y `storage/app/public`, pero el volumen también contiene `storage/app/.app_key` y `storage/app/.gitignore`. La regla §5.2 («se detiene si aparece un huérfano nuevo») podría aplicarse por error a estos archivos de sistema. Conviene declararlos explícitamente fuera del alcance.
3. **A4–A6 no se pueden verificar si se recuperan:** `documento_version` no guarda hash ni tamaño. El documento ya lo reconoce; la validación sería manual.
4. **A7 usa `updated_at`** como fecha (no hay fecha de subida). Es suficiente como metadato, pero conviene indicarlo como «última actualización».
5. **No hay un bloque de aprobación** (quién aprueba, fecha, versión del documento aprobada). El plan exige «firma o confirmación escrita».
6. **Evidencia del carácter preexistente:** convendría citar los respaldos `db_20261121_112944` y `storage_20261121_112944` (§2.2), que son más precisos que el conteo de la auditoría.

### 2.4 Suficiencia
El documento es **suficiente en lo técnico**: sus datos son correctos y las reglas de detención son verificables. Las ambigüedades 1, 2 y 5 son de redacción y no cambian la lista de anomalías.

### 2.5 Qué falta para aprobarlo
- **Tu confirmación escrita** de que aceptas A1–A7 como anomalías preexistentes, B1–B7 y C1 como línea base, y las reglas de §5. Por ejemplo: «Apruebo la línea base de anomalías del 2026-11-26 03:05 UTC».
- **Tu decisión** sobre las correcciones 1, 2 y 6, y sobre el bloque de aprobación (5). Son correcciones documentales: **no se aplicaron** porque cambian un documento sujeto a firma. Si las autorizas, se aplican antes de que firmes.

**Estado (revisión 1): REQUIERE AUTORIZACIÓN.**

### 2.6 Reevaluación (revisión 2)
- **Autorización:** el responsable autorizó corregir la redacción y aprobar la línea base una vez comprobada su consistencia.
- **Fuente de las fechas verificada:**
  - las columnas son `TIMESTAMP`;
  - el volcado V9 se hizo con `SET TIME_ZONE='+00:00'`, así que se conservó el instante;
  - el servidor muestra `SYSTEM` = CST (UTC−6).

  Los valores se obtuvieron en las dos zonas sobre los mismos registros. **Incertidumbre documentada, no asumida:** la configuración horaria del entorno de origen en julio de 2026 (A1–A6) no puede verificarse.
- **Correcciones aplicadas** ([anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md), revisión 1.1):
  1. la columna «Fecha de registro (UTC)» pasa a «hora del servidor, UTC−6», con una columna nueva de equivalente UTC;
  2. las fechas de B1, B2 y de la bitácora llevan su zona;
  3. A7 se aclara como «última actualización», no como fecha de subida;
  4. el alcance excluye explícitamente `.app_key` y los `.gitignore` (regla §5.6);
  5. evidencia de preexistencia ruta por ruta (§7);
  6. sección de zona horaria con certezas e incertidumbres (§8);
  7. registro de aprobación (§9).

  **Ningún dato, hash, ruta ni identificador cambió.** Comprobado con `git diff`: todas las líneas de datos A1–A7 y B1–B7 conservan sus valores; solo se añadieron columnas o anotaciones.
- **Consistencia comprobada (2026-11-26 03:43 UTC):** los 12 archivos del volumen activo son idénticos al respaldo verificado. `CHECKSUM` de `evidencias`, `documento_version`, `usuarios` y `organizacion_marcas` es igual al de la captura.
- **Estado (revisión 2): CUMPLIDO.** Línea base aprobada el 2026-11-26 para la planificación de la migración.

## 3. IF-05 · Respaldo completo y prueba real de restauración

### 3.1 Respaldo tomado (fuera del proyecto)
- **Ubicación:** `~/Respaldos/SGSI-UPTex/preflight-20261126T032900Z/`. Carpetas con permisos `700` y archivos con `600`. Ocupa 10 MB.
- **Momento:** volcado terminado el 2026-11-25 21:29:00 (hora de México).

| Contenido | Archivo | SHA-256 (extracto) | Verificación |
|-----------|---------|--------------------|--------------|
| Base de datos completa (63 tablas, rutinas, triggers, eventos) | `bd/sgsi_uptex.sql.gz` | `71896d5b…f50419a543` | `gzip -t` OK, «Dump completed» |
| Archivos de la aplicación (evidencias, marca, fotos, **`.app_key`**) | `archivos/storage_data.tar.gz` | `bf610638…559e56f31` | 12 archivos con hash individual |
| Logs | `archivos/logs_data.tar.gz` | — | 10 archivos con hash individual |
| Código: todas las ramas y etiquetas, incluido lo que antes estaba sin commit | `codigo/repositorio.bundle` | `ed0d59f2…4bb83009e` | `git bundle verify`: *is okay* |
| Secretos y archivos ignorados necesarios para reconstruir | `secretos/`: `.env`, certificado y clave TLS local, `keystore.properties`, `local.properties`, keystore de firma Android | no se publican | solo permisos `600` |
| Dependencias y entorno | `entorno/`: versiones, imágenes (ID y digest), contenedores, `migrate:status`, lista de tablas, **nombres** de las variables de `.env` sin valores | — | — |
| Línea base y verificación | `verificacion/`: conteo y CHECKSUM de origen, hashes de cada archivo, salidas de las pruebas | — | — |
| Índice | `MANIFIESTO.sha256` (42 archivos) | `51f7e993…052403231` | `shasum -c`: 0 fallos |
| Instrucciones | `LEEME.txt` | — | — |

Las versiones de las dependencias quedan fijadas por `composer.lock` y `frontend/package-lock.json` dentro del bundle. Las migraciones están en el bundle y su estado en `entorno/migrate-status.txt`.

No se usó `scripts/backup.sh`, porque escribe dentro del proyecto (`./backups`) y no incluye el código ni los secretos. Los comandos usados están en el §8.

### 3.2 Prueba real de restauración (en entorno aislado, nunca sobre el activo)
| Paso | Entorno | Resultado |
|------|---------|-----------|
| Importar `sgsi_uptex.sql.gz` | MySQL 8.0.46 desechable, red `--internal` (sin salida), datos en `tmpfs` | 63 tablas; **conteo y CHECKSUM idénticos en las 63** respecto a la captura previa al volcado (`diff` vacío); 68 FK |
| Extraer `storage_data` y `logs_data` | carpeta temporal | **12 y 10 archivos idénticos** (hash a hash) al volumen de origen; B1–B7 y C1 con sus hashes de la línea base; A1–A7 siguen ausentes (como se esperaba) |
| Clonar `repositorio.bundle` | carpeta temporal | `HEAD` = `09e5708…`, árbol `0f1ff06…` **igual** al del proyecto; `git fsck` sin errores |
| **Pila desechable completa:** imagen de HEAD + BD restaurada + volumen de storage restaurado, **sin pasar `APP_KEY`** | red `--internal`, correo `array`, sin clave de IA | `healthy`; «Reutilizando APP_KEY persistente» (la clave restaurada coincide con la activa); «Nothing to migrate»; `GET /api/health` → 200; `GET /` (SPA) → 200; la aplicación lee B1 con el hash correcto; 9 usuarios y 71 activos (con borrados lógicos) |
| Suite completa sobre el código restaurado | §5 (mismo árbol `0f1ff06…`, verificado criptográficamente) | Pest 373 ✓ / 5 omitidas · Vitest 127 ✓ |

Al terminar se eliminaron los contenedores, las redes, el volumen temporal y la copia extraída (contenía `.app_key`).

### 3.3 Riesgos y límites
- **El respaldo está en el mismo disco físico** que el entorno. Protege de errores lógicos (una migración, un borrado), pero no de una falla del disco ni de la pérdida del equipo. **Recomendación:** copia cifrada a un medio externo, hecha por ti.
- **El respaldo contiene secretos** (`.env`, clave TLS, keystore de firma, `.app_key`). No debe subirse a GitHub ni a nubes compartidas.
- La restauración se probó **en un entorno aislado**. No se probó sobre el entorno activo, y no debe probarse ahí sin autorización expresa, porque sobrescribe datos.
- No se probaron sesiones de usuario ni descifrado de secretos 2FA: hoy 0 usuarios tienen 2FA. Sí se comprobó que la `APP_KEY` restaurada es la misma.
- El respaldo es una **foto** del 2026-11-25 21:29. Si cambian datos antes de la F1 (p. ej. alguien usa el sistema), hay que tomar otro inmediatamente antes de la primera migración (ya lo exige el plan, F1 y F4).

**Estado: CUMPLIDO** (con las observaciones de §3.3).

## 4. IF-06 · Línea base cuantitativa de datos

### 4.1 Discrepancia: hay 63 tablas, no 61
- `information_schema`: **63 tablas base** (InnoDB, 0 vistas). Es decir, 62 sin contar `migrations`.
- Ninguna tabla se creó después de la migración `2026_11_25_000001` (13:00:45, hora de México), y las 63 aparecen citadas por nombre en la auditoría. **No hay tablas nuevas.** El «61» que aparece en la auditoría, el diseño, las ADR, el plan y el README parece un **error de conteo**.
- Solo `organizacion_marcas` y `organizacion_modulos` tienen `organizacion_id`, como dice el diseño.
- 13 tablas **no las crea ninguna migración del repositorio** (ver §5.3 sobre las pruebas): `amenaza_tipo_activo`, `vulnerabilidad_tipo_activo`, `cves`, `versiones_software`, `version_software_cve` y `sincronizaciones_vulnerabilidades` (de código ajeno), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` y `personal_access_tokens` (las genera el esqueleto de Laravel al construir la imagen), y `migrations`.

### 4.2 Línea base provisional (2026-11-26 03:22 UTC; igual que la de 03:29 que acompaña al respaldo)
| Tabla | Filas | CHECKSUM | | Tabla | Filas | CHECKSUM |
|-------|------:|---------:|-|-------|------:|---------:|
| acciones_correctivas | 1 | 574483294 | | ia_registros_uso | 43 | 1635772861 |
| activity_log | 542 | 116216712 | | incidentes | 4 | 208961694 |
| activo_control | 0 | 0 | | job_batches | 0 | 0 |
| activos | 71 | 1273663353 | | jobs | 0 | 0 |
| amenaza_tipo_activo | 72 | 3846254099 | | laboratorios | 0 | 0 |
| amenazas | 31 | 712006717 | | mantenimientos_equipo | 0 | 0 |
| auditorias | 3 | 2695978692 | | matriz_riesgo | 25 | 3159561701 |
| cache ⚠ | 48 | 4253158895 | | migrations | 62 | 998960358 |
| cache_locks | 0 | 0 | | no_conformidades | 1 | 812298326 |
| clausulas_iso | 7 | 2867511769 | | notificaciones | 10 | 2984108322 |
| comentarios | 4 | 747510877 | | organizacion_marcas | 1 | 4294535244 |
| computadora_software | 0 | 0 | | organizacion_modulos | 0 | 0 |
| computadoras | 0 | 0 | | organizaciones | 1 | 947409989 |
| configuracion_sistema | 4 | 1219106601 | | password_reset_tokens | 1 | 613153604 |
| controles_iso | 93 | 3194074604 | | permisos | 38 | 2801845177 |
| cves | 17 309 | 4128049122 | | personal_access_tokens | 0 | 0 |
| departamentos | 9 | 186665022 | | planes_tratamiento | 0 | 0 |
| documento_version | 3 | 472111673 | | push_suscripciones | 1 | 3938651407 |
| documentos | 2 | 478420096 | | riesgo_control | 0 | 0 |
| edificios | 0 | 0 | | riesgos | 15 | 345469537 |
| evidencias | 4 | 1968750167 | | role_permission | 80 | 3613250633 |
| exportaciones_log | 14 | 29776418 | | roles | 6 | 2639813929 |
| failed_jobs | 0 | 0 | | sessions ⚠ | 1 | 3317275208 |
| feature_flags | 4 | 754552754 | | sincronizaciones_vulnerabilidades ⚠ | 13 | 3045823834 |
| hallazgos | 2 | 1887873409 | | software_catalogo | 0 | 0 |
| health_check_log ⚠ | 4 078 | 939993533 | | ubicaciones | 12 | 2828534827 |
| ia_analisis | 9 | 2821111574 | | user_department_scope | 0 | 0 |
| ia_conversaciones | 6 | 1327665382 | | usuarios | 9 | 3411483258 |
| ia_documentos_conocimiento | 0 | 0 | | version_software_cve ⚠ | 58 302 | 1221616673 |
| ia_fragmentos_documento | 0 | 0 | | versiones_software | 48 | 9839350 |
| ia_mensajes | 18 | 475504071 | | vulnerabilidad_tipo_activo | 77 | 1670860449 |
| | | | | vulnerabilidades | 34 | 2694102563 |

⚠ = **volátil**: cambia sola por el scheduler, la caché, las sesiones o la sincronización de CVE. Por eso no sirve como criterio de igualdad tras la migración; para estas tablas solo se compara que no haya pérdidas inesperadas. `usuarios` y `activos` incluyen borrados lógicos (1 y 2); los modelos muestran 8 y 69.

### 4.3 Qué falta
1. El plan exige la evidencia en `docs/plataforma/linea-base-uptex.md`, que **no existe**. No se creó porque esta tarea pedía un único informe; la tabla de arriba y `verificacion/origen-linea-base.tsv` del respaldo son su contenido.
2. Hay que **corregir «61» por «63»** (o «62 sin `migrations`») en la auditoría (§resumen, §2, AIS-01), el diseño (diagrama §2), la ADR de contexto, el plan (F4 y la tabla IF-06) y el README. Es una corrección documental: **se informa y no se aplicó**.
3. La línea base debe **recapturarse inmediatamente antes de la primera migración de la F1**: los datos de dominio pueden cambiar si alguien usa el sistema.

**Estado (revisión 1): PENDIENTE** (datos capturados y estables; faltaban el documento de evidencia y la corrección del 61, que necesitaban tu autorización).

### 4.4 Reevaluación (revisión 2)
- **Recuento verificado de nuevo** contra el esquema real (2026-11-26 03:40 UTC): 63 tablas base, los mismos nombres que en la revisión 1, 62 migraciones.
- **Creado** [linea-base-uptex.md](linea-base-uptex.md) (captura del 2026-11-26 03:44:44 UTC). Contiene:
  - el inventario de las 63 tablas con filas, `CHECKSUM TABLE`, número de columnas, origen y clase de comparación;
  - la versión del esquema: `UPTEX-ESQ-62-583e5ef0`, con huellas de columnas, índices y FK;
  - las evidencias, guardadas en el respaldo;
  - los criterios para comparar futuras modificaciones;
  - la **diferenciación entre la línea base original (L0, tras la importación: 60 tablas, 61 migraciones), L1 (2026-11-25 13:00) y la actual (L2: 63, 62)**. Se obtuvo restaurando los volcados históricos en un MySQL desechable sin red.
- **Corregido «61 → 63»** en la auditoría (resumen, §2 y AIS-01), el diseño (§4, diagrama §5 y §20), las ADR (ADR-01), el plan (F0, F4 e IF-06) y el README. En la auditoría se dejó constancia de la corrección.
- La única diferencia desde el respaldo del preflight es `health_check_log` (volátil).
- **Estado (revisión 2): CUMPLIDO.** La base de datos no se modificó.

## 5. IF-08 · Suite base en verde en el punto de partida

### 5.1 Cómo se ejecutó sin tocar datos activos
- **Backend:** `docker build -t sgsi-uptex-pruebas:preflight-09e5708 .` (desde el árbol limpio = HEAD) y luego `scripts/pruebas/backend-aislado.sh sgsi-uptex-pruebas:preflight-09e5708`. Usa una red propia, MySQL en `tmpfs`, credenciales aleatorias y `APP_ENV=testing`, sin volúmenes ni puertos; se elimina al terminar.
- **Frontend:** copia de `frontend/` sacada de HEAD (`git archive`) en una carpeta temporal, `npm ci` según el lockfile dentro de un contenedor `node:20` desechable, y `vitest run`. Sin cambios en el `node_modules` del proyecto.

### 5.2 Resultados exactos
| Suite | Resultado | Duración |
|-------|-----------|----------|
| Pest (backend) | **373 pasaron, 5 omitidas, 0 fallas** (1 451 aserciones) | 10,61 s |
| Vitest (frontend) | **14 archivos, 127 pasaron, 0 fallas** | 2,97 s |

Las 5 omitidas son `GeminiEnVivoTest`, que llama en vivo a la API de IA y está desactivada a propósito (requiere `GEMINI_EN_VIVO=1` y una clave). Coincide con la línea base del plan.

### 5.3 Pruebas que podrían tocar una BD real y riesgos
- Todas las pruebas de `tests/Feature` usan `RefreshDatabase`: **borran y recrean** el esquema. Si se ejecutaran en `sgsi-uptex-app` con la configuración en caché, apuntarían a `sgsi_uptex`. **Salvaguarda verificada:** `tests/TestCase.php` aborta antes de tocar la BD si el nombre de la base no termina en `_testing`. `phpunit.xml` fuerza `DB_DATABASE=sgsi_uptex_testing`, la caché y la sesión en `array`, la cola `sync` y el correo `array`.
- **Riesgo residual:** con `config:clear` dentro del contenedor activo, las pruebas crearían y borrarían `sgsi_uptex_testing` **en el servidor MySQL de producción**: no son los datos reales, pero sí el mismo servidor. **Regla:** ejecutar siempre con `backend-aislado.sh`.
- **El esquema de pruebas no es idéntico al de producción.** Las migraciones del repositorio no crean las 13 tablas del §4.1, ni columnas como `activos.version_software_id`, que vienen de migraciones ajenas. Una suite verde **no prueba** que una migración nueva funcione sobre el esquema real. Ver la recomendación R-3.
- `GeminiEnVivoTest` haría llamadas externas con coste si se activa. Debe seguir desactivada por defecto.
- **El Vitest del host no funciona:** `frontend/node_modules` no tiene el binario nativo `@rollup/rollup-darwin-arm64`. No se reparó porque eso es instalar dependencias. Usa el procedimiento del contenedor de §5.1, o reinstala tú con `npm ci` si quieres usarlo en local.

**Estado: CUMPLIDO.**

## 6. IF-07 · Migraciones: nombres, compatibilidad y orden

### 6.1 Inventario
- **Registradas en la BD:** 62 (último lote 11), **0 pendientes** (`migrate:status`).
- **En el repositorio:** 46, todas registradas. Ninguna está en el repositorio sin estar en la BD.
- **Registradas sin archivo en el repositorio: 16.** El origen de 3 queda aclarado hoy: `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table` y `2025_01_15_000000_create_personal_access_tokens_table` **las genera la construcción de la imagen** (`composer create-project laravel/laravel:^12.0` y `php artisan install:api` en el `Dockerfile`) y existen dentro del contenedor. Las otras **13** (`2026_11_09_000035…` a `2026_11_10_000047`) siguen siendo de código ajeno; su confirmación se exige antes de la F3 y no bloquea la F1.

### 6.2 Choques de nombres
Ninguno de los nombres planeados (`organizacion_membresias`, `organizacion_invitaciones`, `operadores_plataforma`, `accesos_soporte`, `organizacion_controles`, `activity_log_red`, `solicitudes_recuperacion_2fa`, `organizaciones_estado`) existe hoy como tabla, como migración (en la BD o en el repositorio) ni como referencia en `app/`, `database/`, `routes/` o `config/`. `organizaciones` todavía no tiene la columna `estado` (MT-01 la añadirá). La última migración es `2026_11_25_000001`, así que las nuevas con prefijo `2026_11_26_…` o posterior se ordenan después. **0 choques.**

### 6.3 Incompatibilidades comprobadas en MySQL 8.0.46 (contenedor desechable, sin red)
| # | Prueba | Resultado de MySQL | Impacto |
|---|--------|--------------------|---------|
| T1 | FK compuesta `(organizacion_id, rol_id) → roles(organizacion_id, id)` cuando `roles` aún no tiene `organizacion_id` | **ERROR 3734** *Missing column* | **Bloquea la F1 tal como está escrita** (ver §6.4) |
| T2 | La misma FK con la columna creada pero **sin** índice `(organizacion_id, id)` en `roles` | **ERROR 1822** *Missing index* | MT-03 debe crear `UNIQUE(organizacion_id, id)` **antes** de cualquier FK compuesta hacia `roles` |
| T3 | La misma FK con `UNIQUE(organizacion_id, id)` | ✅ se crea | Confirma el diseño una vez resuelto el orden |
| T4 | FK compuesta `ON DELETE SET NULL` con `organizacion_id NOT NULL` | **ERROR 1830** | Confirma la regla del diseño §17: las relaciones `SET NULL` conservan la FK simple |
| T5 | `CHECK (aprobado_por IS NULL OR aprobado_por <> solicitado_por)` con FK `ON DELETE SET NULL` en `aprobado_por` | **ERROR 3823** *needed in a foreign key constraint referential action* | Las FK de `accesos_soporte.solicitado_por` y `aprobado_por` deben ser `RESTRICT` o `NO ACTION`, nunca `SET NULL` ni `CASCADE`. El diseño §30.1 no fija la acción: **hay que fijarla** |
| T6 y T7 | El mismo `CHECK` con FK `RESTRICT`; insertar una autoaprobación | ✅ se crea; la autoaprobación se rechaza (**ERROR 3819**) | El `CHECK` de P-3 funciona con `RESTRICT` |

Otras compatibilidades revisadas: `sql_mode` estricto (`STRICT_TRANS_TABLES`, `ONLY_FULL_GROUP_BY`), `utf8mb4_unicode_ci`, `lower_case_table_names = 0` y todas las tablas InnoDB. Las 31 FK que hoy apuntan a `roles`, `organizaciones` o `usuarios` son 6 `RESTRICT`, 8 `CASCADE` y 17 `SET NULL`; las `SET NULL` necesitarán validación de servicio, no FK compuesta, como ya prevé el diseño.

### 6.4 Defecto de orden en el plan (bloquea la F1)
- La **F1** incluye MT-04 (`organizacion_membresias`), cuya columna `rol_id` es una FK compuesta hacia `roles(organizacion_id, id)` (diseño §11.1). MT-05 (`organizacion_invitaciones`, §11.2) también.
- Pero `roles.organizacion_id` y el índice `UNIQUE(organizacion_id, id)` llegan con **MT-03, que está en la F2**.
- Resultado comprobado (T1): **la primera migración de la F1 fallaría**.
- **Inconsistencia menor relacionada:** el diseño §18 pone `accesos_soporte` provisional en MT-05, el plan F1 solo menciona `organizacion_invitaciones`, y MT-12 (F2) define la tabla completa. Conviene que la F1 cree solo las invitaciones.

**Opciones** (requieren tu decisión; corrección documental **no aplicada**):
- **A. (recomendada)** En la F1, `rol_id` de membresías e invitaciones con **FK simple** a `roles(id)` RESTRICT, más la validación de servicio «el rol es de la misma organización». En la F2, tras MT-03, una migración convierte esa FK simple en compuesta, con su prueba MEM-03. *Ventaja:* la F1 no toca `roles` ni la autorización, como dice su objetivo. Hoy solo hay una organización, así que no puede haber cruce de roles entre organizaciones.
- **B.** Mover MT-03 (solo la columna *nullable*, `clave_sistema`, el backfill y `UNIQUE(organizacion_id, id)`) a la F1, antes de MT-04. *Inconveniente:* la F1 cambia `roles`, y `UNIQUE(org, nombre)` en lugar de `UNIQUE(nombre)` afecta a `RolController`, así que se adelanta riesgo de la F2.

**Estado (revisión 1): BLOQUEADO** (0 choques de nombres, pero el orden MT-03/MT-04 debía corregirse en el plan y en el diseño antes de escribir la primera migración).

### 6.5 Reevaluación (revisión 2)
- **P-8 (opción A) incorporada** (ADR-24):
  - F1: MT-01 + MT-04, con FK de rol **simple** y sin tocar `roles`.
  - F2: MT-02 → MT-03 → **MT-03B** (conversión a FK compuesta, con verificación previa y reversión) → MT-05 (invitaciones, movidas a la F2) → MT-12.
  - La F1 sincroniza `usuarios.rol_id` con la membresía en la misma transacción.
- **P-9 incorporada** (ADR-25):
  - `RESTRICT` en todas las FK de `accesos_soporte` hacia `usuarios`, más el `CHECK` de autoaprobación;
  - `accesos_soporte` se crea en una sola migración, **MT-13** (F9b), y la FK de `activity_log.acceso_soporte_id` va en MT-13 (I-15, I-16);
  - comportamiento ante eliminación y procedimiento de baja documentados (diseño §30.1.1).
- **Ensayo en MySQL 8.0.46** sobre una copia restaurada del volcado real (§11): las migraciones corregidas de la F1 y la conversión de la F2 se ejecutan; las restricciones se comportan como define el diseño.
- **Choques de nombres:** siguen en 0. No hay migraciones nuevas registradas y los nombres previstos no existen en la BD ni en el repositorio.
- **Estado (revisión 2): CUMPLIDO.**

## 7. IF-09 · Punto de partida del código

### 7.1 Los «103 cambios sin commit»
- La foto tomada **antes** del commit (`git status`) registró **103 entradas**: 64 modificadas (`M`) y 39 nuevas (`??`, algunas son carpetas). **Ninguna eliminada.**
- Desde entonces se incluyeron en el commit **`09e5708`** («feat: SGSI V10 configurable — plataforma configurable, PHP 8.5 e IA contextual»), hecho por tu solicitud de subirlos a `SGSI-V10-CONFIGURABLE`. El commit tiene 125 archivos: los 103 cambios ya expandidos, más los documentos de `docs/plataforma`.
- **Comparación de contenido:** de las 112 huellas SHA-256 tomadas antes del commit (todos los archivos afectados fuera de `docs/plataforma`), **112 de 112 son idénticas** al blob en `HEAD`. Ninguna falta y ninguna difiere.
- **¿Está en GitHub?** `git ls-remote v10` devuelve `refs/heads/main = 09e5708958aa61b70862ab5c11a1f8e638b97a07`, el mismo SHA que `HEAD`. Igual SHA implica igual contenido. **Sí, la copia de GitHub coincide exactamente.**
- **Árbol de trabajo actual:** 0 cambios. La rama local sigue a `v10/main`.

### 7.2 Archivos ignorados relevantes (no están en GitHub, y está bien que no estén)
| Elemento | Por qué importa | ¿Respaldado? (§3) |
|----------|-----------------|-------------------|
| `.env` | secretos de BD, correo, IA y VAPID | sí, en `secretos/` |
| `docker/nginx-proxy/certs/` | certificado y **clave privada TLS** local | sí |
| `android/keystore.properties`, `android/local.properties` | firma y SDK de Android | sí |
| `~/sgsi-uptex-upload.jks` (fuera del proyecto) | **clave de firma de la APK**: sin ella no se puede actualizar la app publicada | sí. ⚠ Tiene permisos `644` (legible por otros usuarios del equipo); recomendación: `chmod 600` (no se cambió) |
| Volúmenes `storage_data` (con `.app_key`), `mysql_data`, `logs_data` | datos y clave de cifrado | sí (BD por volcado) |
| `backups/` | respaldos anteriores; contienen datos personales | no hace falta; son la evidencia de §2.2 |
| `frontend/dist/`, `frontend/node_modules/`, `android/build/`, `.idea/`, `.DS_Store` | se regeneran | no |

### 7.3 Archivos que se generan al construir y no se versionan
`config/*.php` (salvo `config/sgsi.php`), `bootstrap/app.php`, `artisan`, `routes/api.php` (copiado de `routes/api_v1.php`) y las 3 migraciones de §6.1 los genera el `Dockerfile` con `composer create-project laravel/laravel:^12.0` y varios `sed`. El framework sí está fijado (`laravel/framework v12.72.0` en `composer.lock`), pero el **esqueleto no**: otra construcción puede traer otra versión de esos archivos. **Impacto en la F1:** el middleware `ResolverOrganizacionActiva` tendrá que registrarse en `bootstrap/app.php`, que **no está en el repositorio**. El plan F1 no lo prevé. Ver R-5.

### 7.4 Estrategia segura propuesta
Crear la rama de la F1 **desde `09e5708`**, por ejemplo `feature/multiempresa-f1`, **sin upstream** (o con un upstream propio). Así un `git push` sin argumentos no puede ir a `v10/main`. Ojo: `origin` apunta todavía al repositorio V6 (`2324cfb`). La rama la creas tú o la autorizas en IF-11.

**Estado: CUMPLIDO** (punto de partida `09e5708` definido, con su contenido verificado en local y en GitHub; el nombre de la rama F1 se decide con IF-11).

## 8. IF-10 · Entorno local

| Elemento | Valor verificado | ¿Apto? |
|----------|------------------|--------|
| Docker / Compose | 29.9.3 / v5.7.0 | ✅ |
| Contenedores | `sgsi-uptex-app` (healthy, 9 h), `sgsi-uptex-mysql` (healthy), `sgsi-uptex-proxy` (up), `sgsi-uptex-mailpit` (healthy) | ✅ |
| Disco | **22 GiB libres** (90 % usado) tras la imagen de pruebas y el respaldo; el mínimo es 10 GB | ✅ (margen moderado) |
| Uso de Docker | imágenes 17,6 GB (9,7 GB recuperables), caché de compilación 7,3 GB | información |
| PHP / Laravel / Composer (contenedor) | 8.5.13 / 12.72.0 / 2.11.3 | ✅ |
| MySQL | 8.0.46, `time_zone = SYSTEM` (CST), `utf8mb4_unicode_ci` | ✅ |
| Node / npm / Git / Composer (host) | v24.14.1 / 11.11.0 / 2.54.0 / 2.9.5. La imagen compila con `node:20` | ✅ |
| Configuración | `APP_ENV=production`, `APP_DEBUG=false`, configuración, rutas y vistas en caché; caché, cola y sesión en `database`; zona `America/Mexico_City` | ✅ |
| `scripts/pruebas/backend-aislado.sh` | funciona (§5) | ✅ |

**Observaciones (no impiden IF-10):**
1. **El contenedor activo no ejecuta el código de HEAD.** La imagen `sgsi-uptex-app` se construyó el 2026-11-25 a las 18:58 UTC, antes de los últimos cambios de IA contextual. Difieren 12 archivos de `app/Services/AI/`, falta `AIOrganizationContext.php`, y la migración `2026_11_25_000001` difiere solo en estilo (Pint), sin efecto en el esquema. Las pruebas se hicieron con una imagen de HEAD, pero **lo que ves en el navegador, la PWA o la APK es el código anterior**. La prueba manual de login que exige la F1 requerirá reconstruir y recrear `app`, lo que **cambia el entorno activo y necesita tu autorización**.
2. Quedan tres contenedores `sgsi-pruebas-*` **detenidos** desde el 2026-11-16, sin volúmenes. Son inofensivos; no se tocaron.
3. `bootstrap/app.php` usa `trustProxies(at: '*')`. P-4 exige una lista CIDR de proxies de confianza. Está previsto en una fase posterior; se anota.
4. El Vitest del host no funciona (§5.3).

**Estado: CUMPLIDO.**

## 9. Tabla final

| Id | Criterio | Estado (rev. 2, 2026-11-26) | Evidencia | Qué falta |
|----|----------|-----------------------------|-----------|-----------|
| IF-01 | ADR aceptadas | **CUMPLIDO** | ADR-01…25 *Aceptada (diseño)* | — |
| IF-02 | Decisiones con trazabilidad | **CUMPLIDO** | P-1…P-10 en el diseño, las ADR, el plan y las pruebas; comprobación automática (§12) | — |
| IF-03 | Mermaid válidos | **CUMPLIDO** | 9 de 9 válidos tras los cambios (§12) | — |
| IF-04 | Línea base de anomalías aprobada | **CUMPLIDO** | §2.6; [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) rev. 1.1, §9 | — |
| IF-05 | Respaldo completo y restauración probada | **CUMPLIDO** | §3; `~/Respaldos/SGSI-UPTex/preflight-20261126T032900Z/` | (recomendado) copia cifrada externa |
| IF-06 | Línea base cuantitativa | **CUMPLIDO** | §4.4; [linea-base-uptex.md](linea-base-uptex.md) | recaptura justo antes de la primera migración (parte de la F1) |
| IF-07 | Migraciones: nombres, orden y compatibilidad | **CUMPLIDO** | §6.5 y §11 | — |
| IF-08 | Suite base en verde | **CUMPLIDO** | §5 (sin cambios de código desde entonces: mismo `HEAD` y árbol de código) | repetir al iniciar la F1 |
| IF-09 | Punto de partida del código | **CUMPLIDO** | §7; `09e5708` = `v10/main` | decidir qué hacer con los documentos de hoy, sin commit (§13) |
| IF-10 | Entorno local apto | **CUMPLIDO** | §8; 22 GiB libres; 4 contenedores sanos | — |
| IF-11 | Autorización escrita para iniciar la F1 | **PENDIENTE** | — | **tu autorización** (§13) |

**Todos los criterios previos están cumplidos, excepto IF-11.** La Fase 1 no se inicia hasta recibirla.

*Tabla de la revisión 1 (registro):* IF-04 requería autorización, IF-05 cumplido, IF-06 pendiente, IF-07 bloqueado, IF-08, IF-09 e IF-10 cumplidos.

## 10. Acciones pendientes (en orden) y recomendaciones

**Revisión 2:** las acciones 1 a 3 están **hechas** (P-8, P-9, corrección 61 → 63, `linea-base-uptex.md` y la aprobación de la línea base de anomalías). Solo queda la 4 (IF-11, §13). R-2 se limita a la copia externa del respaldo: el permiso del keystore de Android queda fuera del alcance por P-10. R-4 se aplica solo a web y PWA.

**Acciones que necesitaban tu decisión o autorización (revisión 1)**
1. **IF-07:** elegir la opción A (recomendada) o B del §6.4, y autorizar la corrección del plan F1/F2 y del diseño §11.1, §11.2, §18 y §30.1 (acción `RESTRICT` explícita en `solicitado_por` y `aprobado_por`).
2. **IF-06:** autorizar la corrección «61 → 63» en la auditoría, el diseño, las ADR, el plan y el README, y la creación de `docs/plataforma/linea-base-uptex.md` con la tabla del §4.2.
3. **IF-04:** decidir las correcciones del §2.3 y, después, aprobar por escrito la línea base.
4. **IF-11:** autorización escrita para la F1, incluido el nombre de la rama (§7.4).

**Recomendaciones**
- **R-1:** recapturar la línea base de datos y de anomalías y tomar un respaldo nuevo **inmediatamente antes** de la primera migración de la F1. Se puede usar el mismo procedimiento (§3), apuntando a otra carpeta.
- **R-2:** copiar el respaldo cifrado a un medio externo y aplicar `chmod 600 ~/sgsi-uptex-upload.jks`. Ambas cosas las haces tú.
- **R-3:** **ensayar cada migración de la F1 sobre una copia restaurada del volcado real** (procedimiento del §3.2), no solo sobre la BD de pruebas, porque el esquema de pruebas no tiene 13 tablas ni algunas columnas de producción (§5.3).
- **R-4:** antes de la prueba manual de la F1 (web, PWA, APK), reconstruir la imagen activa desde HEAD. Esto cambia el entorno activo: necesita autorización.
- **R-5:** añadir al plan F1 cómo se registra el middleware nuevo, dado que `bootstrap/app.php` lo genera el `Dockerfile` (otro `sed` verificado o un archivo versionado), y valorar fijar la versión del esqueleto `laravel/laravel`.
- **R-6:** ejecutar las pruebas siempre con `scripts/pruebas/backend-aislado.sh` y el Vitest en contenedor (§5.1).

## 10-bis. Comandos de evidencia de la revisión 1 (reproducibles; sin secretos)

```sh
# IF-09: contenido de los 103 cambios frente a HEAD, y remoto
while read -r h p; do [ "$h" = "$(git show "HEAD:$p" | shasum -a 256 | cut -d' ' -f1)" ] || echo "DIFF $p"; done < h2-huellas.txt
git ls-remote v10 refs/heads/main        # = git rev-parse HEAD

# IF-06: conteo y CHECKSUM (la contraseña se lee de la variable del contenedor, no se escribe)
docker exec sgsi-uptex-mysql sh -c 'mysql -N -uroot -p"$MYSQL_ROOT_PASSWORD" sgsi_uptex -e "CHECKSUM TABLE <tablas>"'

# IF-05: respaldo (fuera del proyecto)
docker exec sgsi-uptex-mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --set-gtid-purged=OFF --databases sgsi_uptex' | gzip -9 > "$B/bd/sgsi_uptex.sql.gz"
docker run --rm --network none --entrypoint sh -v sgsi-uptex_storage_data:/data:ro <imagen> -c 'cd /data && tar -czf - .' > "$B/archivos/storage_data.tar.gz"
git bundle create "$B/codigo/repositorio.bundle" --all && git bundle verify "$B/codigo/repositorio.bundle"

# IF-05: restauración aislada (red interna, MySQL en tmpfs) y comparación
docker network create --internal <red>; docker run -d --network <red> --tmpfs /var/lib/mysql mysql:8.0 …
gzcat bd/sgsi_uptex.sql.gz | docker exec -i <mysql-desechable> mysql -uroot -p…
diff verificacion/origen-linea-base.tsv verificacion/restaurado-linea-base.tsv     # vacío

# IF-08
docker build -t sgsi-uptex-pruebas:preflight-09e5708 .
scripts/pruebas/backend-aislado.sh sgsi-uptex-pruebas:preflight-09e5708
git archive HEAD frontend | tar -x -C <tmp>; docker run --rm -v <tmp>/frontend:/w -w /w node:20 sh -c 'npm ci && npx vitest run'
```

Las salidas completas están en `verificacion/` dentro del respaldo: `pest.log`, `vitest.log`, `if07-pruebas-mysql.txt`, `deriva-contenedor-vs-HEAD.txt`, `restauracion-pila.txt` y `diferencias-bd.txt`.

## 11. Ensayo del diseño corregido (revisión 2; P-8 y P-9)

**Entorno:** MySQL 8.0.46 desechable (`--network none`, `tmpfs`) con el volcado del preflight restaurado (las 63 tablas reales de UPTex). **No** es una implementación: no se creó ningún archivo de migración en el repositorio ni se tocó la BD activa. Las sentencias y su salida están en `verificacion/if07-ensayo-p8-p9.{sql,out}` del respaldo (manifiesto de 54 archivos, SHA-256 `80f4d765…359fdce0`).

| Paso | Qué se ejecutó | Resultado |
|------|----------------|-----------|
| F1 · MT-04 | `organizacion_membresias` con `rol_id` FK **simple** a `roles(id)` RESTRICT, `usuario_id` y `suspendida_por` RESTRICT, `UNIQUE(org, usuario)`, `UNIQUE(org, id)` | ✅ se crea sobre el esquema real **sin tocar `roles`** |
| F1 · backfill | una membresía por fila de `usuarios` | ✅ **9** membresías, 1 suspendida, 9 usuarios (incluido el borrado lógico), **0** con rol distinto de `usuarios.rol_id` |
| MEM-06 | rol inexistente | ✅ ERROR 1452 (FK simple) |
| MEM-02 | membresía duplicada | ✅ ERROR 1062 (`UNIQUE`) |
| F2 · MT-03 | `roles.organizacion_id` + backfill + `NOT NULL` + `UNIQUE(org, id)` + `UNIQUE(org, nombre)` en lugar de `UNIQUE(nombre)` | ✅ |
| F2 · MT-03B | verificación previa → retiro de la FK simple → FK compuesta | ✅ 0 membresías con rol de otra org; FK `(organizacion_id, rol_id)` RESTRICT creada |
| MEM-03 | asignar a una membresía de la org 1 un rol de una organización de prueba | ✅ ERROR 1452 (FK compuesta) |
| Reversión de MT-03B | FK compuesta → FK simple | ✅ 9 membresías conservadas |
| P-9 | borrado físico de un usuario referenciado por una membresía | ✅ ERROR 1451 (`RESTRICT`); el usuario se conserva |
| P-9 (`accesos_soporte`) | `CHECK` con FK `RESTRICT` y autoaprobación (pruebas T5–T7 del §6.3) | ✅ con `SET NULL` MySQL rechaza el `CHECK` (3823); con `RESTRICT` se crea y rechaza la autoaprobación (3819) |

Dos fallos del primer intento se debieron al script de ensayo, no al diseño: una columna ambigua y una fila de prueba incompleta. Se corrigieron y el ensayo se repitió completo.

## 12. Trazabilidad y diagramas (revisión 2)

**Trazabilidad** (comprobación automática sobre el diseño, el plan y las ADR):
- **Pruebas:** 116 ids definidos en la matriz §34. Todos los ids citados en el plan y en el resto del diseño existen; las familias de pruebas del §41 tienen casos.
- **Pruebas nuevas:** MEM-06…08 y SOP-12…14 aparecen en la matriz, el plan y el §41.
- **ADR:** ADR-01…25 definidas, y ninguna referencia a una ADR inexistente.
- **Migraciones:** MT-01…13 y MT-03B definidas en el §19; ninguna citada sin definir.
- **Decisiones:** P-8, P-9 y P-10 están en el diseño (§39), las ADR (24, 25 y 20) y el plan.
- **Criterios de aceptación:** el diseño §35 suma el 13 (P-8) y el 14 (P-9).

**Mermaid:** los 9 diagramas (8 del diseño y 1 del plan) son **válidos** con Mermaid 11.4.1 (jsdom 25.0.1, contenedor `node:20`), incluidos los modificados: el ER del §11 y el flujo del §20. Un archivo de control con un error deliberado **falla**, lo que demuestra que el validador detecta errores.

**Documentos de esta revisión:**

| Documento | Cambio |
|-----------|--------|
| `diseno-arquitectonico-multiempresa.md` | versión 1.2: §4, §5, §8, §11 (ER, §11.1, §11.2), §12, §15, §16, §19 (fases, MT-03B, MT-13), §20, §30.1 y §30.1.1 (nuevo), §31–§36, §38–§41 |
| `decisiones-arquitectonicas-multiempresa.md` | revisión 1.2: ADR-24 y ADR-25 nuevas; ADR-02, 03, 05, 07 y 20 actualizadas |
| `plan-implementacion-multiempresa.md` | revisión 1.2: F0, F1 (reescrita), dependencias F1–F2 (nuevo), F2, F4, F6, F9, resumen de verificaciones y criterios IF |
| `anomalias-preexistentes-uptex.md` | revisión 1.1: correcciones de redacción, §7–§9 nuevos, aprobación |
| `linea-base-uptex.md` | **nuevo** |
| `auditoria-arquitectura-multiempresa.md`, `README.md` | 61 → 63; índice con los documentos nuevos |
| `preflight-fase-1.md` | revisión 2 (este documento) |

## 13. Solicitud de autorización IF-11 e instrucciones de la rama aislada

Todos los criterios IF-01…IF-10 están cumplidos. **Se solicita exclusivamente la autorización IF-11.** No se iniciará ninguna implementación sin ella.

### 13.1 Texto de autorización propuesto
> «Autorizo iniciar la **Fase 1** de la arquitectura multiempresa **en local**, en una rama aislada, según el plan revisión 1.2: MT-01 y MT-04 con FK de rol simple (P-8), contexto organizacional, middleware `ResolverOrganizacionActiva`, selector de organización y pruebas de la F1. **Sin** desplegar, **sin** push, **sin** modificar la BD activa ni los contenedores activos (las migraciones se ensayan solo en copias desechables), **sin** tocar archivos de Android ni la APK, y **sin** avanzar a la F2. [Elegir una opción para los documentos de hoy: **(a)** autorizo un commit solo de documentación antes de crear la rama · **(b)** mantener los documentos sin commit]. [Opcional: autorizo commits locales en la rama de la F1, sin push].»

### 13.2 Decisión pendiente dentro de IF-11: los documentos de hoy
Las correcciones documentales del 2026-11-26 (8 archivos de `docs/plataforma`) están **sin commit** sobre `09e5708`. Si la rama de la F1 se crea así, esos cambios viajan al árbol de trabajo de la rama y se mezclan con el diff de la F1.
- **(a) Recomendada:** un commit solo de documentación en `feature/configurable-sgsi-platform` (p. ej. «docs: preflight de la F1, línea base y decisiones P-8…P-10»), sin push. La rama de la F1 parte de ese commit, y su diff contiene solo la F1.
- **(b)** Sin commit: la rama parte de `09e5708` con los documentos como cambios pendientes. La revisión de la F1 tendría que separarlos a mano.

### 13.3 Instrucciones técnicas (se ejecutarán solo tras la autorización)
```sh
# 0. Comprobaciones previas (solo lectura)
git status --porcelain              # solo docs/plataforma (opción a) o nada
git rev-parse HEAD                  # 09e5708… (o el commit de documentación de la opción a)
df -h /System/Volumes/Data          # ≥ 10 GB libres

# 1. (Solo con la opción a) commit de documentación, sin push
git add docs/plataforma && git commit -m "docs: preflight de la F1, línea base y decisiones P-8…P-10"

# 2. Rama aislada SIN upstream: un `git push` sin argumentos falla en lugar de ir a v10/main
git switch --no-track -c feature/multiempresa-f1
git rev-parse --abbrev-ref --symbolic-full-name @{u}   # debe fallar: «no upstream»

# 3. Línea base y respaldo nuevos justo antes de la primera migración (solo lectura del entorno activo)
#    procedimiento de este informe §3.1, en ~/Respaldos/SGSI-UPTex/f1-<fecha>/

# 4. Ensayo de cada migración en una copia desechable del volcado nuevo (nunca en sgsi-uptex-mysql)
#    red --internal o none, MySQL en tmpfs, la imagen de pruebas construida desde la rama:
docker build -t sgsi-uptex-pruebas:f1-$(git rev-parse --short HEAD) .
#    php artisan migrate --pretend / migrate en la copia; verificar 9 = 9 membresías y el mismo rol

# 5. Suite completa en aislamiento
scripts/pruebas/backend-aislado.sh sgsi-uptex-pruebas:f1-$(git rev-parse --short HEAD)
git archive HEAD frontend | tar -x -C <tmp>; docker run --rm -v <tmp>/frontend:/w -w /w node:20 sh -c 'npm ci && npx vitest run'
```

**Reglas durante la F1:**
- `sgsi-uptex-app` y `sgsi-uptex-mysql` **no** se reinician ni se migran. La prueba manual en web y PWA, que exige reconstruir la imagen activa, se pedirá aparte al final de la F1.
- Nada de la F2: no se toca `roles`, ni `Gate::before`, ni las Policies, ni el operador, ni la 2FA obligatoria, ni las invitaciones.
- El middleware se registra en `routes/api_v1.php` (archivo versionado), no en `bootstrap/app.php`, que genera el `Dockerfile`.
