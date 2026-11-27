# Multiempresa · Resultados de las fases 3, 4 y 5

**Fecha:** 2026-11-27 · **Rama:** `feature/multiempresa-f3` (desde la F2 `170685c`) · **Estado:** desplegadas en el entorno activo y verificadas.

Commits:

| Commit | Fase | Contenido |
|--------|------|-----------|
| `cf16efc` | F3 | Infraestructura de aislamiento (inactiva): trait, scope, contexto de plataforma, reglas, caché por organización, jobs, comando de integridad, detector y mapa único |
| `71643e0` | F4 | MT-06…MT-09 (aditivas) y `sgsi:completar-metadatos-archivos` |
| `bbc25f8` | F5 | Aislamiento activo en los módulos y MT-10 (restricciones) |

## 1. Qué cambió para el usuario

- **Nada visible en UPTex.** El ensayo y el sondeo del entorno activo dan las mismas cifras y los mismos códigos de respuesta antes y después (§5).
- Por dentro, cada dato de dominio pertenece a una organización. Desde ahora una organización nueva **no puede ver, modificar ni relacionar** datos de otra: lo impiden el modelo (L2), la autorización (L4) y la base de datos (L3).

## 2. F3 · Infraestructura de aislamiento

| Pieza | Función |
|-------|---------|
| `PerteneceAOrganizacion` + `OrganizacionScope` | filtro global *fail-closed* (sin organización → excepción, nunca «todas»); alta con la organización del servidor; `organizacion_id` inmutable; `UPDATE`/`DELETE` por clave incluyen la organización |
| `ContextoOrganizacion::comoPlataforma()` | único modo sin filtro, restringido por prueba de arquitectura |
| `ExisteEnOrganizacion`, `UnicoEnOrganizacion`, `MiembroDeOrganizacion` | validación dentro de la organización activa |
| `CacheOrganizacion` | claves y versiones por organización |
| `ConContextoOrganizacional` + `RestablecerContextoOrganizacional` | jobs con organización explícita; descarte si la organización no es operable |
| `sgsi:verificar-aislamiento` | integridad de solo lectura (columnas, nulos, relaciones cruzadas, polimórficas, rutas) |
| `MapaOrganizacional` | lista única de tablas y relaciones (la usan el comando, el detector y las migraciones) |

## 3. F4 · Migración de datos

| Migración | Contenido |
|-----------|-----------|
| MT-06 | `organizacion_id` nullable e índice en 35 tablas |
| MT-07 | asignación de todos los datos a la organización única (aborta si hay ≠ 1); catálogos de amenazas y vulnerabilidades quedan **globales** (NULL) |
| MT-08 | bitácora: `ambito`, `origen`, `acceso_soporte_id`, `contexto`; tabla `activity_log_red` (IP purgable, PD-01); metadatos de evidencias y versiones |
| MT-09 | `organizacion_controles`: copia verificada de los 93 estados |
| MT-10 | `NOT NULL` + FK a `organizaciones`; `UNIQUE(organizacion_id, id)` en 11 padres; 9 únicos por organización; 19 FK compuestas; alcance por unidad ligado a la membresía |

`sgsi:completar-metadatos-archivos` (activo): **1 archivo completado, 6 ausentes** (quedan en NULL, como manda la línea base), 0 con hash distinto. Nunca sobrescribe ni toca archivos.

## 4. F5 · Aislamiento activo

- **Trait en 30 modelos.** `Amenaza` y `Vulnerabilidad` son **mixtos**: lo global es de solo lectura para las organizaciones y lo propio de una organización no lo ve otra.
- **Pivotes** (`activo_control`, `riesgo_control`, `computadora_software`, `user_department_scope`): se escriben y filtran con la organización (`withPivotValue`).
- **Controles ISO:**
  - el catálogo sigue siendo global;
  - el estado se guarda en `organizacion_controles` (modelo `OrganizacionControl` y scope `EstadoControlDeOrganizacion`);
  - un control sin fila cuenta como `no_implementado`.
- **Validaciones:**
  - todos los `exists:` sobre tablas organizacionales usan ahora `ExisteEnOrganizacion`;
  - todos los `Rule::unique` filtran por organización;
  - las amenazas y vulnerabilidades admiten las globales.
- **Bitácora:**
  - la organización la fija el servidor;
  - una organización solo lee la suya;
  - los eventos de **cuenta** sin organización activa (login, 2FA, suspensión por el operador) se registran en **cada organización donde la persona es miembro**; sin membresías quedan como evento de plataforma.
- **Cola:**
  - la organización viaja en el payload de **todo** trabajo (`ContextoEnCola`) y se restaura al terminar;
  - el scheduler recorre las organizaciones operables;
  - las notificaciones van solo a miembros activos de la organización del evento.
