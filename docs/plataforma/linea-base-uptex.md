# Línea base cuantitativa de datos — UPTex

> **Propósito:** evidencia del criterio **IF-06** del [plan](plan-implementacion-multiempresa.md#criterios-para-autorizar-el-inicio-de-la-fase-1). Fija el inventario, los conteos, las sumas de control y la versión del esquema de la base de datos de UPTex **antes** de cualquier migración multiempresa, para que toda diferencia posterior pueda explicarse o detenga el proceso.
> **Complementa a:** [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) (línea base de **archivos**, aprobada el 2026-11-26).
> **Fecha de captura:** **2026-11-26 03:44:44 UTC** (2026-11-25 21:44:44, hora del centro de México, UTC−6).
> **Método:** solo lectura sobre el MySQL activo (`sgsi-uptex-mysql`): `information_schema`, `SELECT COUNT(*)` y `CHECKSUM TABLE`. Los volcados históricos se restauraron en un MySQL **desechable sin red** (`--network none`, datos en `tmpfs`). **No se modificó la base de datos.**
> **Autorización:** creación autorizada por el responsable del proyecto el 2026-11-26 (preflight F1).

## 1. Identificación

| Elemento | Valor |
|----------|-------|
| Servidor | MySQL Community 8.0.46 (aarch64), `time_zone = SYSTEM` (CST, UTC−6), `sql_mode` estricto (`ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION`), `lower_case_table_names = 0` |
| Base | `sgsi_uptex`, `utf8mb4` / `utf8mb4_unicode_ci` |
| Tablas | **63 tablas base** (todas InnoDB), 0 vistas, 0 rutinas, 0 triggers |
| Columnas | 557 |
| Índices | 225 filas de `information_schema.statistics` |
| Claves foráneas | 68 columnas en FK (`key_column_usage`) |
| `CHECK` | 0 |
| Código de partida | commit `09e5708958aa61b70862ab5c11a1f8e638b97a07` (rama `feature/configurable-sgsi-platform`) |

## 2. Versión del esquema

| Elemento | Valor |
|----------|-------|
| Migraciones registradas | **62**, último lote **11**, última migración `2026_11_25_000001_create_organizacion_configurable_tables`, **0 pendientes** |
| Origen de las 62 | 46 con archivo en el repositorio; 3 generadas al construir la imagen (`0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`, `2025_01_15_000000_create_personal_access_tokens_table`); 13 ajenas sin archivo (`2026_11_09_000035…` a `2026_11_10_000047`; su origen se confirma antes de la F3) |
| SHA-256 de la lista ordenada de migraciones | `47ea49b261ba0282d27a927ab2525964b04a66e40423965baeea3290a283c654` |
| SHA-256 de columnas (557) | `f29dba97cf3a1af070d2b47e121c58882893aca8952edb0e608eaee01e6820c3` |
| SHA-256 de índices (225) | `289c223791e18990bdf7c6a82880757b043e298ba37e09f671e718c93447d6b8` |
| SHA-256 de FK (68) | `26c087dbf2a039d6d73183b49f496488a9e5f39dc8ffe7112ac9019e5e042d13` |
| **Huella del esquema** (columnas + índices + FK + CHECK) | **`583e5ef0ad813fadf259814c767842e1798f63c210ede3b8753b573edabf5150`** |

**Identificador de versión del esquema:** `UPTEX-ESQ-62-583e5ef0` (62 migraciones + prefijo de la huella).

## 3. Corrección del conteo de tablas: 63, no 61

La documentación multiempresa anterior decía «61 tablas». El conteo real, verificado de nuevo el 2026-11-26 03:40 UTC contra `information_schema.tables`, es de **63 tablas base**: 62 sin contar `migrations`. Ninguna tabla se creó después de `2026-11-25 13:00:45` (hora del servidor), y las 63 ya estaban citadas por nombre en la auditoría. **No hay tablas nuevas: el 61 era un error de conteo.** Se corrigió en la auditoría, el diseño, las ADR, el plan y el README (2026-11-26).

## 4. Inventario de las 63 tablas con conteos y sumas de control

**Origen:** *repositorio* = la crea una migración versionada; *esqueleto* = la crea la construcción de la imagen; *ajena* = migración sin archivo en el repositorio.

**Clase de comparación (§6):**
- **D**: dominio o configuración, sin cambios esperados.
- **U**: cambia con el uso.
- **S**: sincronización automática de CVE.
- **V**: volátil técnica.
- **M**: registro de migraciones.

| # | Tabla | Filas | `CHECKSUM TABLE` | Columnas | Filas el 2026-11-21 11:29 (tras importar) | Origen | Clase |
|---|-------|------:|-----------------:|---------:|------------------------------------------:|--------|-------|
| 1 | `acciones_correctivas` | 1 | 574483294 | 7 | 1 | repositorio | D |
| 2 | `activity_log` | 542 | 116216712 | 7 | 534 | repositorio | U |
| 3 | `activo_control` | 0 | 0 | 2 | 0 | repositorio | D |
| 4 | `activos` | 71 | 1273663353 | 19 | 71 | repositorio | D |
| 5 | `amenaza_tipo_activo` | 72 | 3846254099 | 2 | 72 | migración ajena (sin archivo) | D |
| 6 | `amenazas` | 31 | 712006717 | 6 | 31 | repositorio | D |
| 7 | `auditorias` | 3 | 2695978692 | 7 | 3 | repositorio | D |
| 8 | `cache` | 48 | 4253158895 | 3 | 33 | esqueleto Laravel (Dockerfile) | V |
| 9 | `cache_locks` | 0 | 0 | 3 | 0 | esqueleto Laravel (Dockerfile) | V |
| 10 | `clausulas_iso` | 7 | 2867511769 | 5 | 7 | repositorio | D |
| 11 | `comentarios` | 4 | 747510877 | 8 | 4 | repositorio | D |
| 12 | `computadora_software` | 0 | 0 | 11 | 0 | repositorio | D |
| 13 | `computadoras` | 0 | 0 | 37 | 0 | repositorio | D |
| 14 | `configuracion_sistema` | 4 | 1219106601 | 7 | 4 | repositorio | D |
| 15 | `controles_iso` | 93 | 3194074604 | 8 | 93 | repositorio | D |
| 16 | `cves` | 17309 | 4128049122 | 20 | 17309 | migración ajena (sin archivo) | S |
| 17 | `departamentos` | 9 | 186665022 | 10 | 9 | repositorio | D |
| 18 | `documento_version` | 3 | 472111673 | 9 | 3 | repositorio | D |
| 19 | `documentos` | 2 | 478420096 | 10 | 2 | repositorio | D |
| 20 | `edificios` | 0 | 0 | 6 | 0 | repositorio | D |
| 21 | `evidencias` | 4 | 1968750167 | 11 | 4 | repositorio | D |
| 22 | `exportaciones_log` | 14 | 29776418 | 6 | 13 | repositorio | U |
| 23 | `failed_jobs` | 0 | 0 | 7 | 0 | esqueleto Laravel (Dockerfile) | V |
| 24 | `feature_flags` | 4 | 754552754 | 6 | 4 | repositorio | D |
| 25 | `hallazgos` | 2 | 1887873409 | 6 | 2 | repositorio | D |
| 26 | `health_check_log` | 4123 | 2156798060 | 5 | 3286 | repositorio | V |
| 27 | `ia_analisis` | 9 | 2821111574 | 17 | 9 | repositorio | U |
| 28 | `ia_conversaciones` | 6 | 1327665382 | 7 | 6 | repositorio | U |
| 29 | `ia_documentos_conocimiento` | 0 | 0 | 17 | 0 | repositorio | U |
| 30 | `ia_fragmentos_documento` | 0 | 0 | 9 | 0 | repositorio | U |
| 31 | `ia_mensajes` | 18 | 475504071 | 11 | 18 | repositorio | U |
| 32 | `ia_registros_uso` | 43 | 1635772861 | 12 | 43 | repositorio | U |
| 33 | `incidentes` | 4 | 208961694 | 11 | 4 | repositorio | D |
| 34 | `job_batches` | 0 | 0 | 10 | 0 | esqueleto Laravel (Dockerfile) | V |
| 35 | `jobs` | 0 | 0 | 7 | 0 | esqueleto Laravel (Dockerfile) | V |
| 36 | `laboratorios` | 0 | 0 | 11 | 0 | repositorio | D |
| 37 | `mantenimientos_equipo` | 0 | 0 | 10 | 0 | repositorio | D |
| 38 | `matriz_riesgo` | 25 | 3159561701 | 6 | 25 | repositorio | D |
| 39 | `migrations` | 62 | 998960358 | 3 | 61 | framework | M |
| 40 | `no_conformidades` | 1 | 812298326 | 5 | 1 | repositorio | D |
| 41 | `notificaciones` | 10 | 2984108322 | 7 | 10 | repositorio | U |
| 42 | `organizacion_marcas` | 1 | 4294535244 | 13 | — (no existía) | repositorio | D |
| 43 | `organizacion_modulos` | 0 | 0 | 7 | — (no existía) | repositorio | D |
| 44 | `organizaciones` | 1 | 947409989 | 23 | — (no existía) | repositorio | D |
| 45 | `password_reset_tokens` | 1 | 613153604 | 3 | 1 | repositorio | U |
| 46 | `permisos` | 38 | 2801845177 | 5 | 38 | repositorio | D |
| 47 | `personal_access_tokens` | 0 | 0 | 10 | 0 | esqueleto Laravel (Dockerfile) | U |
| 48 | `planes_tratamiento` | 0 | 0 | 8 | 0 | repositorio | D |
| 49 | `push_suscripciones` | 1 | 3938651407 | 9 | 1 | repositorio | U |
| 50 | `riesgo_control` | 0 | 0 | 2 | 0 | repositorio | D |
| 51 | `riesgos` | 15 | 345469537 | 18 | 15 | repositorio | D |
| 52 | `role_permission` | 80 | 3613250633 | 2 | 80 | repositorio | D |
| 53 | `roles` | 6 | 2639813929 | 5 | 6 | repositorio | D |
| 54 | `sessions` | 1 | 3317275208 | 6 | 6 | repositorio | V |
| 55 | `sincronizaciones_vulnerabilidades` | 13 | 3045823834 | 9 | 13 | migración ajena (sin archivo) | S |
| 56 | `software_catalogo` | 0 | 0 | 12 | 0 | repositorio | D |
| 57 | `ubicaciones` | 12 | 2828534827 | 9 | 12 | repositorio | D |
| 58 | `user_department_scope` | 0 | 0 | 2 | 0 | repositorio | D |
| 59 | `usuarios` | 9 | 3411483258 | 21 | 9 | repositorio | U |
| 60 | `version_software_cve` | 58302 | 1221616673 | 2 | 58302 | migración ajena (sin archivo) | S |
| 61 | `versiones_software` | 48 | 9839350 | 11 | 48 | migración ajena (sin archivo) | S |
| 62 | `vulnerabilidad_tipo_activo` | 77 | 1670860449 | 2 | 77 | migración ajena (sin archivo) | D |
| 63 | `vulnerabilidades` | 34 | 2694102563 | 7 | 34 | repositorio | D |

Notas:
- `usuarios` (9) incluye 1 fila con borrado lógico (`deleted_at`): el usuario suspendido. `activos` (71) incluye 2 con borrado lógico. Los modelos Eloquent muestran 8 y 69.
- `CHECKSUM TABLE` = 0 indica una tabla vacía.
- `health_check_log` cambia cada minuto: entre las 03:22 y las 03:44 UTC pasó de 4 078 a 4 123 filas. Es el único cambio respecto al respaldo verificado del preflight (03:29 UTC).

## 5. Línea base original y cambios posteriores

Se distinguen tres momentos, todos verificables con respaldos existentes:

| Momento | Fuente | Tablas | Migraciones |
|---------|--------|-------:|------------:|
| **L0 · Original** (justo después de importar `SGSI UPTex V9.sql`) | `backups/db_20261121_112944.sql.gz` (2026-11-21 11:29, hora local) | 60 | 61 |
| **L1 · Antes de la plataforma configurable** | `backups/db_20261125_130031.sql.gz` (2026-11-25 13:00, hora local) | 60 | 61 |
| **L2 · Esta línea base** (punto de partida de la F1) | MySQL activo, 2026-11-26 03:44 UTC; volcado en `~/Respaldos/SGSI-UPTex/preflight-20261126T032900Z/bd/` | 63 | 62 |

**L0 → L1** (uso normal del sistema, sin migraciones):

| Tabla | L0 filas / CHECKSUM | L1 filas / CHECKSUM | Explicación |
|-------|---------------------|---------------------|-------------|
| `activity_log` | 534 / 616574235 | 535 / 874582462 | 1 evento nuevo (uso) |
| `usuarios` | 9 / 4246725906 | 9 / 605189526 | mismas filas; cambian campos de sesión o de acceso (uso) |
| `cache`, `sessions`, `health_check_log` | 33, 6, 3 286 | 35, 26, 3 668 | volátiles |

**L1 → L2** (migración `2026_11_25_000001`, lote 11, y uso):

| Tabla | L1 | L2 | Explicación |
|-------|----|----|-------------|
| `organizaciones`, `organizacion_marcas`, `organizacion_modulos` | no existían | 1, 1, 0 filas | **creadas** por la migración; datos por el asistente de configuración y la marca v1 (aplicada el 2026-11-25 16:50:51 UTC−6) |
| `departamentos` | 9 / 105439046 | 9 / 186665022 | mismas filas; la migración **añadió columnas** (`parent_id`, `tipo_unidad`, `descripcion`, `activo`, `orden`) |
| `migrations` | 61 | 62 | + `2026_11_25_000001` |
| `activity_log` | 535 | 542 | 7 eventos nuevos (configuración y marca, entre otros) |
| `exportaciones_log` | 13 | 14 | 1 exportación |
| `usuarios`, `password_reset_tokens` | 9, 1 | 9, 1 (otro CHECKSUM) | mismas filas; campos de uso |
| `cache`, `sessions`, `health_check_log` | 35, 26, 3 668 | 48, 1, 4 123 | volátiles |

De las 60 tablas que ya existían en L0, las **51 restantes** son **idénticas** (filas y CHECKSUM) entre L0, L1 y L2. Cambiaron 9: `activity_log`, `usuarios`, `departamentos`, `migrations`, `exportaciones_log`, `password_reset_tokens`, `cache`, `sessions` y `health_check_log`. Los conteos de L0 están en la columna correspondiente del §4.

## 6. Criterios para comparar futuras modificaciones

1. **Antes de cada migración** (F1 y F4 en especial) se toma una captura nueva con el mismo método (§8) y un respaldo nuevo. Las comparaciones de la migración se hacen contra **esa** captura, no contra esta. Esta línea base sirve para detectar cambios **no explicados** desde el punto de partida.
2. **Clase D:** filas y `CHECKSUM TABLE` iguales. Cualquier diferencia debe atribuirse a una acción identificable (bitácora o migración). Si no, se detiene.
3. **Clase U:** las filas solo pueden **aumentar** en las tablas de solo inserción (`activity_log`, `exportaciones_log`, `ia_registros_uso`). En `activity_log` los registros existentes no cambian: la huella de las filas `id ≤ 646` debe seguir valiendo `BIT_XOR(CRC32(CONCAT_WS('#', id, entidad, entidad_id, usuario_id, accion, cambios, created_at))) = 2869834155` con `COUNT(*) = 542`, calculada en una sesión con `time_zone = SYSTEM` (UTC−6). En las demás tablas U se explican las diferencias por el uso.
4. **Clase S:** se aceptan cambios si `sincronizaciones_vulnerabilidades` registra una sincronización en ese periodo.
5. **Clase V:** no se comparan; solo se verifica que la tabla existe.
6. **Clase M:** las 62 migraciones actuales siguen registradas **sin cambios** (mismo SHA-256 de su lista, tomando solo las 62 primeras por `id`). Solo se añaden migraciones nuevas, con nombre distinto a las 62.
7. **Tablas que una migración modifica a propósito** (por ejemplo `organizacion_id` en la F4): el `CHECKSUM TABLE` cambia por diseño. Se exige el mismo número de filas **y** la misma huella sobre las **columnas originales**: `BIT_XOR(CRC32(CONCAT_WS('#', <columnas originales en orden>)))`, calculada antes y después con la lista de columnas guardada (§7).
8. **Esquema:** cada migración nueva debe cambiar la huella del §2 solo en las tablas que declara. La comparación se hace por diferencia de los archivos de columnas, índices y FK (§7), no solo por el hash.
9. **Datos personales:** esta línea base no contiene datos personales (solo nombres de tablas, conteos y sumas de control).

## 7. Evidencias de verificación

En `~/Respaldos/SGSI-UPTex/preflight-20261126T032900Z/verificacion/linea-base-20261126T034444Z/` (fuera del proyecto, permisos `600`; índice `MANIFIESTO.sha256` del respaldo con 52 archivos, SHA-256 `2b402694…7614e804e`):

| Archivo | Contenido |
|---------|-----------|
| `conteos-checksum.tsv` | tabla, filas y CHECKSUM (fuente del §4) |
| `columnas.tsv`, `indices.tsv`, `fks.tsv`, `checks.tsv` | esquema completo (fuente de las huellas del §2) |
| `migraciones.txt`, `tablas.txt` | listas ordenadas |
| `historico-20261121_112944.tsv`, `historico-20261125_130031.tsv` | conteos y CHECKSUM de L0 y L1 (§5) |
| `huella-esquema.txt` | huella total |

Verificaciones cruzadas ya hechas (ver [preflight-fase-1.md](preflight-fase-1.md) §3):
- el volcado del preflight restaurado en una pila desechable reproduce **exactamente** los conteos y CHECKSUM de sus 63 tablas;
- `evidencias`, `documento_version`, `usuarios` y `activity_log` tienen el mismo CHECKSUM a las 03:05, 03:22, 03:29 y 03:44 UTC.

## 8. Consultas para reproducirla (solo lectura)

```sql
-- inventario
SELECT table_name FROM information_schema.tables
 WHERE table_schema = 'sgsi_uptex' AND table_type = 'BASE TABLE' ORDER BY 1;
-- conteos (una subconsulta por tabla) y sumas de control
SELECT 'activos', COUNT(*) FROM activos UNION ALL ... ;
CHECKSUM TABLE acciones_correctivas, activity_log, ... ;
-- esquema (fuentes de la huella)
SELECT table_name, column_name, ordinal_position, column_type, is_nullable, IFNULL(column_default,'<null>'), extra
  FROM information_schema.columns WHERE table_schema='sgsi_uptex' ORDER BY table_name, ordinal_position;
SELECT table_name, index_name, non_unique, seq_in_index, column_name
  FROM information_schema.statistics WHERE table_schema='sgsi_uptex' ORDER BY table_name, index_name, seq_in_index;
SELECT k.table_name, k.constraint_name, k.column_name, k.referenced_table_name, k.referenced_column_name, r.update_rule, r.delete_rule
  FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
    ON r.constraint_schema = k.table_schema AND r.constraint_name = k.constraint_name
 WHERE k.table_schema = 'sgsi_uptex' ORDER BY 1, 2, k.ordinal_position;
SELECT migration FROM migrations ORDER BY id;
```

```sh
# ejecutadas con `mysql -N` (salida tabulada, sin cabeceras); la contraseña se lee de la variable del contenedor
docker exec sgsi-uptex-mysql sh -c 'mysql -N -uroot -p"$MYSQL_ROOT_PASSWORD" sgsi_uptex -e "<consulta>"'
# huella: shasum -a 256 de cada salida; total = shasum de columnas+índices+FK+CHECK concatenados en ese orden
```

`CHECKSUM TABLE` lee la tabla completa con un bloqueo de lectura breve. Con estos volúmenes (la mayor tiene 58 302 filas) tarda milisegundos. Aun así, debe ejecutarse fuera de horas de uso cuando haya más datos.
