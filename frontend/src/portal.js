/**
 * Multiempresa: portal de acceso de cada organización (`/acceso/{slug}`).
 * Este navegador recuerda el último portal usado para volver a él al cerrar
 * sesión o cuando la sesión caduca. Sin portal = el de la instalación.
 */
const CLAVE = 'sgsi_portal';
export const PORTAL_INSTALACION = 'principal';

export function portalActual() {
    try {
        return localStorage.getItem(CLAVE) || PORTAL_INSTALACION;
    } catch {
        return PORTAL_INSTALACION;
    }
}

export function fijarPortal(slug) {
    const valor = typeof slug === 'string' && /^[a-z0-9-]{1,60}$/.test(slug) ? slug : PORTAL_INSTALACION;
    try {
        localStorage.setItem(CLAVE, valor);
    } catch {
        // sin almacenamiento (modo privado estricto): se usa el de la instalación
    }
    return valor;
}
