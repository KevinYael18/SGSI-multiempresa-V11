# SGSI UPTex V9 — Auditoría del estado actual

> Fecha: 2026-11-21 · Rama `feature/mobile-pwa` (sin commits nuevos; último commit `aac9bb0`, «SGSI UPTex V8»).
> Método: lectura del código, ejecución de las suites de pruebas y consultas de solo lectura al sistema en ejecución.
> **Regla del documento:** «verificado» significa que se ejecutó aquí. Lo que solo se leyó en el código dice «revisado en código».

---

## 1. Resumen ejecutivo

| Pregunta | Respuesta |
|----------|-----------|
| ¿Funciona en local? | **Sí.** Contenedores sanos; `scripts/deploy/verificar-produccion.sh` da 23 OK y 0 fallas contra `https://localhost:8443`. |
| ¿Pasan las pruebas? | Backend **262 OK, 5 omitidas, 0 fallas**. Frontend **119/119**. Android **43/43** unitarias y lint sin errores. Detalle en §8. |
| ¿Está listo para Internet? | **El código casi sí; la infraestructura no existe.** Faltan servidor, dominio, certificado real, SMTP de producción y respaldos fuera del servidor. Ver `lista-pendientes-produccion.md`. |
| ¿Está lista la app Android? | **Construida y probada en el emulador** (proyecto Kotlin nativo en `android/`). Falta la URL HTTPS de producción y el almacén de claves para firmarla. |
| Hallazgo más importante | **De 8 archivos que referencia la base importada, faltan 7** (3 evidencias, 3 documentos y 1 foto de perfil). El volcado `.sql` no contiene archivos. Ver §6.3. |

## 2. Arquitectura real

**Laravel 12 (API REST) + SPA Vue 3 compilada, servidas desde el mismo origen.** No es un monolito Blade ni dos servicios separados.

```
Internet ──HTTPS──> proxy (nginx:alpine)  TLS, cabeceras de seguridad, CSP, gzip
                      │  80: solo redirige a HTTPS (+ reto Let's Encrypt)
                      ▼
                    app (php:8.4-apache + supervisord)
                      ├─ Apache: /api/* → Laravel ;  /, /assets/* → SPA (public/index.html)
                      ├─ queue:work      (cola en base de datos: notificaciones y correos)
                      └─ schedule:work   (tareas programadas)
                      ▼
                    mysql (8.0)          volumen mysql_data
                    volúmenes: storage_data (evidencias, documentos, fotos, APP_KEY), logs_data
mailpit (solo desarrollo): buzón SMTP de pruebas en http://localhost:8025
```

- **Comunicación frontend ↔ backend:** axios con `baseURL=/api` en el mismo origen. Autenticación **Sanctum SPA con cookies**: `GET /sanctum/csrf-cookie` → `POST /api/v1/login` (+ `POST /api/v1/login/2fa` si aplica) → cookie de sesión `HttpOnly`, `Secure` y `SameSite=Lax` (120 min) y `XSRF-TOKEN`. No usa tokens Bearer.
- **Cómo se construye la imagen** (`Dockerfile`, 3 etapas): Node 20 compila la SPA. Luego Composer **descarga el esqueleto oficial de Laravel 12** (`create-project`) y fusiona encima el código del repositorio: el repo no versiona `artisan`, `bootstrap/` ni `config/*.php` salvo `config/sgsi.php`. La imagen final usa PHP 8.4 y Apache.
  - Consecuencia: la imagen depende de Packagist en el momento de construirla y de varios `sed` sobre archivos del esqueleto. **Se añadió una verificación que detiene el build si algún parche no se aplica** (§9).
- **Móvil:** PWA (manifest y Service Worker escrito a mano en `frontend/public/`) y app **Android nativa en Kotlin** que carga el mismo origen en un WebView. Ver `plan-apk-android.md`.

## 3. Backend

