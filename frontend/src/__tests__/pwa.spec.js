import { describe, it, expect, vi, beforeEach } from 'vitest';
import { esAppAndroid, esAppIOS, esAppNativa, esIOS, esStandalone } from '../pwa/entorno';
import {
    estadoPwa,
    registrarServiceWorker,
    aplicarActualizacion,
    escucharInstalacion,
    descartarAvisoInstalacion,
    escucharConexion,
    limpiarCachesPwa,
} from '../pwa/servicio';

const UA_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1';
const UA_ANDROID = 'Mozilla/5.0 (Linux; Android 15; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';

function almacenFalso() {
    const datos = new Map();
    return { getItem: (k) => datos.get(k) ?? null, setItem: (k, v) => datos.set(k, String(v)) };
}

function ventanaFalsa({ standalone = false, seguro = true } = {}) {
    const oyentes = {};
    return {
        isSecureContext: seguro,
        matchMedia: () => ({ matches: standalone }),
        addEventListener: (t, fn) => { oyentes[t] = fn; },
        location: { reload: vi.fn() },
        emitir: (t, e) => oyentes[t]?.(e),
    };
}

beforeEach(() => {
    Object.assign(estadoPwa, { actualizacionDisponible: false, instalable: false, mostrarGuiaIOS: false, instalada: false, enLinea: true });
});

describe('detección de entorno', () => {
    it('reconoce las apps nativas solo por su marca de User-Agent', () => {
        expect(esAppAndroid({ userAgent: `${UA_ANDROID} SGSIUPTex-Android/1.0` })).toBe(true);
        expect(esAppIOS({ userAgent: `${UA_IPHONE} SGSIUPTex-iOS/1.0` })).toBe(true);
        expect(esAppNativa({ userAgent: UA_ANDROID })).toBe(false);
        expect(esAppNativa({ userAgent: UA_IPHONE })).toBe(false);
    });

    it('detecta iOS, incluido el iPad que se presenta como MacIntel', () => {
        expect(esIOS({ userAgent: UA_IPHONE })).toBe(true);
        expect(esIOS({ userAgent: 'Macintosh', platform: 'MacIntel', maxTouchPoints: 5 })).toBe(true);
        expect(esIOS({ userAgent: 'Macintosh', platform: 'MacIntel', maxTouchPoints: 0 })).toBe(false);
        expect(esIOS({ userAgent: UA_ANDROID })).toBe(false);
    });

    it('detecta el modo standalone (instalada)', () => {
        expect(esStandalone(ventanaFalsa({ standalone: true }), {})).toBe(true);
        expect(esStandalone(ventanaFalsa(), { standalone: true })).toBe(true);
        expect(esStandalone(ventanaFalsa(), {})).toBe(false);
    });
});

describe('registro del Service Worker y actualización', () => {
    function navFalso({ controlador = {}, waiting = null } = {}) {
        const oyentesSw = {};
        const registro = {
            waiting, installing: null, update: vi.fn(async () => {}),
            addEventListener: vi.fn(),
        };
        return {
            registro,
            nav: {
                serviceWorker: {
                    controller: controlador,
                    register: vi.fn(async () => registro),
                    addEventListener: (t, fn) => { oyentesSw[t] = fn; },
                },
            },
            oyentesSw,
        };
    }

    it('no registra nada fuera de un contexto seguro (HTTP no local)', async () => {
        const { nav } = navFalso();
        expect(await registrarServiceWorker({ nav, win: ventanaFalsa({ seguro: false }), doc: null })).toBeNull();
        expect(nav.serviceWorker.register).not.toHaveBeenCalled();
    });

    it('registra /sw.js con alcance raíz y revalidación del script', async () => {
        const { nav } = navFalso();
        await registrarServiceWorker({ nav, win: ventanaFalsa(), doc: null });
        expect(nav.serviceWorker.register).toHaveBeenCalledWith('/sw.js', { scope: '/', updateViaCache: 'none' });
    });

    it('avisa de la actualización y solo recarga cuando el usuario la acepta', async () => {
        const waiting = { postMessage: vi.fn() };
        const { nav, oyentesSw } = navFalso({ waiting });
        const win = ventanaFalsa();
        await registrarServiceWorker({ nav, win, doc: null });
        expect(estadoPwa.actualizacionDisponible).toBe(true);

        oyentesSw.controllerchange(); // un cambio de controlador sin petición del usuario
        expect(win.location.reload).not.toHaveBeenCalled();

        expect(aplicarActualizacion()).toBe(true);
        expect(waiting.postMessage).toHaveBeenCalledWith({ tipo: 'SKIP_WAITING' });
        oyentesSw.controllerchange();
        expect(win.location.reload).toHaveBeenCalledTimes(1);
    });

    it('no muestra aviso de actualización en la primera instalación', async () => {
        const { nav } = navFalso({ controlador: null, waiting: { postMessage: vi.fn() } });
        await registrarServiceWorker({ nav, win: ventanaFalsa(), doc: null });
        expect(estadoPwa.actualizacionDisponible).toBe(false);
    });
});

