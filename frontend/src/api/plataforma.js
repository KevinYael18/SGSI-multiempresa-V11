import http from './http';

/** Multiempresa F9a: panel del operador de plataforma (solo metadatos y conteos). */
export default {
    organizaciones: () => http.get('/v1/plataforma/organizaciones'),
    organizacion: (uuid) => http.get(`/v1/plataforma/organizaciones/${uuid}`),
    crear: (datos) => http.post('/v1/plataforma/organizaciones', datos),
    cambiarEstado: (uuid, accion, motivo) => http.post(`/v1/plataforma/organizaciones/${uuid}/${accion}`, { motivo }),
    invitarAdministrador: (uuid, email) => http.post(`/v1/plataforma/organizaciones/${uuid}/administradores`, { email }),
    bitacora: (page = 1) => http.get('/v1/plataforma/bitacora', { params: { page } }),
};
