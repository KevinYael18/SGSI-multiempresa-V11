import { defineStore } from 'pinia';
import organizacionApi from '../api/organizacion';
import { fijarOrganizacionEsperada } from '../api/http';

/**
 * Identidad y configuración de la organización en la SPA.
 *
 * Fuente única: el backend (MarcaService). Aquí solo se aplica:
 *  - tema: <link id="sgsi-tema"> a /api/v1/organizacion/tema.css?v=<versión>.
 *    Cambiar la versión hace que el navegador descargue los tokens nuevos y la
 *    interfaz cambia SIN recargar ni recompilar (la CSP solo admite estilos
 *    del mismo origen, por eso no se inyectan <style> en línea);
 *  - título del documento y favicon;
 *  - módulos activos (menú, rutas y widgets; el backend también los bloquea).
 * Nada se guarda en localStorage: la configuración es persistente en el servidor.
 */
const NOMBRE_INICIAL = 'SGSI UPTex';

export const useOrganizacionStore = defineStore('organizacion', {
    state: () => ({
        publica: null,          // nombre, logos, versión del tema (sin sesión)
        modulosActivos: null,   // null = aún no se sabe (no se oculta nada)
        asistente: { pendiente: false, paso: 1, puede_configurar: false },
        contextoCargado: false,
        // Multiempresa F1: organización activa de la sesión y organizaciones disponibles
        // (las decide el backend en login y /me; la SPA solo las muestra).
        activa: null,           // { uuid, nombre, nombre_corto } o null
        disponibles: [],
        requiereSeleccion: false,
        sinOrganizaciones: false,
        soporte: null,
    }),
    getters: {
        nombreCorto: (s) => s.publica?.nombre_corto || NOMBRE_INICIAL,
        /** Organización de la instalación (UPTex): solo ella usa el logotipo inicial empaquetado. */
        esInstalacion: (s) => s.publica?.es_instalacion !== false,
        nombre: (s) => s.publica?.nombre || 'Universidad Politécnica de Texcoco',
        nombreSistema: (s) => s.publica?.nombre_sistema || 'Sistema de Gestión de Seguridad de la Información',
        /** URL de una variante del logo propio, o null para usar el logotipo inicial empaquetado. */
        logo: (s) => (variante) => s.publica?.logos?.[variante] ?? null,
        logoOscuro: (s) => Boolean(s.publica?.logo_oscuro),
        moduloActivo: (s) => (clave) => !clave || s.modulosActivos === null || s.modulosActivos.includes(clave),
        /** Hay más de una organización disponible: se ofrece «Cambiar organización». */
        puedeCambiar: (s) => s.disponibles.length > 1,
        /** La sesión aún no puede usar el sistema: falta elegir o no hay organizaciones. */
        necesitaSelector: (s) => s.requiereSeleccion || s.sinOrganizaciones,
    },
    actions: {
        async cargarPublica(portal = null) {
            try {
                const { data } = await organizacionApi.publica(portal);
                // Si ya llegó la marca de la organización de la sesión (contexto), la pública
                // (de la instalación) no la reemplaza aunque responda después.
                if (!this.contextoCargado) this.aplicarPublica(data.data);
            } catch {
                // Sin conexión o servidor caído: se queda la identidad inicial de tokens.css.
            }
        },
        async cargarContexto() {
            try {
                const { data } = await organizacionApi.contexto();
                this.modulosActivos = data.data.modulos_activos;
                this.asistente = data.data.asistente;
                this.aplicarPublica(data.data.marca);
            } finally {
                this.contextoCargado = true;
            }
        },
        olvidarContexto() {
            this.modulosActivos = null;
            this.contextoCargado = false;
            this.asistente = { pendiente: false, paso: 1, puede_configurar: false };
            this.aplicarSesion(null);
        },
        /** Datos de contexto que llegan con el usuario (login, 2FA, /me o cambio de organización). */
        aplicarSesion(datos) {
            this.activa = datos?.organizacion_activa ?? null;
            this.disponibles = Array.isArray(datos?.organizaciones) ? datos.organizaciones : [];
            this.requiereSeleccion = Boolean(datos?.requiere_seleccion_organizacion);
            this.sinOrganizaciones = Boolean(datos?.sin_organizaciones);
            // F9b: acceso de soporte vigente (banner permanente; solo lectura).
            this.soporte = datos?.soporte ?? null;
            fijarOrganizacionEsperada(this.activa?.uuid ?? null);
        },
        /**
         * Activa otra organización. El backend valida la membresía y regenera la
         * sesión. Quien llama recarga la página para no conservar en memoria datos
         * de la organización anterior.
         */
        async cambiarOrganizacion(uuid) {
            const { data } = await organizacionApi.cambiarActiva(uuid);
            this.olvidarContexto();
            this.aplicarSesion(data.data);
            return data.data;
        },
        aplicarPublica(publica) {
            if (!publica) return;
            this.publica = publica;
            if (typeof document === 'undefined') return;
            aplicarHojaDeTema(publica.tema_url);
            document.title = publica.nombre_corto || NOMBRE_INICIAL;
            // Multiempresa: la PWA que se instala es la de ESTA organización.
            const manifiesto = document.querySelector('link[rel="manifest"]');
            if (manifiesto && publica.manifest_url) manifiesto.setAttribute('href', publica.manifest_url);
            const favicon = publica.logos?.favicon;
            document.querySelectorAll('link[rel="icon"]').forEach((enlace) => {
                if (!enlace.dataset.original) enlace.dataset.original = enlace.getAttribute('href') || '';
                enlace.setAttribute('href', favicon || enlace.dataset.original);
            });
        },
    },
});

/** Reemplaza la hoja del tema sin parpadeo: la nueva se carga y luego se retira la anterior. */
export function aplicarHojaDeTema(url) {
    if (!url || typeof document === 'undefined') return;
    const actual = document.getElementById('sgsi-tema');
    if (actual && actual.getAttribute('href') === url) return;
    const nueva = document.createElement('link');
    nueva.rel = 'stylesheet';
    nueva.href = url;
    nueva.id = 'sgsi-tema';
    nueva.addEventListener('load', () => { if (actual && actual !== nueva) actual.remove(); });
    nueva.addEventListener('error', () => { nueva.remove(); if (actual) actual.id = 'sgsi-tema'; });
    if (actual) {
        actual.id = 'sgsi-tema-anterior';
        actual.after(nueva);
    } else {
        document.head.appendChild(nueva);
    }
}
