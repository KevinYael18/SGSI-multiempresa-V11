import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

vi.mock('../api/organizacion', () => ({
    default: { publica: vi.fn(), contexto: vi.fn().mockResolvedValue({ data: { data: { modulos_activos: null, asistente: {}, marca: null } } }), cambiarActiva: vi.fn() },
}));
vi.mock('../api/auth', () => ({ default: { login: vi.fn(), verificarDosFactores: vi.fn(), me: vi.fn(), logout: vi.fn() } }));
vi.mock('../api/plataforma', () => ({ default: { organizaciones: vi.fn(), bitacora: vi.fn(), resumen: vi.fn() } }));

import router from '../router';
import { useAuthStore } from '../stores/auth';
import { useOrganizacionStore } from '../stores/organizacion';
import { entrarAOrganizacion, volverAlCentro } from '../contextoTrabajo';
import { cookieXsrf, fijarPortal, portalActual, portalDeLaUrl } from '../portal';

/** Centro de Control: pantalla inicial del operador y navegación explícita entre contextos. */
const MATRIZ = { uuid: 'aaaaaaaa-0000-4000-8000-000000000001', nombre: 'JKJ SecureTech', nombre_corto: 'JKJ', portal: 'principal' };

function operador(permisos = ['bitacora.ver']) {
    const auth = useAuthStore();
    auth.usuario = { uuid: 'u-1', nombre: 'Hugo', rol_clave: 'administrador_organizacion', es_operador_plataforma: true, permisos_plataforma: permisos, dos_factores: true };
    auth.listo = true;
    useOrganizacionStore().aplicarSesion({ organizacion_activa: MATRIZ, organizaciones: [MATRIZ], requiere_seleccion_organizacion: false, sin_organizaciones: false });
}

describe('Centro de Control', () => {
    beforeEach(async () => {
        setActivePinia(createPinia());
        sessionStorage.clear();
        localStorage.clear();
        await router.replace('/acceso/principal').catch(() => {});
    });

    it('al entrar, un operador va al Centro de Control (no al dashboard de la organización)', async () => {
        operador();
        await router.push('/');
        expect(router.currentRoute.value.name).toBe('plataforma');
    });

    it('«Ir a mi organización» abre el SGSI existente y «Centro de Control» regresa, sin cerrar sesión', async () => {
        operador();
        entrarAOrganizacion();
        await router.push('/');
        expect(router.currentRoute.value.name).toBe('dashboard');
        await router.push('/riesgos');
        expect(router.currentRoute.value.name).toBe('riesgos.lista');

        volverAlCentro();
        await router.push('/');
        expect(router.currentRoute.value.name).toBe('plataforma');
        expect(useAuthStore().autenticado).toBe(true);
    });

    it('una sección sin su permiso no se abre manipulando la URL (la API también la rechaza)', async () => {
        operador(['bitacora.ver']);
        await router.push('/plataforma/operadores');
        expect(router.currentRoute.value.name).toBe('plataforma');
        await router.push('/plataforma/bitacora');
        expect(router.currentRoute.value.name).toBe('plataforma.bitacora');
    });

    it('un usuario que no es operador nunca entra al Centro de Control', async () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Elena', rol_clave: 'administrador_organizacion', es_operador_plataforma: false, permisos_plataforma: [] };
        auth.listo = true;
        useOrganizacionStore().aplicarSesion({ organizacion_activa: MATRIZ, organizaciones: [MATRIZ], requiere_seleccion_organizacion: false, sin_organizaciones: false });
        await router.push('/plataforma/organizaciones');
        expect(router.currentRoute.value.name).toBe('dashboard');
    });
});

describe('sesión independiente por pestaña y portal', () => {
    beforeEach(() => {
        sessionStorage.clear();
        localStorage.clear();
    });

    it('cada pestaña recuerda SU portal y usa la cookie XSRF de ese portal', () => {
        expect(portalActual()).toBe('principal');
        expect(cookieXsrf()).toBe('XSRF-TOKEN');
        fijarPortal('universidad-politecnica-de-texcoco');
        expect(portalActual()).toBe('universidad-politecnica-de-texcoco');
        expect(cookieXsrf()).toBe('XSRF-TOKEN-universidad-politecnica-de-texcoco');

        // Otra pestaña (sessionStorage vacío) parte del último portal usado en el navegador.
        sessionStorage.clear();
        expect(portalActual()).toBe('universidad-politecnica-de-texcoco');
        sessionStorage.setItem('sgsi_portal', 'principal');
        expect(portalActual()).toBe('principal');
    });

    it('lee el portal de la dirección /acceso/{portal} y descarta valores manipulados', () => {
        expect(portalDeLaUrl('/acceso/plantel-texcoco')).toBe('plantel-texcoco');
        expect(portalDeLaUrl('/acceso/../x')).toBeNull();
        expect(portalDeLaUrl('/riesgos')).toBeNull();
        expect(fijarPortal('Con Espacios')).toBe('principal');
    });
});

describe('enlaces de los correos', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        sessionStorage.clear();
        localStorage.clear();
    });

    it('con la sesión abierta, /acceso/{portal}?redirect= lleva directo a la pantalla (solo rutas internas)', async () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Ana', rol_clave: 'responsable_sgsi', es_operador_plataforma: false, permisos_plataforma: [] };
        auth.listo = true;
        useOrganizacionStore().aplicarSesion({ organizacion_activa: MATRIZ, organizaciones: [MATRIZ], requiere_seleccion_organizacion: false, sin_organizaciones: false });
        fijarPortal('principal');
        await router.push('/acceso/principal?redirect=/riesgos');
        expect(router.currentRoute.value.name).toBe('riesgos.lista');
        await router.push('/acceso/principal?redirect=//sitio-malicioso.test');
        expect(router.currentRoute.value.name).toBe('dashboard');
    });
});
