import http from './http';

export default {
    login: (email, password) => http.post('/v1/login', { email, password }),
    // Segundo paso del login con 2FA: { codigo } o { codigo_recuperacion }.
    verificarDosFactores: (payload) => http.post('/v1/login/2fa', payload),
    logout: () => http.post('/v1/logout'),
    me: () => http.get('/v1/me'),
    olvidePassword: (email) => http.post('/v1/olvide-password', { email }),
    restablecerPassword: (payload) => http.post('/v1/restablecer-password', payload),
    validarTokenRecuperacion: (payload) => http.post('/v1/restablecer-password/validar', payload),
};