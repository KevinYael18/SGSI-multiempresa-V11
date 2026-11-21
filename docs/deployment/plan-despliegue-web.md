# SGSI UPTex — Plan de despliegue web

> Objetivo: el sistema en un servidor propio con dominio y HTTPS, independiente de la MacBook, con respaldos y actualizaciones repetibles.
> Estado: **preparado, no desplegado.** Hace falta que elijas el servidor y el dominio (§2). Lo demás está listo en el repositorio.

---

## 1. Qué se despliega

La misma pila Docker Compose que ya funciona en local, sin cambios de arquitectura:

| Contenedor | Función | Volúmenes |
|------------|---------|-----------|
| `proxy` | nginx: TLS, cabeceras y CSP; el puerto 80 solo redirige y atiende el reto de Let's Encrypt | certificados (montaje de lectura) |
| `app` | Apache + PHP 8.4 + Laravel + SPA; cola y programador por supervisord | `storage_data`, `logs_data` |
| `mysql` | MySQL 8.0, sin puerto público | `mysql_data` |

En producción se aplica además `docker-compose.prod.yml`, que **no cambia** el archivo base:
- reinicio `always`;
- logs de Docker limitados a 5 × 10 MB;
- `laravel.log` diario con 14 días de retención y nivel `info`;
- Mailpit desactivado;
- carpeta webroot para Let's Encrypt.

Con `COMPOSE_FILE` en `.env`, ya no hace falta escribir `-f`.

**Por qué no un PaaS (Render, Railway, Fly.io, Laravel Cloud):** el contenedor `app` ejecuta 3 procesos (web, cola y programador) y necesita un disco persistente para las evidencias. En un PaaS habría que separarlo en 3 servicios, cambiar el almacenamiento a S3 y contratar un MySQL administrado: más trabajo, más costo y una arquitectura distinta de la probada.

**Por qué no hosting compartido (cPanel):** no permite Docker, procesos permanentes (`queue:work`, `schedule:work`) ni el proxy con CSP. No es viable.

## 2. Decisiones que necesito de ti

### D1. Dónde corre el servidor

| Opción | Costo aprox. mensual* | Ventajas | Desventajas |
|--------|----------------------|----------|-------------|
| **A. VPS en la nube (recomendada)**: DigitalOcean, Hetzner, Vultr, Linode, AWS Lightsail | **US$ 8–24** por 2 vCPU y 4 GB, según el proveedor | Funciona igual que en local; IP pública y fija; snapshots; disponible el mismo día | Pago con tarjeta; tú o el equipo administran el servidor (los scripts lo facilitan) |
| B. Servidor de la UPTex (en sitio) | US$ 0 de infraestructura | Datos dentro de la institución; dominio institucional | Depende de TI: IP pública, cortafuegos, puertos 80 y 443, energía y respaldo. Suele tardar semanas. |
| C. Oracle Cloud «Always Free» (ARM) | US$ 0 | Gratis y con recursos amplios | Disponibilidad irregular de recursos y riesgo de que reclamen las instancias inactivas. No es recomendable para datos institucionales. |
| D. Seguir en la Mac con un túnel (Cloudflare Tunnel o ngrok) | US$ 0 | Inmediato | **Incumple el requisito**: si la Mac se apaga, el sistema cae. Solo sirve para una demostración. |

\* Rangos de referencia: **verifica el precio vigente en la página del proveedor antes de contratar.** Sumar unos US$ 1–5 al mes por respaldos externos (§D4) y, si el proveedor la cobra, la copia de seguridad automática (normalmente un 20 % del precio del servidor).

**Recomendación: opción A**, un VPS con **Ubuntu 24.04 LTS, 2 vCPU, 4 GB de RAM y 50 GB o más de disco**, en una región de Norteamérica (este u oeste de EE. UU.) por la latencia con México.
- 4 GB porque MySQL, PHP y la construcción de la imagen (Node y Composer) comparten memoria. Con 2 GB funciona, pero con swap (el script la crea) y builds lentos.
- Elige el proveedor por facilidad de pago y facturación para la universidad. Técnicamente, cualquiera de la lista sirve igual.

### D2. Dominio

