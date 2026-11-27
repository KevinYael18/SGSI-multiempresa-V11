<template>
  <AuthMarco icono="correo">
    <h1>Invitación</h1>
    <p v-if="cargando" class="descripcion">Revisando la invitación…</p>
    <p v-else-if="error && !invitacion" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <template v-else-if="invitacion && !listo">
      <p class="descripcion">Te invitaron a <strong>{{ invitacion.organizacion }}</strong> con el rol <strong>{{ invitacion.rol }}</strong> ({{ invitacion.email }}).</p>

      <!-- Con sesión: se acepta con la MISMA cuenta invitada (el servidor lo verifica). -->
      <template v-if="auth.autenticado">
        <p v-if="auth.usuario?.email?.toLowerCase() !== invitacion.email" class="aviso">Iniciaste sesión como {{ auth.usuario?.email }}. La invitación es para {{ invitacion.email }}.</p>
        <p v-if="error" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>
        <AppButton :cargando="enviando" style="width:100%" @click="aceptar">Aceptar invitación</AppButton>
      </template>

      <!-- Sin sesión: crear la cuenta (si el correo aún no tiene una) o iniciar sesión. -->
      <template v-else>
        <form novalidate class="paso" @submit.prevent="registrar">
          <AppInput v-model="nombre" label="Tu nombre completo" requerido />
          <AppInput v-model="password" type="password" label="Crea una contraseña (mínimo 12 caracteres)" autocomplete="new-password" requerido />
          <p v-if="error" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>
          <AppButton type="submit" :cargando="enviando" style="width:100%">Crear cuenta y unirme</AppButton>
        </form>
        <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="volver">¿Ya tienes cuenta con este correo? Inicia sesión</RouterLink>
      </template>
    </template>

    <div v-else-if="listo" class="confirmacion" role="status"><AppIcon name="exito" :size="20" /><p>{{ mensajeFinal }}</p></div>
  </AuthMarco>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import authApi from '../../api/auth';
import { fijarPortal } from '../../portal';
import { useOrganizacionStore } from '../../stores/organizacion';
const organizacionStore = useOrganizacionStore();
import { useAuthStore } from '../../stores/auth';
import AppInput from '../../components/ui/AppInput.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AuthMarco from '../../components/layout/AuthMarco.vue';

/** Multiempresa F2 (MT-05, diseño §11.2): aceptar una invitación a una organización. */
const route = useRoute();
const auth = useAuthStore();
const token = typeof route.query.token === 'string' ? route.query.token : '';

const invitacion = ref(null);
const cargando = ref(true);
const enviando = ref(false);
const error = ref('');
const listo = ref(false);
const mensajeFinal = ref('');
const nombre = ref('');
const password = ref('');

function entrar(mensaje) {
    mensajeFinal.value = mensaje;
    listo.value = true;
    // Recarga completa: la sesión y la organización activa cambiaron en el servidor.
    setTimeout(() => window.location.assign('/'), 1200);
}

async function aceptar() {
    enviando.value = true;
    error.value = '';
    try {
        const { data } = await authApi.aceptarInvitacion(token);
        entrar(data.mensaje);
    } catch (e) {
        error.value = e.details?.token?.[0] || e.message;
    } finally {
        enviando.value = false;
    }
}

async function registrar() {
    enviando.value = true;
    error.value = '';
    try {
        const { data } = await authApi.registrarPorInvitacion(token, nombre.value, password.value);
        entrar(data.mensaje);
    } catch (e) {
        error.value = e.details?.token?.[0] || e.details?.password?.[0] || e.message;
    } finally {
        enviando.value = false;
        password.value = '';
    }
}

onMounted(async () => {
    try {
        const { data } = await authApi.consultarInvitacion(token);
        invitacion.value = data.data;
        // Multiempresa: esta invitación es de UNA organización: su portal y su marca.
        if (data.data?.portal) organizacionStore.cargarPublica(fijarPortal(data.data.portal));
    } catch (e) {
        error.value = e.details?.token?.[0] || 'La invitación no es válida, ya se usó, se revocó o venció.';
    } finally {
        cargando.value = false;
    }
});
</script>

<style scoped>
.paso { display: flex; flex-direction: column; gap: var(--space-4); }
.descripcion { color: var(--text-muted); margin: 0; font-size: var(--text-sm); overflow-wrap: anywhere; }
.aviso { margin: 0; padding: 10px 12px; border-radius: var(--radius-md); background: var(--c-warning-soft, var(--surface)); font-size: var(--text-sm); overflow-wrap: anywhere; }
.error {
    display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 12px 14px; border-radius: var(--radius-md);
    background: var(--c-risk-soft); color: var(--c-risk); font-size: var(--text-sm); font-weight: 500; line-height: 1.5;
}
.confirmacion {
    display: flex; gap: 12px; align-items: flex-start; padding: 14px; border-radius: var(--radius-md);
    background: var(--c-success-soft); color: var(--text); font-size: var(--text-sm); line-height: 1.6;
}
.confirmacion p { margin: 0; }
.volver { display: block; text-align: center; font-size: var(--text-sm); font-weight: 600; }
</style>
