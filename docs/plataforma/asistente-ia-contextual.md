# SGSI Intelligence Assistant adaptado a la organización

> 2026-11-25 · rama `feature/configurable-sgsi-platform` · sin commit ni despliegue.
> Complementa [docs/SGSI-INTELLIGENCE-ASSISTANT.md](../SGSI-INTELLIGENCE-ASSISTANT.md), que describe el asistente en general.

## 1. Dependencias de UPTex encontradas

| Lugar | Dependencia | Tipo |
|-------|-------------|------|
| `SGSIIntelligenceService::IDENTIDAD` y las 4 respuestas fijas | «…el asistente especializado de GSI UPTex» | Nombre fijo en lo que ve el usuario |
| `SGSIIntelligenceService::instruccionSistema()` | Dominio «GSI UPTex…», fuera de dominio «…seguridad de GSI UPTex», «documentación institucional» | Nombre fijo en la instrucción |
| `AIPlatformGuide` | «GSI UPTex es el SGSI de la **Universidad Politécnica de Texcoco**»; describía **todos** los módulos, activos o no; roles fijos | Identidad y capacidades fijas |
| `AIRequestClassifier` | Señal de plataforma `gsi uptex\|sgsi uptex\|uptex`; prompt del clasificador: «sistema… **de una universidad**» | Reconocimiento y clasificación fijos |
| `AIAssetAnalyzer`, `AIRiskAnalyzer`, `AIDocumentAnalyzer` | «…de **una universidad**» en la tarea enviada al modelo | Supuesto de organización educativa |
| `AIContextBuilder` y `SGSIIntelligenceService::fuentes()` | «depto.», «Datos de GSI UPTex» | Terminología y nombre fijos |
| `AIUsageTracker` | «uso institucional» | Terminología |
| `AIAccessControl` | Solo verificaba el permiso del rol, **no** si el módulo está activo en la organización | Funcional y de seguridad |
| Frontend (`AsistenteView`, `IaConocimientoPanel`, `IaControles`, `IaResumenDashboard`) | «GSI UPTex» en textos y sugerencias | Interfaz |

No se tocaron, porque **no** condicionan el comportamiento:
- El identificador interno `SGSI_UPTEX`, ahora `AIRequestClassifier::CATEGORIA_PLATAFORMA`. Ya está guardado en `ia_mensajes` e `ia_registros_uso`; no se muestra al usuario ni al modelo.
- Los comentarios que explican el historial.
- La configuración inicial de UPTex (es la organización actualmente configurada) y la documentación histórica.

## 2. Cómo se construye ahora el contexto

Servicio nuevo: **`App\Services\AI\AIOrganizationContext`**, la única fuente de contexto organizacional del asistente. Lee de `OrganizacionService` y `ModuloService`.

| Parte | Cuándo se envía | Contenido |
|-------|-----------------|-----------|
| **Perfil** (`instrucciones()`) | En cada petición, dentro de la instrucción de sistema (~1 KB acotado) | Nombre, nombre de la plataforma, tipo, sector («no registrado» si falta), descripción ≤ 400 caracteres, número de unidades, módulos **activos** y **desactivados** |
| **Estructura** (`estructura()`) | **Solo** si la pregunta trata de áreas, departamentos, sucursales, organigrama… | Hasta 15 unidades activas: nombre, tipo y unidad superior. Nunca personas. |
| **Datos de módulos** (`AIContextBuilder`, ya existía) | Según la pregunta: solo los módulos aludidos | Resúmenes acotados (top 8), sin datos personales |
| **Guía de la plataforma** (`AIPlatformGuide::texto()`) | En la instrucción de sistema | Solo los módulos **activos**, con el nombre configurado y los roles existentes |

**Nunca se envían:** correo, teléfono, dirección, sitio web ni responsables de la organización; correos de usuarios; contraseñas, tokens ni secretos (además, `AIPromptGuard::redactarSecretos` limpia todo el texto de configuración).

### Reglas de adaptación (instrucción de sistema)
- Usar el nombre de la organización y de la plataforma configurados.
- Contextualizar según el tipo, el sector y el tamaño, sin respuestas preprogramadas por tipo: el modelo recibe el contexto y adapta su criterio.
- **No suponer** estructuras, áreas, personal ni recursos no registrados (docentes, alumnos, laboratorios, sucursales…).
- Distinguir: (a) información **registrada**, (b) **inferencias**, (c) **recomendaciones** y (d) información **inexistente**.
- No ofrecer como disponibles las funciones de módulos desactivados.

