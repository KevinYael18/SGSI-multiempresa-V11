# SGSI UPTex — Pendientes para producción (priorizados)

> Fecha: 2026-11-21. Base: `auditoria-estado-actual.md`.
> **Prioridad:** P0 = sin esto no se publica · P1 = necesario el día del lanzamiento · P2 = primeras semanas · P3 = mejora.
> **¿Ahora?:** ✔ = se puede hacer ya sin depender de nadie · ✖ = depende de otra tarea o de una decisión.
> **Tú:** 🧑 = requiere tu decisión o intervención.
> Las marcadas **HECHO** se completaron y verificaron en esta sesión.

## FASE A — Bloqueantes para publicar

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| A-1 | **Elegir servidor** (VPS recomendado) | Sin servidor no hay publicación; la Mac no debe ser el servidor | `plan-despliegue-web.md` D1 | — | P0 | ✖ | 🧑 |
| A-2 | **Definir el dominio** y crear el registro DNS A | HTTPS, cookies, Sanctum, QR y la APK dependen de él | D2 | A-1 (la IP) | P0 | ✖ | 🧑 (TI de la UPTex) |
| A-3 | **Recuperar los 7 archivos que faltan** (`storage_data` de quien generó el volcado) | Esas evidencias, documentos y la foto de perfil no se pueden descargar | Auditoría §6.3 | Quien generó el `.sql` | P0 si los datos son reales | ✖ | 🧑 |
| A-4 | Confirmar el origen del volcado (16 migraciones ajenas a V9 y tablas CVE) | Evitar conflictos con migraciones futuras y saber si falta código | Auditoría §6.2 | Quien generó el `.sql` | P0 | ✖ | 🧑 |
| A-5 | SMTP de producción | Recuperación de contraseña y notificaciones | D3, `.env` del servidor | — | P0 | ✖ | 🧑 |
| A-6 | ~~Tareas programadas no registradas~~ | Las acciones correctivas vencidas nunca se notificaban | `routes/console.php`, `Dockerfile` | — | P0 | **HECHO** | — |
| A-7 | ~~Scripts de respaldo y restauración rotos por `.env`~~ | Sin respaldo no se puede migrar ni operar | `.env` (comillas en `MAIL_PASSWORD`) | — | P0 | **HECHO** | — |

## FASE B — Infraestructura

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| B-1 | ~~Configuración de producción de Compose~~ | Reinicio, logs acotados, Mailpit fuera, webroot de ACME | `docker-compose.prod.yml` | — | P0 | **HECHO** (validado con `compose config`) | — |
| B-2 | ~~Plantilla de `.env` de producción~~ | Valores seguros por defecto y guía de cada variable | `.env.production.example` | — | P0 | **HECHO** | — |
| B-3 | ~~Script de preparación del servidor~~ | Docker, cortafuegos, swap, actualizaciones | `scripts/deploy/preparar-servidor.sh` | — | P0 | **HECHO** (sintaxis; se ejecuta en el servidor) | — |
| B-4 | ~~Certificado Let's Encrypt y renovación~~ | HTTPS real (PWA, APK release, cookies Secure) | `scripts/deploy/certificado-letsencrypt.sh`, plantilla nginx | — | P0 | **HECHO** (ruta ACME probada en nginx efímero) | — |
| B-5 | Ejecutar B-3 y B-4 en el servidor | — | — | A-1, A-2 | P0 | ✖ | 🧑 (acceso SSH) |
| B-6 | Respaldo diario con copia externa | Sobrevivir a la pérdida del servidor | `scripts/deploy/respaldo-programado.sh` + cron + rclone | B-5, D4 | P1 | Script **HECHO** (probado en local); falta el destino externo | 🧑 (cuenta de almacenamiento) |
| B-7 | Monitor de disponibilidad externo | Saber si el sistema cae | UptimeRobot o similar sobre `/api/health` | D-1 | P1 | ✖ | 🧑 (cuenta gratuita) |
| B-8 | Guardar `APP_KEY` y el almacén de claves Android en el gestor institucional | Sin la clave no se descifran los datos 2FA; sin el almacén no hay actualizaciones de la APK | — | D-1, F-2 | P1 | ✖ | 🧑 |
| B-9 | Acceso SSH solo con llave y sin root | Superficie de ataque del servidor | Panel del proveedor, `sshd_config` | B-5 | P1 | ✖ | 🧑 |