| Elemento | Estado real |
|----------|-------------|
| Laravel | `laravel/framework ^12.0` (bloqueado en `composer.lock`) |
| PHP | `^8.2` en composer.json; la imagen usa **8.4** |
| Extensiones | pdo_mysql, gd (jpeg, webp, freetype), zip, bcmath, intl, exif, opcache |
| Dependencias clave | `laravel/sanctum` 4, `barryvdh/laravel-dompdf` 3 (PDF), `phpoffice/phpspreadsheet` 5 (Excel), `simplesoftwareio/simple-qrcode` 4 (QR en SVG), `pragmarx/google2fa` 8 (2FA TOTP), `minishlink/web-push` 9 (Web Push VAPID), `darkaonline/l5-swagger` 11 (documentación OpenAPI, bloqueada en el proxy) |
| Rutas | `routes/api_v1.php` (montado como `routes/api.php`): ~150 endpoints bajo `/api/v1`, más `/api/health`. `routes/web.php` responde con la SPA a cualquier ruta GET y con 404 JSON a `/api/*` inexistente. `routes/console.php` contiene las tareas programadas (**nuevo**, §9). |
| Controladores | 36 en `app/Http/Controllers/Api/V1` |
| Middleware | `auth:sanctum` + `AsegurarCuentaActiva` (bloquea cuentas suspendidas); `statefulApi()` y `trustProxies('*')` inyectados en `bootstrap/app.php` durante el build |
| Autorización | 13 Policies + roles y permisos en BD (`roles`, `permisos`, `role_permission`) + alcance por departamento (`user_department_scope`). Los controladores sin `authorize()` delegan en FormRequest (`MarcarLeidaRequest`), en servicios (`Gate::authorize` en Timeline; `can('viewAny')` en Búsqueda) o filtran por el usuario actual. Revisado en código. |
| Validación | 43 FormRequests. Subidas: documentos `pdf,doc,docx,xls,xlsx,xlsm` ≤ 20 MB; evidencias `jpg,jpeg,png,pdf,mp4` ≤ 20 MB; foto de perfil `jpg,png,webp`, recodificada con GD. |
| Limitación de peticiones | Login y 2FA 10/min; recuperación de contraseña, perfil, 2FA, IA, push e importación con límites propios |
| Servicios | 26 servicios + `Services/AI` (asistente con Gemini, RAG y clasificador) + `Services/WebPush` |
| Modelos | 40, 61 migraciones aplicadas (45 en el repo; las otras 16 vienen de la base importada, §6.2) |
| Colas | Driver `database`; `NotificarPorEventoDominio` (ShouldQueue) envía notificaciones en el sistema, por correo y push |
| Programador | `NotificarAccionesVencidasJob`, diario a las 07:00. **Antes de esta auditoría no estaba programado** (§9). |
| Correo | SMTP. Plantillas institucionales en `resources/views/emails`. La recuperación de contraseña es síncrona y construye el enlace solo con `APP_URL` (protección contra envenenamiento de Host). |
| Integraciones externas | **Google Gemini** (opcional, `GEMINI_API_KEY`); **servicios Web Push** del navegador (FCM y Mozilla); **SMTP**; Google Fonts (CSS desde el navegador) |
| Archivos | Disco `local` (`storage/app/private`): evidencias y documentos privados, descargados por un controlador con autorización y hash SHA-256 verificable. Fotos de perfil en `storage/app/public`. |

## 4. Frontend

| Elemento | Estado real |
|----------|-------------|
| Framework | Vue `^3.5.45`, vue-router 4 (history), Pinia 2, axios 1, Chart.js 4, Vite 5. Vitest 1 para pruebas. |
| Vistas | 30 vistas en 15 módulos, cargadas bajo demanda (lazy) |
| Sesión | Store `auth` (Pinia) + guardia de rutas que redirige a `/login?redirect=…` |
| Variables | `VITE_API_BASE_URL` y `VITE_APP_URL` vacías = mismo origen (correcto para producción) |
| Build | Verificado: `npm run build` en Node 20; bundle principal de 205 KB (77 KB gzip) y gráficas de 211 KB (73 KB gzip), cargadas bajo demanda |
| PWA | Manifest, iconos, `sw.js` (no guarda en caché `/api`, `/sanctum` ni `/storage`), página sin conexión, aviso de actualización y Web Push |
| Móvil | `viewport-fit=cover`, áreas seguras y detección de la app Android (`src/pwa/entorno.js`). Descarga de inventario por URL directa en lugar de `blob:`, que el WebView no puede descargar. |
| Entorno local | El `node_modules` de esta Mac no tiene el binario nativo `@rollup/rollup-darwin-arm64`, así que `npm test` falla en la Mac. Las pruebas se ejecutaron en un contenedor `node:20`. No se modificó `node_modules`. |

