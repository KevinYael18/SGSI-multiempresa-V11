# Línea base de anomalías preexistentes de archivos — UPTex

> **Propósito:** evidencia documental exigida por la decisión **P-2 / ADR-16** (aprobada con condiciones). Registra el estado de los archivos de UPTex **antes** de cualquier migración multiempresa, para que una anomalía preexistente no se confunda con una pérdida causada por la migración y para que cualquier anomalía **nueva** detenga el proceso.
> **Fecha de captura:** 2026-11-26 03:05 UTC (2026-11-25 21:05 hora del centro de México).
> **Método:** consultas `SELECT` de solo lectura a MySQL (`sgsi-uptex-mysql`) y comprobaciones de existencia y `sha256sum` de solo lectura en el contenedor `sgsi-uptex-app` (`storage/app/private` y `storage/app/public`). **No se modificó ningún archivo ni registro.**
> **Primera observación:** 2026-11-21, documentada en [docs/deployment/auditoria-estado-actual.md §6.3](../deployment/auditoria-estado-actual.md), justo después de importar `SGSI UPTex V9.sql`. La causa es que el volcado SQL se importó sin el volumen `storage_data` del entorno de origen. Las rutas y nombres no se encuentran en ningún otro lugar de `~/Downloads`. La evidencia ruta por ruta de que las ausencias son anteriores a cualquier cambio está en el [§7](#7-evidencia-de-que-a1a7-son-preexistentes-revisión-11).
> **Zona horaria de las fechas:** ver el [§8](#8-zona-horaria-de-las-fechas-revisión-11). Las fechas de las tablas son las que devuelve el MySQL de este entorno, que opera en **hora del centro de México (UTC−6)**. **No** son UTC.
> **Revisión 1.1 (2026-11-26):** correcciones de redacción autorizadas por el responsable (preflight F1, IF-04). Se corrigió la etiqueta de zona horaria, se añadió el equivalente UTC, se precisó el alcance y se añadieron la evidencia de preexistencia y el registro de aprobación. **No cambió ningún dato, hash, ruta ni identificador** de la revisión 1.0.
> **Firma:** **aprobado** por el responsable del proyecto el 2026-11-26 para la planificación de la migración (ver el [§9](#9-registro-de-aprobación)).

## 1. Resumen

| Categoría | Cantidad | Tratamiento en la migración |
|-----------|----------|-----------------------------|
| A. Referenciados en la BD y **ausentes** en el disco | **7** | Anomalía preexistente aceptada (P-2). **No** se considera eliminación de la migración. Se conservan sus registros y metadatos tal como están. |
| B. Referenciados y **presentes** | 7 | Se copian al nuevo prefijo y se verifica el SHA-256 antes y después |
| C. **Presentes sin referencia** en la BD (huérfanos) | 1 | Anomalía preexistente: se conserva en su lugar y **no** se mueve ni se borra; decisión posterior |

Total de archivos referenciados por la BD: 14 (8 de dominio + 6 de marca).

## 2. Categoría A — referenciados y ausentes (los 7 aprobados)

| # | Tabla | id | uuid / documento | Ruta original (`path_storage`, disco) | MIME | SHA-256 registrado | Subido o creado por (usuario id) | Dueño | Fecha de registro (hora del servidor, UTC−6) | Equivalente UTC |
|---|-------|----|------------------|----------------------------------------|------|--------------------|----------------------------------|-------|-----------------------------------------------|-----------------|
| A1 | `evidencias` | 6 | `a1424168-8ba8-4190-887d-e69270a9c0e7` | `evidencias/ZDHX6d26f0L7vi2qOVHzxoMfvreUZZkjzAtnxJy5.png` (local) | image/png | `a7a075fc833f30e1e780030086a95d28f9f13e5dd9f045b7ac230d4f69b56f08` | 115 | Incidente id 14 | 2026-07-17 06:32:02 | 2026-07-17 12:32:02 |
| A2 | `evidencias` | 7 | `19dab516-dd8a-4e76-b452-e158aa218d61` | `evidencias/Q0NpjD3MfzRbG8hdIHzba11sQquY3017xbxcZnaF.png` (local) | image/png | `a7a075fc…b56f08` (mismo que A1) | 121 | Incidente id 15 | 2026-07-17 06:51:50 | 2026-07-17 12:51:50 |
| A3 | `evidencias` | 8 | `fe4d480d-eae9-46d2-aafe-c0406fb907c7` | `evidencias/yvuRctzUfLLfQvbDsKS5HPkVsRUZ7Zlkq2auIi6h.png` (local) | image/png | `a7a075fc…b56f08` (mismo que A1) | 121 | Incidente id 16 | 2026-07-17 11:43:34 | 2026-07-17 17:43:34 |
| A4 | `documento_version` | 7 | documento `08f43ed3-7eae-4e58-b4bf-853b33268849`, v1 | `documentos/u4azZ3pFP1QBAbOxx3qExYxbuo7B2wOHqHAN2DtL.pdf` (local) | (no se registra en la tabla) | (no se registra en la tabla) | 115 | Documento id 10 | 2026-07-17 06:36:49 | 2026-07-17 12:36:49 |
| A5 | `documento_version` | 8 | documento `cfcca088-f939-4aeb-8947-3ca33aaac28a`, v1 | `documentos/IzMwTDkD4t0bZQnfKAm2gfupZ4Q48M1OX0kbbSgQ.docx` (local) | (no se registra) | (no se registra) | 121 | Documento id 11 | 2026-07-17 11:45:24 | 2026-07-17 17:45:24 |
| A6 | `documento_version` | 9 | documento `cfcca088-f939-4aeb-8947-3ca33aaac28a`, v2 | `documentos/6eLLpoYaJbtMVUeH74GXgkVPZyD9LUMz2IZIIC30.pdf` (local) | (no se registra) | (no se registra) | 121 | Documento id 11 | 2026-07-17 21:57:08 | **2026-07-18** 03:57:08 |
| A7 | `usuarios.foto_perfil_path` | 121 | usuario `a639ffa3-56cd-4e8b-9ab9-852c1c664d03` | `fotos-perfil/0850363d-c6eb-4cd3-9b5b-9c203de86bb4.webp` (**public**) | image/webp (por extensión) | (no se registra) | — | Usuario id 121 | `updated_at` 2026-11-20 15:09:53 (última actualización del registro del usuario; **no** es la fecha de subida de la foto, que no se guarda) | 2026-11-20 21:09:53 |

**Observaciones:**
- A1, A2 y A3 tienen el **mismo hash registrado**: probablemente es el mismo archivo subido tres veces. Si se recupera uno, se valida contra ese hash.
- `documento_version` no guarda hash, MIME ni tamaño, así que si se recuperan A4–A6 no hay contra qué verificarlos. Su validación tendría que ser manual (fecha y autor). Por eso el diseño añade `hash_sha256` y `tamano_bytes` a `documento_version` (MT-08, diseño §19).
- Sobre la exactitud de las fechas de julio (A1–A6) respecto al momento real de la subida, ver el [§8](#8-zona-horaria-de-las-fechas-revisión-11): se conocen con certeza como instantes almacenados, pero la configuración horaria del entorno de origen en julio de 2026 no puede verificarse.

## 3. Categoría B — referenciados y presentes (se verificarán por hash)

| # | Referencia | Ruta (disco) | Tamaño | SHA-256 medido | ¿Coincide con el registrado? |
|---|------------|--------------|--------|----------------|------------------------------|
| B1 | `evidencias` id 10 (`990cc342-932d-4af5-b488-b73bc4dbe31a`, Incidente 17, subido por 121, 2026-11-10 14:34:28 UTC−6 = 20:34:28 UTC) | `evidencias/99rht64nTMj3HVMvBc8uHIr0h7B4WexeYianv8Bn.png` (local) | 75 805 B | `6c0cd58004c7c317473101b51c1f574ad5033f192d636ffc8968ffcab4213a7e` | **Sí** (= `hash_sha256` en la BD) |
| B2 | `organizacion_marcas` id 1 (v1, activa, aplicada 2026-11-25 16:50:51 UTC−6 = 22:50:51 UTC), variante `original` | `branding/88153503-caef-4413-a2a4-4c3ded3cbbcd/v1/original.png` (local) | 11 920 B | `4e1d8aa092c629c53a4ef4ce13296e1476b2bc3da9d7da6d98b419bc133048cf` | la BD no guarda el hash: se toma el medido como línea base |
| B3 | ídem, `principal` | `…/v1/principal.png` | 31 244 B | `de432ad75640e19357c7e94ab85e2babd2a7703ea7fafdc2ee953a6d3f59a90c` | ídem |
| B4 | ídem, `compacto` | `…/v1/compacto.png` | 27 477 B | `92309b249e68883041df880b68d90488aa078707c80d1404a6abdf0348a71c90` | ídem |
| B5 | ídem, `documento` | `…/v1/documento.png` | 29 925 B | `1df5bb921a5f223f30d5f6e8fa29c08641d568a9a10cc855db64ea090e4805b9` | ídem |
| B6 | ídem, `correo` | `…/v1/correo.png` | 14 607 B | `232b1cabb10f1c864407ef8a59b93504f638a309ace259d88202799cf233d51e` | ídem |
| B7 | ídem, `favicon` | `…/v1/favicon.png` | 3 217 B | `84e5e3740d9a9f927a3c834f7e36d8c9d786ae1fd5b0e206274a1beac347748d` | ídem |

La marca v1 la aplicó un administrador de UPTex el 2026-11-25 desde la interfaz (bitácora: `activity_log` 642 `organizacion_actualizada`, 16:45:16, y 643 `marca_aplicada`, 16:50:51, ambas en hora del servidor UTC−6). Los archivos `v1/*.png` tienen fecha de modificación 2026-11-25 16:46 −0600, lo que es consistente con la bitácora. Ya está bajo `branding/{uuid de la organización}/`, así que **no necesita moverse** (diseño §21), pero sí verificarse.

## 4. Categoría C — presentes sin referencia (huérfanos)

| # | Ruta (disco) | SHA-256 | Observación |
|---|--------------|---------|-------------|
| C1 | `fotos-perfil/2470f1eb-ebb2-49c4-91d8-0b7689a54f6c.webp` (**public**) | `73c2155eaea4202213e94abd3314f7af41c2f955ba53445e7d37ec1196b9ee4e` | Ya presente el 2026-11-21 (auditoría de despliegue). Ningún usuario la referencia: es una foto anterior de los datos previos a la importación. **Es accesible públicamente** (disco `public`): riesgo de privacidad bajo pero real. Al pasar las fotos a privado (F6), **no** se mueve ni se borra automáticamente; se decide aparte (pendiente PD-03). |

## 5. Reglas de uso de esta línea base durante la migración

1. **Se permite continuar** si el conjunto de ausencias referenciadas es **exactamente** {A1…A7}.
2. **Se detiene** si:
   - aparece cualquier ausencia referenciada adicional (anomalía nueva);
   - el SHA-256 de cualquier B1…B7 difiere de esta tabla;
   - un archivo presente de esta línea base desaparece;
   - aparece un huérfano nuevo, salvo los que cree la propia copia de la migración, que se registran en su tabla de equivalencias.
3. Los registros A1…A7 **no se borran ni se modifican**; solo reciben `organizacion_id = 1` como el resto de su tabla. Su `path_storage` se reescribe al nuevo prefijo **solo** si el archivo se recupera; si no, se conserva la ruta original como evidencia.
4. La migración de archivos **copia** y nunca mueve ni sobrescribe los originales. Solo se borran tras cerrar el periodo de rollback, con un comando manual autorizado.
5. Esta línea base se recalcula con el mismo método inmediatamente antes de F4 y de F6. Las diferencias respecto a este documento se reportan y se resuelven antes de continuar.
6. **Alcance de las reglas 2 y 5** (precisión de la revisión 1.1): se aplican a los archivos de `storage/app/private` y `storage/app/public`, **excluidos** los `.gitignore`. Los archivos de sistema que están en la raíz del volumen `storage_data` quedan **fuera del alcance** de esta línea base y no cuentan como huérfanos: `storage/app/.app_key` (clave de cifrado, se respalda por separado) y `storage/app/.gitignore`. Su presencia se verifica en el procedimiento de respaldo (IF-05), no aquí.

## 6. Consultas utilizadas (reproducibles, solo lectura)

```sql
SELECT id, uuid, evidenciable_type, evidenciable_id, subido_por, path_storage, mime_type, hash_sha256, created_at FROM evidencias ORDER BY id;
SELECT v.id, v.documento_id, d.uuid, v.numero_version, v.creado_por, v.path_storage, v.created_at
  FROM documento_version v JOIN documentos d ON d.id = v.documento_id ORDER BY v.id;
SELECT id, uuid, foto_perfil_path, updated_at FROM usuarios WHERE foto_perfil_path IS NOT NULL;
SELECT id, version, estado, logos, aplicada_en FROM organizacion_marcas;
```

```sh
# En sgsi-uptex-app (lectura): existencia, tamaño y hash de cada ruta; listado de archivos físicos
test -f storage/app/private/<ruta> && sha256sum storage/app/private/<ruta> && stat -c %s storage/app/private/<ruta>
find storage/app/private storage/app/public -type f ! -name .gitignore
```

## 7. Evidencia de que A1–A7 son preexistentes (revisión 1.1)

La auditoría del 2026-11-21 (§6.3) solo registró **conteos** (3 de 4 evidencias, 3 de 3 versiones, 1 de 1 foto). La correspondencia **ruta por ruta** se comprobó el 2026-11-26, en modo lectura, con los respaldos que ya existían en `backups/` (carpeta del proyecto ignorada por Git):

| Respaldo (hora local del equipo, UTC−6) | Qué demuestra |
|-------------------------------------------|---------------|
| `db_20261121_112944.sql.gz` (11 minutos después de importar `SGSI UPTex V9.sql`) | la BD ya referenciaba **exactamente** las 8 rutas de dominio de esta línea base: A1–A7 y B1 |
| `storage_20261121_112944.tar.gz` | el volumen contenía **solo** B1, C1, `.app_key` y tres `.gitignore`; ninguno de A1–A7 |
| `storage_20261121_113524`, `storage_20261121_135909` y `storage_20261125_130031` | los cuatro tar de storage son **idénticos** (mismo SHA-256): ningún archivo apareció ni desapareció entre la importación y la configuración de la marca |
| B1 y C1 extraídos del tar del 2026-11-21 | SHA-256 iguales a los de las tablas B y C (`6c0cd580…`, `73c2155e…`) |
| `.app_key` del 2026-11-21 frente al volumen actual | mismo hash (se compararon solo hashes, sin leer la clave) |

B2–B7 aparecieron después, el 2026-11-25 a las 16:46 (UTC−6), al aplicar la marca desde la interfaz (§3).

**Conclusión:** A1–A7 faltaban desde la importación del volcado. No se deben a ningún cambio posterior.

Verificación de consistencia al cerrar la revisión 1.1 (2026-11-26 03:43 UTC): los 12 archivos del volumen activo tienen el mismo SHA-256 que el respaldo verificado del preflight (`~/Respaldos/SGSI-UPTex/preflight-20261126T032900Z`), y `CHECKSUM TABLE` de `evidencias`, `documento_version`, `usuarios` y `organizacion_marcas` es igual al de la captura de las 03:05 UTC. Ver [preflight-fase-1.md](preflight-fase-1.md) §2 y §3.

## 8. Zona horaria de las fechas (revisión 1.1)

**Qué se sabe con certeza (verificado el 2026-11-26):**
- Las columnas de fecha usadas (`created_at`, `updated_at` y `aplicada_en`) son de tipo **`TIMESTAMP`**: MySQL guarda un instante absoluto y lo muestra según la zona de la sesión.
- El MySQL de este entorno tiene `time_zone = SYSTEM`, con el sistema en `CST` (`TZ: "America/Mexico_City"` en `docker-compose.yml`), y la aplicación usa `America/Mexico_City`. En noviembre y en julio de 2026 equivale a **UTC−6**: México no aplica horario de verano desde 2022.
- El volcado `SGSI UPTex V9.sql` incluye `SET TIME_ZONE='+00:00'`: los `TIMESTAMP` viajaron en UTC y la importación **conservó el instante**.
- Los valores de este documento se leyeron en la zona del servidor. El equivalente UTC se obtuvo con `SET time_zone = '+00:00'` sobre los mismos registros. Ambos se muestran en las tablas.

**Qué no puede verificarse:**
- Las fechas de **julio de 2026** (A1–A6) las generó el **entorno de origen**, antes del primer commit de este repositorio (2026-11-10). No hay evidencia de su configuración horaria (zona de la aplicación y de MySQL) en julio de 2026. Si estaba bien configurado, el instante guardado es correcto. Si no lo estaba, el instante puede estar desplazado por un número entero de horas.
- Por lo tanto, las fechas A1–A6 son **certeras como dato almacenado**, pero su correspondencia con el momento real de la subida **no está garantizada**. Esto no afecta a la línea base: la identificación de A1–A7 se basa en ids, uuids y rutas, no en fechas.
- Las fechas de noviembre (A7, B1, B2–B7 y la bitácora 642 y 643) se generaron en este entorno, con la configuración verificada, y son fiables. Las de B2–B7 coinciden además con la fecha de modificación de los archivos.

## 9. Registro de aprobación

| Campo | Valor |
|-------|-------|
| Documento aprobado | `anomalias-preexistentes-uptex.md`, revisión 1.1 (captura del 2026-11-26 03:05 UTC; correcciones del 2026-11-26) |
| Aprobado por | responsable del proyecto |
| Fecha | 2026-11-26 |
| Forma | autorización escrita en la sesión de trabajo del preflight F1: «Una vez corregido el documento y comprobada su consistencia con los respaldos y las evidencias disponibles, considera aprobada la línea base de anomalías preexistentes para la planificación de la migración.» |
| Condición | cumplida: correcciones aplicadas solo a la redacción (§§2, 3, 5, 7, 8) y consistencia comprobada (§7) |
| Alcance de la aprobación | A1–A7 como anomalías preexistentes aceptadas; B1–B7 y C1 como línea base de verificación; reglas del §5 |
| Validez | la línea base se **recalcula** antes de F4 y de F6 (§5.5). Cualquier diferencia se reporta y detiene el proceso. |
