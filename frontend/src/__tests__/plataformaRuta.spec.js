import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

vi.mock('../api/organizacion', () => ({
    default: { publica: vi.fn(), contexto: vi.fn().mockResolvedValue({ data: { data: { modulos_activos: null, asistente: {}, marca: null } } }), cambiarActiva: vi.fn() },
}));
vi.mock('../api/auth', () => ({ default: { login: vi.fn(), verificarDosFactores: vi.fn(), me: vi.fn(), logout: vi.fn() } }));
vi.mock('../api/plataforma', () => ({ default: { organizaciones: vi.fn(), bitacora: vi.fn() } }));

import router from '../router';
import organizacionApi from '../api/organizacion';
import { useAuthStore } from '../stores/auth';
import { useOrganizacionStore } from '../stores/organizacion';

/** Multiempresa F9a: acceso de la SPA al panel de plataforma (la API decide igualmente). */
const A = { uuid: 'aaaaaaaa-0000-4000-8000-000000000001', nombre: 'Universidad Demo', nombre_corto: 'UDemo' };

function sesion({ operador, organizaciones }) {
    const auth = useAuthStore();
    auth.usuario = { nombre: 'Hugo', rol_clave: null, es_operador_plataforma: operador };
    auth.listo = true;
    useOrganizacionStore().aplicarSesion({
        organizacion_activa: organizaciones.length ? organizaciones[0] : null, organizaciones,
        requiere_seleccion_organizacion: false, sin_organizaciones: organizaciones.length === 0,
    });
}

describe('ruta del panel de plataforma', () => {
    beforeEach(async () => {
        setActivePinia(createPinia());
        await router.replace('/login').catch(() => {});
    });

    it('un operador sin organizaciones va directo al panel', async () => {
        sesion({ operador: true, organizaciones: [] });
        await router.push('/');
        expect(router.currentRoute.value.name).toBe('plataforma');
    });

    it('quien no es operador no entra al panel', async () => {
        sesion({ operador: false, organizaciones: [A] });
        await router.push('/plataforma');
        expect(router.currentRoute.value.name).not.toBe('plataforma');
    });
});

describe('administrador de una organización NUEVA sin 2FA', () => {
    beforeEach(async () => {
        setActivePinia(createPinia());
        await router.replace('/login').catch(() => {});
    });

    it('va a «Mi perfil» para activar la 2FA sin bucle con el asistente inicial', async () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Admin nuevo', rol_clave: 'administrador_organizacion', dos_factores_requerido: true };
        auth.listo = true;
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: A, organizaciones: [A], requiere_seleccion_organizacion: false, sin_organizaciones: false });
        organizacionApi.contexto.mockResolvedValue({ data: { data: { modulos_activos: null, asistente: { pendiente: true, puede_configurar: true }, marca: null } } });

        await router.push('/');
        expect(router.currentRoute.value.name).toBe('perfil');
    });
});

describe('portal de acceso por organización', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        localStorage.clear();
    });

    it('/login lleva al portal de la última organización usada (o al de la instalación)', async () => {
        const { fijarPortal, portalActual } = await import('../portal');
        expect(portalActual()).toBe('principal');
        await router.push('/login');
        expect(router.currentRoute.value.fullPath).toBe('/acceso/principal');

        fijarPortal('plantel-texcoco');
        await router.push('/login?redirect=/activos');
        expect(router.currentRoute.value.name).toBe('login-portal');
        expect(router.currentRoute.value.params.portal).toBe('plantel-texcoco');
        expect(router.currentRoute.value.query.redirect).toBe('/activos');
    });

    it('un valor de portal no válido se ignora', async () => {
        const { fijarPortal } = await import('../portal');
        expect(fijarPortal('../../malo')).toBe('principal');
    });
});

describe('dirección de otra organización con una sesión abierta', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        localStorage.clear();
        sessionStorage.clear();
    });

    it('esta pestaña pasa a la sesión PROPIA de esa organización (recarga), sin cerrar la de la actual', async () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Kevin', rol_clave: 'administrador_organizacion' };
        auth.listo = true;
        useOrganizacionStore().aplicarSesion({ organizacion_activa: { ...A, portal: 'principal' }, organizaciones: [A], sin_organizaciones: false });
        const { fijarPortal, portalActual } = await import('../portal');
        fijarPortal('principal');
        const asignar = vi.fn();
        const original = window.location;
        delete window.location;
        window.location = { ...original, assign: asignar };

        await router.push('/acceso/ept');
        expect(asignar).toHaveBeenCalledWith('/acceso/ept'); // recarga con la cookie de sesión de «ept»
        expect(portalActual()).toBe('ept');
        expect(auth.autenticado).toBe(true); // la sesión de la otra organización sigue abierta (su propia cookie)
        window.location = original;
    });

    it('su propia dirección con sesión abierta lleva al tablero', async () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Kevin', rol_clave: 'administrador_organizacion' };
        auth.listo = true;
        useOrganizacionStore().aplicarSesion({ organizacion_activa: { ...A, portal: 'principal' }, organizaciones: [A], sin_organizaciones: false });
        (await import('../portal')).fijarPortal('principal');
        await router.push('/acceso/principal');
        expect(router.currentRoute.value.name).not.toBe('login-portal');
    });
});

describe('recuperación tras una actualización del servidor', () => {
    it('si una pantalla no carga por ser de la versión anterior, recarga una sola vez (sin bucle)', async () => {
        const { manejarErrorDeCarga } = await import('../router');
        const asignar = vi.fn();
        const original = window.location;
        delete window.location;
        window.location = { ...original, assign: asignar };
        sessionStorage.clear();
        const error = new TypeError('Failed to fetch dynamically imported module: /assets/AsistenteView-viejo.js');
        manejarErrorDeCarga(error, { fullPath: '/asistente' });
        manejarErrorDeCarga(error, { fullPath: '/asistente' });
        manejarErrorDeCarga(new Error('otro error cualquiera'), { fullPath: '/activos' });
        expect(asignar).toHaveBeenCalledTimes(1);
        expect(asignar).toHaveBeenCalledWith('/asistente');
        window.location = original;
    });
});
