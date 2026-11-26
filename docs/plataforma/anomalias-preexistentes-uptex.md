# Línea base de anomalías preexistentes de archivos — UPTex

> **Propósito:** evidencia documental exigida por la decisión **P-2 / ADR-16** (aprobada con condiciones). Registra el estado de los archivos de UPTex **antes** de cualquier migración multiempresa, para que una anomalía preexistente no se confunda con una pérdida causada por la migración y para que cualquier anomalía **nueva** detenga el proceso.
> **Fecha de captura:** 2026-11-26 03:05 UTC (2026-11-25 21:05 hora del centro de México).
> **Método:** consultas `SELECT` de solo lectura a MySQL (`sgsi-uptex-mysql`) y comprobaciones de existencia y `sha256sum` de solo lectura en el contenedor `sgsi-uptex-app` (`storage/app/private` y `storage/app/public`). **No se modificó ningún archivo ni registro.**
> **Primera observación:** 2026-11-21, documentada en [docs/deployment/auditoria-estado-actual.md §6.3](../deployment/auditoria-estado-actual.md), justo después de importar `SGSI UPTex V9.sql`. La causa es que el volcado SQL se importó sin el volumen `storage_data` del entorno de origen. Las rutas y nombres no se encuentran en ningún otro lugar de `~/Downloads`.
> **Firma:** este documento debe ser aprobado por el responsable del proyecto como parte de la Fase 0 (ver el plan, criterio de inicio IF-04).

## 1. Resumen

| Categoría | Cantidad | Tratamiento en la migración |
|-----------|----------|-----------------------------|
| A. Referenciados en la BD y **ausentes** en el disco | **7** | Anomalía preexistente aceptada (P-2). **No** se considera eliminación de la migración. Se conservan sus registros y metadatos tal como están. |
| B. Referenciados y **presentes** | 7 | Se copian al nuevo prefijo y se verifica el SHA-256 antes y después |
| C. **Presentes sin referencia** en la BD (huérfanos) | 1 | Anomalía preexistente: se conserva en su lugar y **no** se mueve ni se borra; decisión posterior |

Total de archivos referenciados por la BD: 14 (8 de dominio + 6 de marca).

## 2. Categoría A — referenciados y ausentes (los 7 aprobados)

| # | Tabla | id | uuid / documento | Ruta original (`path_storage`, disco) | MIME | SHA-256 registrado | Subido o creado por (usuario id) | Dueño | Fecha de registro (UTC) |
|---|-------|----|------------------|----------------------------------------|------|--------------------|----------------------------------|-------|--------------------------|
| A1 | `evidencias` | 6 | `a1424168-8ba8-4190-887d-e69270a9c0e7` | `evidencias/ZDHX6d26f0L7vi2qOVHzxoMfvreUZZkjzAtnxJy5.png` (local) | image/png | `a7a075fc833f30e1e780030086a95d28f9f13e5dd9f045b7ac230d4f69b56f08` | 115 | Incidente id 14 | 2026-07-17 06:32:02 |
| A2 | `evidencias` | 7 | `19dab516-dd8a-4e76-b452-e158aa218d61` | `evidencias/Q0NpjD3MfzRbG8hdIHzba11sQquY3017xbxcZnaF.png` (local) | image/png | `a7a075fc…b56f08` (mismo que A1) | 121 | Incidente id 15 | 2026-07-17 06:51:50 |
| A3 | `evidencias` | 8 | `fe4d480d-eae9-46d2-aafe-c0406fb907c7` | `evidencias/yvuRctzUfLLfQvbDsKS5HPkVsRUZ7Zlkq2auIi6h.png` (local) | image/png | `a7a075fc…b56f08` (mismo que A1) | 121 | Incidente id 16 | 2026-07-17 11:43:34 |
| A4 | `documento_version` | 7 | documento `08f43ed3-7eae-4e58-b4bf-853b33268849`, v1 | `documentos/u4azZ3pFP1QBAbOxx3qExYxbuo7B2wOHqHAN2DtL.pdf` (local) | (no se registra en la tabla) | (no se registra en la tabla) | 115 | Documento id 10 | 2026-07-17 06:36:49 |
| A5 | `documento_version` | 8 | documento `cfcca088-f939-4aeb-8947-3ca33aaac28a`, v1 | `documentos/IzMwTDkD4t0bZQnfKAm2gfupZ4Q48M1OX0kbbSgQ.docx` (local) | (no se registra) | (no se registra) | 121 | Documento id 11 | 2026-07-17 11:45:24 |
| A6 | `documento_version` | 9 | documento `cfcca088-f939-4aeb-8947-3ca33aaac28a`, v2 | `documentos/6eLLpoYaJbtMVUeH74GXgkVPZyD9LUMz2IZIIC30.pdf` (local) | (no se registra) | (no se registra) | 121 | Documento id 11 | 2026-07-17 21:57:08 |
| A7 | `usuarios.foto_perfil_path` | 121 | usuario `a639ffa3-56cd-4e8b-9ab9-852c1c664d03` | `fotos-perfil/0850363d-c6eb-4cd3-9b5b-9c203de86bb4.webp` (**public**) | image/webp (por extensión) | (no se registra) | — | Usuario id 121 | `updated_at` 2026-11-20 15:09:53 |

