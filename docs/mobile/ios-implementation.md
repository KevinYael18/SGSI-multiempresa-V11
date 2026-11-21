# SGSI UPTex — Aplicación iOS / iPadOS (Fase 4)

> **⏸ FASE 4 PAUSADA (2026-11-16)** por decisión del responsable del proyecto: el Mac tiene 11 GB libres y no se instalará Xcode ni se liberará espacio eliminando herramientas de SGSI UPTex. Este documento se conserva para retomarlo; las decisiones D0–D10 quedan **sin aprobar**. No existe la carpeta `ios/`.
>
> **Etapa 1 — Investigación y arquitectura: PROPUESTA (pendiente de aprobación al reanudar).**
> No se ha escrito código Swift ni se creó la carpeta `ios/`. No se instaló nada.
> Base aprobada: `architecture.md`, la PWA (Fase 2) y la app Android (Fase 3, incluidas sus lecciones en §B3 y su revisión de seguridad §B9).

---

## 1. Estado del entorno de desarrollo (verificado el 2026-11-16)

| Elemento | Estado | Consecuencia |
|----------|--------|--------------|
| Mac | Apple **M4**, 16 GB RAM, **macOS 27.0** (26A428) | Compatible con Xcode y con simuladores ARM nativos |
| **Xcode** | **No instalado.** Solo Command Line Tools 27.0 (Swift 6.4) | **Bloqueante:** sin Xcode no hay SDK de iOS, simuladores, `xcodebuild` ni firma |
| SDK de iOS / simuladores | No disponibles (`xcrun --sdk iphonesimulator` y `simctl` fallan) | Se instalan con Xcode y su *runtime* de iOS |
| **Espacio libre en disco** | **11 GB (95 % ocupado de 228 GB)** | **Bloqueante:** Xcode ocupa ~15–20 GB instalado (más el archivo temporal de instalación) y cada *runtime* de simulador ~8–10 GB. Se recomiendan **≥ 45 GB libres** antes de instalar. |
| Herramientas de terceros | No hay XcodeGen, Tuist, CocoaPods ni `mas` | No se necesitan (§3.3) |

Espacio que podría liberarse (**solo informativo; nada se borró sin tu autorización**):

| Origen | Tamaño | Notas |
|--------|--------|-------|
| Docker: caché de compilación recuperable | ~8.1 GB | `docker builder prune` (decisión tuya; afecta a la velocidad de futuros builds de Docker) |
| Docker: imágenes no usadas | hasta ~8.8 GB | Incluye mis imágenes de prueba `sgsi-uptex-pruebas:baseline` y `:fase2` (1.17 GB cada una) |
| AVD de Android (`~/.android/avd`) | 14 GB | El emulador Pixel 8 usado en la Fase 3 (se puede recrear) |
| Caché de Gradle (`~/.gradle`) | 7.2 GB | Se regenera al compilar Android (con red) |

> El espacio que libera Docker no siempre vuelve de inmediato a macOS: el disco virtual de Docker Desktop puede necesitar compactarse desde sus ajustes.

**Xcode a instalar:** la versión que ofrezca la Mac App Store para macOS 27; previsiblemente la serie actual con el SDK de iOS más reciente. Apple exige compilar los envíos a la App Store con un SDK reciente. La versión exacta se registrará al instalarla.

## 2. Arquitectura propuesta

```
            Laravel 12 + Vue 3 + MySQL  (sin cambios)
                       │  HTTPS (mismo origen: SPA + API + Sanctum)
                       ▼
 ┌──────────────── App iOS «SGSI UPTex» (Swift, UIKit) ────────────────┐
 │ SceneDelegate → ContenedorWebViewController                          │
 │   ├─ WKWebView (WKWebsiteDataStore.default(): cookies persistentes) │
 │   │    navigationDelegate → PoliticaNavegacion (dominio autorizado)  │
 │   │    uiDelegate        → alert/confirm nativos, target=_blank      │
 │   │    WKDownloadDelegate→ GestorDescargas (QuickLook / Compartir)   │
 │   ├─ VistaEstado (sin conexión · servidor · SSL · no configurado)    │
 │   ├─ PanelDescarga (nombre, tamaño, progreso, acciones)              │
 │   └─ MonitorConexion (NWPathMonitor)                                 │
 │ Sin puentes JS · sin lógica de negocio · sin contraseñas almacenadas │
 └──────────────────────────────────────────────────────────────────────┘
```