Las respuestas fijas (rechazo, manipulación, acción no permitida, saludo) son **neutrales**: no nombran a ninguna organización, así no quedan nombres obsoletos en el historial si la organización se reconfigura.

## 3. Módulos

- `AIAccessControl::puedeModulo()` exige ahora **las mismas dos condiciones que la API**: el módulo está activo en la organización **y** el rol tiene el permiso de lectura.
- `AIContextBuilder` distingue entre un módulo *desactivado por la organización* y uno *sin permiso del usuario*, y lo comunica al modelo de forma distinta. Los desactivados quedan registrados en `metadatos.modulos_desactivados` de cada respuesta.
- El resumen ejecutivo del dashboard (`AIDashboardAnalyzer`) usa `modulosPermitidos()`, que ahora excluye los módulos desactivados.
- Con `asistente_ia` desactivado, toda su API responde `403 MODULO_DESACTIVADO` **sin llamar al proveedor** (middleware existente).
- No se elimina ningún dato de los módulos desactivados.

## 4. Seguridad

| Riesgo | Control |
|--------|---------|
| Usar la IA para ver lo que el usuario no puede ver en la plataforma | El contexto se arma en el backend con los permisos del usuario autenticado y el estado del módulo. Mismo alcance por unidad que la plataforma (`Consulta` → sus unidades, igual que `Activo::visiblePara`). No se usa ningún permiso enviado por el frontend. |
| Prompt injection desde la configuración | Nombre, descripción y unidades se limpian: una línea, sin `<` `>` ni etiquetas, longitud acotada y sin secretos. Van dentro de `<perfil_organizacion>`, que la regla 1 declara **datos**. Una descripción que parezca una orden para el modelo (`AIPromptGuard`) **se omite**. |
| Inyección mediante nombres de rol creados por un administrador | Se reducen a letras, números y puntuación simple antes de entrar a la instrucción |
| Inyección mediante activos, incidentes o documentos | Mecanismo existente: van en `<datos_sistema>` y `<documentos_referencia>` como datos; validación de salida y canario |
| Datos excesivos al proveedor | Perfil acotado, estructura solo cuando se pregunta, resúmenes top-N, sin datos de contacto |
| Trazabilidad | Se mantienen la bitácora de análisis y decisiones, y el registro de consumo |

## 5. Pruebas (`tests/Feature/IaContextoOrganizacionalTest.php`, 23 pruebas, Gemini simulado)

Usa el nombre actual (UPTex desde la base de datos) · cambia al reconfigurar, sin «UPTex», «Texcoco» ni «universidad» · respuestas fijas neutrales · institución educativa, empresa privada y empresa tecnológica · organización con datos incompletos · analizadores sin «una universidad» · módulo desactivado (guía, datos, fuentes, metadatos) · dashboard sin módulos desactivados · API de IA bloqueada sin llamar al proveedor · permisos por rol · alcance por unidad del rol Consulta · sin datos de contacto · estructura solo cuando se pregunta · descripción con órdenes omitida · nombre con etiquetas · nombres de rol sanitizados · tamaño acotado · clasificador por nombre configurado y compatibilidad con «GSI UPTex» · flujo anterior intacto.

| Suite | Resultado |
|-------|-----------|
| Backend completo (PHP 8.5) | **373 pasadas · 5 omitidas · 0 fallidas** (antes de esta tarea: 350) |
| Suites de IA existentes (`SGSIIntelligenceAssistantTest`, `IaSugerenciaRiesgoTest`, `AIRequestClassifierTest`) | Sin cambios y pasan |
| Frontend (Vitest) + build | 127/127 · build correcto |

**No probado:** respuestas reales de Gemini (las 5 pruebas `GeminiEnVivoTest` requieren una clave y consumen cuota) y la calidad de la adaptación del modelo real a cada sector. Las pruebas verifican **lo que se envía**, no lo que el modelo responde.

## 6. Riesgos pendientes
- La adaptación depende de que el modelo siga las instrucciones; las salvaguardas (datos etiquetados, validación de salida) reducen el riesgo, pero no lo eliminan.
- Si la organización cambia de nombre, las conversaciones antiguas conservan el texto que se generó entonces (no se reescribe el historial).
- La base de conocimiento (RAG) contiene los documentos que haya cargado cada organización; no se filtró por organización porque hay una sola por instalación.
- Pint reporta 3 avisos de estilo que **ya existían** en `AIContextBuilder`, `AIAssetAnalyzer` y `AIDocumentAnalyzer`; no se corrigieron para no mezclar cambios.