## FASE C — Preparación del sistema

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| C-1 | ~~Enlaces rotos en 2 correos~~ | El botón llevaba a «página no encontrada» | `RiesgoCriticoNotification`, `AccionCorrectivaVencidaNotification` + prueba | — | P1 | **HECHO** | — |
| C-2 | ~~Build que falle si cambia el esqueleto de Laravel~~ | Evitar una imagen con el login roto | `Dockerfile` | — | P1 | **HECHO** | — |
| C-3 | ~~Rotación de `laravel.log` y nivel `info` en producción~~ | El log local ya mide 9 MB y crece sin límite | `docker-compose.prod.yml` | — | P1 | **HECHO** | — |
| C-4 | ~~Excluir la clave TLS, `android/` y volcados del contexto de Docker~~ | Higiene de secretos y velocidad del build | `.dockerignore`, `.gitignore` | — | P1 | **HECHO** | — |
| C-5 | Decidir si se activa el asistente de IA (Gemini) en producción | Los datos salen hacia Google | D5 | — | P1 | ✖ | 🧑 (institucional) |
| C-6 | Retención de `health_check_log` y `activity_log` | Crecen sin límite (3 302 filas de health hoy) | Tarea programada nueva en `routes/console.php` | Decidir cuánto tiempo se conserva la bitácora (requisito ISO de evidencia) | P2 | ✖ | 🧑 (plazo) |
| C-7 | Construcción reproducible: publicar la imagen en un registro (GHCR) o versionar el esqueleto | El build depende de Packagist el día del despliegue | `Dockerfile`, CI | — | P2 | ✔ (propuesta) | 🧑 (aprobar el cambio de proceso) |
| C-8 | CI con GitHub Actions (pruebas en cada push) | El Dockerfile lo menciona, pero no existe | `.github/workflows/ci.yml` | — | P2 | ✔ | 🧑 (aprobar) |
| C-9 | Acotar CORS al dominio final | Defensa en profundidad (hoy `*` sin credenciales: riesgo bajo) | `config/cors.php` del esqueleto (se generaría en el build) | A-2 | P3 | ✖ | — |
| C-10 | Pruebas automáticas que faltan: subida de foto de perfil, descarga y verificación de evidencias, QR, Excel de riesgos, línea de tiempo, nueva versión de documento | Hoy solo hay revisión de código de esos flujos | `tests/Feature` | — | P2 | ✔ | — |
| C-11 | Reparar `frontend/node_modules` local (binario nativo de Rollup) | `npm test` falla en la Mac; no afecta a Docker | `cd frontend && rm -rf node_modules && npm ci` | — | P3 | ✔ | 🧑 (borra una carpeta local: no lo hice sin permiso) |

## FASE D — Publicación web

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| D-1 | Primer despliegue con `scripts/deploy/desplegar.sh` | — | `plan-despliegue-web.md` §4 | B-5, A-5 | P0 | ✖ | 🧑 (acceso al servidor) |
| D-2 | Migrar los datos (respaldo de la Mac → `restore.sh` en el servidor) o arrancar vacío | Decidir qué datos van a producción | §4.1 | A-3, A-4, D-1 | P0 | ✖ | 🧑 (¿son datos reales o de prueba?) |
| D-3 | Generar las claves VAPID en el servidor | Push en navegadores y PWA | `sgsi:generar-claves-push` | D-1 | P1 | ✖ | — |
| D-4 | `verificar-produccion.sh https://<dominio>` sin `INSEGURO` | Comprobar TLS real, redirección 80→443 y cookies | — | D-1 | P0 | Script **HECHO** (23 OK en local) | — |
| D-5 | Prueba manual por módulo en navegador de escritorio y móvil | Validar con usuarios reales | Lista de §G | D-1 | P0 | ✖ | 🧑 |
| D-6 | Reimprimir las etiquetas QR de activos | El QR codifica `APP_URL`; las anteriores apuntan a localhost | Módulo Activos | D-1 | P1 | ✖ | 🧑 |