Los principios son los mismos que en Android: una sola pantalla con el WebView, todo lo nativo resuelto con APIs de WebKit/UIKit y nada de JavaScript inyectado. **La equivalencia con Android es funcional, no idéntica:** donde iOS tiene una convención propia (gestos, hoja de compartir, QuickLook, no cerrar la app por programa), se sigue la de iOS (§9).

## 3. Tecnologías y versiones

### 3.1 Base

| Componente | Propuesta | Motivo |
|------------|-----------|--------|
| Lenguaje | **Swift 6** (modo de lenguaje 6, concurrencia estricta, UI en `@MainActor`) | Lo trae el Xcode actual y detecta errores de concurrencia al compilar |
| UI | **UIKit** con `UIViewController` + `WKWebView` (decisión **D2**) | WKWebView, `QLPreviewController`, `UIActivityViewController` y `SFSafariViewController` son de UIKit; menos capas que SwiftUI y control directo de los *delegates* |
| Destino mínimo | **iOS / iPadOS 17.0** (decisión **D1**) | APIs necesarias disponibles: `WKDownload` (14.5), `isInspectable` (16.4), `UIContentUnavailableConfiguration` (17) para estados nativos. Cubre iPhone XS/XR y posteriores |
| Dispositivos | **Universal** (iPhone + iPad) | Split View, Stage Manager y todas las orientaciones |
| Dependencias | **Ninguna de terceros.** Solo frameworks del sistema: WebKit, UIKit, QuickLook, SafariServices, Network, UniformTypeIdentifiers | Menor superficie de ataque y sin CocoaPods/SPM |
| Pruebas | XCTest (unitarias) + XCUITest (interfaz) | Integradas en Xcode y `xcodebuild test` |

### 3.2 URL del servidor (configuración centralizada, aprobada en la Fase 1)

```
ios/Config/Base.xcconfig      SGSI_MARCA_UA = SGSIUPTex-iOS
ios/Config/Debug.xcconfig     SGSI_SERVER_URL = http:/$()/localhost:8080      ← el simulador comparte la red de la Mac
ios/Config/Release.xcconfig   SGSI_SERVER_URL =                               ← PENDIENTE (https://<dominio>)
```

- En `.xcconfig`, `//` inicia un comentario. Por eso se escribe `http:/$()/`, el truco estándar para meter una URL.
- `Info.plist` expone `SGSIServerURL = $(SGSI_SERVER_URL)` y un único `AppConfig.swift` lo lee y lo valida, igual que `ServidorConfig` en Android.
- Un *Run Script* de compilación **detiene el build de Release** si la URL está vacía o no es `https://`, como en Gradle.
- Para pruebas se puede sobrescribir sin editar los archivos: `xcodebuild … SGSI_SERVER_URL='http:/$()/localhost:8091'`.

### 3.3 Cómo se crea el proyecto Xcode (decisión **D6**)

| Opción | Pros | Contras |
|--------|------|---------|
| **A. `project.pbxproj` escrito a mano + `.xcconfig`** (recomendada) | Sin herramientas nuevas. Todo versionado y revisable. Se valida con `xcodebuild -list/build/test` | Formato delicado; requiere cuidado al editarlo |
| B. XcodeGen (`project.yml`) | Proyecto declarativo, fácil de mantener | Requiere instalar una herramienta de terceros (Homebrew) |
| C. Crear el proyecto desde la plantilla de Xcode (lo haces tú) | 100 % estándar | Paso manual en la interfaz de Xcode |

## 4. Estructura del proyecto (`ios/`, independiente de Laravel y Android)

