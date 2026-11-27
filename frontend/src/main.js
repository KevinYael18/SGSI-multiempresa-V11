import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import './assets/styles/base.css';

import { useAuthStore } from './stores/auth';
import { portalActual } from './portal';
import { useOrganizacionStore } from './stores/organizacion';
import { iniciarPwa } from './pwa/servicio';

const app = createApp(App).use(createPinia()).use(router);

// Si el backend responde CUENTA_SUSPENDIDA en cualquier petición, la sesión ya
// no es válida: se limpia el usuario en memoria y se muestra el aviso en el login.
window.addEventListener('sgsi:cuenta-suspendida', (evento) => {
    const auth = useAuthStore();
    auth.usuario = null;
    sessionStorage.setItem('sgsi_aviso_login', evento.detail || 'Tu cuenta está suspendida.');
    if (router.currentRoute.value.name !== 'login') router.replace({ name: 'login' });
});

// Un módulo se desactivó mientras se navegaba: se refresca el contexto (menú y rutas).
window.addEventListener('sgsi:modulo-desactivado', () => {
    const organizacion = useOrganizacionStore();
    organizacion.cargarContexto().catch(() => {});
    if (router.currentRoute.value.meta?.modulo) router.replace({ name: 'dashboard' });
});

// Multiempresa F1: la organización activa cambió en otra pestaña (409) → se recarga
// para trabajar con la nueva sin datos de la anterior en memoria. Falta elegir o no
// hay organizaciones → se vuelve a leer la sesión y se muestra el selector.
window.addEventListener('sgsi:contexto-organizacion', async (evento) => {
    if (evento.detail === 'CONTEXTO_CAMBIADO') {
        window.location.reload();
        return;
    }
    const organizacion = useOrganizacionStore();
    await useAuthStore().resolverSesion();
    organizacion.contextoCargado = false;
    if (router.currentRoute.value.name !== 'seleccionar-organizacion') router.replace({ name: 'seleccionar-organizacion' });
});

// Multiempresa F2 (P-7): el rol exige 2FA → se lleva a «Mi perfil» para activarla.
let ultimoAvisoDosFactores = 0;
window.addEventListener('sgsi:dos-factores-requerido', async () => {
    // Varias peticiones del menú pueden responder 403 a la vez: se atiende una cada 5 s.
    if (Date.now() - ultimoAvisoDosFactores < 5000) return;
    ultimoAvisoDosFactores = Date.now();
    await useAuthStore().resolverSesion();
    if (router.currentRoute.value.name !== 'perfil') router.replace({ name: 'perfil', hash: '#dos-factores' });
});

// Identidad de la organización (nombre, logo, tema) antes de montar: no bloquea;
// si falla, se ve la identidad inicial de tokens.css.
useOrganizacionStore().cargarPublica(portalActual());

app.mount('#app');

// PWA: Service Worker, avisos de actualización/instalación y estado de conexión
// (docs/mobile/pwa-implementation.md). Si el navegador no lo soporta, no cambia nada.
iniciarPwa();