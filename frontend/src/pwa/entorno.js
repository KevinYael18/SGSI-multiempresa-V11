/**
 * Detección del entorno donde corre la SPA (solo presentación, NUNCA seguridad:
 * la autorización la hace siempre el backend).
 *
 * Las apps nativas (Fase 3 Android / Fase 4 iOS) añaden una marca al
 * User-Agent de su WebView; así la SPA sabe que no debe ofrecer «instalar» y
 * puede elegir un modo de descarga que el WebView soporte, sin ningún puente
 * JavaScript ↔ nativo (docs/mobile/architecture.md, decisión A3).
 */
export const MARCA_APP_ANDROID = 'SGSIUPTex-Android';
export const MARCA_APP_IOS = 'SGSIUPTex-iOS';

function navegador() {
    return typeof navigator !== 'undefined' ? navigator : {};
}

function ventana() {
    return typeof window !== 'undefined' ? window : undefined;
}

export function esAppAndroid(nav = navegador()) {
    return String(nav.userAgent || '').includes(MARCA_APP_ANDROID);
}

export function esAppIOS(nav = navegador()) {
    return String(nav.userAgent || '').includes(MARCA_APP_IOS);
}

export function esAppNativa(nav = navegador()) {
    return esAppAndroid(nav) || esAppIOS(nav);
}

/** iPhone/iPod/iPad (el iPad moderno se identifica como «MacIntel» con pantalla táctil). */
export function esIOS(nav = navegador()) {
    const ua = String(nav.userAgent || '');
    return /iPad|iPhone|iPod/.test(ua) || (nav.platform === 'MacIntel' && Number(nav.maxTouchPoints) > 1);
}

/** ¿Se está ejecutando como PWA instalada (pantalla de inicio)? */
export function esStandalone(win = ventana(), nav = navegador()) {
    if (nav.standalone === true) return true; // Safari iOS
    try {
        return Boolean(win?.matchMedia?.('(display-mode: standalone)').matches);
    } catch {
        return false;
    }
}
