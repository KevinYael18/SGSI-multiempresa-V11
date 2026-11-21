import { reactive } from 'vue';
import { esAppNativa, esIOS, esStandalone } from './entorno';

/**
 * PWA de SGSI UPTex: registro del Service Worker (public/sw.js), aviso de
 * actualización con confirmación del usuario, instalación y estado de conexión.
 * No guarda datos del sistema en ningún almacenamiento del navegador.
 */
export const estadoPwa = reactive({
    actualizacionDisponible: false,
    instalable: false,       // Chrome/Edge/Android ofrecieron beforeinstallprompt
    mostrarGuiaIOS: false,   // Safari iOS: instrucciones «Compartir → Agregar a inicio»
    instalada: false,
    enLinea: true,
});

const CLAVE_AVISO = 'sgsi_pwa_aviso_instalacion'; // solo una marca de tiempo (preferencia local)
const DIAS_SILENCIO = 30;

let registro = null;
let eventoInstalacion = null;
let recargaSolicitada = false;

export async function registrarServiceWorker({ nav = navigator, win = window, doc = document } = {}) {
    if (!nav || !('serviceWorker' in nav) || !win?.isSecureContext) return null;
    try {
        // updateViaCache:'none' → el navegador siempre revalida sw.js con el servidor.
        registro = await nav.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
    } catch {
        return null; // sin SW la aplicación funciona exactamente igual que antes
    }

    // Una versión nueva quedó instalada y espera: solo se avisa si ya había una
    // versión controlando la página (en la primera instalación no hay nada que actualizar).
    if (registro.waiting && nav.serviceWorker.controller) estadoPwa.actualizacionDisponible = true;

    registro.addEventListener('updatefound', () => {
        const nuevo = registro.installing;
        if (!nuevo) return;
        nuevo.addEventListener('statechange', () => {
            if (nuevo.state === 'installed' && nav.serviceWorker.controller) {
                estadoPwa.actualizacionDisponible = true;
            }
        });
    });

    // Solo se recarga cuando el USUARIO pidió actualizar (nunca a mitad de un formulario).
    nav.serviceWorker.addEventListener('controllerchange', () => {
        if (recargaSolicitada) win.location.reload();
    });

    // Al volver a la app se comprueba si hay versión nueva.
    doc?.addEventListener?.('visibilitychange', () => {
        if (doc.visibilityState === 'visible') registro.update().catch(() => {});
    });

    return registro;
}

/** El usuario aceptó: se activa la versión en espera y se recarga una sola vez. */
export function aplicarActualizacion() {
    if (!registro?.waiting) return false;
    recargaSolicitada = true;
    registro.waiting.postMessage({ tipo: 'SKIP_WAITING' });
    return true;
}

/** «Más tarde»: la versión nueva se activará sola cuando se cierren todas las pestañas. */
export function posponerActualizacion() {
    estadoPwa.actualizacionDisponible = false;
}

function leerAviso(almacen) {
    try {
        const marca = Number(almacen?.getItem(CLAVE_AVISO));
        return Number.isFinite(marca) && marca > 0 && Date.now() - marca < DIAS_SILENCIO * 864e5;
    } catch {
        return false;
    }
}

export function escucharInstalacion({ win = window, nav = navigator, almacen = globalThis.localStorage } = {}) {
    estadoPwa.instalada = esStandalone(win, nav);
    const nativa = esAppNativa(nav);
    const descartado = leerAviso(almacen);

    win.addEventListener('beforeinstallprompt', (evento) => {
        // Se sustituye la mini-barra del navegador por un aviso discreto propio.
        evento.preventDefault();
        eventoInstalacion = evento;
        estadoPwa.instalable = !nativa && !estadoPwa.instalada && !leerAviso(almacen);
    });

    win.addEventListener('appinstalled', () => {
        estadoPwa.instalada = true;
        estadoPwa.instalable = false;
        eventoInstalacion = null;
    });

    estadoPwa.mostrarGuiaIOS = esIOS(nav) && !estadoPwa.instalada && !nativa && !descartado;
}

export async function instalar() {
    if (!eventoInstalacion) return false;
    const evento = eventoInstalacion;
    eventoInstalacion = null;
    estadoPwa.instalable = false;
    await evento.prompt();
    const { outcome } = await evento.userChoice;
    return outcome === 'accepted';
}

export function descartarAvisoInstalacion(almacen = globalThis.localStorage) {
    estadoPwa.instalable = false;
    estadoPwa.mostrarGuiaIOS = false;
    try { almacen?.setItem(CLAVE_AVISO, String(Date.now())); } catch { /* almacenamiento bloqueado: no pasa nada */ }
}

export function escucharConexion({ win = window, nav = navigator } = {}) {
    estadoPwa.enLinea = nav.onLine !== false;
    win.addEventListener('online', () => { estadoPwa.enLinea = true; });
    win.addEventListener('offline', () => { estadoPwa.enLinea = false; });
}

/**
 * Cierre de sesión: se vacían las cachés de la PWA. No toca cookies, sesión
 * ni almacenamiento de autenticación (no existe ninguno en el navegador).
 */
export async function limpiarCachesPwa({ nav = globalThis.navigator, cachesApi = globalThis.caches } = {}) {
    try {
        const controlador = nav?.serviceWorker?.controller;
        if (controlador) {
            controlador.postMessage({ tipo: 'LIMPIAR_CACHES' });
            return;
        }
        if (!cachesApi) return;
        const nombres = await cachesApi.keys();
        await Promise.all(nombres.filter((n) => n.startsWith('sgsi-')).map((n) => cachesApi.delete(n)));
    } catch {
        /* nunca debe impedir el cierre de sesión */
    }
}

export function iniciarPwa() {
    if (typeof window === 'undefined') return;
    escucharConexion();
    escucharInstalacion();
    // En desarrollo (vite dev) no se registra: evita servir módulos de Vite desde caché.
    if (import.meta.env.PROD) {
        window.addEventListener('load', () => { registrarServiceWorker(); }, { once: true });
    }
}
