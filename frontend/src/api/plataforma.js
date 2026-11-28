import http from './http';

/** Multiempresa F9a: panel del operador de plataforma (solo metadatos y conteos). */
export default {
    organizaciones: () => http.get('/v1/plataforma/organizaciones'),
    organizacion: (uuid) => http.get(`/v1/plataforma/organizaciones/${uuid}`),
    crear: (datos) => http.post('/v1/plataforma/organizaciones', datos),
    cambiarEstado: (uuid, accion, motivo) => http.post(`/v1/plataforma/organizaciones/${uuid}/${accion}`, { motivo }),
    cambiarPortal: (uuid, portal) => http.patch(`/v1/plataforma/organizaciones/${uuid}/portal`, { portal }),
    invitarAdministrador: (uuid, email) => http.post(`/v1/plataforma/organizaciones/${uuid}/administradores`, { email }),
    bitacora: (page = 1) => http.get('/v1/plataforma/bitacora', { params: { page } }),
    // App Android de cada organización (la publica SOLO la plataforma).
    appAndroid: (uuid) => http.get(`/v1/plataforma/organizaciones/${uuid}/app-android`),
    publicarAppAndroid: (uuid, archivo, version) => {
        const datos = new FormData();
        datos.append('apk', archivo);
        datos.append('version', version);
        return http.post(`/v1/plataforma/organizaciones/${uuid}/app-android`, datos, { timeout: 300000 });
    },
    // Módulos de cada organización: SOLO la plataforma los cambia.
    modulos: (uuid) => http.get(`/v1/plataforma/organizaciones/${uuid}/modulos`),
    impactoModulo: (uuid, clave, activar) => http.get(`/v1/plataforma/organizaciones/${uuid}/modulos/${clave}/impacto`, { params: { activar: activar ? 1 : 0 } }),
    cambiarModulo: (uuid, clave, activo, cascada = false) => http.patch(`/v1/plataforma/organizaciones/${uuid}/modulos/${clave}`, { activo, cascada }),
};