```
ios/
├── SGSIUPTex.xcodeproj/                 (project.pbxproj, esquema compartido SGSIUPTex)
├── Config/  Base.xcconfig · Debug.xcconfig · Release.xcconfig
├── SGSIUPTex/
│   ├── App/            AppDelegate.swift · SceneDelegate.swift
│   ├── Config/         AppConfig.swift (Origen, URL, validación HTTPS)
│   ├── Web/            ContenedorWebViewController.swift · ConfiguradorWebView.swift
│   │                   PoliticaNavegacion.swift · NavegacionDelegate.swift · InterfazDelegate.swift
│   ├── Descargas/      GestorDescargas.swift (WKDownloadDelegate) · NombreArchivo.swift
│   │                   PanelDescargaView.swift · VistaPrevia.swift (QLPreviewController)
│   ├── Red/            MonitorConexion.swift (NWPathMonitor)
│   ├── UI/             VistaEstado.swift · CapaInicio.swift (continuación del splash)
│   └── Recursos/       Assets.xcassets (AppIcon, Logo, Franja, colores claro/oscuro)
│                       LaunchScreen.storyboard · Localizable.xcstrings (es)
│                       Info.plist · PrivacyInfo.xcprivacy
├── SGSIUPTexTests/      XCTest: política, nombres de archivo, config, mapeo de errores
├── SGSIUPTexUITests/    XCUITest: login, sesión, descargas, navegación, estados, rotación, iPad
├── ExportOptions/       plantillas .plist de exportación (sin secretos ni certificados)
├── scripts/             pruebas-orquestadas.sh (xcrun simctl)
└── .gitignore           DerivedData/, build/, xcuserdata/, *.ipa, *.xcarchive, *.mobileprovision, *.p12
```

## 5. Autenticación y sesión (sin cambios en Laravel ni en Sanctum)

- El WKWebView carga el origen autorizado; la SPA y la API son **el mismo origen**. La cookie de sesión (`HttpOnly`, `SameSite=Lax`) y `XSRF-TOKEN` son de primera parte, igual que en Safari.
- **Intelligent Tracking Prevention** (activa por defecto en WKWebView) afecta a las cookies **de terceros** y al almacenamiento escrito por JavaScript. Las cookies que pone el servidor y son del mismo origen no se ven afectadas, y eso es lo que usa Sanctum. Efecto menor: la preferencia de tema guardada en `localStorage` podría olvidarse tras 7 días sin usar la app.
- **Persistencia:** `WKWebsiteDataStore.default()` guarda las cookies en el contenedor privado de la app. La cookie (`Max-Age` de 120 min) sobrevive a cerrar y reabrir la app dentro de esa vigencia. Se descarta `.nonPersistent()` porque perdería la sesión en cada arranque.
- **Expiración:** la gestiona el servidor (401 → la SPA vuelve a `/login`). La app no interviene.
- **Cierre de sesión:** la SPA llama `POST /api/v1/logout` (el servidor invalida la sesión). La app detecta el paso a `/login` desde una ruta protegida (KVO sobre `webView.url`, sin puente JS) y entonces:
  - borra las **cachés** de WebKit (`removeData(ofTypes: [disco, memoria, fetch], …)`) **sin tocar cookies**;
  - borra los **archivos temporales** de descargas y cámara.
- **Contraseñas:** la app no las lee ni las guarda. El autocompletado de iCloud Keychain puede ofrecerse en el formulario (`autocomplete` ya declarado); para guardar credenciales asociadas al dominio se necesitarán *Associated Domains* (`webcredentials:`) cuando exista el dominio (Fase 8).
- **Marca de la app:** `configuration.applicationNameForUserAgent = "SGSIUPTex-iOS/<versión>"`. La SPA ya reconoce `SGSIUPTex-iOS` (`frontend/src/pwa/entorno.js`) y no ofrece «Instalar» dentro de la app. **No se modifica el frontend.**

## 6. Gestión de cookies (WKWebsiteDataStore / WKHTTPCookieStore)

| Tema | Decisión |
|------|----------|
| Almacén | `WKWebsiteDataStore.default()`, aislado por app (otras apps y Safari no lo ven) |
| Lectura de cookies en código nativo | **Ninguna.** Gracias a `WKDownload` (§7), las descargas viajan por la misma sesión de red de WebKit, así que **no hace falta sincronizar cookies** ni copiarlas a `URLSession` |
| `WKHTTPCookieStore` | No se usa para leer ni escribir. Solo, si la Etapa 2 lo requiere, para **observar** cambios (`WKHTTPCookieStoreObserver`) sin valores |
| Respaldo alternativo (si `WKDownload` fallara en algún caso) | Copiar con `getAllCookies` **solo** las cookies del dominio autorizado a una `URLSessionConfiguration.ephemeral` (en memoria, nunca `HTTPCookieStorage.shared`), con `Referer` del mismo origen. No se usará salvo que las pruebas lo exijan. |
| Cookies de terceros | Bloqueadas por WebKit/ITP |
| Copias de seguridad de iCloud/Finder | La carpeta de datos de WebKit está en `Library/` y por defecto **se incluye en las copias**. Para igualar Android (`allowBackup=false`), al iniciar se marcarán `Library/WebKit` y `Library/Cookies` con `isExcludedFromBackup`. **Hay que verificar en el simulador las rutas exactas** que usa WebKit en esta versión de iOS. |
| Protección de datos | *Data Protection* de iOS: archivos cifrados mientras el dispositivo esté bloqueado (`NSFileProtectionComplete` para los temporales de descargas) |

