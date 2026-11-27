<template>
  <AuthMarco icono="escudo">
    <!-- Paso 1: solicitud (sin sesión). -->
    <template v-if="modo === 'solicitar'">
      <h1>Recuperar la verificación en dos pasos</h1>
      <template v-if="!mensaje">
        <p class="descripcion">Si perdiste tu app y tus códigos de recuperación, solicita la recuperación. Por seguridad la confirmarás por correo, un administrador de tu organización validará tu identidad y habrá una espera de 24 horas.</p>
        <form novalidate class="paso" @submit.prevent="solicitar">
          <AppInput v-model="email" type="email" label="Correo de tu cuenta" icono="correo" autocomplete="email" requerido autofocus />
          <AppInput v-model="password" type="password" label="Contraseña" icono="candado" autocomplete="current-password" requerido />
          <p v-if="error" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>
          <AppButton type="submit" :cargando="cargando" style="width:100%">Solicitar recuperación</AppButton>
        </form>
      </template>
      <div v-else class="confirmacion" role="status"><AppIcon name="correo" :size="20" /><p>{{ mensaje }}</p></div>
    </template>

    <!-- Pasos 2 (confirmar) y cancelación: enlaces de un solo uso del correo. -->
    <template v-else>
      <h1>{{ modo === 'confirmar' ? 'Confirmar la recuperación' : 'Cancelar la recuperación' }}</h1>
      <div v-if="mensaje" class="confirmacion" role="status"><AppIcon name="exito" :size="20" /><p>{{ mensaje }}</p></div>
      <template v-else>
        <p class="descripcion">
          {{ modo === 'confirmar'
            ? 'Confirma que fuiste tú quien pidió recuperar el acceso sin tu app de verificación.'
            : '¿No pediste esta recuperación? Cancélala: tu verificación en dos pasos no cambiará.' }}
        </p>
        <p v-if="error" class="error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>
        <AppButton :variante="modo === 'confirmar' ? 'primaria' : 'peligro'" :cargando="cargando" :disabled="!token" style="width:100%" @click="ejecutar">
          {{ modo === 'confirmar' ? 'Sí, fui yo' : 'Cancelar la solicitud' }}
        </AppButton>
      </template>
    </template>

    <RouterLink :to="{ name: 'login' }" class="volver">Volver al inicio de sesión</RouterLink>
  </AuthMarco>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import authApi from '../../api/auth';
import AppInput from '../../components/ui/AppInput.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AuthMarco from '../../components/layout/AuthMarco.vue';

/**
 * Multiempresa F2 (P-7 / ADR-21): recuperación ASISTIDA de la 2FA. Nunca
 * desactiva nada al momento: solicitud → confirmación por correo → validación de
 * un administrador → 24 h → un operador de plataforma ejecuta.
 */
const route = useRoute();
const modo = computed(() => (route.name === 'recuperar-2fa-confirmar' ? 'confirmar' : route.name === 'recuperar-2fa-cancelar' ? 'cancelar' : 'solicitar'));
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''));

const email = ref('');
const password = ref('');
const cargando = ref(false);
const mensaje = ref('');
const error = ref('');

async function solicitar() {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await authApi.solicitarRecuperacion2fa(email.value, password.value);
        mensaje.value = data.mensaje;
    } catch (e) {
        error.value = e.message;
    } finally {
        cargando.value = false;
        password.value = '';
    }
}

async function ejecutar() {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = modo.value === 'confirmar' ? await authApi.confirmarRecuperacion2fa(token.value) : await authApi.cancelarRecuperacion2fa(token.value);
        mensaje.value = data.mensaje;
    } catch (e) {
        error.value = e.message;
    } finally {
        cargando.value = false;
    }
}
</script>

<style scoped>
.paso { display: flex; flex-direction: column; gap: var(--space-4); }
.descripcion { color: var(--text-muted); margin: 0; font-size: var(--text-sm); }
.error {
    display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 12px 14px; border-radius: var(--radius-md);
    background: var(--c-risk-soft); color: var(--c-risk); font-size: var(--text-sm); font-weight: 500; line-height: 1.5;
}
.confirmacion {
    display: flex; gap: 12px; align-items: flex-start; padding: 14px; border-radius: var(--radius-md);
    background: var(--c-success-soft); color: var(--text); font-size: var(--text-sm); line-height: 1.6;
}
.confirmacion p { margin: 0; overflow-wrap: anywhere; }
.volver { display: block; text-align: center; font-size: var(--text-sm); font-weight: 600; }
</style>
