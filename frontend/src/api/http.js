import axios from 'axios';
import { cookieXsrf, portalActual } from '../portal';

/**
 * Cliente Axios único para toda la SPA. Sanctum modo SPA (cookie + CSRF,
 * decisión Fase 1.5 §1) — NUNCA se guarda un token en localStorage.
 * `withCredentials` + `withXSRFToken` hacen que Axios adjunte
 * automáticamente la cookie XSRF-TOKEN como header en cada mutación.
 */
const http = axios.create({
    baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
    withCredentials: true,
    withXSRFToken: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
    headers: { Accept: 'application/json' },
});

/**
 * Laravel Sanctum requiere pedir la cookie CSRF antes del primer POST/PUT/
 * PATCH/DELETE de una sesión. Se cachea la promesa para no repetir la
 * llamada si varias peticiones mutantes salen casi al mismo tiempo.
 */
// Una por portal: cada portal tiene su propia sesión y su propia cookie XSRF.
const csrfPorPortal = new Map();
export function asegurarCookieCsrf() {
    const portal = portalActual();
    if (!csrfPorPortal.has(portal)) {
        const promesa = http.get('/sanctum/csrf-cookie', { baseURL: import.meta.env.VITE_APP_URL || '' });
        promesa.catch(() => csrfPorPortal.delete(portal));
        csrfPorPortal.set(portal, promesa);
    }
    return csrfPorPortal.get(portal);
}

/**
 * Multiempresa F1 (diseño §13.4): uuid de la organización con la que trabaja
 * ESTA pestaña. Viaja en X-Organizacion-Esperada; si otra pestaña cambió la
 * organización de la sesión, el backend responde 409 sin ejecutar nada.
 * Es solo una comprobación: la organización activa la decide el servidor.
 */
let organizacionEsperada = null;
export function fijarOrganizacionEsperada(uuid) {
    organizacionEsperada = uuid || null;
}

http.interceptors.request.use(async (config) => {
    // Multiempresa: el portal de ESTA pestaña elige su sesión (cookie propia) en el servidor.
    const portal = portalActual();
    config.headers = config.headers || {};
    config.headers['X-SGSI-Portal'] = portal;
    config.xsrfCookieName = cookieXsrf(portal);
    const metodosMutantes = ['post', 'put', 'patch', 'delete'];
    if (metodosMutantes.includes((config.method || '').toLowerCase())) {
        await asegurarCookieCsrf();
    }
    if (organizacionEsperada) {
        config.headers = config.headers || {};
        config.headers['X-Organizacion-Esperada'] = organizacionEsperada;
    }
    return config;
});

/**
 * Traduce el formato uniforme de error del backend
 * ({ error: { code, message, details } }, ver Handler.php) a un objeto
 * consistente que toda la UI puede leer sin conocer la forma cruda de Axios.
 * Si por algún motivo la respuesta no trae ese formato (o no llegó
 * respuesta del todo), se usa un mensaje específico según el código HTTP
 * en vez de asumir siempre "problema de conexión" — un 403/401 NO es lo
 * mismo que no poder llegar al servidor.
 */
const MENSAJES_POR_ESTADO = {
    401: 'Debe iniciar sesión para continuar.',
    403: 'No tiene permisos para realizar esta acción.',
    404: 'El recurso solicitado no existe.',
    419: 'Su sesión expiró. Vuelva a iniciar sesión.',
    429: 'Demasiadas solicitudes. Intente de nuevo en unos minutos.',
    500: 'Ocurrió un error inesperado en el servidor.',
};

// Escrituras que NO cambian datos de la organización (sesión, perfil, avisos, IA…).
const SIN_AVISO_DE_CAMBIO = /\/v1\/(login|logout|olvide-password|restablecer-password|perfil|notificaciones|ia\/chat|ia\/analizar|contexto\/organizacion|push|recuperacion-2fa|invitaciones)/;

http.interceptors.response.use(
    (response) => {
        // Una escritura correcta avisa a las vistas con paneles agregados (matriz,
        // gráficas, KPI) para que se actualicen sin recargar la página.
        const metodo = (response.config?.method || 'get').toLowerCase();
        if (['post', 'put', 'patch', 'delete'].includes(metodo) && !SIN_AVISO_DE_CAMBIO.test(response.config?.url || '')
            && typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('sgsi:datos-cambiados', { detail: { url: response.config.url, metodo } }));
        }
        return response;
    },
    (error) => {
        const backend = error.response?.data?.error;
        const status = error.response?.status ?? 0;
        const normalizado = {
            status,
            code: backend?.code ?? 'ERROR_RED',
            message: backend?.message
                ?? MENSAJES_POR_ESTADO[status]
                ?? 'No se pudo conectar con el servidor. Verifique su conexión.',
            details: backend?.details ?? {},
        };
        // Cuenta suspendida (el backend ya cerró la sesión): se avisa a la SPA
        // para que limpie el estado y lleve al login con el mensaje.
        // Módulo desactivado por un administrador mientras se usaba: se avisa a la
        // SPA para refrescar el menú (el backend ya rechazó la petición).
        if (normalizado.code === 'MODULO_DESACTIVADO' && typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('sgsi:modulo-desactivado', { detail: normalizado.details?.modulo }));
        }
        // Organización activa: cambió en otra pestaña (409), falta elegir una o la
        // cuenta no tiene ninguna disponible. La SPA recarga o muestra el selector.
        if (['CONTEXTO_CAMBIADO', 'SELECCION_ORGANIZACION_REQUERIDA', 'SIN_ORGANIZACIONES'].includes(normalizado.code)
            && typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('sgsi:contexto-organizacion', { detail: normalizado.code }));
        }
        // F2 (P-7): la membresía activa exige 2FA y la persona no la tiene → enrolamiento.
        if (normalizado.code === 'DOS_FACTORES_REQUERIDO' && typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('sgsi:dos-factores-requerido', { detail: normalizado.message }));
        }
        if (normalizado.code === 'CUENTA_SUSPENDIDA' && typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('sgsi:cuenta-suspendida', { detail: normalizado.message }));
        }
        return Promise.reject(normalizado);
    }
);

export default http;