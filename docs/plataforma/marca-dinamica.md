# Motor de identidad visual (marca dinámica)

> Fuente única: `App\Services\Marca\MarcaService`. La consumen la interfaz (`tema.css`), los PDF, los Excel y los correos.

## 1. Flujo

```
Logo (PNG/JPG/WebP) ─► ProcesadorLogo ─► ExtractorColores ─► GeneradorPaleta::proponer()
     validar · recodificar · variantes     k-means con GD        primario · secundario · acento
                                │                                         │
                                └──────────► BORRADOR (no visible para usuarios) ◄── ajustes manuales y preset
                                                       │  vista previa (actual vs. nueva, claro/oscuro, WCAG)
                                              aplicar (confirmación) ─► ACTIVA ─► tema.css · PDF · Excel · correo
                                                       └─ la versión anterior pasa a ARCHIVADA (revertible)
```

## 2. Validación y procesamiento del logo (`Support/Marca/ProcesadorLogo`)

| Control | Valor |
|---------|-------|
| Formatos | PNG, JPEG y WebP, detectados por **contenido** (`finfo` + `getimagesize`; deben coincidir) |
| Tamaño | ≤ 2 MB |
| Dimensiones | 64 × 32 px como mínimo; 4000 × 4000 px como máximo (se comprueba **antes** de decodificar, para evitar bombas de descompresión) |
| Decodificación | `imagecreatefromstring` de GD. Si falla, se rechaza. |
| Lo que se sirve | **Siempre una recodificación PNG** hecha por GD: se descartan metadatos y cualquier contenido incrustado |
| Original | Se guarda en el disco privado y **nunca se sirve** |
| SVG | **No se admite.** Puede contener scripts y referencias externas, y sanearlo de forma fiable exigiría una biblioteca nueva. Decisión deliberada. |

Variantes que se generan (siempre se conserva la proporción, sin deformar):

| Variante | Límite | Uso |
|----------|--------|-----|
| `principal` | 1200 × 600 | Login, barra lateral, configuración |
| `compacto` | 512 × 160, márgenes recortados | Barra superior y barra lateral contraída |
| `documento` | 600 × 300 | Encabezado y marca de agua de los PDF; encabezado de impresión de los Excel |
| `correo` | 300 × 100 | Notificaciones por correo |
| `favicon` | 64 × 64, centrado sobre fondo transparente | Pestaña del navegador |

**No se inventa un «logo para fondo oscuro».** Si el análisis detecta un logo predominantemente oscuro (`logo_oscuro`), en modo oscuro se coloca sobre una placa clara.

## 3. Extracción de colores (`Support/Marca/ExtractorColores`) — real y determinista

1. Reduce la imagen a ≤ 120 px por lado.
2. **Fondo:** analiza el borde de la imagen. Si ≥ 60 % es transparente, el fondo es `transparente`. Si un color ocupa ≥ 50 % del borde, el fondo es `claro` u `oscuro` según su luminancia.
3. Descarta los píxeles semitransparentes (antialiasing) y los que se parecen al fondo.
4. Construye un histograma cuantizado a 4 bits por canal (≤ 4096 cubetas).
5. Aplica **k-means ponderado** (k ≤ 6) con inicialización k-means++ **determinista**, en RGB con distancia ponderada por luma.
6. Fusiona grupos casi idénticos, descarta residuos (< 1,5 %) y ordena por proporción.

Resultado guardado en el borrador: colores con su proporción, saturación y luminosidad; tipo de fondo; si es monocromo; si es oscuro; y las reglas aplicadas.

## 4. Propuesta de paleta (`GeneradorPaleta::proponer`)

| Color | Regla |
|-------|-------|
| Primario | Color cromático del logo con mayor `proporción × (0,6 + saturación)` |
| Secundario | Siguiente cromático con ≥ 25° de diferencia de matiz; si el logo tiene un solo color, su **análogo (+30°)** |
| Acento | Tercer cromático distinto; si no hay, el secundario |
| Logo monocromo | Primario = su tono oscuro dominante; si el logo es blanco, pizarra `#334155` |

**Los colores de estado no salen del logo.** Éxito `#15803D`, advertencia `#B86E00`, peligro `#C8102E` e información `#1D4ED8` son fijos: con un logo rojo, los mensajes de éxito siguen siendo verdes. Por eso la marca usa `--c-brand-accent` y **no** redefine `--c-risk` ni `--c-success`.

## 5. Contraste y accesibilidad (WCAG 2.x)

- Para botones y enlaces, el primario se **oscurece** (modo claro) o **aclara** (modo oscuro) solo en luminosidad HSL, conservando el matiz, hasta llegar a **4,5:1** (7:1 con el preset *Alto contraste*). Cada ajuste se informa en la vista previa.
- El texto sobre el primario se elige automáticamente (blanco o tinta) según el contraste.
- Se informan 8 pares: texto de botón, enlace sobre tarjeta y enlace sobre fondo de página (claro y oscuro), y secundario y acento decorativos (≥ 3:1).
- **El servidor no deja aplicar** una combinación con algún par de texto por debajo de 4,5:1.
- La información no depende solo del color: el informe muestra icono, texto («cumple» o «no cumple») y la relación numérica.

