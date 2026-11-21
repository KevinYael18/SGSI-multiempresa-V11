import { describe, it, expect, vi, afterEach } from 'vitest';
import http from '../api/http';
import inventarioApi, { urlDirecta } from '../api/inventario';

const UA_ORIGINAL = navigator.userAgent;

function fijarUserAgent(ua) {
    Object.defineProperty(window.navigator, 'userAgent', { value: ua, configurable: true });
}

afterEach(() => {
    fijarUserAgent(UA_ORIGINAL);
    vi.restoreAllMocks();
});

describe('exportación de inventario', () => {
    it('urlDirecta usa el mismo endpoint y parámetros que la petición original', () => {
        expect(urlDirecta('/v1/computadoras/exportar.xlsx', { laboratorio_id: 7 }))
            .toBe('/api/v1/computadoras/exportar.xlsx?laboratorio_id=7');
        expect(urlDirecta('/v1/computadoras/exportar.xlsx', {})).toBe('/api/v1/computadoras/exportar.xlsx');
        expect(urlDirecta('/v1/x.xlsx', { a: null, b: undefined, c: 0 })).toBe('/api/v1/x.xlsx?c=0');
    });

    it('en navegador/PWA conserva el flujo original (petición autenticada + blob)', async () => {
        const get = vi.spyOn(http, 'get').mockResolvedValue({ data: new Blob(['xlsx']) });
        URL.createObjectURL = vi.fn(() => 'blob:prueba');
        URL.revokeObjectURL = vi.fn();
        const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

        await inventarioApi.exportar({ laboratorio_id: 3 }, 'inventario-lab.xlsx');

        expect(get).toHaveBeenCalledWith('/v1/computadoras/exportar.xlsx', { params: { laboratorio_id: 3 }, responseType: 'blob' });
        expect(clic).toHaveBeenCalledTimes(1);
        expect(clic.mock.instances[0].getAttribute('href')).toBe('blob:prueba');
        expect(clic.mock.instances[0].download).toBe('inventario-lab.xlsx');
    });

    it('en navegador los errores siguen propagándose para mostrarse en un aviso', async () => {
        vi.spyOn(http, 'get').mockRejectedValue({ status: 403, message: 'No tiene permisos para realizar esta acción.' });
        await expect(inventarioApi.plantilla()).rejects.toMatchObject({ status: 403 });
    });

    it('en la app Android usa un enlace directo al mismo endpoint (sin blob)', async () => {
        fijarUserAgent(`${UA_ORIGINAL} SGSIUPTex-Android/1.0`);
        const get = vi.spyOn(http, 'get');
        const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});

        await inventarioApi.exportar({ laboratorio_id: 3 }, 'inventario-lab.xlsx');

        expect(get).not.toHaveBeenCalled();
        expect(clic.mock.instances[0].getAttribute('href')).toBe('/api/v1/computadoras/exportar.xlsx?laboratorio_id=3');
        expect(clic.mock.instances[0].download).toBe('inventario-lab.xlsx');
        expect(document.querySelectorAll('a').length).toBe(0); // el enlace temporal se retira
    });

    it('la plantilla de importación también funciona en la app Android', async () => {
        fijarUserAgent(`${UA_ORIGINAL} SGSIUPTex-Android/1.0`);
        const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        await inventarioApi.plantilla();
        expect(clic.mock.instances[0].getAttribute('href')).toBe('/api/v1/computadoras/plantilla.xlsx');
        expect(clic.mock.instances[0].download).toBe('plantilla-importacion-computadoras.xlsx');
    });
});
