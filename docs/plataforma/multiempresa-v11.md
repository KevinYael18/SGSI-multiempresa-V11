# SGSI multiempresa — Versión 11: operación y despliegue

Esta versión convierte el SGSI en una plataforma **multiempresa**. Cada organización (empresa o institución) es **independiente**:

- sus datos;
- su dirección de acceso;
- su marca: logo, colores, correos, PDF y Excel;
- sus módulos;
- su PWA;
- su app Android.

Ninguna organización ve nada de otra.

Las fases F1–F10 y sus pruebas están en `docs/plataforma/resultados-fase-*.md`.

## 1. Cómo funciona

| Tema | Comportamiento |
|------|----------------|
| Acceso | Cada organización entra por **su portal**: `https://<servidor>/acceso/<portal>`. La organización matriz es `/acceso/principal`. Solo sus miembros entran por él y la sesión queda **fijada** a esa organización. Cada portal tiene **su propia sesión** (cookie propia): en el mismo navegador, en pestañas distintas, pueden estar abiertas la matriz y otra organización con cuentas diferentes. `/login` lleva al portal de la pestaña (o al último usado) |
| Datos | Aislamiento en cuatro capas: modelo, autorización, base de datos (FK compuestas) y caché por organización. `php artisan sgsi:verificar-aislamiento --exigir-columnas` debe responder «Sin violaciones» |
| Marca | Logo, colores, correos (recuperación, avisos), PDF y Excel con la identidad de cada organización |
| Módulos | **Solo el administrador de la plataforma** los activa o desactiva: Panel de plataforma → Organización → **Módulos**. La organización solo los consulta |
| PWA | Cada portal instala **su** PWA: nombre, colores, icono desde su logo e inicio en su portal |
| App Android | **Una APK por organización**: su nombre, su icono, su paquete (`com.uptex.sgsi.<portal>`) y su portal como pantalla inicial. Solo sus miembros la ven («Descargar app Android» en su menú) |
| Centro de Control | `/plataforma`: pantalla inicial de los operadores. Resumen global, organizaciones (búsqueda, filtros, tarjetas o tabla), invitaciones de incorporación, operadores y permisos, solicitudes de soporte (aprobadas por la organización, solo lectura, máximo 2 h) y bitácora con filtros. «Ir a mi organización» abre el SGSI de la organización matriz; «← Centro de Control» regresa sin cerrar sesión |
| Operadores y permisos | Alta **privada** desde el Centro de Control (permiso «Operadores de plataforma»); nunca por la invitación de una organización. Permisos: crear organizaciones, cambiar su estado, configurarlas, invitaciones, soporte, bitácora, cuentas y operadores. Se exigen en el servidor en cada ruta. Siempre queda al menos un operador que administra operadores |
| Seguridad | 2FA obligatoria para administradores y operadores. IP en la bitácora con purga a 12 meses. Proxies de confianza explícitos |

## 2. Alta de una organización nueva (operador)

1. Requisito: tener un operador. Se crea en el servidor con una cuenta que ya tenga la 2FA activa:
   ```bash
   docker compose exec app php artisan sgsi:crear-operador <correo-de-la-cuenta>
   ```
2. En `/plataforma`:
   1. **Nueva organización**.
   2. **Administradores** → correo del primer administrador.
   3. **Módulos**: elige los que tendrá.
   4. **Activar**.
3. El administrador recibe la invitación. Crea su cuenta, activa la 2FA y completa el asistente inicial: identidad, logo y colores, estructura.
4. Comparte con la organización **su dirección**: aparece en la tarjeta («Acceso: …»).

## 3. App Android de una organización

La APK se genera en una Mac con Android Studio y la clave de firma (`android/keystore.properties`, nunca en Git). Usa el logo y el nombre que la organización ya tiene **en el servidor**.

