import http from './http';

/** Multiempresa F9a: panel del operador de plataforma (solo metadatos y conteos). */
export default {
    organizaciones: () => http.get('/v1/plataforma/organizaciones'),
    organizacion: (uuid) => http.get(`/v1/plataforma/organizaciones/${uuid}`),
    crear: (datos) => http.post('/v1/plataforma/organizaciones', datos),
    cambiarEstado: (uuid, accion, motivo) => http.post(`/v1/plataforma/organizaciones/${uuid}/${accion}`, { motivo }),
    cambiarPortal: (uuid, portal) => http.patch(`/v1/plataforma/organizaciones/${uuid}/portal`, { portal }),
    invitarAdministrador: (uuid, email) => http.post(`/v1/plataforma/organizaciones/${uuid}/administradores`, { email }),
    bitacora: (params = {}) => http.get('/v1/plataforma/bitacora', { params: typeof params === 'number' ? { page: params } : params }),
    // Centro de Control: indicadores globales, invitaciones de incorporación y operadores.
    resumen: () => http.get('/v1/plataforma/resumen'),
    invitaciones: (params = {}) => http.get('/v1/plataforma/invitaciones', { params }),
    reenviarInvitacion: (uuid) => http.post(`/v1/plataforma/invitaciones/${uuid}/reenviar`),
    cancelarInvitacion: (uuid) => http.post(`/v1/plataforma/invitaciones/${uuid}/cancelar`),
    operadores: () => http.get('/v1/plataforma/operadores'),
    crearOperador: (datos) => http.post('/v1/plataforma/operadores', datos),
    permisosOperador: (uuid, permisos) => http.put(`/v1/plataforma/operadores/${uuid}/permisos`, { permisos }),
    habilitarOperador: (uuid) => http.post(`/v1/plataforma/operadores/${uuid}/habilitar`),
    deshabilitarOperador: (uuid) => http.post(`/v1/plataforma/operadores/${uuid}/deshabilitar`),
    reenviarAccesoOperador: (uuid) => http.post(`/v1/plataforma/operadores/${uuid}/reenviar-acceso`),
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
