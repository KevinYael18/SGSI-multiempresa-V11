# Plataforma configurable — Arquitectura

> Rama `feature/configurable-sgsi-platform` (desde `a63eddf`). Fecha: 2026-11-25.
> Índice de la documentación: [README.md](README.md).

## 1. Principio

Evolución **aditiva**: no se reescribió ningún módulo, no se eliminó ninguna columna, tabla, ruta ni registro, y la autenticación (Sanctum SPA con cookies, 2FA) no cambió. Toda la configurabilidad se apoya en mecanismos que ya existían:

| Ya existía | Se reutilizó para |
|------------|-------------------|
| Tokens CSS centralizados (`frontend/src/assets/styles/tokens.css`: `--c-primary`, `--c-lime`…) | Identidad visual dinámica: el servidor redefine esos mismos tokens |
| `config('sgsi.reportes.*')` leído por todas las plantillas PDF | Marca en los PDF: se carga desde `MarcaService` al renderizar |
| Plantillas de correo propias (`resources/views/emails`, `vendor/mail`) | Marca en los correos |
| `Bitacora::registrar()` y `diferencias()` | Auditoría de cada cambio de configuración |
| Roles, permisos (`modulo.accion`) y `Gate::before` para Administrador | Permisos de configuración y roles adicionales |
| Tabla `departamentos` (FK de activos, ubicaciones, laboratorios y alcances) | Estructura organizacional jerárquica |
| `useNavegacion.js` (menú único) y la guardia del router | Ocultar los módulos desactivados |

## 2. Antes y después

```
ANTES                                         AHORA
─────                                         ─────
Identidad UPTex fija en:                      Organizacion (1 fila) ─┬─ MarcaOrganizacion (versiones)
  tokens.css · logos en assets ·                                    ├─ ModuloOrganizacion (estado)
  config/sgsi.php · plantillas                                      └─ departamentos (+ jerarquía)
Todos los módulos siempre activos                       │
configuracion_sistema: parámetros                       ▼
  que el código NO leía                       OrganizacionService · ModuloService · MarcaService
                                                        │ (única fuente)
                                ┌──────────────┬────────┼─────────┬──────────────┐
                                ▼              ▼        ▼         ▼              ▼
                          tema.css (SPA)    PDF      Excel     Correos   Middleware AsegurarModuloActivo
                                                                          (93 rutas protegidas)
```

## 3. Decisión: una organización por instalación, preparada para varias

**Implementado:** una instancia atiende a **una** organización (fila `slug = principal`). Es lo que necesita el proyecto hoy y no exige tocar las consultas de los módulos existentes.

**Preparado para el futuro (no implementado ni probado):**
- Todas las tablas nuevas tienen `organizacion_id` y sus índices únicos lo incluyen.
- El acceso pasa por un solo punto: `OrganizacionService::actual()`. Para soportar varias organizaciones bastaría con resolverla ahí (por dominio o por usuario).
- **Lo que faltaría** para un multi-tenant real: `organizacion_id` en las tablas de dominio (activos, riesgos, incidentes…), un *global scope* por organización, aislamiento de archivos y de caché, y pruebas de aislamiento entre organizaciones. **Hoy el sistema NO aísla varias organizaciones simultáneas.**

## 4. Modelo de datos (migración `2026_11_25_000001_create_organizacion_configurable_tables`)

| Tabla | Propósito | Notas |
|-------|-----------|-------|
| `organizaciones` | Identidad institucional, contacto, responsables, zona horaria, formato de fecha, preferencias (JSON con claves fijas), estado del asistente | Se crea con la identidad de UPTex. Si ya hay usuarios, `configurada_en = now()` y el asistente **no** aparece. |
| `organizacion_marcas` | Versiones de identidad visual: `borrador` → `activa` → `archivada` | Nunca se borran: historial y reversión. Colores validados `#RRGGBB`. |
| `organizacion_modulos` | Estado activo o inactivo por módulo | **Sin fila = activo**: al migrar no cambia nada. |
| `departamentos` (+5 columnas) | `parent_id`, `tipo_unidad`, `descripcion`, `activo`, `orden` | Columnas nuevas *nullable* o con valor por defecto; los registros actuales quedan como unidades raíz activas. |