## FASE E — Preparación Android

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| E-1 | ~~Revisar la app contra V9~~ | La V9 se hizo después de la app | `android/` | — | P0 | **HECHO**: 43/43 unitarias y lint sin errores; la guardia de HTTPS funciona | — |
| E-2 | Decidir sobre las notificaciones push en el teléfono | El WebView no soporta Push API | `plan-apk-android.md` A3 | — | P1 | ✖ | 🧑 |
| E-3 | Decidir `FLAG_SECURE` | Capturas de pantalla frente a confidencialidad | A4 | — | P2 | ✖ | 🧑 |
| E-4 | Probar la app en un teléfono antes del servidor (opcional) | La APK de depuración ya no conecta con el local V9 (solo HTTPS) | `plan-apk-android.md` §7 | — | P2 | ✖ | 🧑 (autorizar el cambio en debug o esperar al servidor) |

## FASE F — Generación de la APK

| # | Tarea | Por qué | Archivos o componentes | Depende de | P | ¿Ahora? | Tú |
|---|-------|---------|------------------------|------------|---|---------|----|
| F-1 | Poner la URL de producción en `sgsi-server.properties` | Única configuración por plataforma | `android/sgsi-server.properties` | A-2, D-4 | P0 | ✖ | — |
| F-2 | Crear el almacén de claves institucional y `keystore.properties` | Firma de producción; sin ella la APK sale sin firmar | `plan-apk-android.md` §4 | A5 (custodio) | P0 | ✖ | 🧑 |
| F-3 | `assembleQa` contra el servidor real y pruebas | Validar R8 con datos reales antes de publicar | — | F-1 | P0 | ✖ | — |
| F-4 | `assembleRelease` / `bundleRelease`, verificar la firma y publicar la SHA-256 | — | — | F-2, F-3 | P0 | ✖ | — |
| F-5 | Canal de distribución (APK directa o Play) | — | A2 | F-4 | P1 | ✖ | 🧑 |

## FASE G — Validación final

| # | Tarea | Depende de | P |
|---|-------|------------|---|
| G-1 | Recorrido completo en el teléfono: login con 2FA, dashboard, alta y edición en Activos, Riesgos, Incidentes (con evidencia desde la cámara), Auditorías, Documentos (subir versión), descarga de reportes PDF y Excel, perfil (foto), cierre de sesión | F-4 | P0 |
| G-2 | Sesión tras matar el proceso; expiración (120 min); sin conexión y regreso | F-4 | P0 |
| G-3 | Android 10 (API 29) y un teléfono de otro fabricante | F-4 | P1 |
| G-4 | Seguridad: `verificar-produccion.sh` en verde; escaneo externo de TLS (SSL Labs, grado A esperado); comprobar que la APK no contiene secretos (`unzip -p app-release.apk \| strings \| grep -i -E 'password\|key='`) | D-4, F-4 | P0 |
| G-5 | Restaurar un respaldo en una máquina de prueba (simulacro) | B-6 | P1 |
| G-6 | Una semana de piloto con un grupo reducido, revisando logs y el monitor | D-5, F-5 | P1 |

## Siguiente paso concreto
**Elegir el servidor (A-1) y pedir a TI el subdominio (A-2)**, y en paralelo **pedir a quien generó el volcado su `storage_*.tar.gz` y el código del que proviene (A-3, A-4)**. Con IP y DNS listos, el despliegue es `plan-despliegue-web.md` §4 (1–2 horas), y la APK de producción se genera ese mismo día (Fase F).
