# Actualización de PHP y endurecimiento del entorno

> Fecha: 2026-11-25. Resultado: **PHP 8.4.28 → PHP 8.5.13** en la imagen Docker. Verificado con la suite completa y en el entorno local con datos reales.

## 1. Situación encontrada (auditoría)

| Entorno | Versión real | Observación |
|---------|-------------|-------------|
| `composer.json` | `"php": "^8.2"` | **Inexacto**: `composer.lock` contiene paquetes de Symfony 8 que exigen PHP ≥ 8.4.1. No se podía instalar en 8.2 ni en 8.3. |
| Imagen Docker (producción y local) | **8.4.28** (`php:8.4-apache`) | El proyecto **no** usaba 8.2 |
| Etapa de compilación (`composer:2`) | 8.5.13 | Con `--ignore-platform-reqs`, que ocultaba la incompatibilidad de versión |
| Mac (CLI local) | 8.5.3 | No se usa para ejecutar el sistema |
| CI | **No existía** | El Dockerfile mencionaba un `ci.yml` inexistente |
| Laravel | 12.72.0 · Composer 2.11 · Node 20 (build del frontend) | |

## 2. Matriz de compatibilidad y elección

| Candidata | Soporte de seguridad | Laravel 12 | `composer.lock` (107 paquetes) | Extensiones | Decisión |
|-----------|---------------------|-----------|-------------------------------|-------------|----------|
| 8.4.28 (actual) | hasta 31-12-2028 | ✔ | ✔ | ✔ | punto de partida |
| **8.5.13** | **hasta 31-12-2029** (soporte activo hasta 31-12-2027) | ✔ (Laravel 12 admite 8.2–8.5) | ✔ (`check-platform-reqs`: 28/28 en éxito) | ✔ gd, intl, pdo_mysql, zip, bcmath, exif, mysqli; OPcache integrado | **elegida** |
| 8.6.0 | — | sin declarar | sin verificar | — | descartada por ahora: versión `.0` recién publicada y sin soporte declarado de las dependencias |

**Por qué 8.5:** más años de parches, versión madura (.13) y compatibilidad **probada**, no supuesta.

**Laravel 13** está disponible, pero **no** se actualizó: es una migración mayor independiente, y Laravel 12 soporta oficialmente PHP 8.5. Recomendación en §7.

## 3. Cambios realizados

| Archivo | Cambio |
|---------|--------|
| `Dockerfile` | `FROM php:8.5-apache`; `opcache` fuera de `docker-php-ext-install` (en 8.5 ya viene integrado); `--ignore-platform-reqs` → `--ignore-platform-req='ext-*'` (ahora sí se valida la versión de PHP); **nuevo** `composer check-platform-reqs --lock` en la imagen final (el build falla si falta una extensión o la versión no coincide) |
| `composer.json` | `"php": "^8.4"`, lo que el lock ya exigía de hecho |
| `composer.lock` | Solo `content-hash` y `platform`. **Ningún paquete cambió de versión** (verificado comparando las 107 versiones antes y después). |
| `app/Services/PerfilService.php` | Se eliminaron 3 llamadas a `imagedestroy()`: obsoletas en PHP 8.5 y sin efecto desde PHP 8.0 |
| `docker/php/php.ini` | Endurecimiento (§5) |
| `.github/workflows/ci.yml` | **Nuevo**: build de la imagen PHP 8.5 + Pest aislado, Vitest + build, `composer audit` y `npm audit` |
| `scripts/pruebas/backend-aislado.sh` | **Nuevo**: suite backend con MySQL desechable (lo usa la CI) |

No cambiaron servicios, puertos, credenciales ni volúmenes de Docker Compose.

## 4. Dependencias

- `composer audit`: **sin vulnerabilidades conocidas** (2026-11-25).
- Actualizaciones disponibles que **no** se aplicaron (no eran necesarias para PHP 8.5): `laravel/sanctum` 4.4 → 4.5, `darkaonline/l5-swagger` 11.3 → 11.4, y las versiones mayores de `laravel/framework` 13, `minishlink/web-push` 11, `pragmarx/google2fa` 9, Pest 5 y PHPUnit 13.
- No hay dependencias abandonadas ni incompatibles con 8.5. Tampoco se reemplazó ninguna.
- `dasprid/enum` (dependencia de `simple-qrcode`) declara `<9.0`: compatible con 8.x; habrá que revisarla antes de PHP 9.

