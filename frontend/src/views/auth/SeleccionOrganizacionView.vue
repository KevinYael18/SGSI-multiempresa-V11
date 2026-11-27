<template>
  <AuthMarco icono="capas">
    <template v-if="organizacion.sinOrganizaciones">
      <h1>Sin organizaciones disponibles</h1>
      <p class="descripcion">
        Tu cuenta no tiene acceso a ninguna organización en este momento. Comunícate con el administrador de tu organización.
      </p>
      <AppButton variante="secundaria" style="width:100%" :cargando="saliendo" @click="salir">Cerrar sesión</AppButton>
    </template>

    <template v-else>
      <h1>Elige tu organización</h1>
      <p class="descripcion">Tu cuenta pertenece a varias organizaciones. Trabajarás con los datos de la que elijas; puedes cambiar después desde tu menú.</p>

      <ul class="lista" role="list">
        <li v-for="org in organizacion.disponibles" :key="org.uuid">
          <button
            type="button"
            class="opcion"
            :class="{ 'opcion--activa': org.uuid === organizacion.activa?.uuid }"
            :disabled="Boolean(eligiendo)"
            :aria-current="org.uuid === organizacion.activa?.uuid ? 'true' : undefined"
            @click="elegir(org)"
          >
            <span class="opcion__icono"><AppIcon name="capas" :size="18" /></span>
            <span class="opcion__textos">
              <strong>{{ org.nombre }}</strong>
              <small v-if="org.nombre_corto">{{ org.nombre_corto }}</small>
            </span>
            <span v-if="noLeidas[org.uuid] && org.uuid !== organizacion.activa?.uuid" class="opcion__aviso">
              {{ noLeidas[org.uuid] }} sin leer
            </span>
            <span v-if="eligiendo === org.uuid" class="opcion__estado">Entrando…</span>
            <span v-else-if="org.uuid === organizacion.activa?.uuid" class="opcion__estado">Actual</span>
          </button>
        </li>
      </ul>

      <p v-if="error" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

      <button type="button" class="cambiar" :disabled="saliendo" @click="salir">Cerrar sesión</button>
    </template>
  </AuthMarco>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import notificacionesApi from '../../api/notificaciones';
import { useRoute, useRouter } from 'vue-router';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AuthMarco from '../../components/layout/AuthMarco.vue';
import { useAuthStore } from '../../stores/auth';
import { useOrganizacionStore } from '../../stores/organizacion';

/**
 * Multiempresa F1 (diseño §11.3 y §13.3): selector de la organización activa.
 * El backend valida la membresía; aquí solo se muestran las organizaciones que
 * él devuelve. Tras elegir se recarga la aplicación completa para no conservar
 * en memoria datos de la organización anterior.
 */
const organizacion = useOrganizacionStore();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const eligiendo = ref(null);
// F7 (NOT-02): avisos sin leer por organización (solo el número, nunca el contenido).
const noLeidas = ref({});

onMounted(async () => {
    if (!organizacion.activa || organizacion.requiereSeleccion) return; // el resumen exige una organización activa
    try {
        const { data } = await notificacionesApi.noLeidasPorOrganizacion();
        noLeidas.value = Object.fromEntries((data?.data ?? []).map((o) => [o.organizacion, o.no_leidas]));
    } catch {
        noLeidas.value = {}; // informativo: sin él, el selector funciona igual
    }
});
const saliendo = ref(false);
const error = ref('');

function destinoSeguro() {
    const destino = route.query.redirect;
    return typeof destino === 'string' && /^\/(?!\/)/.test(destino) ? destino : '/';
}

async function elegir(org) {
    if (org.uuid === organizacion.activa?.uuid && !organizacion.requiereSeleccion) {
        router.push(destinoSeguro());
        return;
    }
    eligiendo.value = org.uuid;
    error.value = '';
    try {
        await organizacion.cambiarOrganizacion(org.uuid);
        window.location.assign(destinoSeguro());
    } catch (e) {
        error.value = e?.message || 'No fue posible cambiar de organización.';
        eligiendo.value = null;
    }
}

async function salir() {
    saliendo.value = true;
    try {
        await auth.cerrarSesion();
    } finally {
        saliendo.value = false;
        router.replace({ name: 'login' });
    }
}
</script>

<style scoped>
.descripcion { color: var(--text-muted); margin: 0; font-size: var(--text-sm); }
.lista { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); }
.opcion {
    width: 100%; display: flex; align-items: center; gap: 12px; padding: 12px 14px; text-align: left;
    border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface); color: var(--text);
    cursor: pointer; transition: border-color var(--transition-fast), background var(--transition-fast);
}
.opcion:hover:not(:disabled), .opcion:focus-visible { border-color: var(--c-primary); background: var(--c-primary-soft); }
.opcion:disabled { cursor: progress; opacity: .75; }
.opcion--activa { border-color: var(--c-primary); }
.opcion__icono {
    display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; flex-shrink: 0;
    background: var(--c-primary-soft); color: var(--c-primary-strong);
}
.opcion__textos { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.opcion__textos strong { overflow-wrap: anywhere; }
.opcion__textos small { color: var(--text-muted); }
.opcion__estado { font-size: var(--text-xs, 12px); color: var(--text-muted); font-weight: 600; }
.opcion__aviso {
    font-size: var(--text-xs, 12px); font-weight: 700; white-space: nowrap;
    padding: 2px 8px; border-radius: 999px; background: var(--c-primary-soft); color: var(--c-primary-strong);
}
.error {
    display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 12px 14px; border-radius: var(--radius-md);
    background: var(--c-risk-soft); color: var(--c-risk); font-size: var(--text-sm); font-weight: 500; line-height: 1.5;
}
.cambiar {
    align-self: center; background: none; border: none; padding: 4px 8px; border-radius: var(--radius-sm);
    color: var(--c-signal); font-weight: 600; font-size: var(--text-sm); cursor: pointer;
}
.cambiar:hover { background: var(--c-primary-soft); color: var(--c-primary-strong); }
</style>