## 7. Estrategia de descargas autenticadas

**Decisión D3 (recomendada): `WKDownload` (iOS 14.5+).** WebKit descarga el archivo **con su propia sesión** (cookies, `Referer`, TLS), y la app solo decide dónde guardarlo. Ventajas frente a Android:
- la cookie **nunca sale de WebKit**;
- **una sola petición** al servidor, así que la auditoría de `exportaciones_log` no se duplica.

Flujo:

1. `decidePolicyFor navigationAction`: navegación del origen autorizado a `/api/*` (reportes, bitácora, evidencias), o `navigationAction.shouldPerformDownload` (`<a download>`, `blob:` de la exportación de inventario) → `.download`. WebKit hace **la única** petición.
2. `decidePolicyFor navigationResponse`: respaldo para respuestas con `Content-Disposition: attachment` o tipos que no puede mostrar → `.download`.
3. `target="_blank"` (reportes y bitácora): `createWebViewWith` no abre ventanas. Si la URL es de descarga, se llama `webView.startDownload(using:)`; si es una vista interna, se carga en la misma vista.
   - ⚠ **Lección de Android (H2):** Sanctum exige `Referer`/`Origin` del dominio autorizado. Cuando la descarga se inicia por código, se añadirá `Referer` = página actual **del mismo origen**.
   - **Prueba obligatoria:** contar los registros en `exportaciones_log`.
4. `decideDestinationUsing response`:
   - Si el estado HTTP no es 200 → se cancela y se informa:
     - 401/419 → «tu sesión expiró»;
     - 403 → «sin permiso»;
     - 404 → «ya no está disponible»;
     - 5xx → «error del servidor».
   - Si el tamaño supera 100 MB → se cancela.
   - Nombre seguro (port de `NombreArchivo`: Content-Disposition, sin `../`). Destino: `tmp/Descargas/<uuid>/<nombre>` (privado, protección *complete*).
5. **Progreso:** `download.progress` (KVO) → `PanelDescarga` muestra nombre, «1.2 MB de 3.4 MB», barra y **Cancelar**.
6. **Al terminar:**
   - **Abrir:** `QLPreviewController` muestra PDF, XLSX/DOCX, imágenes y video de forma nativa, con su propio botón de compartir.
   - **Compartir:** `UIActivityViewController`, que incluye «**Guardar en Archivos**», AirDrop, Mail, etc. En iPad se muestra como *popover* anclado al botón.
7. **Errores e interrupciones:** `didFailWithError` con `resumeData` → **Reintentar** retoma la descarga (`resumeDownload`). Sin red → «la conexión se interrumpió».
8. **Limpieza de los temporales:** al cerrar el panel, al cerrar sesión y al iniciar la app. iOS no tiene una carpeta «Descargas» compartida: el archivo queda en el dispositivo **solo si el usuario lo guarda** («Guardar en Archivos»). Esto es más privado que en Android (S4).

Vista dentro de la SPA: WKWebView sí muestra PDF, imágenes y video en el visor de evidencias; la limitación L5 de Android no aplica.

## 8. Cámara, galería y documentos

WKWebView incluye un **selector nativo** para `<input type="file">`, sin código propio. Según el `accept` del campo muestra un menú del sistema con:
- **Fototeca** (PHPicker, sin pedir permiso de fotos);
- **Tomar foto o video** (cámara);
- **Seleccionar archivo** (app Archivos, iCloud Drive…);
- **Cancelar**.

Esto cubre la decisión D4 de Android (cámara, galería y cancelar) con los mecanismos de iOS.

