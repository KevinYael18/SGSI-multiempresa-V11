import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

vi.mock('../api/organizacion', () => ({
    default: { publica: vi.fn(), contexto: vi.fn(), cambiarActiva: vi.fn() },
}));
vi.mock('../api/auth', () => ({
    default: { login: vi.fn(), verificarDosFactores: vi.fn(), me: vi.fn(), logout: vi.fn() },
}));

import organizacionApi from '../api/organizacion';
import authApi from '../api/auth';
import http, { fijarOrganizacionEsperada } from '../api/http';
import { useOrganizacionStore } from '../stores/organizacion';
import { useAuthStore } from '../stores/auth';

/**
 * Multiempresa F1 (diseño §11.3 y §13.4): la SPA refleja la organización activa
 * que decide el backend y envía X-Organizacion-Esperada en cada petición.
 */
const A = { uuid: 'aaaaaaaa-0000-4000-8000-000000000001', nombre: 'Universidad Demo', nombre_corto: 'UDemo' };
const B = { uuid: 'bbbbbbbb-0000-4000-8000-000000000002', nombre: 'Comercial Demo', nombre_corto: 'CDemo' };

const interceptorPeticion = () => http.interceptors.request.handlers.find((h) => h && h.fulfilled).fulfilled;
const interceptorError = () => http.interceptors.response.handlers.find((h) => h && h.rejected).rejected;

describe('contexto organizacional en la SPA', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        fijarOrganizacionEsperada(null);
        vi.clearAllMocks();
    });

    it('con una sola organización queda activa y no pide selector (UPTex no cambia)', () => {
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: A, organizaciones: [A], requiere_seleccion_organizacion: false, sin_organizaciones: false });

        expect(org.activa).toEqual(A);
        expect(org.puedeCambiar).toBe(false);
        expect(org.necesitaSelector).toBe(false);
    });

    it('con varias organizaciones y ninguna elegida pide el selector', () => {
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: null, organizaciones: [A, B], requiere_seleccion_organizacion: true });

        expect(org.necesitaSelector).toBe(true);
        expect(org.puedeCambiar).toBe(true);
    });

    it('sin organizaciones muestra el aviso (selector en modo «sin organizaciones»)', () => {
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: null, organizaciones: [], sin_organizaciones: true });
        expect(org.sinOrganizaciones).toBe(true);
        expect(org.necesitaSelector).toBe(true);
    });

    it('una respuesta antigua sin campos de contexto no rompe nada (compatibilidad)', () => {
        const org = useOrganizacionStore();
        org.aplicarSesion({ uuid: 'u', nombre: 'Ana', rol: 'Administrador' });
        expect(org.activa).toBeNull();
        expect(org.necesitaSelector).toBe(false);
    });

    it('envía X-Organizacion-Esperada con la organización activa y deja de enviarla al olvidar el contexto', async () => {
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: A, organizaciones: [A, B] });

        const config = await interceptorPeticion()({ method: 'get', headers: {} });
        expect(config.headers['X-Organizacion-Esperada']).toBe(A.uuid);

        org.olvidarContexto();
        const sinOrg = await interceptorPeticion()({ method: 'get', headers: {} });
        expect(sinOrg.headers['X-Organizacion-Esperada']).toBeUndefined();
        expect(org.activa).toBeNull();
    });

    it('cambiarOrganizacion usa el backend y aplica la organización que él devuelve', async () => {
        organizacionApi.cambiarActiva.mockResolvedValue({ data: { data: { organizacion_activa: B, organizaciones: [A, B] } } });
        const org = useOrganizacionStore();
        org.aplicarSesion({ organizacion_activa: A, organizaciones: [A, B] });
        org.contextoCargado = true;

        await org.cambiarOrganizacion(B.uuid);

        expect(organizacionApi.cambiarActiva).toHaveBeenCalledWith(B.uuid);
        expect(org.activa).toEqual(B);
        expect(org.contextoCargado).toBe(false); // módulos y marca se vuelven a pedir
        const config = await interceptorPeticion()({ method: 'get', headers: {} });
        expect(config.headers['X-Organizacion-Esperada']).toBe(B.uuid);
    });

    it.each(['CONTEXTO_CAMBIADO', 'SELECCION_ORGANIZACION_REQUERIDA', 'SIN_ORGANIZACIONES'])(
        'un error %s avisa a la SPA con el evento sgsi:contexto-organizacion',
        async (codigo) => {
            const recibido = vi.fn();
            window.addEventListener('sgsi:contexto-organizacion', recibido);
            await interceptorError()({ response: { status: codigo === 'CONTEXTO_CAMBIADO' ? 409 : 403, data: { error: { code: codigo, message: 'x' } } } })
                .catch((e) => expect(e.code).toBe(codigo));
            window.removeEventListener('sgsi:contexto-organizacion', recibido);
            expect(recibido).toHaveBeenCalledTimes(1);
            expect(recibido.mock.calls[0][0].detail).toBe(codigo);
        },
    );

    it('un error DOS_FACTORES_REQUERIDO avisa a la SPA para llevar al enrolamiento (F2, P-7)', async () => {
        const recibido = vi.fn();
        window.addEventListener('sgsi:dos-factores-requerido', recibido);
        await interceptorError()({ response: { status: 403, data: { error: { code: 'DOS_FACTORES_REQUERIDO', message: 'Activa la 2FA' } } } }).catch(() => {});
        window.removeEventListener('sgsi:dos-factores-requerido', recibido);
        expect(recibido).toHaveBeenCalledTimes(1);
    });

    it('el login y /me trasladan el contexto organizacional al store', async () => {
        authApi.login.mockResolvedValue({ data: { data: { nombre: 'Beto', rol: 'Auditor', organizacion_activa: null, organizaciones: [A, B], requiere_seleccion_organizacion: true } } });
        authApi.me.mockResolvedValue({ data: { data: { nombre: 'Beto', rol: 'Auditor', organizacion_activa: B, organizaciones: [A, B] } } });
        const auth = useAuthStore();
        const org = useOrganizacionStore();

        await auth.iniciarSesion('beto@demo.test', 'x');
        expect(org.necesitaSelector).toBe(true);

        await auth.resolverSesion();
        expect(org.activa).toEqual(B);
        expect(org.necesitaSelector).toBe(false);
    });
});
