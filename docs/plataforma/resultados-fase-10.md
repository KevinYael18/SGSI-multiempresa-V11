# Multiempresa · Resultados de la fase 10 (seguridad, aislamiento y regresión)

**Fecha:** 2026-11-27 · **Commit:** `37b0d52` · **Estado:** cerrada; correcciones desplegadas.

## 1. Resultado

| Criterio (plan F10, diseño §35) | Resultado |
|---------------------------------|-----------|
| Matriz con 3 organizaciones (A, B y C, fábricas del diseño §34) | **544 ✓**, 5 omitidas (antes de la multiempresa eran 373 + 127) |
| INT-01 (`sgsi:verificar-aislamiento --exigir-columnas`) | **0** en la suite y en el entorno activo, después de cada despliegue |
| INT-02 (detector de consultas sobre toda la suite) | **0**, tras corregir 2 fugas reales (§2) |
| R-01 (suite con una sola organización, sin cambiar expectativas funcionales) | verde |
| R-02 (migración sobre una copia de UPTex) | en cada fase: conteos y huellas iguales; humo de lectura idéntico entre la F2 y la F5 |
| R-03 (los administradores de UPTex siguen administrando) | sondeo: u124 con acceso completo; u115 y u121 en enrolamiento 2FA (P-7) |
| R-04 (web y PWA: login, sesión, descarga) | **pendiente: prueba manual del usuario** |
| CI | job `aislamiento` en `.github/workflows/ci.yml`, que falla si INT-02 > 0 (sin push: no se ha ejecutado en GitHub) |

## 2. Hallazgos de INT-02 (corregidos)

| # | Hallazgo | Gravedad | Corrección |
|---|----------|----------|------------|
| H-1 | `ModuloService::impacto()` contaba los registros de **todas** las organizaciones al mostrar el impacto de desactivar un módulo (fuga de volumen de datos) | media | se cuenta solo la organización activa; prueba de regresión |
| H-2 | El asistente de IA metía en el prompt los **nombres de rol de todas las organizaciones** | media | solo los roles de la organización activa; prueba de regresión (IA) |
| H-3 | `refresh()`/`fresh()` y la restauración de modelos en jobs usan consultas sin scope | baja (el registro ya era de la organización) | se añade `organizacion_id`; en un job sin organización la restauración falla (fail-closed) |
| H-4 | UPDATE del pivote de software por id | baja | se añade la organización de la fila |

**Lista blanca del detector:** acceso por clave o token a tablas organizacionales por construcción (`roles`, membresías, marca, módulos, invitaciones), además de las piezas de aislamiento y los comandos de operador.

## 3. Revisión de seguridad (OWASP ASVS V4, control de acceso)

| Control | Evidencia | Estado |
|---------|-----------|--------|
| Denegar por defecto | scope fail-closed; contexto obligatorio; un job sin organización no lee datos | cerrado |
| IDOR entre organizaciones | API-01: barrido de **todas** las rutas con un modelo de otra organización → 404/403; L4 en `Gate::before`; FK compuestas (L3) | cerrado |
| Escalada a plataforma | `plataforma.*` excluido de `Gate::before`; operador con 2FA obligatoria; sin membresía no hay datos (PLT-02) | cerrado |
| Soporte | SOP-01…14 | cerrado |
| Archivos | rutas `orgs/{uuid}` validadas al servir; foto privada; 0 archivos en `public/` | cerrado |
| Bitácora | por organización; IP purgable a 12 meses; la IP solo con permiso | cerrado |
| Proxies | sin `*`; nginx sobrescribe `X-Forwarded-For` | cerrado (PRX-02 verificado en la configuración) |
| Caché | claves por organización; regla arch | cerrado |
| IA | prompts revisados por contenido (IA-01…05 y H-2) | cerrado |
| Riesgo aceptado | ids numéricos en algunas rutas: solo permiten enumerar la propia organización (el resto da 404) | aceptado, pendiente de aprobación escrita del usuario |
| Riesgo aceptado | `sgsi_network` recreada con otra subred → se registraría la IP del proxy | aceptado (falla segura) |

## 4. Qué falta para crear una segunda organización REAL

1. **R-04:** prueba manual en web y PWA (login, sesión, descarga de evidencia, foto de perfil, selector de organización).
2. Crear **al menos 2 operadores** con 2FA (PD-02).
3. Aviso de privacidad de cada organización con la finalidad y la retención de la IP (F7).
4. Aceptar por escrito los riesgos del §3.
5. **F11** (no ejecutada):
   - procedimiento de alta documentado para operadores;
   - exportación por organización (restaurar una sola);
   - actualizar `scripts/deploy/desplegar.sh` (vaciar la cola y verificar el aislamiento después del despliegue).
