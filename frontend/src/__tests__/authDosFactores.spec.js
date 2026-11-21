import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

vi.mock('../api/auth', () => ({
    default: {
        login: vi.fn(),
        verificarDosFactores: vi.fn(),
        logout: vi.fn(),
        me: vi.fn(),
    },
}));
vi.mock('../pwa/servicio', () => ({ limpiarCachesPwa: vi.fn() }));
vi.mock('../pwa/push', () => ({ desactivarPush: vi.fn(async () => {}) }));

const { default: authApi } = await import('../api/auth');
const { desactivarPush } = await import('../pwa/push');
const { useAuthStore } = await import('../stores/auth');

describe('store de auth — verificación en dos pasos', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        vi.clearAllMocks();
    });

    it('sin 2FA, iniciarSesion deja al usuario autenticado', async () => {
        authApi.login.mockResolvedValue({ data: { data: { nombre: 'Ana', rol: 'Auditor' } } });
        const store = useAuthStore();

        const resultado = await store.iniciarSesion('ana@uptex.edu.mx', 'clave');

        expect(resultado.nombre).toBe('Ana');
        expect(store.autenticado).toBe(true);
    });

    it('con 2FA, iniciarSesion pide el código y NO marca sesión iniciada', async () => {
        authApi.login.mockResolvedValue({ data: { data: { requiere_2fa: true } } });
        const store = useAuthStore();

        const resultado = await store.iniciarSesion('ana@uptex.edu.mx', 'clave');

        expect(resultado).toEqual({ requiere2fa: true });
        expect(store.autenticado).toBe(false);
    });

    it('verificarDosFactores autentica con el usuario que devuelve el backend', async () => {
        authApi.verificarDosFactores.mockResolvedValue({ data: { data: { nombre: 'Ana', rol: 'Auditor' } } });
        const store = useAuthStore();

        await store.verificarDosFactores({ codigo: '123456' });

        expect(authApi.verificarDosFactores).toHaveBeenCalledWith({ codigo: '123456' });
        expect(store.autenticado).toBe(true);
        expect(store.cargando).toBe(false);
    });

    it('al cerrar sesión quita las notificaciones push del dispositivo ANTES del logout', async () => {
        const orden = [];
        desactivarPush.mockImplementation(async () => { orden.push('push'); });
        authApi.logout.mockImplementation(async () => { orden.push('logout'); });
        const store = useAuthStore();
        store.usuario = { nombre: 'Ana' };

        await store.cerrarSesion();

        expect(orden).toEqual(['push', 'logout']);
        expect(store.usuario).toBeNull();
    });

    it('si el código es incorrecto, propaga el error y sigue sin sesión', async () => {
        authApi.verificarDosFactores.mockRejectedValue({ code: 'CODIGO_2FA_INVALIDO', message: 'Código no válido' });
        const store = useAuthStore();

        await expect(store.verificarDosFactores({ codigo: '000000' })).rejects.toMatchObject({ code: 'CODIGO_2FA_INVALIDO' });
        expect(store.autenticado).toBe(false);
        expect(store.cargando).toBe(false);
    });
});