## 5. Inventario de funcionalidades

Clasificación:
- **FUNCIONAL** = implementada y con pruebas automáticas que pasaron hoy.
- **PRUEBAS** = implementada y revisada en código, sin prueba automática de ese flujo o sin prueba manual en esta sesión.
- **CONFIG** = requiere configuración para producción.
- **PARCIAL** = implementada a medias.
- **NO IMPL.** = no existe.

| Módulo | Estado | Evidencia y notas |
|--------|--------|-------------------|
| Login, logout, sesión Sanctum | FUNCIONAL | Pruebas de feature; verificación externa (cookie Secure, HttpOnly y SameSite; 401 sin sesión) |
| Autenticación en dos pasos (TOTP + códigos de recuperación) | FUNCIONAL | `DosFactoresTest`. Los secretos se cifran con `APP_KEY`. |
| Recuperación de contraseña por correo | FUNCIONAL · CONFIG | `RecuperacionPasswordTest`. Necesita un SMTP real. El log muestra envíos fallidos el 12, 13 y 16 de noviembre por la configuración de correo. |
| Suspensión de cuentas | FUNCIONAL | `SuspensionCuentaTest` |
| Usuarios (alta, edición, suspensión, restablecer 2FA) | FUNCIONAL | Pruebas sobre `/api/v1/usuarios` |
| Roles y permisos (6 roles, 38 permisos) | FUNCIONAL | Edición de permisos probada. `GET /permisos` no tiene prueba propia. |
| Perfil (datos, contraseña, foto) | PRUEBAS | Datos y contraseña con pruebas. **La subida de foto no tiene prueba automática.** |
| Activos de información y clasificación (criticidad CIA) | FUNCIONAL | `ActivoTest`, `CriticidadActivoCalculatorTest`, ficha técnica |
| QR de activo | PRUEBAS · CONFIG | Genera un SVG con `APP_URL/activos/{uuid}`. Sin prueba automática. **Las etiquetas impresas antes de fijar el dominio apuntarán a la URL equivocada.** No hay escáner de QR en la app (no hace falta cámara para esta función). |
| Inventario (edificios, laboratorios, ubicaciones, computadoras, software, mantenimientos) | FUNCIONAL | `InventarioTest`. Importación y exportación Excel con pruebas. **En la base importada estas tablas están vacías.** |
| Evaluación de riesgos (matriz 5×5, sugerencias de impacto y probabilidad) | FUNCIONAL | `RiesgoTest`, calculadoras y `MatrizRiesgoResolverTest` |
| Tratamiento de riesgos | FUNCIONAL | Tabla `planes_tratamiento`; notificación de riesgo crítico |
| Controles ISO 27001:2022 (93 controles, 7 cláusulas) y cumplimiento | FUNCIONAL | `ControlIsoTest`, `ComplianceCalculatorTest`. `/cumplimiento/resumen` sin prueba propia. |
| Incidentes (ciclo de estados, evidencias, comentarios) | FUNCIONAL | `IncidenteTest`, `EstadoIncidenteTransicionesTest`, `ComentarioTest` |
| Evidencias (subida, descarga, verificación de hash) | PRUEBAS | La subida está cubierta en incidentes; **descarga y verificación sin prueba automática**. Verificado hoy que la descarga sin sesión da 401. |
| Auditorías, hallazgos, no conformidades | FUNCIONAL | `AuditoriaTest` |
| Acciones correctivas (planes de acción) | FUNCIONAL | Cierre probado. **El aviso de vencimiento estaba roto (nunca se programaba); corregido y probado hoy.** |
| Documentación (versiones, aprobación, vencimiento) | FUNCIONAL | `DocumentoTest`. Subir una nueva versión no tiene prueba propia. |
| Reportes PDF y Excel (activos, riesgos, indicadores, bitácora) | FUNCIONAL | `ReportesPdfTest`; Excel de riesgos sin prueba propia |
| Dashboard e indicadores | FUNCIONAL | `DashboardTest` |
| Bitácora (activity_log, exportación) | FUNCIONAL | Pruebas sobre `/bitacora` |
| Búsqueda global y línea de tiempo | FUNCIONAL · PRUEBAS | Búsqueda con pruebas; línea de tiempo sin prueba propia |
| Notificaciones en el sistema | FUNCIONAL | `NotificacionTest` |
| Notificaciones por correo | FUNCIONAL · CONFIG | **Los enlaces de 2 correos llevaban a «página no encontrada»; corregido hoy** (§9). Necesita SMTP. |
| Notificaciones push (Web Push) | FUNCIONAL · CONFIG | `WebPushTest`. Requiere claves VAPID en producción y HTTPS. **No funciona dentro del WebView de Android** (ver `plan-apk-android.md`). |
| Configuración del sistema | FUNCIONAL | Pruebas sobre `/configuracion` |
| Asistente de IA (chat, RAG, análisis de activos, incidentes, auditorías, documentos y dashboard) | FUNCIONAL · CONFIG | Pruebas con el proveedor simulado; las 5 pruebas en vivo se omiten a propósito. Requiere `GEMINI_API_KEY` y **autorización institucional para enviar datos a Google**. |
| Health check | FUNCIONAL | `/api/health` (BD, cola, storage) |
| Base de datos de CVE (`cves`, `versiones_software`, …) | NO IMPL. en V9 | Las tablas y ~75 mil filas vienen de la base importada, pero **el código V9 no las usa** (§6.2) |
| iOS | NO IMPL. | Arquitectura documentada en `docs/mobile/ios-implementation.md`; pausada |
| Pruebas end-to-end en un servidor real | NO IMPL. | No hay servidor |

