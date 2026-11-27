import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

vi.mock('../api/organizacion', () => ({
    default: { publica: vi.fn(), contexto: vi.fn().mockResolvedValue({ data: { data: { modulos_activos: null, asistente: {}, marca: null } } }), cambiarActiva: vi.fn() },
}));
vi.mock('../api/auth', () => ({ default: { login: vi.fn(), verificarDosFactores: vi.fn(), me: vi.fn(), logout: vi.fn() } }));
vi.mock('../api/plataforma', () => ({ default: { organizaciones: vi.fn(), bitacora: vi.fn() } }));

import router from '../router';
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
