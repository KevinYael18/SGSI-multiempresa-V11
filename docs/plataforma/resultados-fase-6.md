# Multiempresa · Resultados de la fase 6 (archivos)

**Fecha:** 2026-11-27 · **Rama:** `feature/multiempresa-f3` · **Commits:** `5ada9df`, `6113da2` · **Estado:** desplegada y verificada.

## 1. Qué cambió

| Antes | Ahora |
|-------|-------|
| Evidencias y documentos en `evidencias/` y `documentos/` (todas las organizaciones juntas) | Bajo `orgs/{uuid de la organización}/…` (privado). Descarga, verificación, recurso e IA **solo** sirven rutas del prefijo de la organización del registro (`RutasOrganizacion::rutaSegura`); cualquier otra ruta se trata como no disponible y se registra |
| Versiones de documento sin hash ni tamaño | Guardan `hash_sha256`, `mime_type` y `tamano_bytes` del archivo almacenado |
| Foto de perfil en `public/` (accesible sin sesión en `/storage/…`) | Privada en `usuarios/{uuid}/`, servida por `GET /api/v1/usuarios/{uuid}/foto`: la persona y quien comparte su organización activa; el resto 404; `Cache-Control: private` |
| Service worker | La nueva ruta está bajo `/api`, ya excluida (prueba añadida) |

## 2. Migración de los archivos de UPTex (`sgsi:migrar-archivos-organizacion`)

| Comprobación (plan F6) | Resultado en el entorno activo |
|------------------------|--------------------------------|
| Línea base recalculada antes de copiar | 8 archivos, idénticos a la línea base (B1–B7 y C1) |
| Ausencias referenciadas | **exactamente A1–A7**; sus rutas originales se conservan |
| Hash de cada copia = línea base | B1 `6c0cd580…` y C1 `73c2155e…`; B2–B7 sin cambios en su lugar (`branding/{uuid}`) |
| Originales | B1 original conservado en `evidencias/` (privado) |
| C1 (PD-03) | en cuarentena privada `cuarentena/public/…` con el mismo hash; ya no es público |
| Archivos en `public/` | **0** |
| Tabla de equivalencias (MT-11) | 2 filas (`evidencia` 10, `huerfano_publico`) para el rollback |
| Descarga y verificación reales de B1 (cuenta administradora u124) | 200, hash `6c0cd580…`, `integra = true` |

La verificación dejó **una** fila real en la bitácora (`integridad_verificada`, usuaria u124): fue una comprobación del despliegue, no una acción de la usuaria.

## 3. Pruebas

- Suite backend aislada: **500 ✓**, 5 omitidas.
- Vitest: **140 ✓**.
- `ArchivosOrganizacionTest` (12 pruebas):
  - **EVI-01:** subida nueva bajo el prefijo.
  - **DOC-01:** versión con hash y tamaño.
  - **EVI-02/03:** una ruta ajena da 404 y no se verifica como íntegra.
  - **ARC-01:** quién ve la foto.
  - **ARC-02:** la foto nunca va a `public/`.
  - **ANO-01/04:** las ausencias se reportan y los originales se conservan.
  - **ANO-02:** un hash distinto detiene sin cambios.
  - **ANO-03:** un huérfano privado nuevo detiene; un huérfano público va a cuarentena.
  - **ANO-04:** foto pública heredada.
  - **ANO-05:** idempotencia y `--simular`.
  - **ANO-06:** `--revertir`.
- Ensayo sobre una copia (BD y volumen de archivos): mismos resultados.
  - El rollback dejó las rutas idénticas a las de antes y 0 archivos perdidos.
  - El ensayo detectó un fallo, ya corregido: el original conservado contaba como huérfano en la segunda ejecución.

## 4. Despliegue y rollback

- **Respaldo:** `~/Respaldos/SGSI-UPTex/f6-despliegue-20261127T175325Z`, verificado.
- **Imagen anterior:** `sgsi-uptex-app:pre-f6-20261127`.
- **Migración:** solo MT-11.
- **Sondeo:** idéntico antes y después.
- **`verificar-aislamiento`:** sin violaciones.
- **Rollback:**
  1. `php artisan sgsi:migrar-archivos-organizacion --revertir` (restablece rutas y públicos);
  2. `migrate:rollback --step=1`;
  3. volver a la imagen anterior.

## 5. Desviaciones

1. **Públicos fuera de `public/`.** Los archivos públicos (C1 y las fotos heredadas) no se dejan en `public/`: se copian a privado y luego se retira el original público.
   - La regla 4 de la línea base dice «copiar, nunca mover».
   - Prevalece el criterio de aceptación de la F6: ningún dato personal en `public/`.
   - Los bytes originales quedan en privado, verificados por hash, y en el respaldo.
2. **`sgsi:verificar-aislamiento --rutas` reporta 6 rutas fuera del prefijo.** Son A1–A6: no existen y conservan su ruta original como evidencia, por regla. Es lo esperado.
3. **Borrado de originales pendiente.** Los originales privados (`evidencias/99rht…png`) solo se borrarán con un comando manual autorizado al cerrar el periodo de rollback.
