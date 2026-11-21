import { describe, it, expect, vi, beforeEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { activarPush, desactivarPush, estadoPush, base64UrlABytes } from '../pwa/push';

/** Navegador simulado con Service Worker + PushManager. */
function navegador({ suscripcionExistente = null, permiso = 'default', permisoTrasPedir = 'granted' } = {}) {
    let actual = suscripcionExistente;
    const pushManager = {
        getSubscription: vi.fn(async () => actual),
        subscribe: vi.fn(async (opciones) => {
            actual = suscripcion('https://fcm.googleapis.com/fcm/send/nuevo', opciones);
            return actual;
        }),
    };
    const Notification = { permission: permiso, requestPermission: vi.fn(async () => { Notification.permission = permisoTrasPedir; return permisoTrasPedir; }) };
    return {
        nav: { serviceWorker: {
            ready: Promise.resolve({ pushManager }),
            getRegistration: vi.fn(async () => ({ active: {}, pushManager })),
            register: vi.fn(async () => ({ active: {}, pushManager })),
        } },
        win: { isSecureContext: true, PushManager: function PushManager() {}, Notification },
        pushManager,
        Notification,
    };
}

function suscripcion(endpoint, opciones = {}) {
    return {
        endpoint,
        opciones,
        toJSON: () => ({ endpoint, keys: { p256dh: 'clave-p256dh', auth: 'clave-auth' } }),
        unsubscribe: vi.fn(async () => true),
    };
}

function apiSimulada({ clave = 'BEl62iUYgUivxIkv69yViEuiBIa-Ib9-SkvMeAtA3LFgDzkrxZJjSgSnfckjBJuBkr3qBUYIHBQFLXYp5Nksh8U' } = {}) {
    return {
        clavePublica: vi.fn(async () => ({ data: { data: { clave_publica: clave } } })),
        suscribir: vi.fn(async () => ({})),
        desuscribir: vi.fn(async () => ({})),
    };
}

describe('pwa/push — suscripción del dispositivo', () => {
    it('convierte la clave VAPID base64url a bytes', () => {
        expect(Array.from(base64UrlABytes('AQID_-8'))).toEqual([1, 2, 3, 255, 239]);
    });

    it('informa que no hay soporte cuando el navegador no tiene PushManager', async () => {
        const { nav } = navegador();
        const estado = await estadoPush({ nav, win: { isSecureContext: true, Notification: {} } });
        expect(estado.soportado).toBe(false);
    });

    it('activa: pide permiso, se suscribe con la clave del servidor y registra el dispositivo', async () => {
        const { nav, win, pushManager } = navegador();
        const api = apiSimulada();

        const resultado = await activarPush({ nav, win, api });

        expect(resultado).toBe('activado');
        expect(win.Notification.requestPermission).toHaveBeenCalled();
        const opciones = pushManager.subscribe.mock.calls[0][0];
        expect(opciones.userVisibleOnly).toBe(true);
        expect(opciones.applicationServerKey).toBeInstanceOf(Uint8Array);
        expect(api.suscribir).toHaveBeenCalledWith({ endpoint: 'https://fcm.googleapis.com/fcm/send/nuevo', keys: { p256dh: 'clave-p256dh', auth: 'clave-auth' } });
    });

    it('no se suscribe si el usuario niega el permiso', async () => {
        const { nav, win, pushManager } = navegador({ permisoTrasPedir: 'denied' });
        const api = apiSimulada();

        expect(await activarPush({ nav, win, api })).toBe('denegado');
        expect(pushManager.subscribe).not.toHaveBeenCalled();
        expect(api.suscribir).not.toHaveBeenCalled();
    });

    it('no se suscribe si el servidor no tiene push configurado', async () => {
        const { nav, win, pushManager } = navegador();

        expect(await activarPush({ nav, win, api: apiSimulada({ clave: null }) })).toBe('no_configurado');
        expect(pushManager.subscribe).not.toHaveBeenCalled();
    });

    it('desactiva: avisa al servidor y cancela la suscripción del navegador', async () => {
        const existente = suscripcion('https://fcm.googleapis.com/fcm/send/viejo');
        const { nav } = navegador({ suscripcionExistente: existente, permiso: 'granted' });
        const api = apiSimulada();

        await desactivarPush({ nav, api });

        expect(api.desuscribir).toHaveBeenCalledWith('https://fcm.googleapis.com/fcm/send/viejo');
        expect(existente.unsubscribe).toHaveBeenCalled();
    });

    it('desactivar nunca lanza error (se usa al cerrar sesión)', async () => {
        const existente = suscripcion('https://fcm.googleapis.com/fcm/send/viejo');
        const { nav } = navegador({ suscripcionExistente: existente });
        const api = { ...apiSimulada(), desuscribir: vi.fn(async () => { throw new Error('sin red'); }) };

        await expect(desactivarPush({ nav, api })).resolves.toBeUndefined();
        expect(existente.unsubscribe).toHaveBeenCalled();
    });
});

// ------------------------------------------------------------------ Service Worker

const CODIGO_SW = readFileSync(resolve(process.cwd(), 'public/sw.js'), 'utf8');
const ORIGEN = 'https://sgsi.test';

function entornoSw({ ventanas = [] } = {}) {
    const listeners = {};
    const self = {
        location: new URL(`${ORIGEN}/sw.js`),
        addEventListener: (tipo, fn) => { listeners[tipo] = fn; },
        registration: { showNotification: vi.fn(async () => {}) },
        clients: { claim: vi.fn(), matchAll: vi.fn(async () => ventanas), openWindow: vi.fn(async () => {}) },
        skipWaiting: vi.fn(),
    };
    vm.runInNewContext(CODIGO_SW, { self, caches: {}, fetch: vi.fn(), Request: class {}, Response, URL, Set, Promise });
    return { listeners, self };
}

async function disparar(listener, evento) {
    const esperas = [];
    listener({ waitUntil: (p) => esperas.push(p), ...evento });
    await Promise.all(esperas);
}

describe('Service Worker — notificaciones push', () => {
    let entorno;
    beforeEach(() => { entorno = entornoSw(); });

    it('muestra la notificación con el título, texto y destino del push', async () => {
        const datos = { titulo: 'Nuevo incidente reportado', cuerpo: 'Ransomware en Lab 3', url: '/incidentes/abc', urgente: true, etiqueta: 'incidente-abc' };

        await disparar(entorno.listeners.push, { data: { json: () => datos } });

        const [titulo, opciones] = entorno.self.registration.showNotification.mock.calls[0];
        expect(titulo).toBe('Nuevo incidente reportado');
        expect(opciones.body).toBe('Ransomware en Lab 3');
        expect(opciones.data.url).toBe('/incidentes/abc');
        expect(opciones.tag).toBe('incidente-abc');
        // Urgente: no desaparece sola y vuelve a sonar aunque haya otra del mismo tema.
        expect(opciones.requireInteraction).toBe(true);
        expect(opciones.renotify).toBe(true);
    });

    it('nunca abre URLs externas aunque el push las traiga', async () => {
        await disparar(entorno.listeners.push, { data: { json: () => ({ titulo: 'x', url: 'https://sitio-malo.com/phishing' }) } });

        expect(entorno.self.registration.showNotification.mock.calls[0][1].data.url).toBe('/notificaciones');
    });

    it('muestra un aviso genérico si el push llega vacío o dañado', async () => {
        await disparar(entorno.listeners.push, { data: { json: () => { throw new Error('json inválido'); } } });

        expect(entorno.self.registration.showNotification.mock.calls[0][0]).toBe('SGSI UPTex');
    });

    it('al tocar la notificación abre la pantalla indicada si la app está cerrada', async () => {
        const notification = { close: vi.fn(), data: { url: '/incidentes/abc' } };

        await disparar(entorno.listeners.notificationclick, { notification });

        expect(notification.close).toHaveBeenCalled();
        expect(entorno.self.clients.openWindow).toHaveBeenCalledWith(`${ORIGEN}/incidentes/abc`);
    });

    it('al tocar la notificación reutiliza la pestaña abierta de la app', async () => {
        const ventana = { url: `${ORIGEN}/dashboard`, focus: vi.fn(async () => {}), navigate: vi.fn(async () => {}) };
        entorno = entornoSw({ ventanas: [ventana] });

        await disparar(entorno.listeners.notificationclick, { notification: { close: vi.fn(), data: { url: '/riesgos' } } });

        expect(ventana.focus).toHaveBeenCalled();
        expect(ventana.navigate).toHaveBeenCalledWith(`${ORIGEN}/riesgos`);
        expect(entorno.self.clients.openWindow).not.toHaveBeenCalled();
    });
});

describe('sin Service Worker (p. ej. certificado HTTPS no confiable)', () => {
    function sinServiceWorker() {
        const base = navegador();
        base.nav.serviceWorker = {
            ready: new Promise(() => {}), // nunca resuelve, como en el navegador real
            getRegistration: vi.fn(async () => undefined),
            register: vi.fn(async () => { throw new DOMException('SSL certificate error', 'SecurityError'); }),
        };
        return base;
    }

    it('estadoPush no se queda colgado y avisa que falta el Service Worker', async () => {
        const { nav, win } = sinServiceWorker();

        const estado = await estadoPush({ nav, win, esperaMs: 50 });

        expect(estado).toEqual({ soportado: true, permiso: 'default', activo: false, sinServiceWorker: true });
        expect(nav.serviceWorker.register).toHaveBeenCalledWith('/sw.js', { scope: '/', updateViaCache: 'none' });
    });

    it('activarPush devuelve sin_service_worker y no llama al servidor para suscribir', async () => {
        const { nav, win } = sinServiceWorker();
        const api = apiSimulada();

        const resultado = await activarPush({ nav, win, api, esperaMs: 50 });

        expect(resultado).toBe('sin_service_worker');
        expect(api.suscribir).not.toHaveBeenCalled();
    });

    it('si el registro existe pero nunca se activa, se rinde tras el tiempo límite', async () => {
        const { nav, win } = sinServiceWorker();
        nav.serviceWorker.getRegistration = vi.fn(async () => ({ active: null, pushManager: {} }));

        const estado = await estadoPush({ nav, win, esperaMs: 50 });

        expect(estado.sinServiceWorker).toBe(true);
    });

    it('registra el Service Worker si aún no estaba registrado', async () => {
        const { nav, win } = navegador();
        nav.serviceWorker.getRegistration = vi.fn(async () => undefined);

        const estado = await estadoPush({ nav, win });

        expect(nav.serviceWorker.register).toHaveBeenCalled();
        expect(estado.sinServiceWorker).toBe(false);
    });
});