- **Cachés por organización:** dashboard, parámetros, matriz de riesgo y texto de documentos para la IA.
- **L4:** `Gate::before` niega cualquier registro de otra organización aunque el rol tenga el permiso.
- **Orden de middleware:** `AsegurarCuentaActiva` → `ResolverOrganizacionActiva` → `SubstituteBindings`. Así el *route model binding* resuelve siempre dentro de la organización activa: un id de otra organización da 404.
- **Catálogo de personas y KPI de usuarios:** solo miembros de la organización.

## 5. Verificación

| Prueba | Resultado |
|--------|-----------|
| Suite backend aislada | **488 ✓**, 5 omitidas (antes 451 en la F2) |
| `AislamientoModulosTest` | 13 pruebas, todas ✓ (detalle abajo) |
| Ensayo en copia restaurada | migración OK, sin violaciones y 93/93 controles; humo de lectura **idéntico** F2↔F5 (conteos, KPI, cumplimiento, matriz, pivotes); rollback a la huella exacta de la F2 (`f43ef86d`); re-ejecución idéntica (`bc5ceede`) |
| Entorno activo | `verificar-aislamiento --exigir-columnas`: sin violaciones; sondeo 9 cuentas × 12 rutas **idéntico** antes/después; filas sin cambios salvo `cache`, `health_check_log` y `migrations`; 64 FK `_org_`; cola vacía; sin errores nuevos en el log |

Las 13 pruebas de `AislamientoModulosTest`:

- **API-01, barrido de rutas:** recorre todas las rutas con un modelo aislado con el id de otra organización y comprueba que responden 404/403 y que el dato no cambia.
- **API-01, listados:** recorre todas las rutas GET de listado, búsqueda, dashboard y catálogo; ninguna muestra datos de otra organización.
- **ACT, RIE, INC, AUD y DOC.**
- **Timeline y comentarios.**
- **Padre ajeno:** relacionar con un padre de otra organización da 422.
- **L3:** una FK compuesta rechaza el hijo.
- **L4:** `Gate` niega el registro.
- **CTL:** estado de control por organización.
- **Catálogos mixtos.**
- **UNI:** catálogo de personas y unidades.
- **Bitácora.**
- **JOB:** el contexto viaja con el trabajo.
- **INT-01.**

## 6. Despliegue

| Paso | Resultado |
|------|-----------|
| Respaldo verificado | `~/Respaldos/SGSI-UPTex/f5-despliegue-20261127T173449Z`: BD, `storage`, `logs` y git OK (restauración aislada) |
| Imagen anterior | `sgsi-uptex-app:pre-f5-20261127` |
| Migraciones | solo las 5 de la F4 (archivos de la imagen = repositorio; pendientes = esperadas) |
| Contenedor | solo `sgsi-uptex-app`; proxy, MySQL y Mailpit sin reinicio |

**Rollback** (si hiciera falta):

1. `migrate:rollback --step=5`, ensayado y exacto;
2. volver a la imagen `pre-f5-20261127`.

## 7. Desviaciones respecto al plan

1. **MT-10 se aplicó con la F5, no con la F4.** Con `NOT NULL` y sin el trait activo, cualquier alta fallaba. F3, F4 y F5 se desplegaron juntas en una sola ventana.
2. **Corrección de orden de middleware** (no prevista): el *binding* corría antes de fijar la organización. Sin la corrección, la F5 habría devuelto errores en todas las rutas con modelo.
3. **Parámetros de seguridad sin organización** (bloqueo por login fallido, cuenta global): se aplica el valor **más estricto** de todas las organizaciones. Nunca se debilita.
4. **`TieneUuidPublico` en modelos con id numérico** (riesgos, auditorías, laboratorios…): **aplazado**. El scope ya da 404 a ids ajenos y API-01 lo prueba. El id solo permite enumerar la propia organización. Cambiarlo exige rehacer rutas del frontend.
5. **Columna `controles_iso.estado_implementacion`:** queda como legado sin uso. Se retira con autorización tras la F10.
6. **Pruebas adaptadas sin debilitar criterios:**
   - el código de prueba tiene un contexto por defecto (A);
   - cada petición HTTP de prueba empieza sin contexto, como en producción;
   - las aserciones que miran otra organización usan `comoPlataforma()`;
   - los controles se crean con `establecerEstado()`.

## 8. Pendientes

| Pendiente | Fase |
|-----------|------|
| Archivos privados bajo `orgs/{uuid}/`, foto huérfana C1 a cuarentena (PD-03), `sw.js` | F6 |
| IP en `activity_log_red`, purga a 12 meses (PD-01), `TRUSTED_PROXIES` y `X-Forwarded-For` | F7 |
| Cuotas de IA por organización | F8 |
| Panel de plataforma y accesos de soporte (PD-04/05/06) | F9 |
| Matriz con 3 organizaciones y revisión de seguridad | F10 |
| Crear 2 operadores con 2FA; avisar a u115 y u121 sobre la 2FA | usuario |

**No crear una segunda organización real antes de cerrar la F6** (archivos) y la F7 (bitácora con IP y proxies).
