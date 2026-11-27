import { describe, it, expect, vi, afterEach } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import http from '../api/http';
import { useActualizacionAutomatica, EVENTO_DATOS_CAMBIADOS } from '../composables/useActualizacionAutomatica';

/** Paneles agregados (matriz, gráficas, KPI) se actualizan sin recargar la página. */
const interceptorRespuesta = () => http.interceptors.response.handlers.find((h) => h && h.fulfilled).fulfilled;

describe('actualización automática', () => {
    afterEach(() => vi.useRealTimers());

    it('una escritura correcta avisa del cambio; una lectura o un login no', () => {
        const recibidos = [];
        const oyente = (e) => recibidos.push(e.detail.url);
        window.addEventListener(EVENTO_DATOS_CAMBIADOS, oyente);
        interceptorRespuesta()({ config: { method: 'post', url: '/v1/riesgos' } });
        interceptorRespuesta()({ config: { method: 'get', url: '/v1/riesgos' } });
        interceptorRespuesta()({ config: { method: 'post', url: '/v1/login' } });
        window.removeEventListener(EVENTO_DATOS_CAMBIADOS, oyente);
        expect(recibidos).toEqual(['/v1/riesgos']);
    });

    it('la vista recarga sus datos (una sola vez por ráfaga de cambios)', async () => {
        vi.useFakeTimers();
        const recargar = vi.fn();
        const Vista = defineComponent({ setup() { useActualizacionAutomatica(recargar); return () => h('div'); } });
        const envoltorio = mount(Vista);
        window.dispatchEvent(new CustomEvent(EVENTO_DATOS_CAMBIADOS, { detail: {} }));
        window.dispatchEvent(new CustomEvent(EVENTO_DATOS_CAMBIADOS, { detail: {} }));
        await vi.advanceTimersByTimeAsync(400);
        expect(recargar).toHaveBeenCalledTimes(1);
        envoltorio.unmount();
        window.dispatchEvent(new CustomEvent(EVENTO_DATOS_CAMBIADOS, { detail: {} }));
        await vi.advanceTimersByTimeAsync(400);
        expect(recargar).toHaveBeenCalledTimes(1); // desmontada: ya no escucha
    });
});