## 6. Base de datos

### 6.1 Motor y estado
- MySQL **8.0.46**, utf8mb4 y `utf8mb4_unicode_ci`. 60 tablas, con claves foráneas e índices definidos en las migraciones.
- Datos actuales (importados el 2026-11-21 desde `~/Downloads/SGSI UPTex V9.sql`): 9 usuarios, 6 roles, 71 activos, 15 riesgos, 4 incidentes, 3 auditorías, 2 documentos, 93 controles ISO, 534 registros de bitácora.
- Respaldo de la base anterior a la importación: `backups/antes_import_V9_20261121_111814.sql`.

### 6.2 Diferencias entre la base importada y el código
- La base tiene **61 migraciones registradas** y el repositorio, 45. Las 16 de más (CVE, versiones de software, valores manuales de riesgo, etc.) vienen de **otra rama del sistema** que no está en este código.
- Las columnas extra tienen valores por defecto o aceptan NULL, así que **el código V9 funciona con ellas** (verificado: suite completa y sistema en ejecución).
- Riesgo: si alguien añade más adelante una migración con el mismo nombre que una de esas 16, Laravel la considerará aplicada y no la ejecutará. **Hay que confirmar con quien generó el volcado de qué código proviene.**

### 6.3 Archivos que faltan (bloqueante para los datos reales)
La base referencia 8 archivos y **solo 1 existe** en el volumen `storage_data` de esta Mac:

| Tipo | Faltan |
|------|--------|
| Evidencias | 3 de 4 |
| Versiones de documentos | 3 de 3 |
| Fotos de perfil | 1 de 1 |

Al descargarlos, el sistema responde «El archivo de esta evidencia ya no está disponible». No están en ningún otro lugar de `~/Downloads`. **Hay que pedir a quien generó el volcado una copia de su volumen `storage_data`** (lo genera `scripts/backup.sh` como `storage_*.tar.gz`).

