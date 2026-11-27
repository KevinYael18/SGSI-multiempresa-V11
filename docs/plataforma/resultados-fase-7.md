# Multiempresa · Resultados de la fase 7 (procesos transversales y bitácora)

**Fecha:** 2026-11-27 · **Rama:** `feature/multiempresa-f3` · **Commit:** `028aa33` · **Estado:** desplegada y verificada.

## 1. Qué cambió

Parte de la F7 ya llegó con la F5:

- caché por organización (dashboard, parámetros, matriz e IA);
- la organización viaja con cada trabajo en cola;
- scheduler por organización;
- destinatarios = miembros activos.

Lo nuevo:

| Componente | Detalle |
|------------|---------|
| Bitácora | `origen` real (`web`, `api`, `job`, `consola`) y `contexto` (método y ruta). La **IP** va en `activity_log_red` solo en peticiones HTTP. En la vista y la exportación, la IP solo aparece con `bitacora.exportar_red` (el administrador lo tiene vía `Gate::before`) |
| Retención (PD-01) | `sgsi:purgar-ip-bitacora` a diario (03:30); borra la IP con más de 12 meses; `activity_log` intacto |
| Proxies (ADR-22) | Dockerfile: `trustProxies(at: [])`. Compose: `TRUSTED_PROXIES=172.19.0.0/16` (subred actual de `sgsi_network`). `'*'` se descarta. nginx: `X-Forwarded-For $remote_addr` |
| Avisos (NOT-02) | `GET /api/v1/notificaciones/no-leidas/por-organizacion` (solo números); el selector de organización muestra «N sin leer» |

## 2. Pruebas

- Backend: **515 ✓**, 5 omitidas.
- Vitest: **140 ✓**.
- `vite build`: OK.
- `ProcesosTransversalesTest` (15 pruebas):
  - **CAC-01** y la regla arch: 0 claves de caché de dominio sin organización.
  - **JOB-01:** el scheduler procesa cada organización y notifica solo a sus responsables.
  - **JOB-02:** una organización suspendida queda sin contexto y sin datos.
  - **JOB-03:** el payload de la cola conserva la organización.
  - **NOT-01** y **NOT-02**.
  - **IP-01…04**, **REP-02:** exportación xlsx solo con eventos e IP de A.
  - **PRX-01, PRX-03 y PRX-04.**

## 3. Despliegue

| Paso | Resultado |
|------|-----------|
| Cola antes | 0 trabajos, 0 fallidos |
| Respaldo | `~/Respaldos/SGSI-UPTex/f7-despliegue-20261127T201909Z`, verificado |
| Imagen anterior | `sgsi-uptex-app:pre-f7-20261127` |
| Migraciones | ninguna |
| Contenedores | `app` recreado (variable nueva); `proxy` **reiniciado** (unos segundos) para aplicar la plantilla; MySQL y Mailpit intactos |
| Verificación | `nginx -t` OK y la plantilla generada usa `$remote_addr`; la app ve `TRUSTED_PROXIES=172.19.0.0/16`; sin violaciones de aislamiento; sondeo idéntico; las dos tareas programadas listadas; sin errores nuevos |

**PRX-02 en vivo:** se verificó en la configuración (nginx sobrescribe la cabecera) y con PRX-01. Un intento de inicio de sesión de comprobación con un correo inexistente fue rechazado por validación (422) y no dejó registro. No se hicieron más intentos para no generar registros de acceso.

**Rollback:**

1. imagen `pre-f7-20261127`;
2. revertir `docker/nginx-proxy/default.conf.template` y reiniciar el proxy.

## 4. Pendientes

- **Aviso de privacidad:** debe recoger la finalidad y la retención de la IP. Lo entrega el responsable de UPTex.
- **Si `sgsi_network` se recreara con otra subred,** hay que actualizar `TRUSTED_PROXIES`. Mientras tanto se registraría la IP del proxy: falla segura, sin suplantación.
