/*
 * SGSI UPTex — Service Worker (escrito a mano, sin dependencias).
 * Diseño: docs/mobile/architecture.md §6 · Detalle: docs/mobile/pwa-implementation.md
 *
 * REGLA CRÍTICA: este SW solo guarda archivos PÚBLICOS de la interfaz
 * (JS/CSS compilados con hash, iconos, manifest y una página sin conexión
 * estática). NUNCA guarda respuestas de /api, /sanctum, /storage, descargas,
 * evidencias, documentos, IA ni nada marcado private/no-store. Esas peticiones
 * ni siquiera pasan por respondWith(): las atiende el navegador directamente.
 *
 * Versionado: al cambiar la LÓGICA de este archivo, incrementar VERSION. El
 * navegador detecta el cambio de bytes, instala la nueva versión en espera y
 * la SPA le pregunta al usuario antes de activarla (no hay skipWaiting automático).
 */
'use strict';

const VERSION = '2026.11.27-1'; // multiempresa: PWA por organización
const CACHE_SHELL = `sgsi-shell-${VERSION}`;   // archivos fijos precargados
const CACHE_ASSETS = `sgsi-assets-${VERSION}`; // /assets/* con hash (se llenan al usarse)
const PREFIJO = 'sgsi-';
const MAX_ASSETS = 150;
const PAGINA_OFFLINE = '/offline.html';

const SHELL = [
    PAGINA_OFFLINE,
    '/offline.css',
    '/manifest.webmanifest',
    '/favicon.ico',
    '/pwa-icons/icon-192.png',
    '/pwa-icons/icon-512.png',
    '/pwa-icons/apple-touch-icon.png',
];

// Rutas que JAMÁS se interceptan ni se guardan (datos, sesión, archivos privados).
const RUTAS_PRIVADAS = [/^\/api(\/|$)/, /^\/sanctum(\/|$)/, /^\/storage(\/|$)/, /^\/up$/, /^\/docs(\/|$)/];

function esPrivada(url) {
    return RUTAS_PRIVADAS.some((re) => re.test(url.pathname));
}

/** Solo respuestas públicas, completas y del mismo origen pueden guardarse. */
function sePuedeGuardar(respuesta) {
    if (!respuesta || respuesta.status !== 200 || respuesta.type !== 'basic') return false;
    const cc = (respuesta.headers.get('Cache-Control') || '').toLowerCase();
    if (cc.includes('no-store') || cc.includes('private')) return false;
    if (respuesta.headers.has('Set-Cookie') || respuesta.headers.has('Content-Disposition')) return false;
    return true;
}

async function precargarShell() {
    const cache = await caches.open(CACHE_SHELL);
    // cache: 'reload' evita tomar una copia vieja de la caché HTTP.
    await cache.addAll(SHELL.map((ruta) => new Request(ruta, { cache: 'reload' })));
}

async function borrarCaches({ soloOtrasVersiones }) {
    const vigentes = new Set([CACHE_SHELL, CACHE_ASSETS]);
    const nombres = await caches.keys();
    await Promise.all(
        nombres
            .filter((n) => n.startsWith(PREFIJO) && (!soloOtrasVersiones || !vigentes.has(n)))
            .map((n) => caches.delete(n)),
    );
}

async function recortarAssets() {
    const cache = await caches.open(CACHE_ASSETS);
    const claves = await cache.keys();
    const sobrantes = claves.length - MAX_ASSETS;
    for (let i = 0; i < sobrantes; i++) await cache.delete(claves[i]);
}

self.addEventListener('install', (evento) => {
    evento.waitUntil(precargarShell());
    // Sin skipWaiting(): la activación la decide el usuario (mensaje SKIP_WAITING).
});

self.addEventListener('activate', (evento) => {
    evento.waitUntil((async () => {
        await borrarCaches({ soloOtrasVersiones: true });
        await self.clients.claim();
    })());
});

self.addEventListener('message', (evento) => {
    // Solo se aceptan mensajes de páginas del mismo origen (clientes controlados).
    if (!evento.source || new URL(evento.source.url).origin !== self.location.origin) return;
    const tipo = evento.data && evento.data.tipo;
    if (tipo === 'SKIP_WAITING') {
        self.skipWaiting();
    } else if (tipo === 'LIMPIAR_CACHES') {
        // Cierre de sesión: se borra todo y se vuelve a precargar solo lo público.
        evento.waitUntil(borrarCaches({ soloOtrasVersiones: false }).then(precargarShell).catch(() => {}));
    }
});

