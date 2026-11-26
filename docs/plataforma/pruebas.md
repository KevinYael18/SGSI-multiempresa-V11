# Pruebas de la plataforma configurable

> Ejecutadas el 2026-11-25 en esta rama. Todas son automáticas y repetibles; se indica lo que **no** se probó.

## Cómo ejecutarlas

```bash
docker build -t sgsi-pruebas . && scripts/pruebas/backend-aislado.sh sgsi-pruebas            # backend (PHP 8.5, MySQL desechable)
cd frontend && npm ci && npx vitest run && npm run build                                     # frontend
INSEGURO=1 scripts/deploy/verificar-produccion.sh https://localhost:8443                     # verificación externa (local)
```

Las pruebas backend **nunca** se ejecutan contra la base real: `backend-aislado.sh` levanta MySQL en RAM, en una red propia, y elimina todo al terminar.

## Resultados

| Suite | Antes de la evolución | Después |
|-------|----------------------|---------|
| Backend (Pest, PHP 8.5.13) | 262 pasadas · 5 omitidas | **350 pasadas · 5 omitidas · 0 fallidas** (1361 aserciones) |
| Frontend (Vitest) | 119 | **127 pasadas · 0 fallidas** |
| Build de producción del frontend | ✔ | ✔ |
| Pint (PSR-12) en los archivos PHP nuevos | — | ✔ 32 archivos |
| Verificación externa local (HTTPS, cabeceras, cookies, exposición) | 23 OK | **23 OK · 0 fallas** |
| Migración sobre los datos reales importados | — | ✔ 320 ms; usuarios, activos, riesgos e incidentes sin cambios |

Las 5 omitidas son `GeminiEnVivoTest`: solo corren con una clave real y consumen cuota.

## Cobertura nueva (88 pruebas backend + 8 frontend)

| Área | Archivo | Qué comprueba |
|------|---------|---------------|
| A. Configuración organizacional | `OrganizacionTest` | Fila inicial UPTex; datos públicos sin campos sensibles; contexto; solo el administrador lee y escribe; persistencia; bitácora con antes y después; 7 validaciones (https, tipo, correo, zona, preferencia arbitraria, vacío, responsable inexistente); asistente |
| B. Identidad visual | `MarcaTest` | Análisis real del PNG (colores y fondo); variantes recodificadas; **no se aplica hasta confirmar**; aplicación (CSS, logos, caché inmutable, `nosniff`); bitácora con referencias, no imágenes; rechazo de texto, PHP disfrazado, SVG con `onload` y PNG truncado; tamaño mínimo y máximo; JPEG con fondo blanco; permisos; path traversal; original no servido; ajustes manuales y contraste; preset; borrador desactualizado; historial, reversión y restablecer; **PDF** (nombre, marca de agua, opacidad, tamaño); preferencia sin marca de agua; **Excel** (color del encabezado, empresa, `&G`, pie, datos sin mover); **correo de recuperación** (asunto, color, CID, sin «UPTex»); **notificaciones** (marca y alternativa textual sin logo) |
| Motor de color | `ColorMarcaTest`, `ExtractorColoresTest` | Contraste WCAG con valores conocidos; ida y vuelta HEX/RGB/HSL; ajuste de contraste conservando el matiz; escala ordenada; identidad inicial = verde UPTex y AA; estados fijos con logo rojo; efecto de cada preset; logo multicolor, de un color, con fondo blanco u oscuro, negro y monocromo; determinismo |
| C. Módulos | `ModulosTest` | Inventario real; bloqueo backend (lista, detalle, creación, timeline, comentarios) **sin borrar datos** y reactivación; 5 módulos esenciales; dependencias, impacto y cascada; reportes de un módulo inactivo; dashboard sin indicadores ni series; búsqueda; permisos; bitácora; módulo inexistente; tarea programada |
| D. Roles | `RolesConfigurablesTest` | Rol nuevo con mínimo privilegio que el backend respeta; escalada con «Administrador» (4 variantes); eliminación solo de roles adicionales sin usuarios; usuario sin permisos |
| E. Estructura | `EstructuraOrganizacionalTest` | Jerarquía (sucursal → área); clave única, formato y tipo; ciclos; unidad en uso → 409 sin borrar y desactivación; compatibilidad con los catálogos existentes; permisos |
| Seguridad del sistema | `ParametrosSeguridadTest` | El bloqueo usa los minutos configurados; no baja de 15 (5 valores inválidos); valor original si no hay configuración |
| G. Frontend | `organizacionStore.spec.js` | Identidad inicial; aplicar nombre, favicon y hoja de tema versionada sin recargar; restablecer el favicon; no duplicar la hoja; sin red; contexto de módulos y asistente; menú sin módulos inactivos; acceso a Organización |
| I. Regresión | Suites existentes | Las 262 pruebas backend y 119 frontend anteriores siguen pasando |

## Problemas encontrados y corregidos durante las pruebas

| Problema | Causa | Corrección |
|----------|-------|-----------|
| Tras aplicar la marca seguía leyéndose la anterior (dos versiones «activas») | **Error previo en `CacheVersionado::invalidar`**: con los drivers `array` y `redis`, la primera invalidación no cambiaba la versión. En producción (`database`) no ocurría. | Se fuerza la versión 2 cuando el incremento crea la clave |
| Colores «fantasma» en logos con bordes suavizados | Píxeles semitransparentes del antialiasing | Solo píxeles casi opacos y descarte de grupos < 1,5 % |
| El correo de texto plano fallaría al enviarse | Variable no definida porque la plantilla empieza con un comentario Blade | Corregido y cubierto por la prueba de correo |
| Una prueba existente de Vitest dejó de montar `RestablecerPasswordView` | La vista usa ahora el store de la organización | Se añadió Pinia al montaje de la prueba (sin cambiar lo que verifica) |
| El control de «unidad en uso» consultaba `computadoras.departamento_id` | Esa columna no existe (el departamento llega por el laboratorio) | Se eliminó la consulta |

## Lo que NO se probó

- En un navegador real: interacción visual completa, tamaños de pantalla y lector de pantalla. Las pruebas cubren lógica, API y store, no la representación visual.
- Envío real de correo a Gmail u Outlook (se verificó el HTML generado, no su visualización en esos clientes).
- La apertura del Excel en Microsoft Excel (se verificó con PhpSpreadsheet: estilos, propiedades y encabezado de impresión).
- El despliegue en el servidor de Azure.
- Varias organizaciones simultáneas (no está implementado).
