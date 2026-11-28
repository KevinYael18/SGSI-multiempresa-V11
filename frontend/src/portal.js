/**
 * Multiempresa: portal de acceso de cada organización (`/acceso/{slug}`).
 *
 * Cada PESTAÑA recuerda su propio portal (sessionStorage) y lo envía en cada
 * petición (cabecera X-SGSI-Portal): el servidor usa una cookie de sesión distinta
 * por portal, así en el mismo navegador conviven la sesión de la instalación y la
 * de otra organización (con otra cuenta) sin que una reemplace a la otra.
 * El navegador recuerda además el último portal usado (localStorage) para las
 * pestañas nuevas. Sin portal = el de la instalación.
 */
const CLAVE = 'sgsi_portal';
export const PORTAL_INSTALACION = 'principal';
const FORMATO = /^[a-z0-9-]{1,60}$/;

function leer(almacen) {
    try {
        const v = almacen.getItem(CLAVE);
        return v && FORMATO.test(v) ? v : null;
    } catch {
        return null;
    }
}

export function portalActual() {
    if (typeof window === 'undefined') return PORTAL_INSTALACION;
    return leer(sessionStorage) || leer(localStorage) || PORTAL_INSTALACION;
}

export function fijarPortal(slug) {
    const valor = typeof slug === 'string' && FORMATO.test(slug) ? slug : PORTAL_INSTALACION;
    for (const almacen of [sessionStorage, localStorage]) {
        try {
            almacen.setItem(CLAVE, valor);
        } catch {
            // sin almacenamiento (modo privado estricto): se usa el de la instalación
        }
    }
    return valor;
}

/** Nombre de la cookie XSRF de la sesión de este portal (igual que el servidor). */
export function cookieXsrf(portal = portalActual()) {
    return portal === PORTAL_INSTALACION ? 'XSRF-TOKEN' : `XSRF-TOKEN-${portal}`;
}

/** Portal pedido en la dirección actual (/acceso/{portal}), si lo hay. */
export function portalDeLaUrl(ruta = typeof window !== 'undefined' ? window.location.pathname : '') {
    const m = /^\/acceso\/([a-z0-9-]{1,60})\/?$/.exec(ruta || '');
    return m ? m[1] : null;
}

// Al abrir /acceso/{portal} la pestaña queda en ese portal ANTES de la primera petición.
if (typeof window !== 'undefined') {
    const enUrl = portalDeLaUrl();
    if (enUrl) fijarPortal(enUrl);
}