/** Navegación: red primero; sin conexión → página estática. El HTML no se guarda. */
async function navegar(peticion) {
    try {
        return await fetch(peticion);
    } catch {
        const offline = await caches.match(PAGINA_OFFLINE, { cacheName: CACHE_SHELL });
        return offline || Response.error();
    }
}

/** /assets/* llevan hash en el nombre: inmutables, caché primero. */
async function assetInmutable(peticion) {
    const cache = await caches.open(CACHE_ASSETS);
    const guardada = await cache.match(peticion);
    if (guardada) return guardada;
    const respuesta = await fetch(peticion);
    if (sePuedeGuardar(respuesta)) {
        await cache.put(peticion, respuesta.clone());
        recortarAssets().catch(() => {});
    }
    return respuesta;
}

/** Archivos fijos del shell: caché y revalidación en segundo plano. */
async function shellRevalidado(evento) {
    const cache = await caches.open(CACHE_SHELL);
    const guardada = await cache.match(evento.request);
    const red = fetch(evento.request).then(async (respuesta) => {
        if (sePuedeGuardar(respuesta)) await cache.put(evento.request, respuesta.clone());
        return respuesta;
    });
    if (guardada) {
        evento.waitUntil(red.catch(() => {}));
        return guardada;
    }
    return red;
}

self.addEventListener('fetch', (evento) => {
    const peticion = evento.request;
    if (peticion.method !== 'GET') return;                  // mutaciones: siempre red
    if (peticion.headers.has('range')) return;              // video/PDF por rangos
    const url = new URL(peticion.url);
    if (url.origin !== self.location.origin) return;        // Google Fonts y externos: navegador
    if (esPrivada(url)) return;                             // datos y archivos: nunca

    if (peticion.mode === 'navigate') {
        evento.respondWith(navegar(peticion));
    } else if (url.pathname.startsWith('/assets/') && !url.search) {
        evento.respondWith(assetInmutable(peticion));
    } else if (SHELL.includes(url.pathname) && !url.search) {
        evento.respondWith(shellRevalidado(evento));
    }
    // Cualquier otra cosa: el navegador la atiende sin intervención del SW.
});

/* ------------------------------------------------------------------------
 * Notificaciones push (Web Push). El servidor envía {titulo, cuerpo, url,
 * urgente, etiqueta} cifrado; aquí solo se muestra y, al tocarlo, se abre la
 * pantalla indicada. Nada del contenido se guarda en caché.
 * ---------------------------------------------------------------------- */
const DESTINO_POR_DEFECTO = '/notificaciones';
const ICONO_PUSH = '/pwa-icons/icon-192.png';
const VIBRACION_URGENTE = [200, 100, 200, 100, 400];

/** Solo rutas internas de la SPA («/algo»): nunca URLs externas ni «//dominio». */
function rutaInterna(ruta) {
    return typeof ruta === 'string' && /^\/(?!\/)/.test(ruta) ? ruta : DESTINO_POR_DEFECTO;
}

function leerPush(evento) {
    try {
        const datos = evento.data ? evento.data.json() : null;
        return datos && typeof datos === 'object' ? datos : {};
    } catch {
        return {};
    }
}

self.addEventListener('push', (evento) => {
    const datos = leerPush(evento);
    const urgente = datos.urgente === true;
    const titulo = typeof datos.titulo === 'string' && datos.titulo ? datos.titulo : 'SGSI UPTex';

    evento.waitUntil(self.registration.showNotification(titulo, {
        body: typeof datos.cuerpo === 'string' ? datos.cuerpo : 'Tienes una notificación nueva.',
        icon: ICONO_PUSH,
        badge: ICONO_PUSH,
        tag: typeof datos.etiqueta === 'string' && datos.etiqueta ? datos.etiqueta : undefined,
        // Urgente (incidente, riesgo crítico): permanece hasta que se atiende y vuelve a sonar.
        renotify: urgente,
        requireInteraction: urgente,
        vibrate: urgente ? VIBRACION_URGENTE : undefined,
        data: { url: rutaInterna(datos.url) },
    }));
});

self.addEventListener('notificationclick', (evento) => {
    evento.notification.close();
    const destino = new URL(rutaInterna(evento.notification.data && evento.notification.data.url), self.location.origin).href;

    evento.waitUntil((async () => {
        const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const abierta = ventanas.find((v) => new URL(v.url).origin === self.location.origin);
        if (abierta) {
            await abierta.focus();
            try {
                await abierta.navigate(destino);
                return;
            } catch {
                /* pestaña no controlada por este SW: se abre una nueva */
            }
        }
        await self.clients.openWindow(destino);
    })());
});
