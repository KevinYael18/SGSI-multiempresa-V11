# Módulos activables

> Catálogo: `app/Support/Modulos/CatalogoModulos.php` (solo módulos que existen en el código). Estado: tabla `organizacion_modulos`; sin fila = activo.

## 1. Inventario y dependencias

| Clave | Módulo | Esencial | Requiere | Datos que se conservan al desactivarlo |
|-------|--------|:--------:|----------|----------------------------------------|
| `dashboard` | Dashboard | ✔ | — | — |
| `activos` | Activos de información (ficha técnica, QR) | | — | `activos` |
| `inventario` | Inventario TI | | `activos` | edificios, laboratorios, ubicaciones, computadoras, software, mantenimientos |
| `riesgos` | Gestión y tratamiento de riesgos | | `activos` | `riesgos`, `planes_tratamiento`, `riesgo_control` |
| `incidentes` | Incidentes y evidencias | | — | `incidentes`, `evidencias`, `comentarios` |
| `auditorias` | Auditorías, hallazgos, no conformidades y acciones correctivas | | — | `auditorias`, `hallazgos`, `no_conformidades`, `acciones_correctivas` |
| `documentos` | Documentación y políticas | | — | `documentos`, `documento_version` |
| `cumplimiento` | Controles ISO/IEC 27001:2022 | | — | `controles_iso`, `clausulas_iso` |
| `reportes` | Reportes e indicadores | | — | `exportaciones_log` |
| `asistente_ia` | SGSI Intelligence Assistant | | — | conversaciones, mensajes, análisis, base de conocimiento |
| `notificaciones` | Notificaciones | ✔ | — | — |
| `usuarios` | Usuarios, roles y permisos | ✔ | — | — |
| `bitacora` | Bitácora | ✔ | — | — |
| `configuracion` | Configuración de la organización | ✔ | — | — |

Los reportes de un módulo exigen **también** su módulo de origen (`reportes/riesgos.pdf` → `reportes` + `riesgos`), y los análisis de IA exigen el módulo analizado. Así no quedan funciones a medias.

## 2. Qué significa «desactivar»

- **No** borra datos, tablas, rutas, archivos ni registros históricos. Reactivar devuelve todo tal como estaba.
- El **backend** rechaza sus endpoints con `403 MODULO_DESACTIVADO` (middleware `AsegurarModuloActivo` en 93 rutas, incluidas `/{tipo}/{id}/timeline|comentarios` y `/evidencias/{id}/…`, que se resuelven por el dueño de la evidencia).
- El dashboard deja de **calcular** sus indicadores y series; la búsqueda global no devuelve sus resultados; la tarea programada de acciones vencidas no corre si `auditorias` está inactivo.
- La interfaz lo quita del menú, de la barra móvil y del dashboard, y redirige si alguien abre su URL.
- Siguen disponibles los catálogos de solo lectura que usan los formularios (`/catalogos/*`).

## 3. Reglas de integridad

1. Los módulos **esenciales** no se desactivan (`422 MODULO_ESENCIAL`).
2. Desactivar un módulo del que dependen otros activos → `422 MODULO_DEPENDENCIA` con la lista. Con `cascada: true` se desactivan todos juntos.
3. Activar un módulo con requisitos inactivos → `422`. Con `cascada: true` se activan también los requisitos.
4. Las dependencias se resuelven de forma **transitiva**.
5. Cada cambio se registra en la bitácora con quién, cuándo, qué módulos y el estado anterior y posterior.
6. Los cambios se serializan con un bloqueo de la fila de la organización.

## 4. Instrucciones

**Administración → Organización → Módulos.** Pulsa el interruptor: el sistema muestra qué funciones dejan de estar disponibles, qué otros módulos cambiarían y cuántos registros se conservan. Confirma. El menú se actualiza al momento.

Por API (solo administrador):

```http
GET   /api/v1/organizacion/modulos/riesgos/impacto?activar=0
PATCH /api/v1/organizacion/modulos/activos   {"activo": false, "cascada": true}
```
