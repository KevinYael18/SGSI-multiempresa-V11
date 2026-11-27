import { describe, it, expect, beforeEach, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';

/**
 * Ejecuta el public/sw.js REAL en un contexto aislado con caches/fetch simulados
 * y verifica la regla crítica: nada privado se intercepta ni se guarda.
 */
// Vitest se ejecuta desde frontend/ (npm test).
const CODIGO = readFileSync(resolve(process.cwd(), 'public/sw.js'), 'utf8');
const ORIGEN = 'https://sgsi.test';

function respuesta(cuerpo = 'ok', { status = 200, headers = {}, type = 'basic' } = {}) {
    const r = new Response(cuerpo, { status, headers });
    Object.defineProperty(r, 'type', { value: type });
    const clonar = r.clone.bind(r);
    r.clone = () => { const c = clonar(); Object.defineProperty(c, 'type', { value: type }); return c; };
    return r;
}

function peticion(ruta, { method = 'GET', mode = 'cors', headers = {} } = {}) {
    // Cabeceras simples: el Headers de jsdom descarta «Range», que aquí sí se necesita.
    const nombres = Object.keys(headers).map((n) => n.toLowerCase());
    return { url: new URL(ruta, ORIGEN).href, method, mode, headers: { has: (n) => nombres.includes(n.toLowerCase()) } };
}

function crearEntorno(fetchImpl) {
    const listeners = {};
    const almacen = new Map();
    const clave = (r) => (typeof r === 'string' ? new URL(r, ORIGEN).href : r.url);
    const abrir = (nombre) => {
        if (!almacen.has(nombre)) almacen.set(nombre, new Map());
        const m = almacen.get(nombre);
        return {
            match: async (r) => m.get(clave(r))?.clone(),
            put: async (r, res) => { m.set(clave(r), res); },
            addAll: async (lista) => { for (const r of lista) m.set(clave(r), await fetchImpl(r)); },
            keys: async () => [...m.keys()].map((url) => ({ url })),
            delete: async (r) => m.delete(clave(r)),
        };
    };
    const caches = {
        open: async (n) => abrir(n),
        keys: async () => [...almacen.keys()],
        delete: async (n) => almacen.delete(n),
        match: async (r, { cacheName } = {}) => (almacen.has(cacheName) ? abrir(cacheName).match(r) : undefined),
    };
    class Req { constructor(ruta, init = {}) { this.url = new URL(ruta, ORIGEN).href; this.cache = init.cache; } }
    const self = {
        location: new URL(`${ORIGEN}/sw.js`),
        addEventListener: (tipo, fn) => { listeners[tipo] = fn; },
        clients: { claim: vi.fn(async () => {}) },
        skipWaiting: vi.fn(),
    };
    vm.runInNewContext(CODIGO, { self, caches, fetch: fetchImpl, Request: Req, Response, URL, Set, Promise });
    return { listeners, almacen, self };
}

async function ciclo(listeners, tipo, extra = {}) {
    const esperas = [];
    listeners[tipo]({ waitUntil: (p) => esperas.push(p), ...extra });
    await Promise.all(esperas);
}

function despachar(listeners, req) {
    let resultado = null;
    const esperas = [];
    listeners.fetch({ request: req, respondWith: (p) => { resultado = Promise.resolve(p); }, waitUntil: (p) => esperas.push(p) });
    return { interceptada: resultado !== null, resultado, esperas };
}

function urlsGuardadas(almacen) {
    return [...almacen.values()].flatMap((m) => [...m.keys()]);
}

describe('Service Worker (public/sw.js)', () => {
    let fetchMock;
    let entorno;

    beforeEach(async () => {
        fetchMock = vi.fn(async () => respuesta('contenido'));
        entorno = crearEntorno(fetchMock);
        await ciclo(entorno.listeners, 'install');
    });

    it('precarga únicamente archivos públicos del shell', () => {
        const urls = urlsGuardadas(entorno.almacen).map((u) => new URL(u).pathname).sort();
        expect(urls).toEqual([
            '/favicon.ico', '/manifest.webmanifest', '/offline.css', '/offline.html',
            '/pwa-icons/apple-touch-icon.png', '/pwa-icons/icon-192.png', '/pwa-icons/icon-512.png',
        ]);
        expect(entorno.self.skipWaiting).not.toHaveBeenCalled(); // la actualización la decide el usuario
    });

    it.each([
        ['/api/v1/me'],
        ['/api/v1/incidentes?page=2'],
        ['/api/v1/riesgos'],
        ['/api/v1/activos/abc'],
        ['/api/v1/evidencias/9/descargar'],
        ['/api/v1/ia/conversaciones'],
        ['/api/v1/usuarios'],
        ['/api/v1/reportes/riesgos.pdf'],
        ['/sanctum/csrf-cookie'],
        ['/storage/fotos-perfil/x.webp'],
        // Multiempresa F6: foto de perfil privada (endpoint autenticado).
        ['/api/v1/usuarios/0b6f5c1e-3a52-4f1e-9a43-2b1d1c8a9e10/foto?v=1a2b3c4d5e6f'],
        ['/up'],
    ])('no intercepta ni guarda la ruta privada %s', (ruta) => {
        const antes = urlsGuardadas(entorno.almacen).length;
        expect(despachar(entorno.listeners, peticion(ruta)).interceptada).toBe(false);
        expect(despachar(entorno.listeners, peticion(ruta, { mode: 'navigate' })).interceptada).toBe(false);
        expect(urlsGuardadas(entorno.almacen).length).toBe(antes);
    });

    it('no intercepta mutaciones, peticiones por rangos ni otros orígenes', () => {
        expect(despachar(entorno.listeners, peticion('/assets/a.js', { method: 'POST' })).interceptada).toBe(false);
        expect(despachar(entorno.listeners, peticion('/assets/v.mp4', { headers: { Range: 'bytes=0-' } })).interceptada).toBe(false);
        expect(despachar(entorno.listeners, peticion('https://fonts.gstatic.com/x.woff2')).interceptada).toBe(false);
    });

    it('guarda /assets/* públicos y los sirve desde caché', async () => {
        const { interceptada, resultado } = despachar(entorno.listeners, peticion('/assets/index-abc123.js'));
        expect(interceptada).toBe(true);
        expect(await (await resultado).text()).toBe('contenido');
        expect(urlsGuardadas(entorno.almacen)).toContain(`${ORIGEN}/assets/index-abc123.js`);

        fetchMock.mockClear();
        await despachar(entorno.listeners, peticion('/assets/index-abc123.js')).resultado;
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it.each([
        [{ 'Cache-Control': 'private, max-age=3600' }],
        [{ 'Cache-Control': 'no-store' }],
        [{ 'Content-Disposition': 'attachment; filename="x.pdf"' }],
        [{ 'Set-Cookie': 'a=b' }],
    ])('no guarda respuestas privadas aunque lleguen por /assets (%o)', async (headers) => {
        fetchMock.mockResolvedValueOnce(respuesta('secreto', { headers }));
        const { resultado } = despachar(entorno.listeners, peticion('/assets/privado.js'));
        expect(await (await resultado).text()).toBe('secreto'); // se entrega al usuario…
        expect(urlsGuardadas(entorno.almacen)).not.toContain(`${ORIGEN}/assets/privado.js`); // …pero no se guarda
    });

    it('no guarda respuestas de error ni opacas', async () => {
        fetchMock.mockResolvedValueOnce(respuesta('x', { status: 404 }));
        await despachar(entorno.listeners, peticion('/assets/no-existe.js')).resultado;
        fetchMock.mockResolvedValueOnce(respuesta('x', { type: 'opaque' }));
        await despachar(entorno.listeners, peticion('/assets/opaca.js')).resultado;
        const urls = urlsGuardadas(entorno.almacen);
        expect(urls).not.toContain(`${ORIGEN}/assets/no-existe.js`);
        expect(urls).not.toContain(`${ORIGEN}/assets/opaca.js`);
    });

    it('la navegación va a la red y NO guarda el HTML de las vistas', async () => {
        fetchMock.mockResolvedValueOnce(respuesta('<html>incidentes</html>'));
        const { interceptada, resultado } = despachar(entorno.listeners, peticion('/incidentes', { mode: 'navigate' }));
        expect(interceptada).toBe(true);
        expect(await (await resultado).text()).toBe('<html>incidentes</html>');
        expect(urlsGuardadas(entorno.almacen)).not.toContain(`${ORIGEN}/incidentes`);
    });

    it('sin conexión, la navegación muestra la página offline estática', async () => {
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        const { resultado } = despachar(entorno.listeners, peticion('/riesgos', { mode: 'navigate' }));
        expect(await (await resultado).text()).toBe('contenido'); // offline.html precargada
    });

    it('al activar borra solo cachés sgsi-* de otras versiones', async () => {
        entorno.almacen.set('sgsi-assets-version-vieja', new Map([['x', respuesta()]]));
        entorno.almacen.set('otra-app', new Map());
        await ciclo(entorno.listeners, 'activate');
        const nombres = [...entorno.almacen.keys()];
        expect(nombres).not.toContain('sgsi-assets-version-vieja');
        expect(nombres).toContain('otra-app');
        expect(nombres.some((n) => n.startsWith('sgsi-shell-'))).toBe(true);
    });

    it('LIMPIAR_CACHES (cierre de sesión) vacía las cachés y vuelve a precargar solo el shell', async () => {
        await despachar(entorno.listeners, peticion('/assets/index-abc123.js')).resultado;
        await ciclo(entorno.listeners, 'message', { source: { url: `${ORIGEN}/` }, data: { tipo: 'LIMPIAR_CACHES' } });
        const urls = urlsGuardadas(entorno.almacen);
        expect(urls).not.toContain(`${ORIGEN}/assets/index-abc123.js`);
        expect(urls).toContain(`${ORIGEN}/offline.html`);
    });

    it('ignora mensajes de otro origen y solo hace skipWaiting cuando se le pide', async () => {
        await ciclo(entorno.listeners, 'message', { source: { url: 'https://malicioso.test/' }, data: { tipo: 'SKIP_WAITING' } });
        expect(entorno.self.skipWaiting).not.toHaveBeenCalled();
        await ciclo(entorno.listeners, 'message', { source: { url: `${ORIGEN}/` }, data: { tipo: 'SKIP_WAITING' } });
        expect(entorno.self.skipWaiting).toHaveBeenCalledTimes(1);
    });
});

describe('rutas públicas de la PWA', () => {
    // Apache (php:8.4-apache, Debian) trae «Alias /icons/ /usr/share/apache2/icons/»:
    // cualquier archivo bajo /icons/ responde 404 aunque exista en public/.
    it('no usa /icons/ (ruta reservada por mod_alias de Apache)', () => {
        for (const archivo of ['public/sw.js', 'public/manifest.webmanifest', 'public/offline.html', 'index.html']) {
            expect(readFileSync(resolve(process.cwd(), archivo), 'utf8'), archivo).not.toMatch(/["'(]\/icons\//);
        }
    });
});