| Requisito | Detalle |
|-----------|---------|
| Permiso de cámara | `NSCameraUsageDescription` (en español): «SGSI UPTex usa la cámara para capturar evidencias y tu fotografía de perfil». iOS lo pide solo la primera vez que se elige «Tomar foto». |
| Permiso de fototeca | **No** se necesita (PHPicker) |
| Formato | Si el `accept` limita a JPG/PNG/WEBP, WebKit **convierte HEIC a JPEG** (a verificar en dispositivo). Así se resolvería en iOS la limitación L7 de Android. |
| Temporales | Los gestiona WebKit en su contenedor; además se limpian `tmp/` al cerrar sesión e iniciar |
| iPad | El menú aparece como *popover* junto al campo |
| Simulador | **No tiene cámara:** la cámara solo se puede probar en un iPhone/iPad físico (§12) |

## 9. Navegación, gestos y estados

| Requisito | iOS | Diferencia con Android |
|-----------|-----|------------------------|
| Botón / gesto atrás | `allowsBackForwardNavigationGestures = true`: deslizar desde el borde izquierdo regresa en el historial de la SPA | iOS **no tiene botón atrás** del sistema ni «doble pulsación para salir»: las apps de iOS no se cierran solas (guías de Apple). **No se implementa la salida.** |
| Pantalla completa | WKWebView ocupa toda la pantalla; `scrollView.contentInsetAdjustmentBehavior = .never` para que la SPA use sus `env(safe-area-inset-*)` (ya preparados con `viewport-fit=cover` en la Fase 2) | Equivalente |
| Inicio | `LaunchScreen.storyboard` (logotipo + franja sobre el fondo del sistema) + capa nativa hasta la primera carga (máx. ~2.5 s) para evitar el destello blanco | Equivalente al splash de Android |
| Carga | `UIProgressView` fina en verde institucional ligada a `estimatedProgress` | Equivalente |
| Sin conexión | `NWPathMonitor` + `NSURLErrorNotConnectedToInternet` → pantalla nativa «Sin conexión»; recarga automática al volver la red | Equivalente |
| Servidor no disponible | `cannotConnectToHost`/`timedOut`/5xx en la carga principal → «No se pudo conectar» + Reintentar | Equivalente |
| SSL inválido | Errores `-1200…-1206` → «Conexión no segura», **sin opción de continuar** | Equivalente |
| Proceso web terminado | `webViewWebContentProcessDidTerminate` → recarga controlada (con límite de reintentos, cf. S6 de Android) | Mejora |
| `alert`/`confirm` | `WKUIDelegate` → `UIAlertController` en español. **Imprescindible:** sin esto WKWebView **no muestra nada** y `confirm()` devuelve `false`, así que las eliminaciones del módulo de Inventario fallarían en silencio. | Equivalente |
| Enlaces externos | Decisión **D4**: `SFSafariViewController` (dentro de la app, **almacenamiento aislado**, sin las cookies de la app) para `http(s)` ajenos; `mailto:`/`tel:` → `UIApplication.open` | Equivalente |
| Rotación / iPad | Todas las orientaciones; WKWebView no recarga al girar | Equivalente |
| Modo claro/oscuro | Vistas nativas con colores del sistema y del catálogo; barra de estado según el sistema; fondo del WebView sin destello. El tema interno de la SPA es independiente (como L3 de Android). | Equivalente |
| Service Worker de la PWA | En WKWebView solo funciona con **App-Bound Domains** (decisión **D5**). Sin ellos, no hay página `offline.html` de la PWA dentro de la app: se usan las pantallas nativas. | Diferencia aceptable |

## 10. Seguridad

