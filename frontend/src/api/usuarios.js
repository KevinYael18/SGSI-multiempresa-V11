import http from './http';

/**
 * Personas de la ORGANIZACIÓN ACTIVA (multiempresa F2). La suspensión y la
 * revocación actúan sobre la MEMBRESÍA en esta organización, no sobre la cuenta
 * global (eso solo lo hace el operador de plataforma).
 * Desde la F2 ya no existe «quitar el 2FA de otra persona»: la recuperación es
 * asistida (correo + validación de un administrador + 24 h + operador).
 */
export default {
    listar: (params) => http.get('/v1/usuarios', { params }),
    crear: (datos) => http.post('/v1/usuarios', datos),
    actualizar: (uuid, datos) => http.put(`/v1/usuarios/${uuid}`, datos),
    suspender: (uuid, motivo = null) => http.patch(`/v1/usuarios/${uuid}/suspender`, motivo ? { motivo } : {}),
    revocar: (uuid, motivo = null) => http.patch(`/v1/usuarios/${uuid}/revocar`, motivo ? { motivo } : {}),

    invitaciones: () => http.get('/v1/organizacion/invitaciones'),
    invitar: (email, rolId) => http.post('/v1/organizacion/invitaciones', { email, rol_id: rolId }),
    revocarInvitacion: (uuid) => http.delete(`/v1/organizacion/invitaciones/${uuid}`),

    recuperaciones2fa: () => http.get('/v1/organizacion/recuperaciones-2fa'),
    atestiguarRecuperacion2fa: (uuid) => http.post(`/v1/organizacion/recuperaciones-2fa/${uuid}/atestiguar`),
};