## 6. Tokens que se generan

Redefine los tokens **existentes** de `tokens.css`, así todas las vistas cambian sin tocarlas:

`--c-primary`, `--c-primary-strong`, `--c-primary-soft`, `--on-primary`, `--c-signal`, `--c-signal-soft`, `--c-lime` (secundario), `--c-lime-soft`, `--c-brand-accent`, `--c-primary-on-light`, `--focus-ring`, `--shadow-brand`, `--brand-gradient`, `--brand-stripe`, `--chart-1` y `--chart-3`. Cada uno se genera en versión clara y oscura. Además están las escalas 50–900 del primario y del secundario (en la respuesta de la API).

Alias para componentes nuevos: `--sgsi-primary`, `--sgsi-primary-hover`, `--sgsi-secondary`, `--sgsi-accent`, `--sgsi-background`, `--sgsi-surface`, `--sgsi-text`, `--sgsi-text-muted`, `--sgsi-border`, `--sgsi-focus`, `--sgsi-success`, `--sgsi-warning`, `--sgsi-danger` y `--sgsi-info`.

## 7. Presets (efecto real y verificable; lo prueba `ColorMarcaTest`)

| Preset | Efecto |
|--------|--------|
| Automática | Colores del logo tal cual (con el ajuste de contraste) |
| Corporativa | Primario más sobrio (saturación ≤ 70 %, más oscuro), secundario hacia pizarra, radios 6–14 px |
| Minimalista | Secundario = primario aclarado, acento = primario, sin franja de marca, sombras mínimas |
| Institucional | Franja de marca con los tres colores, radios contenidos |
| Moderna | Primario y acento más saturados, radios amplios (10–28 px) |
| Alto contraste | Botones y enlaces a 7:1, bordes y textos secundarios más oscuros |
| Elegante | Primario desaturado y profundo, títulos con tipografía serif (Georgia) |

## 8. Salidas

| Salida | Mecanismo | Sin marca propia |
|--------|-----------|------------------|
| **Interfaz** | `<link id="sgsi-tema" href="/api/v1/organizacion/tema.css?v=…">`. Mismo origen, compatible con la CSP; sin recargar ni recompilar. | Hoja vacía: rige `tokens.css` (UPTex) |
| **Logo en la interfaz** | Login, recuperación de contraseña, barra lateral (normal y contraída), barra superior, configuración, asistente y favicon | Logotipos empaquetados de UPTex |
| **PDF** (activos, riesgos, indicadores, bitácora) | `ReporteService::renderizarPdf` carga `paraDocumentos()` en `config('sgsi.reportes.*')`, que ya leen todas las plantillas. Logo embebido como *data URI* (dompdf nunca hace peticiones). Encabezado, franja, pie, contacto, aviso del pie, zona horaria y formato de fecha. | Exactamente los valores de `config/sgsi.php` |
| **Marca de agua PDF** | Logo `documento` con opacidad (2–20 %) y tamaño (20–80 % del ancho) configurables; se desactiva en Preferencias. No altera el contenido. | Logo de UPTex al 5 % (como antes) |
| **Excel** (activos, riesgos, indicadores, bitácora, inventario y plantilla) | `MarcaExcel::aplicar`: fila de encabezado con el primario y texto de contraste; propiedades (autor, empresa, título); **encabezado de impresión** con el logo (`&G`); pie con organización, fecha y «Página X de Y». **No se mueve ningún dato** (las importaciones siguen funcionando). | Verde UPTex y nombre de UPTex |
| **Marca de agua Excel** | Excel no tiene una marca de agua fiable en celdas. **No se simula una.** La alternativa nativa es la imagen en el encabezado de página, visible en «Diseño de página», al imprimir y al exportar a PDF. | — |
| **Correo de recuperación** | Logo como **CID** (adjunto en línea, funciona sin acceso a Internet), colores en línea, botón con texto de contraste y VML para Outlook, nombre en el asunto | Logo y colores de UPTex |
| **Notificaciones por correo** | Encabezado con logo por **URL HTTPS absoluta** (las plantillas Markdown no pueden incrustar CID); botón primario con el color de la organización; pie configurable. Sin logo o sin HTTPS: nombre de la organización como texto. Nunca usa *data URI* (Gmail recorta los mensajes de más de 102 KB). | Logotipo tipográfico UPTex (sin imágenes) |

## 9. Instrucciones: cambiar el logo y los colores

1. **Administración → Organización → Identidad visual.**
2. Arrastra el logotipo (PNG con fondo transparente da el mejor resultado). Revisa los *Colores detectados* y las reglas aplicadas.
3. Ajusta primario, secundario o acento (selector o hexadecimal) y elige un estilo. La vista previa se actualiza al momento.
4. Compara *Actual* y *Nueva* en modo claro y oscuro, y revisa la *Legibilidad*.
5. **Aplicar en toda la plataforma** y confirma. Todos los usuarios ven el cambio en su siguiente navegación; quien aplicó lo ve al instante.
6. Para volver atrás: **Historial → Restaurar**. Para volver a UPTex: **Restablecer identidad inicial**.
