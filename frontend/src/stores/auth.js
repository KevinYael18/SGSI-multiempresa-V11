import { defineStore } from 'pinia';
import { useOrganizacionStore } from './organizacion';
import authApi from '../api/auth';
import { limpiarCachesPwa } from '../pwa/servicio';
import { desactivarPush } from '../pwa/push';
import { olvidarContextoTrabajo } from '../contextoTrabajo';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        usuario: null,
        cargando: false,
        listo: false, // ya se intentó resolver la sesión al menos una vez
    }),
    getters: {
        autenticado: (state) => state.usuario !== null,
        rol: (state) => state.usuario?.rol ?? null,
        // Permisos finos viven en el backend (Policies); en el frontend solo
        // se usa el rol para decidir qué MOSTRAR, nunca para autorizar de
        // verdad — cada acción vuelve a validarse en el servidor.
        // Multiempresa F2: administrador DE LA ORGANIZACIÓN ACTIVA, por clave de sistema
        // (nunca por el nombre visible del rol). Solo para mostrar/ocultar UI.
        esAdministrador: (state) => state.usuario?.rol_clave === 'administrador_organizacion',
        /** F9a: operador de plataforma (la API lo verifica en cada petición). */
        esOperador: (state) => Boolean(state.usuario?.es_operador_plataforma),
        /** Centro de Control: permisos del operador (solo para mostrar; la API exige cada uno). */
        permisosPlataforma: (state) => state.usuario?.permisos_plataforma ?? [],
        puedePlataforma: (state) => (permiso) => (state.usuario?.permisos_plataforma ?? []).includes(permiso),
        /** P-7: su rol exige 2FA y aún no la tiene → solo puede enrolarse. */
        dosFactoresRequerido: (state) => Boolean(state.usuario?.dos_factores_requerido),
    },
    actions: {
        /**
         * Primer paso del login. Devuelve { requiere2fa: true } si la cuenta
         * tiene verificación en dos pasos (aún NO hay sesión); si no, el usuario.
         */
        async iniciarSesion(email, password) {
            this.cargando = true;
            try {
                const { data } = await authApi.login(email, password);
                if (data.data?.requiere_2fa) {
                    return { requiere2fa: true };
                }
                this.usuario = data.data;
                useOrganizacionStore().aplicarSesion(data.data);
                return this.usuario;
            } finally {
                this.cargando = false;
            }
        },
        /** Segundo paso: { codigo } (app autenticadora) o { codigo_recuperacion }. */
        async verificarDosFactores(payload) {
            this.cargando = true;
            try {
                const { data } = await authApi.verificarDosFactores(payload);
                this.usuario = data.data;
                useOrganizacionStore().aplicarSesion(data.data);
                return this.usuario;
            } finally {
                this.cargando = false;
            }
        },
        async cerrarSesion() {
            try {
                // Antes del logout (necesita la sesión): este navegador deja de recibir
                // push de la cuenta, importante en equipos compartidos. Nunca lanza.
                await desactivarPush();
                await authApi.logout();
            } finally {
                this.usuario = null;
                olvidarContextoTrabajo(); // el siguiente inicio de sesión de un operador empieza en el Centro de Control
                // El siguiente usuario puede tener otro rol: se vuelve a pedir el contexto.
                useOrganizacionStore().olvidarContexto();
                // PWA: vacía las cachés del Service Worker (solo archivos públicos de
                // la interfaz). No toca cookies ni la sesión del servidor; no bloquea.
                limpiarCachesPwa();
            }
        },
        /**
         * Sincroniza los datos visibles del usuario (nombre, foto…) tras
         * editarlos en «Mi perfil». Al ser estado reactivo de Pinia, el menú
         * superior, el dashboard y demás componentes se actualizan al instante,
         * sin cerrar sesión. Solo se copian campos de presentación conocidos.
         */
        sincronizarPerfil(perfil) {
            if (!this.usuario || !perfil) return;
            const campos = ['nombre', 'email', 'foto_url', 'ultimo_acceso', 'estado', 'dos_factores'];
            for (const campo of campos) {
                if (campo in perfil) this.usuario[campo] = perfil[campo];
            }
        },
        async resolverSesion() {
            try {
                const { data } = await authApi.me();
                this.usuario = data.data;
                useOrganizacionStore().aplicarSesion(data.data);
            } catch {
                this.usuario = null;
            } finally {
                this.listo = true;
            }
        },
    },
});