# Multiempresa · Resultados de la fase 9 (panel de plataforma y acceso de soporte)

**Fecha:** 2026-11-27 · **Commits:** `aae1481` (F9a), `0811b42` (F9b) · **Estado:** desplegadas y verificadas.

## F9a · Panel de plataforma

- **API `/api/v1/plataforma/organizaciones`** (solo operadores activos con 2FA):
  - alta en `en_configuracion`, con las plantillas de roles, la matriz de riesgo y los parámetros;
  - `activar`, `suspender` y `desactivar`, con motivo de al menos 10 caracteres;
  - estadísticas **agregadas**: miembros, activos, riesgos, incidentes, archivos, bytes y tokens de IA;
  - invitación del **primer** administrador (si ya hay uno activo, se rechaza);
  - bitácora de plataforma, solo con metadatos.
- **Salvaguarda:** la organización de la instalación (UPTex) no se puede suspender ni desactivar desde el panel.
- **SPA `/plataforma`:** solo para operadores; quien no tiene organizaciones entra directo y hay un enlace en el menú.
- **Pruebas:** PLT-01…03, SUS-01/02 y la guarda de la ruta (Vitest).

## F9b · Acceso de soporte (P-3, P-6, P-9, PD-04, PD-05, PD-06)

| Regla (diseño §30.1) | Implementación |
|----------------------|----------------|
| MT-13 | `accesos_soporte` con FK a `usuarios` **RESTRICT**, `CHECK accesos_soporte_sin_autoaprobacion` y FK `activity_log.acceso_soporte_id` |
| Flujo | solicitud (operador, motivo ≥ 20, módulos, descargas) → aprobación (administrador de la organización con 2FA, distinto del solicitante) → inicio (sesión regenerada, **2 h**) → fin, expiración, revocación, rechazo o caducidad (aprobación sin usar en 24 h) |
| Cada petición | se relee de la BD, sin caché: estado, expiración aunque la sesión siga abierta, solicitante y aprobador vigentes, organización operable. Solo GET, HEAD y OPTIONS. Lista de denegación (IA, QR, administración, bitácora, plataforma) y descargas sin `incluye_descargas`, **antes** del binding. Módulo de la ruta incluido en el acceso. Permisos sintetizados `*.ver` |
| Bitácora | cada consulta en la organización (ámbito `soporte`, con IP); cada transición en la plataforma (metadatos) y en la organización |
| Integridad (§30.1.1) | revocación automática si la aprobadora pierde la membresía o el rol de administradora, o si una cuenta se suspende; borrado físico bloqueado por RESTRICT |
| Avisos | notificación a los administradores al solicitar, iniciar y terminar; banner permanente en la SPA; pestaña «Soporte» en la configuración de la organización |
| Tarea programada | `sgsi:accesos-soporte` cada 5 min; solo actualiza estados (la expiración no depende de ella) |
| PD-06 | `sgsi:seudonimizar-usuario`: suprime nombre, correo, foto y 2FA, cierra sesiones y suspende. Conserva id, membresías, bitácora y accesos. Exige un operador vigente, motivo y `--confirmar`, y queda auditado |

**Pruebas SOP-01…14** (`AccesoSoporteTest`, 16 pruebas):

- **SOP-05:** reloj simulado a 2 h + 1 s.
- **SOP-08:** barrido de **todas** las rutas no-GET y de las GET denegadas: 100 % 403 y la huella `CHECKSUM` de todas las tablas idéntica antes y después.
- **SOP-12:** RESTRICT (error 1451).
- **SOP-14:** `CHECK` (error 3819).

Desviaciones:

- **Rutas de plataforma durante un soporte.** Siguen disponibles para el operador, para que pueda **finalizar** el acceso. Nunca pasan por el contexto de la organización.
- **Cerrar sesión finaliza el acceso.**
- **Sin interfaz para dar de baja a un operador.** No existe todavía: se hace en la BD con un procedimiento auditado. La revocación de sus accesos ya está en el servicio.

## Despliegue

| | F9a | F9b |
|-|-----|-----|
| Respaldo verificado | `f9a-despliegue-20261127T203041Z` | `f9b-despliegue-20261127T204235Z` |
| Imagen anterior | `pre-f9a-20261127` | `pre-f9b-20261127` |
| Migraciones | ninguna | MT-13, ensayada en una copia (humo idéntico, rollback exacto, re-ejecución idéntica) |
| Verificación | sondeo idéntico, sin violaciones | ídem; `CHECK` presente; 3 tareas programadas |

**Pendiente del usuario:** crear los operadores (`php artisan sgsi:crear-operador`) con cuentas que tengan 2FA. Hoy no hay ninguno, así que el panel no lo usa nadie.
