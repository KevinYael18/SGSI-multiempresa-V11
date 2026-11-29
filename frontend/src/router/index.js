import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useOrganizacionStore } from '../stores/organizacion';
import { fijarPortal, portalActual } from '../portal';
import { enOrganizacion } from '../contextoTrabajo';

const routes = [
    // Multiempresa: /login lleva al portal de acceso de la última organización usada
    // en este navegador (o al de la instalación); cada organización tiene el suyo.
    {
        path: '/login',
        name: 'login',
        redirect: (to) => ({ name: 'login-portal', params: { portal: portalActual() }, query: to.query }),
    },
    {
        path: '/acceso/:portal',
        name: 'login-portal',
        component: () => import('../views/auth/LoginView.vue'),
        meta: { publico: true },
    },
    {
    path: '/olvide-password',
    name: 'olvide-password',
    component: () => import('../views/auth/OlvidePasswordView.vue'),
    meta: { publico: true },
},
{
    path: '/restablecer-password',
    name: 'restablecer-password',
    component: () => import('../views/auth/RestablecerPasswordView.vue'),
    meta: { publico: true },
},
    {
        path: '/',
        component: () => import('../components/layout/AppShell.vue'),
        meta: { requiereAuth: true },
        children: [
            { path: '', name: 'dashboard', component: () => import('../views/dashboard/DashboardView.vue') },

            // SGSI Intelligence Assistant (los permisos reales los valida el backend: ia.usar).
            { path: 'asistente', name: 'asistente', component: () => import('../views/asistente/AsistenteView.vue'), meta: { modulo: 'asistente_ia' } },

            { path: 'activos', name: 'activos.lista', component: () => import('../views/activos/ActivosListView.vue'), meta: { modulo: 'activos' } },
            { path: 'activos/:uuid', name: 'activos.detalle', component: () => import('../views/activos/ActivoDetailView.vue'), props: true, meta: { modulo: 'activos' } },

            // Inventario tecnológico (edificios → laboratorios → computadoras; catálogo de software)
            { path: 'inventario', name: 'inventario', component: () => import('../views/inventario/InventarioView.vue'), meta: { modulo: 'inventario' } },
            { path: 'inventario/laboratorios/:id', name: 'inventario.laboratorio', component: () => import('../views/inventario/LaboratorioView.vue'), props: true, meta: { modulo: 'inventario' } },
            { path: 'inventario/computadoras/:uuid', name: 'inventario.computadora', component: () => import('../views/inventario/ComputadoraDetailView.vue'), props: true, meta: { modulo: 'inventario' } },
            { path: 'inventario/ubicaciones', name: 'inventario.ubicaciones', component: () => import('../views/inventario/UbicacionesView.vue'), meta: { modulo: 'inventario' } },
            { path: 'inventario/software', name: 'inventario.software', component: () => import('../views/inventario/SoftwareCatalogoView.vue'), meta: { modulo: 'inventario' } },

            { path: 'riesgos', name: 'riesgos.lista', component: () => import('../views/riesgos/RiesgosListView.vue'), meta: { modulo: 'riesgos' } },

            { path: 'incidentes', name: 'incidentes.lista', component: () => import('../views/incidentes/IncidentesListView.vue'), meta: { modulo: 'incidentes' } },
            { path: 'incidentes/:uuid', name: 'incidentes.detalle', component: () => import('../views/incidentes/IncidenteDetailView.vue'), props: true, meta: { modulo: 'incidentes' } },

            { path: 'auditorias', name: 'auditorias.lista', component: () => import('../views/auditorias/AuditoriasListView.vue'), meta: { modulo: 'auditorias' } },
            { path: 'auditorias/:id', name: 'auditorias.detalle', component: () => import('../views/auditorias/AuditoriaDetailView.vue'), props: true, meta: { modulo: 'auditorias' } },
            { path: 'acciones-correctivas', name: 'acciones-correctivas.lista', component: () => import('../views/auditorias/AccionesCorrectivasListView.vue'), meta: { modulo: 'auditorias' } },

            { path: 'documentos', name: 'documentos.lista', component: () => import('../views/documentos/DocumentosListView.vue'), meta: { modulo: 'documentos' } },
            { path: 'documentos/:uuid', name: 'documentos.detalle', component: () => import('../views/documentos/DocumentoDetailView.vue'), props: true, meta: { modulo: 'documentos' } },

            { path: 'cumplimiento', name: 'cumplimiento', component: () => import('../views/cumplimiento/CumplimientoView.vue'), meta: { modulo: 'cumplimiento' } },
            { path: 'reportes', name: 'reportes', component: () => import('../views/reportes/ReportesView.vue'), meta: { modulo: 'reportes' } },

            { path: 'notificaciones', name: 'notificaciones', component: () => import('../views/notificaciones/NotificacionesView.vue') },

            { path: 'busqueda', name: 'busqueda', component: () => import('../views/busqueda/BusquedaView.vue') },

            // Módulo «Mi perfil»: disponible para cualquier usuario autenticado (solo su propio perfil).
            { path: 'perfil', name: 'perfil', component: () => import('../views/perfil/PerfilView.vue') },

            // Plataforma configurable: identidad, marca, estructura, módulos y preferencias.
            {
                path: 'configuracion/organizacion',
                name: 'organizacion',
                component: () => import('../views/config/OrganizacionView.vue'),
                meta: { soloAdmin: true },
            },
            {
                path: 'configuracion',
                name: 'configuracion',
                component: () => import('../views/config/ConfiguracionView.vue'),
                meta: { soloAdmin: true },
            },
            {
              path: 'usuarios',
              name: 'usuarios.lista',
              component: () => import('../views/usuarios/UsuariosListView.vue'),
             meta: { soloAdmin: true },
            },
            {
              path: 'roles',
              name: 'roles.lista',
              component: () => import('../views/usuarios/RolesListView.vue'),
              meta: { soloAdmin: true },
            },
            {
              path: 'bitacora',
              name: 'bitacora',
              component: () => import('../views/usuarios/BitacoraView.vue'),
              meta: { soloAdmin: true },
            },
        ],
    },
    // Multiempresa F2: páginas públicas de recuperación asistida de la 2FA e invitación.
    { path: '/recuperar-2fa', name: 'recuperar-2fa', component: () => import('../views/auth/RecuperarDosFactoresView.vue'), meta: { publico: true } },
    { path: '/recuperar-2fa/confirmar', name: 'recuperar-2fa-confirmar', component: () => import('../views/auth/RecuperarDosFactoresView.vue'), meta: { publico: true, sinRedireccion: true } },
    { path: '/recuperar-2fa/cancelar', name: 'recuperar-2fa-cancelar', component: () => import('../views/auth/RecuperarDosFactoresView.vue'), meta: { publico: true, sinRedireccion: true } },
    { path: '/invitacion', name: 'invitacion', component: () => import('../views/auth/InvitacionView.vue'), meta: { publico: true, sinRedireccion: true } },
    // Multiempresa F1: elegir la organización activa (o aviso «sin organizaciones»).
    // Multiempresa F9a: panel del operador de plataforma (sin organización).
    // Centro de Control: interfaz propia del equipo de la plataforma (no es el SGSI de una organización).
    {
        path: '/plataforma',
        component: () => import('../components/plataforma/CentroControlLayout.vue'),
        meta: { requiereAuth: true, sinOrganizacion: true, soloOperador: true },
        children: [
            { path: '', name: 'plataforma', component: () => import('../views/plataforma/ResumenView.vue') },
            { path: 'organizaciones', name: 'plataforma.organizaciones', component: () => import('../views/plataforma/PlataformaView.vue') },
            { path: 'invitaciones', name: 'plataforma.invitaciones', component: () => import('../views/plataforma/InvitacionesView.vue') },
            { path: 'operadores', name: 'plataforma.operadores', component: () => import('../views/plataforma/OperadoresView.vue'), meta: { permisoPlataforma: 'operadores.gestionar' } },
            { path: 'soporte', name: 'plataforma.soporte', component: () => import('../views/plataforma/SoporteView.vue'), meta: { permisoPlataforma: 'soporte.gestionar' } },
            { path: 'bitacora', name: 'plataforma.bitacora', component: () => import('../views/plataforma/BitacoraPlataformaView.vue'), meta: { permisoPlataforma: 'bitacora.ver' } },
        ],
    },
    // Requiere sesión, pero no una organización ya elegida.
    {
        path: '/seleccionar-organizacion',
        name: 'seleccionar-organizacion',
        component: () => import('../views/auth/SeleccionOrganizacionView.vue'),
        meta: { requiereAuth: true, sinOrganizacion: true },
    },
    // Asistente de configuración inicial: pantalla completa, solo para una
    // instalación nueva (organización sin configurar) y solo Administrador.
    {
        path: '/asistente-inicial',
        name: 'asistente-inicial',
        component: () => import('../views/config/AsistenteInicialView.vue'),
        meta: { requiereAuth: true, soloAdmin: true },
    },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../views/NotFoundView.vue') },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior: () => ({ top: 0 }),
});

