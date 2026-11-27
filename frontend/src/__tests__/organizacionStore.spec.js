import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useOrganizacionStore, aplicarHojaDeTema } from '../stores/organizacion';
import { useAuthStore } from '../stores/auth';
import { useNavegacion } from '../composables/useNavegacion';

vi.mock('../api/organizacion', () => ({
    default: {
        publica: vi.fn(),
        contexto: vi.fn(),
    },
}));
import organizacionApi from '../api/organizacion';

const PUBLICA = {
    nombre: 'Clínica Horizonte', nombre_corto: 'SGSI Horizonte', nombre_sistema: 'Sistema de Gestión',
    logos: { principal: '/api/v1/organizacion/marca/logo/principal?v=2', favicon: '/api/v1/organizacion/marca/logo/favicon?v=2' },
    logo_oscuro: false, colores: { primario: '#1D4ED8' }, version: '2-1700000000',
    tema_url: '/api/v1/organizacion/tema.css?v=2-1700000000',
};

describe('store de organización (identidad dinámica)', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.head.innerHTML = '<link rel="icon" href="/favicon.ico"><link rel="stylesheet" id="sgsi-tema" href="/api/v1/organizacion/tema.css">';
        document.title = 'SGSI UPTex';
        vi.clearAllMocks();
    });

    it('sin datos conserva la identidad inicial (UPTex) y no oculta módulos', () => {
        const store = useOrganizacionStore();
        expect(store.nombreCorto).toBe('SGSI UPTex');
        expect(store.logo('principal')).toBeNull();
        expect(store.moduloActivo('riesgos')).toBe(true);
    });

    it('aplica nombre, favicon y hoja de tema versionada sin recargar la página', () => {
        const store = useOrganizacionStore();
        store.aplicarPublica(PUBLICA);

        expect(document.title).toBe('SGSI Horizonte');
        expect(document.querySelector('link[rel="icon"]').getAttribute('href')).toBe(PUBLICA.logos.favicon);
        const hojas = [...document.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.getAttribute('href'));
        expect(hojas).toContain(PUBLICA.tema_url);
        expect(document.getElementById('sgsi-tema').getAttribute('href')).toBe(PUBLICA.tema_url);
        expect(store.logo('principal')).toBe(PUBLICA.logos.principal);
    });

    it('al restablecer la identidad vuelve al favicon original', () => {
        const store = useOrganizacionStore();
        store.aplicarPublica(PUBLICA);
        store.aplicarPublica({ ...PUBLICA, logos: null, version: 'inicial', tema_url: '/api/v1/organizacion/tema.css?v=inicial' });
        expect(document.querySelector('link[rel="icon"]').getAttribute('href')).toBe('/favicon.ico');
    });

    it('no duplica la hoja si la versión no cambió', () => {
        aplicarHojaDeTema(PUBLICA.tema_url);
        aplicarHojaDeTema(PUBLICA.tema_url);
        expect(document.querySelectorAll(`link[href="${PUBLICA.tema_url}"]`)).toHaveLength(1);
    });

    it('si el servidor no responde se queda con la identidad inicial', async () => {
        organizacionApi.publica.mockRejectedValue(new Error('sin red'));
        const store = useOrganizacionStore();
        await store.cargarPublica();
        expect(store.nombreCorto).toBe('SGSI UPTex');
    });

    it('carga módulos activos y el estado del asistente desde el contexto', async () => {
        organizacionApi.contexto.mockResolvedValue({ data: { data: {
            modulos_activos: ['dashboard', 'activos'], asistente: { pendiente: true, paso: 3, puede_configurar: true }, marca: PUBLICA,
        } } });
        const store = useOrganizacionStore();
        await store.cargarContexto();

        expect(store.moduloActivo('activos')).toBe(true);
        expect(store.moduloActivo('riesgos')).toBe(false);
        expect(store.asistente.paso).toBe(3);
        expect(store.contextoCargado).toBe(true);

        store.olvidarContexto();
        expect(store.moduloActivo('riesgos')).toBe(true);
        expect(store.contextoCargado).toBe(false);
    });
});

describe('navegación según módulos activos', () => {
    beforeEach(() => setActivePinia(createPinia()));

    it('oculta del menú los módulos desactivados aunque el rol tenga permiso', () => {
        const auth = useAuthStore();
        auth.usuario = { nombre: 'Ana', rol: 'Responsable SGSI', permisos: ['dashboard.ver', 'activos.ver', 'riesgos.ver', 'incidentes.ver', 'auditorias.ver'] };
        const organizacion = useOrganizacionStore();
        organizacion.modulosActivos = ['dashboard', 'activos', 'incidentes'];

        const destinos = useNavegacion().items.value.map((i) => i.to);
        expect(destinos).toContain('activos.lista');
        expect(destinos).toContain('incidentes.lista');
        expect(destinos).not.toContain('riesgos.lista');
        expect(destinos).not.toContain('auditorias.lista');
        expect(destinos).not.toContain('acciones-correctivas.lista');
    });

    it('el administrador ve la configuración de la organización', () => {
        const auth = useAuthStore();
        // F2: el backend envía la clave de sistema del rol de la membresía activa.
        auth.usuario = { nombre: 'Root', rol: 'Administrador', rol_clave: 'administrador_organizacion', permisos: ['dashboard.ver'] };
        expect(useNavegacion().items.value.map((i) => i.to)).toContain('organizacion');
    });
});