### 6.4 Datos que deben persistir
`mysql_data` (toda la información) y `storage_data` (evidencias, documentos, fotos y **`.app_key`**). `logs_data` es prescindible.

### 6.5 Riesgos de pérdida y estrategia de respaldo
| Riesgo | Mitigación |
|--------|-----------|
| Perder la `APP_KEY` (solo vive en `storage_data/.app_key`) | Se pierden los secretos 2FA y las sesiones. Guardarla en el gestor de contraseñas institucional y en `.env` del servidor. Hoy ningún usuario tiene 2FA activo. |
| Respaldos solo en el mismo servidor | `scripts/deploy/respaldo-programado.sh`: diario, verificado, con retención y copia externa opcional con rclone |
| `backup.sh`, `restore.sh` y `validate-environment.sh` no funcionaban | **Corregido hoy** (§9) |
| `health_check_log` (3 302 filas) y `activity_log` crecen sin límite | Bajo impacto hoy. Definir una política de retención (pendiente C-6). |

## 7. Preparación para producción

### 7.1 Seguridad
| Aspecto | Estado | Detalle |
|---------|--------|---------|
| `APP_ENV` y `APP_DEBUG` | ✔ | `production` / `false` (verificado en tiempo de ejecución) |
| `APP_KEY` | ⚠ | Persistente en el volumen, no en `.env`. Ver §6.5. |
| Secretos | ✔ en Git · ⚠ en local | Ni `.env`, ni certificados, ni claves están en el historial de Git (verificado). El `.env` local contiene la contraseña de aplicación de Gmail y la clave de Gemini: **no deben copiarse al servidor; generar credenciales nuevas allí**. |
| HTTPS | ✔ local · ✖ producción | TLS 1.2/1.3 y HSTS; el puerto 80 solo redirige. En local el certificado es autofirmado. |
| Cookies y sesión | ✔ | `Secure`, `HttpOnly`, `SameSite=Lax`, driver `database`, 120 min |
| CSRF | ✔ | Sanctum (`XSRF-TOKEN`) |
| CORS | ✔ (bajo) | `allowed_origins=*` sin credenciales: no permite peticiones autenticadas desde otro origen. Se puede acotar al dominio final. |
| CSP y cabeceras | ✔ | CSP estricta (`script-src 'self'` + 1 hash), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP (verificado) |
| Exposición | ✔ | `/.env`, `/docs`, `/api/documentation` y logs no son accesibles. Sin versiones en las cabeceras (verificado). |
| MySQL | ✔ | Sin puerto publicado; usuario de la app limitado a su base |
| Subidas | ✔ | Validación de tipo y tamaño; almacenamiento privado; descarga autorizada |
| Logs | ⚠ | `laravel.log` mide 9 MB (canal `single`, sin rotación) y nivel `debug`. Corregido para producción en `docker-compose.prod.yml`. |
| `php.ini` | ⚠ menor | `session.cookie_secure=0`. No afecta: Laravel gestiona sus propias cookies con `Secure`. |

### 7.2 Funcionamiento
- Procesos: Apache, `queue:work` y `schedule:work` (supervisord), verificados en ejecución.
- Migraciones automáticas en cada arranque (`migrate --force`; solo aplica las pendientes).
- Persistencia: los 3 volúmenes de §6.4.
- Sin CI: el comentario del Dockerfile menciona `.github/workflows/ci.yml`, pero **la carpeta no existe**.

### 7.3 Rendimiento
- OPcache activo con `validate_timestamps=0`; `config`, `route` y `view` en caché; gzip en el proxy; recursos de Vite con hash y caché del SW.
- Cola, caché y sesión en MySQL: suficiente para una institución (decenas o cientos de usuarios). Redis no es necesario ahora.
- Móvil: carga diferida por vista. La consulta de notificaciones cada 30 s se pausa en segundo plano en Android (mejora E1 de `docs/mobile`).