- **JSON con validación:** `preferencias` solo admite las claves de `OrganizacionService::PREFERENCIAS` (`reportes_pie`, `reportes_marca_agua`, `reportes_mostrar_contacto`, `correo_pie`). `colores`, `logos`, `analisis` y `marca_agua` los escribe solo `MarcaService`, nunca el cliente directamente.
- **Reversible:** `down()` elimina solo lo que crea la migración.

## 5. Servicios (backend)

| Clase | Responsabilidad |
|-------|-----------------|
| `Services/Organizacion/OrganizacionService` | Organización actual (en caché), actualización con bitácora, asistente inicial |
| `Services/Organizacion/ModuloService` | Estado de los módulos, impacto, cambios con dependencias (transitivas) y cascada, filtro de indicadores |
| `Support/Modulos/CatalogoModulos` | Inventario de los 14 módulos **reales**: esencial, `requiere`, datos que conserva y funciones afectadas |
| `Http/Middleware/AsegurarModuloActivo` | Protección en el backend (403 `MODULO_DESACTIVADO`) |
| `Services/Marca/MarcaService` | Motor de identidad: versiones, `tema.css`, `paraDocumentos()`, `paraCorreo()`, logos |
| `Support/Marca/{Color, ExtractorColores, GeneradorPaleta, ProcesadorLogo, MarcaExcel}` | Color y contraste, extracción del logo, paleta y presets, validación y variantes del logo, Excel. Detalle: [marca-dinamica.md](marca-dinamica.md) |
| `Support/ParametrosSistema` | Parámetros de `configuracion_sistema` que el código **sí usa**, con límites |

Los tres servicios están registrados como `scoped` (una instancia por petición o trabajo de cola).

## 6. API nueva (`/api/v1`)

| Método y ruta | Acceso | Descripción |
|---------------|--------|-------------|
| `GET /organizacion/publica` | público | Nombre, logos activos y versión del tema (sin contacto ni datos sensibles) |
| `GET /organizacion/tema.css` | público | Tokens CSS de la marca activa; caché inmutable si la URL está versionada |
| `GET /organizacion/marca/logo/{variante}` | público | `principal`, `compacto`, `documento`, `correo` o `favicon` (PNG recodificado) |
| `GET /organizacion/contexto` | autenticado | Módulos activos, estado del asistente y marca |
| `GET` y `PUT /organizacion` | admin | Identidad, contacto, responsables, zona horaria, formato de fecha y preferencias |
| `PATCH /organizacion/asistente`, `POST /organizacion/asistente/finalizar` | admin | Avance del asistente (reanudable) y cierre |
| `GET /organizacion/marca` | admin | Activa, borrador, identidad inicial, presets y límites |
| `POST /organizacion/marca/logo` | admin · 10/min | Valida, analiza y crea o actualiza el **borrador** |
| `POST /organizacion/marca/previsualizar` | admin | Tokens de una combinación sin guardarla |
| `PATCH` y `DELETE /organizacion/marca/borrador` | admin | Ajustes manuales y descarte del borrador |
| `GET /organizacion/marca/borrador/logo/{variante}` | admin | Logo del borrador (no es público) |
| `POST /organizacion/marca/aplicar` | admin | Publica el borrador (`borrador_id` evita aplicar uno reemplazado) |
| `GET /organizacion/marca/historial`, `POST /organizacion/marca/revertir/{id}`, `POST /organizacion/marca/restablecer` | admin | Historial, reversión y vuelta a la identidad inicial |
| `GET /organizacion/modulos`, `GET /organizacion/modulos/{clave}/impacto`, `PATCH /organizacion/modulos/{clave}` | admin | Catálogo, impacto y cambio (`cascada` opcional) |
| `GET`, `POST`, `PUT` y `DELETE /organizacion/unidades` | admin | Estructura organizacional (409 si la unidad está en uso) |
| `POST /roles`, `DELETE /roles/{rol}` | admin | Roles adicionales (sin permisos al crearse) |

Contratos que no cambiaron: los endpoints existentes responden igual. `GET /dashboard` añade `modulos_activos` y omite los indicadores de módulos desactivados. `GET /dashboard/graficas` mantiene sus claves y deja vacías las series de módulos inactivos.

## 7. Frontend