| Opción | Costo | Notas |
|--------|-------|-------|
| **Subdominio institucional, p. ej. `sgsi.uptex.edu.mx` (recomendado)** | US$ 0 | Lo crea TI de la UPTex: un registro DNS **A** hacia la IP del servidor. Da confianza a los usuarios y queda dentro de la institución. |
| Dominio propio (`.mx`, `.com.mx`, `.com`) | ≈ US$ 10–30 al año | Útil si TI tarda; se puede migrar después (los usuarios tendrían que iniciar sesión de nuevo y recompilar la APK una vez) |

> El dominio es lo único que obliga a recompilar la APK si cambia. **Conviene decidir el definitivo antes de generar la APK de producción.**

### D3. Correo saliente
El `.env` local usa `smtp.gmail.com` con una cuenta personal: tiene límites diarios bajos y no es institucional. Recomendado: **una cuenta SMTP institucional** (Google Workspace o Microsoft 365 de la UPTex) o un servicio transaccional (Brevo, Mailgun, Amazon SES; hay planes gratuitos o de pocos dólares al mes). Lo necesito para la recuperación de contraseñas y las notificaciones.

### D4. Respaldos fuera del servidor
Recomendado: un almacenamiento compatible con S3 (Backblaze B2, Cloudflare R2, Wasabi) o Google Drive institucional mediante `rclone`. Para el volumen actual (menos de 20 MB por día) cuesta centavos al mes.

### D5. Asistente de IA en producción
Si se configura `GEMINI_API_KEY`, los textos que los usuarios envían al asistente salen hacia Google. **Requiere una decisión institucional** (protección de datos). Si queda vacía, el resto del sistema funciona igual.

## 3. Lo que ya está preparado

| Archivo | Qué hace |
|---------|----------|
| `docker-compose.prod.yml` | Ajustes de producción (§1) |
| `.env.production.example` | Plantilla de `.env` para el servidor: dominio, cookies seguras, SMTP, Let's Encrypt y logs |
| `scripts/deploy/preparar-servidor.sh` | Ubuntu: actualizaciones automáticas, Docker oficial, cortafuegos (22, 80, 443) y swap. Idempotente. |
| `scripts/deploy/certificado-letsencrypt.sh` | Obtiene el certificado con Let's Encrypt, lo instala en el proxy y renueva (con cron) |
| `scripts/deploy/desplegar.sh` | Valida `.env`, **respalda**, construye, levanta, espera el healthcheck y verifica |
| `scripts/deploy/verificar-produccion.sh` | Unas 25 comprobaciones externas, de solo lectura: TLS, vencimiento del certificado, redirección, salud, cabeceras, PWA, 401 sin sesión, cookies y archivos no expuestos |
| `scripts/deploy/respaldo-programado.sh` | Respaldo diario verificado, con retención y copia externa opcional con rclone |
| `scripts/backup.sh`, `scripts/restore.sh` | Ya existían; vuelven a funcionar tras corregir el `.env` (ver auditoría §9) |

## 4. Primer despliegue (paso a paso)

Requiere D1 y D2. Tiempo estimado: 1–2 horas.

```bash
# --- En tu Mac: subir el código al servidor (sin .env, sin backups) ---
# Opción 1 (recomendada): desde el repositorio Git, después de hacer commit.
# Opción 2: rsync excluyendo lo local:
rsync -av --exclude .env --exclude backups --exclude android --exclude .idea \
      --exclude frontend/node_modules --exclude 'docker/nginx-proxy/certs' \
      ./ usuario@IP:/opt/sgsi-uptex/

# --- En el servidor ---
ssh usuario@IP
sudo bash /opt/sgsi-uptex/scripts/deploy/preparar-servidor.sh usuario
exit; ssh usuario@IP              # volver a entrar para usar docker sin sudo
cd /opt/sgsi-uptex
cp .env.production.example .env && chmod 600 .env
nano .env                         # reemplazar TODOS los <...>; contraseñas con: openssl rand -hex 24

# DNS: el registro A del dominio ya debe apuntar a la IP (comprobar: dig +short sgsi.uptex.edu.mx)
docker compose up -d mysql        # primera vez: crea la base vacía
scripts/deploy/certificado-letsencrypt.sh obtener   # LE_STAGING=1 la primera vez para ensayar
scripts/deploy/desplegar.sh       # construye, migra, levanta y verifica
```