**Observaciones:**
- A1, A2 y A3 tienen el **mismo hash registrado**: probablemente es el mismo archivo subido tres veces. Si se recupera uno, se valida contra ese hash.
- `documento_version` no guarda hash, MIME ni tamaño, así que si se recuperan A4–A6 no hay contra qué verificarlos. Su validación tendría que ser manual (fecha y autor). Por eso el diseño añade `hash_sha256` y `tamano_bytes` a `documento_version` (MT-08, diseño §19).

## 3. Categoría B — referenciados y presentes (se verificarán por hash)

| # | Referencia | Ruta (disco) | Tamaño | SHA-256 medido | ¿Coincide con el registrado? |
|---|------------|--------------|--------|----------------|------------------------------|
| B1 | `evidencias` id 10 (`990cc342-932d-4af5-b488-b73bc4dbe31a`, Incidente 17, subido por 121, 2026-11-10 14:34:28) | `evidencias/99rht64nTMj3HVMvBc8uHIr0h7B4WexeYianv8Bn.png` (local) | 75 805 B | `6c0cd58004c7c317473101b51c1f574ad5033f192d636ffc8968ffcab4213a7e` | **Sí** (= `hash_sha256` en la BD) |
| B2 | `organizacion_marcas` id 1 (v1, activa, aplicada 2026-11-25 16:50:51), variante `original` | `branding/88153503-caef-4413-a2a4-4c3ded3cbbcd/v1/original.png` (local) | 11 920 B | `4e1d8aa092c629c53a4ef4ce13296e1476b2bc3da9d7da6d98b419bc133048cf` | la BD no guarda el hash: se toma el medido como línea base |
| B3 | ídem, `principal` | `…/v1/principal.png` | 31 244 B | `de432ad75640e19357c7e94ab85e2babd2a7703ea7fafdc2ee953a6d3f59a90c` | ídem |
| B4 | ídem, `compacto` | `…/v1/compacto.png` | 27 477 B | `92309b249e68883041df880b68d90488aa078707c80d1404a6abdf0348a71c90` | ídem |
| B5 | ídem, `documento` | `…/v1/documento.png` | 29 925 B | `1df5bb921a5f223f30d5f6e8fa29c08641d568a9a10cc855db64ea090e4805b9` | ídem |
| B6 | ídem, `correo` | `…/v1/correo.png` | 14 607 B | `232b1cabb10f1c864407ef8a59b93504f638a309ace259d88202799cf233d51e` | ídem |
| B7 | ídem, `favicon` | `…/v1/favicon.png` | 3 217 B | `84e5e3740d9a9f927a3c834f7e36d8c9d786ae1fd5b0e206274a1beac347748d` | ídem |

La marca v1 la aplicó un administrador de UPTex el 2026-11-25 desde la interfaz (bitácora: `activity_log` 642 `organizacion_actualizada` y 643 `marca_aplicada`). Ya está bajo `branding/{uuid de la organización}/`, así que **no necesita moverse** (diseño §21), pero sí verificarse.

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