```bash
scripts/android/generar-apk-organizacion.sh <portal> https://<servidor> <versión> <código>
# ej.: scripts/android/generar-apk-organizacion.sh principal https://sgsi-uptex.westus2.cloudapp.azure.com 1.1.0 2
```

Pasos:

1. El resultado queda en `android/build/apk-organizaciones/sgsi-<portal>-<versión>.apk`, junto con su SHA-256.
2. Publícala en Panel de plataforma → Organización → **App Android**. Desde la consola del servidor también se puede: `php artisan sgsi:publicar-apk <portal> <archivo> --version=… --operador=<correo>`.
3. La versión anterior se conserva como historial.
4. Cada nueva versión necesita un **código mayor** que el anterior para que Android la acepte como actualización.

## 4. Despliegue en Azure (servidor de producción)

> **Antes de empezar:** esta versión aplica migraciones que cambian la estructura de la base de datos:
> - organización en todas las tablas;
> - claves compuestas;
> - 2FA obligatoria para administradores.
>
> Están ensayadas, con rollback exacto, sobre copias de los datos de UPTex. Aun así, en producción hay que **respaldar primero** (el script lo hace) y avisar a los administradores: tendrán que activar la 2FA en su siguiente inicio de sesión.

Pasos:

1. En el servidor, apunta el código al repositorio nuevo y actualízalo:
   ```bash
   cd <carpeta-del-proyecto>
   git remote set-url origin https://github.com/KevinYael18/SGSI-multiempresa-V11.git
   git fetch origin && git checkout main && git pull --ff-only origin main
   ```
2. Revisa en el `.env` del servidor **una sola variable nueva**: `TRUSTED_PROXIES`, la subred de la red Docker de nginx.
   ```bash
   docker network inspect $(docker network ls -q --filter name=sgsi_network) -f '{{range .IPAM.Config}}{{.Subnet}}{{end}}'
   # añadir al .env:  TRUSTED_PROXIES=<subred obtenida>
   ```
   Si no se define, se usa `172.19.0.0/16`. Si no coincide con la del servidor, la bitácora registrará la IP del proxy en lugar de la del usuario: falla segura, nunca suplantable.
3. Despliega. El script respalda la base de datos y los archivos, reconstruye la imagen, aplica las migraciones y verifica:
   ```bash
   scripts/deploy/desplegar.sh
   ```
4. Ya desplegado:
   ```bash
   docker compose exec app php artisan sgsi:verificar-aislamiento --exigir-columnas   # «Sin violaciones»
   docker compose exec app php artisan sgsi:migrar-archivos-organizacion --simular     # revisar el informe
   docker compose exec app php artisan sgsi:migrar-archivos-organizacion               # mueve archivos a orgs/<uuid>/
   docker compose exec app php artisan sgsi:crear-operador <correo-con-2FA>
   ```
5. Genera las APK con la URL de Azure (§3) y publícalas.

**Rollback:** restaura el respaldo del paso 3 (`scripts/restore.sh`) y despliega el commit anterior.

## 5. Comandos útiles

| Comando | Para qué |
|---------|----------|
| `sgsi:verificar-aislamiento [--exigir-columnas] [--rutas]` | Integridad del aislamiento (solo lectura) |
| `sgsi:migrar-archivos-organizacion [--simular|--revertir]` | Archivos al prefijo privado de cada organización |
| `sgsi:completar-metadatos-archivos [--simular]` | Hash, MIME y tamaño de archivos existentes |
| `sgsi:crear-operador <correo>` | Alta de operador de plataforma (requiere 2FA) |
| `sgsi:publicar-apk <portal> <apk> --version= --operador=` | Publicar la APK de una organización |
| `sgsi:accesos-soporte` | Estados de accesos de soporte (programado) |
| `sgsi:purgar-ip-bitacora [--simular]` | Retención de la IP de la bitácora: 12 meses (programado) |
| `sgsi:seudonimizar-usuario <uuid> --operador= --motivo= --confirmar` | Supresión de datos personales sin perder evidencia |
