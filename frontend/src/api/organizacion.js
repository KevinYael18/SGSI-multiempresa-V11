import http from './http';

/** Plataforma configurable: organización, identidad visual, módulos y estructura. */
export default {
    publica: (portal = null) => http.get('/v1/organizacion/publica', { params: portal ? { portal } : {} }),
    contexto: () => http.get('/v1/organizacion/contexto'),
    // Multiempresa F1: activa otra organización de la que la cuenta es miembro.
    cambiarActiva: (uuid) => http.post('/v1/contexto/organizacion', { organizacion: uuid }),
    obtener: () => http.get('/v1/organizacion'),
    actualizar: (datos) => http.put('/v1/organizacion', datos),
    avanzarAsistente: (paso) => http.patch('/v1/organizacion/asistente', { paso }),
    finalizarAsistente: () => http.post('/v1/organizacion/asistente/finalizar'),

    marca: () => http.get('/v1/organizacion/marca'),
    analizarLogo: (archivo) => {
        const datos = new FormData();
        datos.append('logo', archivo);
        return http.post('/v1/organizacion/marca/logo', datos);
    },
    previsualizar: (cambios) => http.post('/v1/organizacion/marca/previsualizar', cambios),
    editarBorrador: (cambios) => http.patch('/v1/organizacion/marca/borrador', cambios),
    descartarBorrador: () => http.delete('/v1/organizacion/marca/borrador'),
    aplicarMarca: (borradorId) => http.post('/v1/organizacion/marca/aplicar', { borrador_id: borradorId }),
    historialMarca: () => http.get('/v1/organizacion/marca/historial'),
    revertirMarca: (id) => http.post(`/v1/organizacion/marca/revertir/${id}`),
    restablecerMarca: () => http.post('/v1/organizacion/marca/restablecer'),

    modulos: () => http.get('/v1/organizacion/modulos'),
    // Multiempresa: app Android PROPIA de la organización activa (solo la suya).
    appAndroid: () => http.get('/v1/organizacion/app-android'),
    urlDescargaAppAndroid: () => `${http.defaults.baseURL}/v1/organizacion/app-android/descargar`,
    impactoModulo: (clave, activar) => http.get(`/v1/organizacion/modulos/${clave}/impacto`, { params: { activar: activar ? 1 : 0 } }),
    cambiarModulo: (clave, activo, cascada = false) => http.patch(`/v1/organizacion/modulos/${clave}`, { activo, cascada }),

    unidades: () => http.get('/v1/organizacion/unidades'),
    crearUnidad: (datos) => http.post('/v1/organizacion/unidades', datos),
    actualizarUnidad: (id, datos) => http.put(`/v1/organizacion/unidades/${id}`, datos),
    eliminarUnidad: (id) => http.delete(`/v1/organizacion/unidades/${id}`),
};