## 5. Configuración de PHP para producción (`docker/php/php.ini`)

| Directiva | Valor | Motivo |
|-----------|-------|--------|
| `display_errors`, `display_startup_errors` | Off | Nunca mostrar errores al usuario |
| `log_errors` / `error_log` | On / `storage/logs/php-error.log` | Registro seguro |
| `error_reporting` | `E_ALL & ~E_DEPRECATED` | Los avisos *deprecated* de `vendor/` no llenan el log; en CI se ven con Pest |
| `zend.exception_ignore_args` | **On** (nuevo) | Las trazas no incluyen argumentos: ni contraseñas ni tokens llegan a los logs |
| `expose_php` | Off | No anunciar la versión |
| `allow_url_include` | Off (explícito) | Nunca incluir código remoto |
| `allow_url_fopen` | On (se mantiene) | El código propio no abre URLs con `fopen` (verificado), pero bibliotecas de terceros podrían. Desactivarlo requiere una prueba dedicada. |
| `session.cookie_secure` | **1** (antes 0) | El proxy solo sirve HTTPS |
| `session.cookie_samesite`, `use_only_cookies`, `use_strict_mode`, `cookie_httponly` | Lax, 1, 1, 1 | Endurecen cualquier uso directo de `session_start()` (Laravel usa su propio manejador) |
| `upload_max_filesize` / `post_max_size` / `memory_limit` / `max_execution_time` | 25M / 30M / 256M / 60 s | Coherentes con nginx (`client_max_body_size 25M`) |
| `max_input_vars` | 3000 | Formularios de permisos con muchos campos |
| OPcache | Activo, `validate_timestamps=0` | Rendimiento (el código no cambia entre peticiones) |
| `disable_functions` | **No se usa** | `schedule:work` y la cola lanzan procesos con `proc_open`; bloquear funciones a ciegas rompería esas tareas |

Desarrollo frente a producción: la imagen es la misma. `APP_ENV` y `APP_DEBUG` vienen del `.env` (`production` / `false`). Las pruebas fuerzan `APP_ENV=testing` mediante `phpunit.xml`.

## 6. Verificación

| Prueba | Resultado |
|--------|-----------|
| Build de la imagen con PHP 8.5 y `check-platform-reqs` | ✔ 28/28 requisitos en éxito |
| Suite backend completa con PHP 8.5 (Pest) | ✔ **350 pasadas, 5 omitidas (Gemini en vivo), 0 fallidas** |
| Avisos *deprecated* en la suite | Ninguno en la salida |
| Pint (PSR-12) en los archivos nuevos | ✔ 32 archivos |
| Despliegue local con PHP 8.5 y datos reales importados | ✔ Migración en 320 ms; datos intactos; `verificar-produccion.sh` 23 OK, 0 fallas |
| PDF, Excel y correo con PHP 8.5 | ✔ Cubiertos por `ReportesPdfTest`, `MarcaTest`, `InventarioTest` y `RecuperacionPasswordTest` |
| Despliegue en Azure | **No ejecutado**: requiere `git pull` y `scripts/deploy/desplegar.sh` en el servidor |

## 7. Riesgos pendientes y recomendaciones

1. **Desplegar en el servidor de Azure** con `scripts/deploy/desplegar.sh` (hace un respaldo previo). La imagen se reconstruye con PHP 8.5.
2. **Laravel 12 recibe correcciones de seguridad hasta febrero de 2027.** Planificar la migración a Laravel 13 como proyecto aparte antes de esa fecha.
3. El build sigue descargando el esqueleto de Laravel de Packagist (`create-project`). La verificación añadida detiene el build si cambia; a futuro conviene publicar la imagen ya construida en un registro.
4. **No se afirma que el entorno sea «completamente seguro»:** falta una auditoría externa (pentest), la revisión de `allow_url_fopen` y un escaneo de la imagen (Trivy o Grype).
