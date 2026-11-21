# SGSI UPTex — Plataforma móvil (PWA · Android · iOS)

> Documento de seguimiento de las fases móviles. Rama: `feature/mobile-pwa` (desde `main` @ `aac9bb0`), **sin commits**.
> Última actualización: 2026-11-16. Este README se completará en la Fase 8 con las guías finales de ejecución y publicación.
>
> **Prioridad actual:** terminar, validar y preparar Android para distribución. Actividades pendientes y su clasificación (ahora / autorización / teléfono físico / hosting) en `android-implementation.md` **Parte C**.

## Estado de las fases

| Fase | Descripción | Estado |
|------|-------------|--------|
| 0 | Auditoría inicial | **Terminada** (`audit-report.md`) |
| 1 | Arquitectura móvil | **Terminada** y aprobada (`architecture.md`) |
| 2 | PWA | **Terminada y aprobada** (`pwa-implementation.md`) |
| 3 | Android WebView | **Terminada y aprobada** (`android-implementation.md`) |
| 3 · Android 10 | Prueba en Android 10 (API 29) | **Pendiente de validación** (teléfono con Android 10 o imagen de emulador con autorización; `android-implementation.md` §B10, §C2) |
| 3 · Android físico | Prueba en un teléfono Android real | **Pendiente de validación** (USB + `adb reverse`; §C2) |
| 3 · Mejoras Android E1–E5 | Pausa en segundo plano, variante QA, barra de estado según la SPA, atrás cierra ventanas emergentes, panel de descargas | **Implementadas y probadas, pendientes de tu revisión** (`android-implementation.md` Parte D) |
| 4-A | Android: compatibilidad y pruebas en dispositivos reales (emulador, Android 10, Honor 50) | **Procedimiento preparado, pendiente de autorización** (`android-pruebas-dispositivos.md`) |
| 3 · Producción Android | Versión firmada y distribución | **Pendiente** (requiere hosting HTTPS, almacén de claves institucional y cuenta; evaluación en §C6) |
| 4-B | iOS WKWebView | **PAUSADA por limitaciones de almacenamiento** (11 GB libres; no se instala Xcode). Arquitectura conservada en `ios-implementation.md` |
| 5 | Autenticación y compatibilidad (6 entornos) | Pendiente |
| 6 | Compatibilidad de los módulos en móvil | Pendiente |
| 7 | Pruebas de seguridad y funcionalidad | Pendiente (las fases 2 y 3 ya incluyen sus pruebas) |
| 8 | Preparación para producción (sin despliegue) | Pendiente |

## Puntos de recuperación (fuera del proyecto, sin commits)

| Punto | Ubicación | Contenido |
|-------|-----------|-----------|
| Fase 2 | `~/Downloads/SGSI-UPTex-V8-recuperacion/fase2-2026-11-16/` | PWA + documentación |
| Fase 3 | `~/Downloads/SGSI-UPTex-V8-recuperacion/fase3-2026-11-16/` | PWA + proyecto Android + documentación + APK de depuración |
| Fase 3 · mejoras E1–E5 | `~/Downloads/SGSI-UPTex-V8-recuperacion/fase3-mejoras-2026-11-16/` | Todo lo anterior + mejoras E1–E5 + APK de depuración y QA + evidencias visuales |

Cada punto incluye un `LEEME.md` con los pasos de restauración y huellas SHA-256.

## Documentos

| Documento | Contenido |
|-----------|-----------|
| `audit-report.md` | Auditoría inicial (Fase 0) |
| `architecture.md` | Arquitectura: un backend, mismo origen, URL por plataforma, Sanctum con cookies |
| `pwa-implementation.md` | Manifest, iconos, Service Worker, instalación, actualizaciones, pruebas |
| `android-implementation.md` | Arquitectura (A), implementación y pruebas (B), revisión de seguridad (§B9), Android 10 (§B10), evaluación de pendientes (C), **validación sin código, OWASP MASVS y mejoras E1–E5 (D)** |
| `android-pruebas-dispositivos.md` | Fase 4-A: conexión al servidor, preparación de emulador, Android 10 y Honor 50, lista de pruebas por módulo y criterios de aceptación |
| `testing.md` | Línea base y resultados de pruebas de cada fase; procedimiento aislado de pruebas |
| `ios-implementation.md` | Arquitectura iOS (etapa 1) — **conservada; Fase 4 pausada** |
| `security.md`, `deployment.md` | Pendientes (fases 7–8) |

## Accesos rápidos

- **PWA:** se sirve con el frontend (`frontend/public/`). Requiere HTTPS o `localhost`.
- **Android (APK de depuración):** `android/app/build/outputs/apk/debug/app-debug.apk`. Instalación en `android-implementation.md` §B7.
- **Android QA (optimizado como producción, NO distribuible):** `android/app/build/outputs/apk/qa/app-qa.apk` (`com.uptex.sgsi.qa`, «SGSI UPTex QA»). Ver `android-implementation.md` §D2.3.
- **URL del servidor:**
  - Android: `android/sgsi-server.properties`.
  - PWA: no necesita URL, usa la dirección desde la que se abre.
  - iOS: `ios/Config/*.xcconfig` (Fase 4, pausada; la carpeta `ios/` no existe todavía).