### 7.4 Infraestructura necesaria
Un servidor Linux con Docker (2 vCPU y 4 GB de RAM recomendados; 2 GB + swap como mínimo), IP pública, un dominio o subdominio con DNS, los puertos 80 y 443 abiertos, un SMTP institucional y almacenamiento externo para respaldos. Comparativa de proveedores en `plan-despliegue-web.md`.

## 8. Pruebas ejecutadas en esta sesión

| Suite | Cómo | Resultado |
|-------|------|-----------|
| Backend (Pest) | Contenedor efímero con MySQL en RAM y red propia (sin tocar la base real) | Antes de los cambios: **258 OK, 5 omitidas**. Después: **262 OK, 5 omitidas, 0 fallas** (+4 pruebas nuevas). |
| Frontend (Vitest) | Contenedor `node:20` sobre una copia del código | **119/119**; build de producción correcto |
| Android | `./gradlew testDebugUnitTest lintDebug` | **43/43**; lint 0 errores (2 avisos de versiones nuevas de AGP) |
| Android: guardia de release | `assembleRelease` sin URL y con `http://` | Falla con un mensaje claro en ambos casos (correcto) |
| Verificación externa | `INSEGURO=1 scripts/deploy/verificar-produccion.sh https://localhost:8443` | **23 OK, 1 aviso (puerto no estándar), 0 fallas** |
| Plantilla nginx | Contenedor nginx efímero | `nginx -t` correcto; el reto ACME responde 200; el resto redirige con 301 |
| Respaldo | `scripts/backup.sh` y `scripts/deploy/respaldo-programado.sh` | Dump de 60 tablas + tar de storage, ambos verificados |
| **No ejecutado** | Instrumentadas de Android (requieren emulador), pruebas en un teléfono físico, pruebas en un servidor real, envío real de correo | — |

## 9. Cambios realizados en esta sesión

| Archivo | Cambio | Motivo |
|---------|--------|--------|
| `routes/console.php` (nuevo) | Programa `NotificarAccionesVencidasJob` a diario a las 07:00 | `schedule:list` mostraba «No scheduled tasks»: las acciones vencidas nunca se marcaban ni se notificaban. Hoy afectaría a 0 acciones (no se envía ningún correo). |
| `Dockerfile` | `COPY routes/console.php`; verificación de que los parches al esqueleto se aplicaron | Un `sed` sin coincidencia no falla: el build podía salir con el login roto |
| `app/Notifications/RiesgoCriticoNotification.php`, `AccionCorrectivaVencidaNotification.php` | El botón del correo lleva a `/riesgos` y `/acciones-correctivas` | Enlazaban a `/riesgos/{id}` y `/acciones-correctivas/{id}`, que no existen en la SPA. Ahora coinciden con las notificaciones push. |
| `tests/Feature/TareasProgramadasTest.php`, `NotificacionEnlacesCorreoTest.php` (nuevos) | 4 pruebas de regresión | — |
| `.env` (local, no versionado) | `MAIL_PASSWORD` entre comillas simples; **el valor no cambió** (verificado comparando el hash de lo que recibe Docker) | Sus espacios hacían fallar `backup.sh`, `restore.sh` y `validate-environment.sh` |
| `docker/nginx-proxy/default.conf.template` | El puerto 80 atiende `/.well-known/acme-challenge/` | Necesario para Let's Encrypt; el resto sigue redirigiendo |
| `.dockerignore` | Excluye `android/`, `.idea`, certificados, `docker/certbot` y volcados `.sql` | No enviar al builder la clave privada TLS ni 115 MB innecesarios |
| `.gitignore` | `.idea/` y `docker/certbot/` | No versionar archivos del IDE ni las claves de Let's Encrypt |
| `docker-compose.prod.yml`, `.env.production.example`, `scripts/deploy/*.sh` (nuevos) | Configuración y scripts de producción | Ver `plan-despliegue-web.md` |
| `docs/deployment/*.md` (nuevos) | Esta documentación | — |

No se modificó ningún otro archivo de la actualización V9. No se hicieron commits ni push.
