import http from './http';

/** Multiempresa F9b: accesos de soporte (operador y organización). */
export default {
    // Operador
    misAccesos: (alcance) => http.get('/v1/plataforma/accesos-soporte', { params: alcance ? { alcance } : {} }),
    solicitar: (datos) => http.post('/v1/plataforma/accesos-soporte', datos),
    iniciar: (uuid) => http.post(`/v1/plataforma/accesos-soporte/${uuid}/iniciar`),
    finalizar: (uuid) => http.post(`/v1/plataforma/accesos-soporte/${uuid}/finalizar`),
    // Organización (solo su administrador)
    deLaOrganizacion: () => http.get('/v1/organizacion/accesos-soporte'),
    decidir: (uuid, accion, motivo = null) => http.post(`/v1/organizacion/accesos-soporte/${uuid}/${accion}`, motivo ? { motivo } : {}),
};
