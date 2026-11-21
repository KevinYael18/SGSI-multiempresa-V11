import http from './http';

// Notificaciones push del dispositivo actual (sin IDs: siempre el usuario autenticado).
export default {
    clavePublica: () => http.get('/v1/push/clave-publica'),
    /** @param {{ endpoint: string, keys: { p256dh: string, auth: string } }} suscripcion */
    suscribir: (suscripcion) => http.post('/v1/push/suscripciones', suscripcion),
    /** @param {string} endpoint */
    desuscribir: (endpoint) => http.delete('/v1/push/suscripciones', { data: { endpoint } }),
    // Envía un aviso de prueba a todos los dispositivos del usuario.
    probar: () => http.post('/v1/push/prueba'),
};
