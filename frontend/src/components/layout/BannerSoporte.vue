<template>
  <div v-if="organizacion.soporte" class="banner-soporte" role="status" aria-live="polite">
    <AppIcon name="candado" :size="18" />
    <span>
      <strong>Acceso de soporte de solo lectura</strong> a {{ organizacion.activa?.nombre }}
      · módulos: {{ (organizacion.soporte.modulos || []).join(', ') }}
      · termina a las {{ hora(organizacion.soporte.expira_en) }}
    </span>
    <AppButton tamano="sm" variante="secundaria" :cargando="finalizando" @click="finalizar">Finalizar acceso</AppButton>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import soporteApi from '../../api/soporte';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import { useOrganizacionStore } from '../../stores/organizacion';

/**
 * Multiempresa F9b (diseño §30.1): aviso PERMANENTE mientras el operador usa un
 * acceso de soporte. Al finalizar se recarga la aplicación (no queda en memoria
 * ningún dato de la organización).
 */
const organizacion = useOrganizacionStore();
const finalizando = ref(false);
const hora = (iso) => (iso ? new Date(iso).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) : '');

async function finalizar() {
    finalizando.value = true;
    try {
        await soporteApi.finalizar(organizacion.soporte.uuid);
    } finally {
        window.location.assign('/plataforma');
    }
}
</script>

<style scoped>
.banner-soporte {
    position: sticky; top: 0; z-index: 50;
    display: flex; flex-wrap: wrap; align-items: center; gap: 10px;
    padding: 10px 16px; background: var(--c-amber-soft); color: var(--c-amber);
    border-bottom: 1px solid var(--c-amber); font-size: var(--text-sm, 14px);
}
.banner-soporte span { flex: 1 1 260px; }
</style>
