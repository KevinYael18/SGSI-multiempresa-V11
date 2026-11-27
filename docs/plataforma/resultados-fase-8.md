# Multiempresa · Resultados de la fase 8 (IA)

**Fecha:** 2026-11-27 · **Commit:** `7c43bb3` · **Estado:** desplegada y verificada.

- **Aislamiento.** Conversaciones, análisis, base de conocimiento (RAG) y registros de uso ya se filtraban por la organización activa desde la F5 (scope y L4). La caché `ia-doc-texto` va por organización desde la F5.
- **Cuota diaria en tres niveles** (diseño §26):
  1. plataforma: `IA_TOKENS_DIARIOS_GLOBAL`, suma de todas las organizaciones;
  2. organización activa: `IA_TOKENS_DIARIOS_ORGANIZACION`, por defecto 2 000 000, igual que el antiguo límite global, así que UPTex no nota cambios;
  3. persona en esa organización.
- **Pruebas IA-01…05** (`IaMultiempresaTest`, 5 pruebas):
  - con `Http::fake` se revisa el **contenido de cada prompt** enviado desde A (chat, pregunta directa por B, *prompt injection* y análisis del dashboard): 0 apariciones de datos de B;
  - el RAG de A no devuelve fragmentos de B;
  - la cuota agotada de A no bloquea a B;
  - el límite de plataforma suma todas las organizaciones.
- **Suite:** 520 ✓ y 5 omitidas.
- **Despliegue:**
  - respaldo `f8-despliegue-20261127T202336Z`, verificado;
  - imagen anterior `pre-f8-20261127`;
  - sin migraciones;
  - sondeo idéntico y sin violaciones.