- `stores/organizacion.js`: identidad pública (antes de iniciar sesión), contexto (después), módulos activos y asistente. Aplica el tema cambiando el `href` de `<link id="sgsi-tema">`, **sin recargar**. No usa `localStorage`.
- `index.html` carga `/api/v1/organizacion/tema.css`: la marca se ve desde el primer pintado. Sin marca propia, la respuesta está vacía y rige `tokens.css`.
- Selectores `html:root` y `html[data-theme='dark']`: ganan en especificidad a `tokens.css` sin depender del orden de carga.
- Nuevos tokens: `--c-brand-accent` (acento **de marca**, distinto del semántico `--c-risk`), `--c-primary-on-light` y los alias `--sgsi-*` que pidió el proyecto (apuntan a los tokens existentes).
- Vistas: `views/config/OrganizacionView.vue` (pestañas Identidad, Identidad visual, Estructura, Módulos y Preferencias) y `views/config/AsistenteInicialView.vue` (8 pasos). Componentes en `components/organizacion/`.
- Navegación y router: `meta.modulo` en 18 rutas. Un módulo inactivo no aparece en el menú ni se puede abrir por URL. Si el backend responde `MODULO_DESACTIVADO`, la SPA refresca el contexto.

## 8. Seguridad de los cambios

| Riesgo | Control implementado | Prueba |
|--------|---------------------|--------|
| Usuario común cambia la configuración | Gate `gestionar-configuracion` (solo Administrador) en cada endpoint de escritura | `OrganizacionTest`, `MarcaTest`, `ModulosTest`, `EstructuraOrganizacionalTest` |
| Acceso a un módulo desactivado por URL directa | Middleware en 93 rutas, también las polimórficas (`/{tipo}/…`) y las evidencias | `ModulosTest` |
| Archivo malicioso como logo | MIME por contenido (finfo + getimagesize), decodificación GD, límites de tamaño y píxeles, **recodificación PNG**, SVG rechazado | `MarcaTest` (texto, PHP disfrazado, SVG con `onload`, PNG truncado) |
| Ruta arbitraria en `logo/{variante}` | Lista fija de variantes y ruta construida en el servidor; el original nunca se sirve | `MarcaTest` (path traversal) |
| Logo servido como HTML o script | `Content-Type: image/png`, `nosniff` y `CSP: sandbox` en la respuesta | `MarcaTest` |
| Inyección en `tema.css` | Valores generados por el servidor desde colores validados `#RRGGBB`; se eliminan `{ } ; <` | `MarcaTest` |
| Claves arbitrarias en la configuración | FormRequests con campos y preferencias en lista blanca | `OrganizacionTest` |
| Escalada creando un rol «Administrador» | Nombres de rol reservados (sin distinguir mayúsculas) e índice único | `RolesConfigurablesTest` |
| Debilitar protecciones | Bloqueo tras intentos fallidos ≥ 15 min (valor original) y validado en el backend | `ParametrosSeguridadTest` |
| Concurrencia | `lockForUpdate` de la organización; `borrador_id` al aplicar | `MarcaTest` |
| Ciclos en la jerarquía | Validación de ancestros al editar | `EstructuraOrganizacionalTest` |
| Pérdida de datos | Desactivar nunca borra; una unidad en uso no se elimina (409) | `ModulosTest`, `EstructuraOrganizacionalTest` |
| Secretos en la bitácora | `Bitacora` omite claves sensibles; los cambios de marca guardan **referencias** a archivos, no imágenes | `MarcaTest` |

## 9. Limitaciones conocidas (honestas)

- **Una sola organización por instalación** (ver §3).
- **Idioma:** solo español. No se añadió una opción de idioma porque no habría traducciones reales detrás.
- **Zona horaria y formato de fecha** se aplican a la fecha de generación de PDF y Excel. La zona horaria interna de la aplicación sigue siendo `America/Mexico_City` (la fija el Dockerfile) para no alterar registros históricos.
- **Asistente de IA:** ~~dependía de «GSI UPTex»~~ **resuelto**: ahora usa el contexto de la organización configurada ([asistente-ia-contextual.md](asistente-ia-contextual.md)).
- **Manifest de la PWA** (`frontend/public/manifest.webmanifest`): nombre e icono fijos de UPTex. El título y el favicon de la pestaña sí cambian. Un manifest dinámico requiere coordinarlo con el Service Worker.
- **App Android:** el icono y el nombre del lanzador se compilan en la APK. El contenido (que es la SPA) sí usa la marca configurada.
- `politica_retencion_evidencias_dias` (en `configuracion_sistema`) sigue **sin uso** en el código. No se expuso en el asistente.
- Las vistas existentes se conservaron. La evolución visual se concentró en las pantallas nuevas y en la identidad dinámica; no se rediseñaron módulos que ya funcionaban.
