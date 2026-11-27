import http from './http';
import { portalActual } from '../portal';

export default {
    // Multiempresa: se entra por el portal de UNA organización (solo sus miembros).
    login: (email, password) => http.post('/v1/login', { email, password, organizacion: portalActual() }),
    // Segundo paso del login con 2FA: { codigo } o { codigo_recuperacion }.
    verificarDosFactores: (payload) => http.post('/v1/login/2fa', payload),
    logout: () => http.post('/v1/logout'),
    me: () => http.get('/v1/me'),
    olvidePassword: (email) => http.post('/v1/olvide-password', { email, organizacion: portalActual() }),
    restablecerPassword: (payload) => http.post('/v1/restablecer-password', payload),
    validarTokenRecuperacion: (payload) => http.post('/v1/restablecer-password/validar', payload),
    // Multiempresa F2 (ADR-21): recuperación ASISTIDA de la 2FA (sin sesión).
    solicitarRecuperacion2fa: (email, password) => http.post('/v1/recuperacion-2fa', { email, password }),
    confirmarRecuperacion2fa: (token) => http.post('/v1/recuperacion-2fa/confirmar', { token }),
    cancelarRecuperacion2fa: (token) => http.post('/v1/recuperacion-2fa/cancelar', { token }),
    // Multiempresa F2 (MT-05): invitaciones (el token viaja en el cuerpo, nunca en la URL de la API).
    consultarInvitacion: (token) => http.post('/v1/invitaciones/consultar', { token }),
    aceptarInvitacion: (token) => http.post('/v1/invitaciones/aceptar', { token }),
    registrarPorInvitacion: (token, nombre, password) => http.post('/v1/invitaciones/registrar', { token, nombre, password }),
};