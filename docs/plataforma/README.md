# SGSI — Plataforma configurable

Evolución del SGSI UPTex hacia una plataforma que cualquier organización puede adaptar (identidad, marca, estructura, módulos y preferencias) sin tocar el código, conservando todas las funciones y datos existentes.

| Documento | Contenido |
|-----------|-----------|
| [arquitectura-configurable.md](arquitectura-configurable.md) | Arquitectura antes y después, modelo de datos, migración, API, seguridad, limitaciones y camino a multi-organización |
| [marca-dinamica.md](marca-dinamica.md) | Motor de identidad visual: análisis del logo, paleta, contraste, presets, interfaz, PDF, Excel y correo. **Cómo cambiar el logo y los colores.** |
| [modulos.md](modulos.md) | Módulos activables, dependencias, protección backend. **Cómo activar y desactivar.** |
| [guia-configuracion-organizacion.md](guia-configuracion-organizacion.md) | Instalación, asistente inicial y 3 ejemplos (institución educativa, pequeña empresa, empresa con sucursales) |
| [actualizacion-php.md](actualizacion-php.md) | PHP 8.4 → 8.5, matriz de compatibilidad, endurecimiento de PHP, CI |
| [asistente-ia-contextual.md](asistente-ia-contextual.md) | SGSI Intelligence Assistant adaptado a la organización: contexto dinámico, módulos, seguridad y pruebas |
| [auditoria-arquitectura-multiempresa.md](auditoria-arquitectura-multiempresa.md) | **Auditoría (sin implementar)** para la evolución multiempresa: inventario de 63 tablas, matriz de riesgos, arquitectura propuesta, migración de UPTex y pruebas de aislamiento |
| [diseno-arquitectonico-multiempresa.md](diseno-arquitectonico-multiempresa.md) | **Diseño (propuesta, sin implementar)** de la plataforma multiempresa: arquitectura objetivo, modelos de organización, membresías y roles, contexto, aislamiento en 5 capas, tablas, migración de UPTex y matriz de pruebas |
| [decisiones-arquitectonicas-multiempresa.md](decisiones-arquitectonicas-multiempresa.md) | Registro de decisiones (ADR-01 a ADR-20), incluidos los conflictos detectados |
| [plan-implementacion-multiempresa.md](plan-implementacion-multiempresa.md) | Plan por fases (F0 a F11) con dependencias, checklists, criterios de aceptación y rollback |
| [anomalias-preexistentes-uptex.md](anomalias-preexistentes-uptex.md) | Línea base de archivos de UPTex antes de migrar (P-2): 7 ausencias aceptadas con sus metadatos, 7 archivos con hash y 1 huérfano; reglas de detención |
| [linea-base-uptex.md](linea-base-uptex.md) | Línea base **cuantitativa** de la BD de UPTex antes de migrar (IF-06): 63 tablas con conteos, `CHECKSUM TABLE`, versión y huella del esquema, y criterios de comparación |
| [preflight-fase-1.md](preflight-fase-1.md) | Verificación de los criterios de inicio de la F1 (IF-04…IF-10), respaldo y restauración probados, y decisiones P-8…P-10 |
| [resultados-fase-1.md](resultados-fase-1.md) | **Fase 1 cerrada (2026-11-26):** membresías, contexto organizacional y selector; migraciones, pruebas, ensayos sobre copias de UPTex, intervención autorizada en el entorno activo, prueba manual en web y PWA, desviaciones y riesgos que pasan a la F2 |
| [resultados-fase-2.md](resultados-fase-2.md) | **Fase 2 desplegada (2026-11-27):** roles y permisos por organización, membresías (P-1), operador de plataforma, 2FA obligatoria con recuperación asistida (P-7), invitaciones; ensayos sobre una copia de UPTex y despliegue verificado (§16) |
| [resultados-fases-3-4-5.md](resultados-fases-3-4-5.md) | **Fases 3, 4 y 5 desplegadas (2026-11-27):** infraestructura de aislamiento, migración de datos (MT-06…MT-10) y aislamiento activo de los módulos; barrido API-01, ensayo con humo idéntico y rollback exacto, desviaciones y pendientes |
| [resultados-fase-6.md](resultados-fase-6.md) | **Fase 6 desplegada (2026-11-27):** archivos privados por organización, foto de perfil privada, migración verificada de los archivos de UPTex (A1–A7 sin cambios, C1 en cuarentena, 0 públicos) |
| [resultados-fase-7.md](resultados-fase-7.md) | **Fase 7 desplegada (2026-11-27):** IP de origen en la bitácora con purga a 12 meses, proxies de confianza sin `*`, avisos por organización; pruebas CAC/JOB/NOT/IP/PRX |
| [resultados-fase-8.md](resultados-fase-8.md) | **Fase 8 desplegada (2026-11-27):** IA aislada por organización (IA-01…05) y cuota diaria en tres niveles |
| [resultados-fase-9.md](resultados-fase-9.md) | **Fase 9 desplegada (2026-11-27):** panel de plataforma (F9a) y acceso de soporte excepcional con aprobación de la organización, solo lectura y 2 h (F9b); seudonimización (PD-06) |
| [resultados-fase-10.md](resultados-fase-10.md) | **Fase 10 cerrada (2026-11-27):** matriz con 3 organizaciones (544 ✓), INT-01 = 0, INT-02 = 0 tras corregir 2 fugas, revisión de seguridad y lo que falta antes de una segunda organización real |
| [multiempresa-v11.md](multiempresa-v11.md) | **Versión 11 (2026-11-27):** portales por organización, marca propia en correos y archivos, módulos decididos por la plataforma, PWA y APK por organización; alta de organizaciones y **despliegue en Azure** paso a paso |
| [pruebas.md](pruebas.md) | Pruebas ejecutadas, resultados, problemas corregidos y lo que no se probó |

Estado: implementado y probado en local (rama `feature/configurable-sgsi-platform`). **No desplegado** en el servidor de Azure y **sin commit**.