| Riesgo | Medida |
|--------|--------|
| Puentes JS | **Ninguno:** sin `WKScriptMessageHandler` ni `WKUserScript` |
| Navegación a dominios ajenos | `PoliticaNavegacion` (port de la de Android, mismas pruebas) en `decidePolicyFor navigationAction`. **A diferencia de Android, iOS sí consulta las navegaciones POST**, así que la observación S2 queda cubierta también en la app. |
| Esquemas peligrosos | `javascript:`, `file:`, `data:`, `about:`, esquemas de otras apps → **cancelados**. `blob:` solo como descarga (`shouldPerformDownload`). |
| Ventanas emergentes | `javaScriptCanOpenWindowsAutomatically = false`; `createWebViewWith` nunca crea ventanas |
| Vista previa de enlaces (pulsación larga) | `allowsLinkPreview = false`: evita cargar URLs en una previsualización |
| ATS | **Activo** en release, **sin** `NSAllowsArbitraryLoads` ni excepciones. Debug: excepción **solo** para red local (`NSAllowsLocalNetworking`, en un `Info.plist` de Debug). Hay que verificar que cubre `localhost`; si no, `NSExceptionDomains` → `localhost` solo en Debug. |
| SSL | **No** se implementa `didReceive challenge` (validación estándar de iOS). Nunca `URLCredential(trust:)`. Sin *certificate pinning* (se rompería al renovar el certificado; se puede valorar en la Fase 8). |
| Inspección remota | `webView.isInspectable` **solo en Debug** |
| Sitios fraudulentos | `isFraudulentWebsiteWarningEnabled = true` (por defecto) |
| Cookies / sesión | §5–6: nunca se leen en código, se excluyen de copias de seguridad y se limpian cachés al cerrar sesión |
| Archivos temporales | Solo en `tmp/` del contenedor, con protección *complete*, nombre saneado y limpieza al cerrar el panel, cerrar sesión e iniciar |
| Permisos | Solo `NSCameraUsageDescription`. Sin fotos (PHPicker), ubicación, micrófono, contactos ni notificaciones. Permisos web (`getUserMedia`) denegados en `WKUIDelegate`. |
| Privacidad | `PrivacyInfo.xcprivacy` sin rastreo; sin SDK de analítica; sin logs con URLs (los enlaces de recuperación llevan token) |
| Capturas / multitarea | **Permitidas** (equivalente a D3 de Android). La miniatura del selector de apps muestra la pantalla; ocultarla sería una decisión aparte. |
| Contraseñas | Nunca almacenadas por la app |
| Cifrado de exportación | `ITSAppUsesNonExemptEncryption = NO` (solo HTTPS del sistema) |

## 11. Compatibilidad

| Ámbito | Detalle |
|--------|---------|
| iOS/iPadOS | 17.0 o superior (D1) |
| Dispositivos | iPhone (XS/XR y posteriores) y iPad compatibles con iPadOS 17 |
| PWA | La SPA ya reconoce la app (`SGSIUPTex-iOS`), así que no se cambia el frontend. La exportación de inventario (`blob:` + `<a download>`) funciona con `WKDownload`. |
| PWA en Safari (pantalla de inicio) | El problema de descargas con `target="_blank"` documentado en `pwa-implementation.md` §8 **es distinto** y sigue pendiente de tu aprobación. La app iOS no depende de él. |
| Backend | Sin cambios. En desarrollo, el simulador usa `http://localhost:8080` directamente (comparte la red de la Mac; no hace falta `adb reverse` ni tocar `.env`). Un iPhone físico necesitaría la IP de la Mac en `SANCTUM_STATEFUL_DOMAINS` (lo cambias tú) o un HTTPS de pruebas. |
| WebKit | El WebView de iOS se actualiza con el sistema; no hay riesgo de «WebView antiguo» como en Android (S7) |

## 12. Estrategia de pruebas

Backend de pruebas: la misma **pila desechable** de las fases 2 y 3 (MySQL en memoria, nginx con la CSP real, usuario de prueba con contraseña aleatoria). **Nunca tus datos.**

| Tipo | Herramienta | Qué |
|------|-------------|-----|
| Unitarias | XCTest | `PoliticaNavegacion` (los mismos +30 casos de Android), `NombreArchivo` (path traversal, RFC 5987), `AppConfig` (HTTPS en release), mapeo de errores HTTP y de red |
| Interfaz (simulador iPhone y iPad) | XCUITest | Login real, logout (`/me` → 401), persistencia tras terminar la app (`simctl terminate`), expiración (sesiones borradas en la BD desechable), descargas PDF/Excel/bitácora/inventario (panel, QuickLook y hoja de compartir), **1 registro por descarga** en `exportaciones_log`, `confirm()` nativo, gesto atrás, enlace externo → `SFSafariViewController`, rotación, modo oscuro (`simctl ui appearance dark`), iPad en Split View |
| Orquestadas | `scripts/pruebas-orquestadas.sh` (`xcrun simctl`) | Servidor caído y Reintentar (se detiene el nginx desechable); certificado **autofirmado** → «Conexión no segura»; sin conexión (ver nota) |
| Manuales en dispositivo físico | iPhone / iPad propio | **Cámara** (el simulador no tiene), modo avión real, Face ID/autocompletado, rendimiento |
| Regresión web | Igual que las fases 2–3 | Pest, Vitest, E2E de la PWA |
| Accesibilidad | Inspector de accesibilidad de Xcode | Etiquetas de VoiceOver en las vistas nativas, Dynamic Type |