### 4.1 Datos: instalación vacía o migración de los datos actuales
- **Vacía:** `docker compose exec app php artisan db:seed --force` y después `docker compose exec app php artisan sgsi:crear-admin`. Luego cambia la contraseña del administrador desde el sistema.
- **Con los datos actuales** (recomendado si son reales):
  1. En la Mac: `scripts/backup.sh` genera `db_*.sql.gz` y `storage_*.tar.gz`.
  2. **Primero consigue los 7 archivos que faltan** (auditoría §6.3) y restáuralos en local, o acepta que esas evidencias queden sin archivo.
  3. Copia ambos archivos al servidor con `scp`, nunca por correo ni por chat.
  4. En el servidor, con los archivos dentro de `backups/`: `scripts/restore.sh backups/db_XXXX.sql.gz backups/storage_XXXX.tar.gz` (pide escribir `si`).
  5. `docker compose restart app`, que vuelve a generar las cachés de configuración que `restore.sh` limpió. El tar incluye `.app_key`; si definiste otra `APP_KEY` en `.env`, tiene prioridad la de `.env`.

### 4.2 Después del primer despliegue
```bash
crontab -e
# Respaldo diario 02:30 y renovación del certificado 03:17
30 2 * * * cd /opt/sgsi-uptex && scripts/deploy/respaldo-programado.sh >> backups/respaldo.log 2>&1
17 3 * * * cd /opt/sgsi-uptex && scripts/deploy/certificado-letsencrypt.sh renovar >> backups/certbot.log 2>&1

docker compose exec app php artisan sgsi:generar-claves-push   # copiar VAPID_* a .env, una sola vez
scripts/deploy/desplegar.sh                                    # aplicar las claves push
```
- Guarda la `APP_KEY` en el gestor de contraseñas institucional:
  `docker compose exec app cat storage/app/.app_key`
- Cambia en el panel del proveedor el acceso SSH a **solo llave** (sin contraseña).

## 5. Actualizaciones posteriores

```bash
cd /opt/sgsi-uptex
git pull                      # o rsync del código nuevo
scripts/deploy/desplegar.sh   # respaldo → build → migraciones → verificación
```
- La SPA se actualiza para todos los usuarios, **incluida la APK Android**, sin recompilarla. El Service Worker muestra «Hay una actualización disponible».
- **Volver atrás:** `git checkout <commit anterior>`, `scripts/deploy/desplegar.sh` y, si una migración alteró datos, `scripts/restore.sh` con el respaldo que el despliegue creó en `backups/`.
- Ventana recomendada: fuera del horario de uso. El reinicio de `app` dura unos 30–60 s.

## 6. Monitoreo básico (sin costo)

| Qué | Cómo |
|-----|------|
| Disponibilidad | Un monitor externo gratuito (UptimeRobot, Better Stack, Healthchecks.io) sobre `https://<dominio>/api/health` cada 5 min, con aviso por correo |
| Certificado | `verificar-produccion.sh` falla si faltan menos de 14 días; Let's Encrypt también avisa al `LETSENCRYPT_EMAIL` |
| Respaldos | Revisar `backups/respaldo.log`; el script falla si el dump tiene menos de 40 tablas |
| Errores | `docker compose exec app tail -f storage/logs/laravel-$(date +%F).log` |
| Disco | `df -h` y `docker system df` (los logs ya tienen límite) |

## 7. Escalabilidad razonable
- Hasta cientos de usuarios concurrentes: subir el VPS de tamaño (vertical), sin cambiar código.
- Más adelante, si hace falta: Redis para caché, sesión y cola (cambio de variables de entorno), MySQL administrado y almacenamiento S3 para evidencias. **No es necesario ahora.**

## 8. Riesgos del despliegue

| Riesgo | Mitigación |
|--------|-----------|
| El build descarga el esqueleto de Laravel de Packagist en ese momento | Ahora el build se detiene si algún parche no aplica. A futuro: versionar el esqueleto o publicar la imagen ya construida en un registro (pendiente C-7). |
| Docker publica puertos saltándose `ufw` | Solo el proxy publica puertos; MySQL y app solo están en la red interna |
| Pérdida del servidor | Respaldo diario fuera del servidor + `APP_KEY` guardada aparte |
| Credenciales locales copiadas al servidor | No copiar el `.env` de la Mac; generar credenciales nuevas en el servidor |
