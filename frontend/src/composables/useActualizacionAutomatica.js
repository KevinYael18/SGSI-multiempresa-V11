import { onMounted, onUnmounted } from 'vue';

/**
 * Recarga automática de paneles con datos agregados (matrices, gráficas, KPI…)
 * sin recargar la página:
 *  - cuando ESTA sesión guarda, edita o elimina algo (evento `sgsi:datos-cambiados`
 *    que emite api/http.js tras una escritura correcta);
 *  - al volver a la pestaña o a la ventana (cambios hechos en otra ventana o
 *    por otra persona de la organización).
 * Varias señales seguidas se agrupan en una sola recarga.
 */
export const EVENTO_DATOS_CAMBIADOS = 'sgsi:datos-cambiados';

export function useActualizacionAutomatica(recargar, { espera = 250 } = {}) {
    let temporizador = null;
    const programar = () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(() => {
            Promise.resolve()
                .then(recargar)
                .catch(() => {}); // la propia vista ya informa de sus errores
        }, espera);
    };
    const alVolver = () => {
        if (document.visibilityState === 'visible') programar();
    };

    onMounted(() => {
        window.addEventListener(EVENTO_DATOS_CAMBIADOS, programar);
        document.addEventListener('visibilitychange', alVolver);
        window.addEventListener('focus', programar);
    });
    onUnmounted(() => {
        clearTimeout(temporizador);
        window.removeEventListener(EVENTO_DATOS_CAMBIADOS, programar);
        document.removeEventListener('visibilitychange', alVolver);
        window.removeEventListener('focus', programar);
    });

    return { programar };
}
