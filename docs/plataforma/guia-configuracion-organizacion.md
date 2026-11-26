# Guía: configurar una organización distinta de UPTex

## 1. Instalación nueva

```bash
cp .env.production.example .env      # o .env.example en local
docker compose up -d --build         # el entrypoint aplica las migraciones
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan sgsi:crear-admin
```

Al entrar por primera vez con el administrador aparece el **asistente de configuración inicial** (pantalla completa, 8 pasos). El avance se guarda en el servidor: si cierras el navegador, el asistente continúa donde quedó.

| Paso | Qué haces | Dónde se guarda |
|------|-----------|-----------------|
| 1. Bienvenida | — | — |
| 2. Organización | Nombre, tipo, sector, nombre corto, nombre del sistema | `organizaciones` |
| 3. Identidad visual | Logo → paleta propuesta → vista previa → aplicar (opcional) | `organizacion_marcas` |
| 4. Estructura | Unidades iniciales y su jerarquía | `departamentos` |
| 5. Módulos | Activar o desactivar, respetando dependencias | `organizacion_modulos` |
| 6. Seguridad | Minutos de bloqueo (≥ 15) y días de aviso de documentos. Las protecciones fijas (HTTPS, cookies seguras, bloqueo tras 5 intentos, 2FA, bitácora) **no se pueden desactivar**. | `configuracion_sistema` |
| 7. Resumen | Revisar y corregir | — |
| 8. Listo | Bienvenida con la nueva identidad | `organizaciones.configurada_en` |

El asistente **no crea cuentas**: usa el administrador creado con `sgsi:crear-admin`, y las demás cuentas se dan de alta en Usuarios como siempre.

**Instalación que ya opera (como la de UPTex):** la migración la marca como configurada, así que el asistente no aparece. Todo se configura en **Administración → Organización**.

## 2. Ejemplo A — Institución educativa

*Instituto Tecnológico del Lago (ITL), con direcciones y departamentos.*

| Sección | Valores |
|---------|---------|
| Identidad | Nombre «Instituto Tecnológico del Lago» · tipo *Institución educativa* · sector «Educación superior» · nombre corto «SGSI ITL» |
| Identidad visual | Logo PNG azul y dorado → primario azul, secundario dorado · preset *Institucional* |
| Estructura | `DG` Dirección General (dirección) → `DIR-ACAD` Dirección Académica (dirección) → `DEP-SIS` Depto. de Sistemas (departamento), `DEP-IND` Depto. de Industrial (departamento); `DIR-ADM` Dirección Administrativa → `CC` Centro de Cómputo (área) |
| Módulos | Todos activos, incluido Inventario TI (laboratorios de cómputo) |
| Preferencias | Zona horaria America/Mexico_City · formato `d/m/Y` · marca de agua activa |

## 3. Ejemplo B — Pequeña empresa

*Despacho Contable Ruiz (12 personas), sin laboratorios ni auditorías formales todavía.*

| Sección | Valores |
|---------|---------|
| Identidad | Tipo *Empresa* · sector «Servicios contables» · nombre corto «SGSI Ruiz» · correo y teléfono de contacto |
| Identidad visual | Logo monocromo negro → el sistema lo detecta como monocromo, usa su tono oscuro y en modo oscuro lo coloca sobre placa clara · preset *Minimalista* |
| Estructura | `DIR` Dirección · `CONT` Contabilidad (área) · `ADM` Administración (área) |
| Módulos | Desactivar **Inventario TI**, **Auditorías** y **Asistente IA**; activos: Activos, Riesgos, Incidentes, Documentos, Cumplimiento y Reportes |
| Roles | Crear «Encargado de seguridad» con `activos.*`, `riesgos.*` e `incidentes.ver` |

## 4. Ejemplo C — Empresa con varias sucursales

*Comercializadora del Valle, matriz y tres sucursales.*

| Sección | Valores |
|---------|---------|
| Identidad | Tipo *Empresa* · sector «Comercio minorista» · responsable de seguridad y responsable del SGSI asignados |
| Estructura | `MATRIZ` Corporativo (dirección) → `TI` Tecnologías (área), `RH` Recursos Humanos (área); `SUC-NORTE` Sucursal Norte (sucursal) → `SUC-NORTE-OPS` Operaciones (área); `SUC-CENTRO` y `SUC-SUR` (sucursal) |
| Alcance | Al dar de alta usuarios, asignar alcance por sucursal (mecanismo existente `user_department_scope`) |
| Módulos | Todos; Inventario TI con edificios por sucursal |
| Preferencias | Pie de PDF «Uso interno de Comercializadora del Valle — no distribuir» |

## 5. Cambios del día a día

| Quiero… | Dónde |
|---------|-------|
| Cambiar el logo y los colores | Organización → Identidad visual ([marca-dinamica.md](marca-dinamica.md) §9) |
| Desactivar o activar un módulo | Organización → Módulos ([modulos.md](modulos.md)) |
| Crear o reorganizar áreas y sucursales | Organización → Estructura. Una unidad con registros no se elimina: se **desactiva**. |
| Cambiar el nombre que se ve en la plataforma y en los correos | Organización → Identidad → *Nombre corto* |
| Ajustar los pies de PDF y correos, o quitar la marca de agua | Organización → Preferencias |
| Crear un rol nuevo | Usuarios → Roles y permisos → *Nuevo rol* (nace sin permisos) |
| Volver a la identidad de UPTex | Identidad visual → *Restablecer identidad inicial* |