/**
 * Guard de navegación: resuelve la sesión UNA vez (cookie Sanctum ya
 * emitida por el backend) y redirige según corresponda. La autorización
 * real (qué puede hacer cada rol) siempre se revalida en el backend vía
 * Policies — este guard solo evita parpadeos de UI para rutas obviamente
 * no permitidas.
 */
router.beforeEach(async (to) => {
    const auth = useAuthStore();

    // Multiempresa: abrir el portal de OTRA organización en esta pestaña cambia su sesión
    // (cada portal tiene la suya): recarga completa para no mezclar datos en memoria.
    if (to.name === 'login-portal' && typeof to.params.portal === 'string' && to.params.portal !== portalActual()) {
        fijarPortal(to.params.portal);
        if (typeof window !== 'undefined' && auth.listo) {
            window.location.assign(to.fullPath);
            return false;
        }
    }

    if (!auth.listo) {
        await auth.resolverSesion();
    }

    if (to.meta.publico) {
        if (auth.autenticado && (to.name === 'login' || to.name === 'login-portal')) {
            // Multiempresa: la dirección de OTRA organización con una sesión abierta muestra
            // su inicio de sesión con el aviso «ya tienes una sesión en…» (no la organización actual).
            const portalSesion = useOrganizacionStore().activa?.portal ?? (auth.esOperador ? 'principal' : null);
            if (to.name === 'login-portal' && to.params.portal !== portalSesion) return true;
            // Enlace de un correo (/acceso/{portal}?redirect=/riesgos) con la sesión ya abierta:
            // directo a esa pantalla (solo rutas internas: nunca «//dominio» ni URLs absolutas).
            const destino = typeof to.query.redirect === 'string' && /^\/(?!\/)/.test(to.query.redirect) ? to.query.redirect : null;
            return destino || { name: 'dashboard' };
        }
        return true;
    }

    if (to.meta.requiereAuth && !auth.autenticado) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }

    // Multiempresa F1: sin organización elegida (varias) o sin ninguna disponible,
    // la única pantalla útil es el selector; el backend respondería 403 al resto.
    const organizacion = useOrganizacionStore();
    // Multiempresa F2 (P-7): su rol exige 2FA y no la tiene → solo «Mi perfil» (enrolamiento).
    // F9a: el panel de plataforma solo para operadores; un operador sin organizaciones va a él.
    if (to.meta.soloOperador) {
        if (!auth.esOperador) return { name: 'dashboard' };
        if (to.meta.permisoPlataforma && !auth.puedePlataforma(to.meta.permisoPlataforma)) return { name: 'plataforma' };
        return true;
    }
    if (auth.esOperador && organizacion.sinOrganizaciones) {
        return { name: 'plataforma' };
    }
    // Centro de Control: es la pantalla inicial del operador; al SGSI de su organización
    // se entra de forma explícita («Ir a mi organización») o con un acceso de soporte vigente.
    if (auth.esOperador && to.meta.requiereAuth && !enOrganizacion() && !organizacion.soporte
        && !['perfil', 'asistente-inicial', 'seleccionar-organizacion'].includes(to.name)) {
        return { name: 'plataforma' };
    }
    // Con la 2FA pendiente, «Mi perfil» es la ÚNICA pantalla y nada más redirige
    // (antes el asistente inicial de una organización nueva devolvía a «Mi perfil»
    // al asistente y viceversa: bucle de redirecciones → pantalla en blanco).
    if (auth.dosFactoresRequerido) {
        return to.name === 'perfil' ? true : { name: 'perfil', hash: '#dos-factores' };
    }
    if (organizacion.necesitaSelector) {
        if (to.name === 'seleccionar-organizacion') return true;
        return { name: 'seleccionar-organizacion', query: to.fullPath && to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }
    if (to.name === 'seleccionar-organizacion') {
        return organizacion.puedeCambiar ? true : { name: 'dashboard' };
    }

    if (to.meta.soloAdmin && !auth.esAdministrador) {
        return { name: 'dashboard' };
    }

    // Contexto de la organización (módulos activos y asistente inicial): una vez por sesión.
    if (!organizacion.contextoCargado) {
        await organizacion.cargarContexto().catch(() => {});
    }

    // Instalación nueva: el administrador completa primero el asistente.
    if (organizacion.asistente.pendiente && organizacion.asistente.puede_configurar && to.name !== 'asistente-inicial') {
        return { name: 'asistente-inicial' };
    }
    if (to.name === 'asistente-inicial' && !organizacion.asistente.pendiente) {
        return { name: 'dashboard' };
    }

    // Módulo desactivado por la organización: el backend respondería 403.
    if (to.meta.modulo && !organizacion.moduloActivo(to.meta.modulo)) {
        return { name: 'dashboard', query: { modulo_desactivado: to.meta.modulo } };
    }

    return true;
});

// Tras una actualización del servidor, una pestaña abierta con la versión anterior pide
// archivos de pantallas que ya no existen (p. ej. el asistente de IA) y la vista no carga.
// Se recarga UNA vez la página en la ruta pedida para tomar la versión nueva.
const CLAVE_RECARGA = 'sgsi_recarga_por_version';
export function manejarErrorDeCarga(error, destino) {
    const mensaje = String(error?.message || error || '');
    const esArchivoDeVersionAnterior = /dynamically imported module|Importing a module script failed|Failed to fetch|ChunkLoadError|Unable to preload CSS/i.test(mensaje);
    if (!esArchivoDeVersionAnterior || typeof window === 'undefined') return;
    try {
        if (sessionStorage.getItem(CLAVE_RECARGA) === destino?.fullPath) return; // ya se intentó: no entrar en bucle
        sessionStorage.setItem(CLAVE_RECARGA, destino?.fullPath || '/');
    } catch {
        return;
    }
    window.location.assign(destino?.fullPath || '/');
}
router.onError(manejarErrorDeCarga);
router.afterEach(() => {
    try {
        sessionStorage.removeItem(CLAVE_RECARGA);
    } catch {
        // sin almacenamiento: nada que limpiar
    }
});

export default router;