Nota: cortar la red de un simulador es más limitado que en el emulador Android; la lógica de `NWPathMonitor` se probará con pruebas unitarias y el corte real en un dispositivo físico (modo avión).

## 13. Firma y generación del IPA

| Paso | Requisito | Comando o acción |
|------|-----------|------------------|
| Ejecutar en el simulador | Solo Xcode | `xcodebuild -scheme SGSIUPTex -destination 'platform=iOS Simulator,name=<iPhone>' build test` |
| Ejecutar en tu iPhone/iPad | Apple ID gratuito (*Personal Team*); el perfil caduca a los 7 días | Xcode → *Signing & Capabilities* → *Team* |
| Archivo (.xcarchive) | Firma válida | `xcodebuild archive -scheme SGSIUPTex -configuration Release -archivePath build/SGSIUPTex.xcarchive` |
| IPA | Perfil según el método | `xcodebuild -exportArchive -archivePath … -exportOptionsPlist ExportOptions/<metodo>.plist -exportPath build/ipa` |

Métodos de exportación:
- *development*: dispositivos registrados;
- *release-testing* (ad hoc): hasta 100 dispositivos por tipo;
- *app-store-connect*: TestFlight y App Store;
- *enterprise*: solo con Apple Developer **Enterprise**, que exige requisitos especiales.

Salvo *development*, todos requieren el **Apple Developer Program** (de pago).

El build de Release **no compilará hasta que exista la URL HTTPS de producción** (§3.2). No se firmará nada con certificados de prueba ni se subirán certificados o perfiles al repositorio.

## 14. Preparación para TestFlight y App Store (no se afirma que esté lista)

Requisitos previos, todos fuera del código:
1. **Cuenta de Apple Developer Program**:
   - Lo ideal es a nombre de la **Universidad Politécnica de Texcoco** como organización, lo que requiere número D-U-N-S y representante legal. Así la UPTex figura como editor.
   - Con una cuenta personal, el editor sería una persona física.
2. **App ID** `com.uptex.sgsi` registrado (hay que comprobar que esté disponible) y registro de la app en **App Store Connect**.
3. **Servidor de producción HTTPS** accesible desde Internet (Fase 8). Apple revisa la app en funcionamiento real.
4. **Cuenta de demostración** para el revisor de Apple, con datos de prueba, más instrucciones en las notas de revisión.
5. **Política de privacidad** publicada (URL) y **etiquetas de privacidad** en App Store Connect. La app envía a los servidores de la institución:
   - correo e identificador de usuario;
   - contenido del usuario (fotos y documentos);
   - datos de uso.
6. Capturas de pantalla de iPhone (6.9″/6.5″) y iPad (13″), descripción, palabras clave, URL de soporte y clasificación por edad.

Puntos de las guías de revisión que hay que justificar:
- **4.2 (funcionalidad mínima):** la app no es «solo una web». Funciones nativas:
  - descargas con QuickLook y hoja de compartir;
  - cámara;
  - pantallas de conexión y error;
  - gestos;
  - seguridad de dominio.

  Aun así, es el **riesgo principal de rechazo** de las apps basadas en WebView.
- **5.1.1(v) (eliminación de cuenta):** las cuentas las crea el administrador del SGSI (no hay autorregistro). Se explicará en las notas de revisión y conviene definir el procedimiento institucional de baja.
- **2.1 (completitud):** la app debe funcionar contra el servidor real sin errores.

Canales de distribución (decisión **D8**, a decidir en la Fase 8):

