import pushApi from '../api/push';

/**
 * Notificaciones push (Web Push) de ESTE dispositivo. La suscripción la crea
 * el navegador con la clave pública VAPID del servidor; el servidor solo
 * guarda la dirección y las claves públicas del navegador para cifrar.
 * Todas las funciones reciben sus dependencias para poder probarlas.
 */

/**
 * @typedef {'activado' | 'denegado' | 'no_soportado' | 'no_configurado' | 'sin_service_worker'} ResultadoActivacion
 */

/** Clave VAPID (base64url) → bytes, como la pide PushManager.subscribe(). */
export function base64UrlABytes(base64url) {
    const relleno = '='.repeat((4 - (base64url.length % 4)) % 4);
    const base64 = (base64url + relleno).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
}

function soportado(nav, win) {
    return Boolean(win?.isSecureContext && nav?.serviceWorker && win?.PushManager && win?.Notification);
}

const ESPERA_MAX_SW_MS = 10000;

/**
 * Registro del Service Worker SIN colgarse: `serviceWorker.ready` nunca resuelve
 * si el navegador rechazó el registro (p. ej. certificado HTTPS no confiable).
 * Si no hay registro se intenta registrar; si falla devuelve null.
 */
async function obtenerRegistro(nav, esperaMs = ESPERA_MAX_SW_MS) {
    let registro = await nav.serviceWorker.getRegistration().catch(() => null);
    if (!registro) {
        registro = await nav.serviceWorker
            .register('/sw.js', { scope: '/', updateViaCache: 'none' })
            .catch(() => null);
    }
    if (!registro) return null;
    if (registro.active) return registro;

    let temporizador;
    const limite = new Promise((resolver) => { temporizador = setTimeout(() => resolver(null), esperaMs); });
    const listo = await Promise.race([nav.serviceWorker.ready, limite]);
    clearTimeout(temporizador);
    return listo;
}

async function suscripcionActual(nav, esperaMs) {
    const registro = await obtenerRegistro(nav, esperaMs);
    if (!registro) return { registro: null, suscripcion: null };
    return { registro, suscripcion: await registro.pushManager.getSubscription() };
}

/**
 * @returns {Promise<{ soportado: boolean, permiso: string, activo: boolean, sinServiceWorker: boolean }>}
 */
export async function estadoPush({ nav = globalThis.navigator, win = globalThis.window, esperaMs } = {}) {
    if (!soportado(nav, win)) return { soportado: false, permiso: 'default', activo: false, sinServiceWorker: false };
    const { registro, suscripcion } = await suscripcionActual(nav, esperaMs);
    return {
        soportado: true,
        permiso: win.Notification.permission,
        activo: suscripcion !== null,
        sinServiceWorker: registro === null,
    };
}

/** @returns {Promise<ResultadoActivacion>} */
export async function activarPush({ nav = globalThis.navigator, win = globalThis.window, api = pushApi, esperaMs } = {}) {
    if (!soportado(nav, win)) return 'no_soportado';

    const { data } = await api.clavePublica();
    const clave = data?.data?.clave_publica;
    if (!clave) return 'no_configurado';

    const permiso = await win.Notification.requestPermission();
    if (permiso !== 'granted') return 'denegado';

    const { registro, suscripcion: existente } = await suscripcionActual(nav, esperaMs);
    if (!registro) return 'sin_service_worker';
    const suscripcion = existente ?? await registro.pushManager.subscribe({
        userVisibleOnly: true, // obligatorio: cada push muestra una notificación visible
        applicationServerKey: base64UrlABytes(clave),
    });

    const { endpoint, keys } = suscripcion.toJSON();
    await api.suscribir({ endpoint, keys: { p256dh: keys.p256dh, auth: keys.auth } });
    return 'activado';
}

/**
 * Quita la suscripción del servidor y del navegador. Nunca lanza: también se
 * usa al cerrar sesión, para que un equipo compartido no siga recibiendo avisos.
 */
export async function desactivarPush({ nav = globalThis.navigator, api = pushApi } = {}) {
    try {
        if (!nav?.serviceWorker) return;
        // getRegistration() no espera: `ready` nunca resuelve si no hay SW registrado
        // (p. ej. en desarrollo), y el cierre de sesión quedaría colgado.
        const registro = nav.serviceWorker.getRegistration
            ? await nav.serviceWorker.getRegistration()
            : await nav.serviceWorker.ready;
        const suscripcion = await registro?.pushManager?.getSubscription();
        if (!suscripcion) return;
        await api.desuscribir(suscripcion.endpoint).catch(() => {});
        await suscripcion.unsubscribe();
    } catch {
        /* sin push disponible no hay nada que quitar */
    }
}