describe('instalación', () => {
    it('ofrece instalar cuando el navegador lo permite', () => {
        const win = ventanaFalsa();
        escucharInstalacion({ win, nav: { userAgent: UA_ANDROID }, almacen: almacenFalso() });
        const evento = { preventDefault: vi.fn() };
        win.emitir('beforeinstallprompt', evento);
        expect(evento.preventDefault).toHaveBeenCalled();
        expect(estadoPwa.instalable).toBe(true);
        win.emitir('appinstalled');
        expect(estadoPwa.instalada).toBe(true);
        expect(estadoPwa.instalable).toBe(false);
    });

    it('no ofrece instalar dentro de las apps nativas', () => {
        const win = ventanaFalsa();
        escucharInstalacion({ win, nav: { userAgent: `${UA_ANDROID} SGSIUPTex-Android/1.0` }, almacen: almacenFalso() });
        win.emitir('beforeinstallprompt', { preventDefault: vi.fn() });
        expect(estadoPwa.instalable).toBe(false);
    });

    it('muestra la guía de iOS en Safari y la oculta si ya está instalada o se descartó', () => {
        const almacen = almacenFalso();
        escucharInstalacion({ win: ventanaFalsa(), nav: { userAgent: UA_IPHONE }, almacen });
        expect(estadoPwa.mostrarGuiaIOS).toBe(true);

        descartarAvisoInstalacion(almacen);
        expect(estadoPwa.mostrarGuiaIOS).toBe(false);
        escucharInstalacion({ win: ventanaFalsa(), nav: { userAgent: UA_IPHONE }, almacen });
        expect(estadoPwa.mostrarGuiaIOS).toBe(false);

        escucharInstalacion({ win: ventanaFalsa({ standalone: true }), nav: { userAgent: UA_IPHONE }, almacen: almacenFalso() });
        expect(estadoPwa.mostrarGuiaIOS).toBe(false);
    });

    it('descartar el aviso no falla si el almacenamiento está bloqueado', () => {
        const bloqueado = { setItem: () => { throw new Error('bloqueado'); } };
        expect(() => descartarAvisoInstalacion(bloqueado)).not.toThrow();
    });
});

describe('conexión', () => {
    it('refleja los eventos online/offline', () => {
        const win = ventanaFalsa();
        escucharConexion({ win, nav: { onLine: true } });
        win.emitir('offline');
        expect(estadoPwa.enLinea).toBe(false);
        win.emitir('online');
        expect(estadoPwa.enLinea).toBe(true);
    });
});

describe('limpieza de cachés al cerrar sesión', () => {
    it('pide al Service Worker que vacíe sus cachés', async () => {
        const controller = { postMessage: vi.fn() };
        await limpiarCachesPwa({ nav: { serviceWorker: { controller } }, cachesApi: null });
        expect(controller.postMessage).toHaveBeenCalledWith({ tipo: 'LIMPIAR_CACHES' });
    });

    it('sin Service Worker activo borra directamente solo las cachés sgsi-*', async () => {
        const cachesApi = { keys: vi.fn(async () => ['sgsi-shell-1', 'sgsi-assets-1', 'otra']), delete: vi.fn(async () => true) };
        await limpiarCachesPwa({ nav: {}, cachesApi });
        expect(cachesApi.delete.mock.calls.map((c) => c[0])).toEqual(['sgsi-shell-1', 'sgsi-assets-1']);
    });

    it('nunca lanza error (no debe impedir el cierre de sesión)', async () => {
        const cachesApi = { keys: vi.fn(async () => { throw new Error('x'); }) };
        await expect(limpiarCachesPwa({ nav: {}, cachesApi })).resolves.toBeUndefined();
    });
});