| Canal | Para qué |
|-------|----------|
| **TestFlight** | Pruebas internas (hasta 100 miembros del equipo) y externas (hasta 10 000, con revisión beta) |
| App Store pública | Cualquier persona puede descargarla; el acceso real lo limita el login |
| **App no listada** (*Unlisted*) | Solo con el enlace directo; adecuada para una herramienta institucional |
| **Apple Business Manager** (*Custom App*) | Distribución privada a la organización, si la UPTex usa ABM/MDM |

## 15. Riesgos y problemas previstos

| # | Riesgo | Mitigación |
|---|--------|------------|
| I1 | **Xcode no instalado** | Instalarlo desde la Mac App Store (autorización tuya) |
| I2 | **Disco con 11 GB libres** | Liberar ≥ 35 GB antes de instalar Xcode (§1) |
| I3 | Sin cuenta de pago no hay TestFlight ni App Store | El desarrollo y las pruebas en el simulador y en tu propio dispositivo no la necesitan |
| I4 | `startDownload(using:)` podría no enviar `Referer` → 401 de Sanctum | Añadir `Referer` del mismo origen y probarlo con `exportaciones_log` (lección H2) |
| I5 | Cookies de WebKit en copias de iCloud | Marcar sus carpetas como excluidas y verificar las rutas reales |
| I6 | NSAllowsLocalNetworking podría no cubrir `localhost` | Excepción `localhost` **solo** en Debug |
| I7 | Guía 4.2 de Apple | Documentar las funciones nativas; probar TestFlight antes de enviar |
| I8 | El simulador no prueba la cámara | Prueba manual en dispositivo físico |
| I9 | Service Worker no activo sin App-Bound Domains | Pantallas nativas (aceptado) o D5 |
| I10 | El tema de la SPA guardado en `localStorage` puede olvidarse (ITP, 7 días) | Efecto menor; sin cambios |

## 16. Decisiones que necesito de ti (antes de escribir código)

| # | Decisión | Recomendación |
|---|----------|---------------|
| **D0** | **Instalar Xcode y liberar espacio en disco** | Liberar ≥ 35 GB (opciones en §1; ninguna se ejecuta sin tu autorización) e instalar Xcode desde la Mac App Store, con su *runtime* de simulador de iOS. **Sin esto no se puede compilar ni probar.** |
| **D1** | Versión mínima | **iOS/iPadOS 17.0** (alternativa: 16.4, que cubre algunos dispositivos más antiguos con menos APIs nativas) |
| **D2** | Interfaz | **UIKit** con `WKWebView` (alternativa: SwiftUI que envuelve UIKit) |
| **D3** | Descargas | **`WKDownload`**: la cookie nunca sale de WebKit y hay una sola petición, con QuickLook y hoja de compartir (alternativa: `URLSession` con cookies copiadas, más código y más exposición) |
| **D4** | Enlaces externos | **`SFSafariViewController`** (dentro de la app, aislado) para `http(s)`; `mailto:`/`tel:` → apps del sistema (alternativa: abrir siempre Safari fuera de la app) |
| **D5** | App-Bound Domains (Service Worker y restricción extra de dominio a nivel de WebKit) | **No por ahora:** el dominio de producción aún no existe y las pantallas nativas cubren la desconexión. Reconsiderar en la Fase 8. |
| **D6** | Creación del proyecto Xcode | **A: `project.pbxproj` escrito a mano + `.xcconfig`**, sin herramientas nuevas (alternativas: XcodeGen con instalación, o plantilla creada por ti en Xcode) |
| **D7** | Firma para pruebas en dispositivo | **Personal Team** (Apple ID gratuito) para tu iPhone o iPad. Las credenciales las introduces tú en Xcode; nunca se guardan en el repositorio. |
| **D8** | Cuenta de distribución y canal | Decisión institucional: Apple Developer Program **de organización UPTex** y canal (TestFlight → no listada / Business Manager). Puede esperar a la Fase 8. |
| **D9** | Icono oscuro/tintado de iOS 18+ | **Solo el icono estándar** (logotipo sin alterar sobre blanco), igual que en Android |
| **D10** | Gesto atrás y salida | **Gesto nativo de deslizar** para regresar; **sin** «doble pulsación para salir» (no existe en iOS) |

Con tu aprobación de esta etapa, las decisiones D0–D10, y Xcode instalado con espacio suficiente, la Etapa 2 creará `ios/`, implementará, ejecutará las pruebas y documentará los resultados en este mismo archivo.
