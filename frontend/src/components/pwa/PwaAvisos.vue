<template>
  <!-- Avisos de la PWA: actualización, sin conexión e instalación. Solo presentación. -->
  <div class="pwa-avisos" :class="{ 'pwa-avisos--con-barra': conBarraInferior }" aria-live="polite">
    <TransitionGroup name="pwa-aviso">
      <div v-if="!estado.enLinea" key="offline" class="pwa-aviso pwa-aviso--offline" role="status">
        <span class="pwa-aviso__icono"><AppIcon name="alerta" :size="17" /></span>
        <p class="pwa-aviso__texto">Sin conexión. Los cambios no se guardarán hasta que vuelvas a conectarte.</p>
      </div>

      <div v-if="estado.actualizacionDisponible" key="actualizacion" class="pwa-aviso" role="status">
        <span class="pwa-aviso__icono"><AppIcon name="info" :size="17" /></span>
        <p class="pwa-aviso__texto">Hay una nueva versión de {{ organizacion.nombreCorto }}. Guarda tu trabajo antes de actualizar.</p>
        <div class="pwa-aviso__acciones">
          <AppButton variante="fantasma" tamano="sm" @click="posponerActualizacion">Más tarde</AppButton>
          <AppButton tamano="sm" @click="aplicarActualizacion">Actualizar</AppButton>
        </div>
      </div>

      <div v-if="auth.autenticado && estado.instalable" key="instalar" class="pwa-aviso" role="status">
        <span class="pwa-aviso__icono"><AppIcon name="descargar" :size="17" /></span>
        <p class="pwa-aviso__texto">Instala {{ organizacion.nombreCorto }} en este dispositivo para abrirlo como una aplicación.</p>
        <div class="pwa-aviso__acciones">
          <AppButton variante="fantasma" tamano="sm" @click="descartarAvisoInstalacion()">Ahora no</AppButton>
          <AppButton tamano="sm" @click="instalar">Instalar</AppButton>
        </div>
      </div>

      <div v-if="auth.autenticado && estado.mostrarGuiaIOS" key="ios" class="pwa-aviso" role="status">
        <span class="pwa-aviso__icono"><AppIcon name="info" :size="17" /></span>
        <p class="pwa-aviso__texto">
          Para instalar {{ organizacion.nombreCorto }} en tu iPhone o iPad: en Safari toca <strong>Compartir</strong>
          y después <strong>Agregar a inicio</strong>.
        </p>
        <button class="pwa-aviso__cerrar" type="button" aria-label="Cerrar aviso" @click="descartarAvisoInstalacion()">
          <AppIcon name="cerrar" :size="16" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<script setup>
import { useOrganizacionStore } from '../../stores/organizacion';
const organizacion = useOrganizacionStore();
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../../stores/auth';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import {
    estadoPwa as estado,
    aplicarActualizacion,
    posponerActualizacion,
    instalar,
    descartarAvisoInstalacion,
} from '../../pwa/servicio';

const auth = useAuthStore();
const route = useRoute();
// Las vistas autenticadas tienen BottomNav en móvil: el aviso se coloca por encima.
const conBarraInferior = computed(() => Boolean(route.meta?.requiereAuth || route.matched?.some((r) => r.meta?.requiereAuth)));
</script>

<style scoped>
.pwa-avisos {
    position: fixed; z-index: 190; left: var(--space-5); bottom: var(--space-5);
    display: flex; flex-direction: column; gap: var(--space-2);
    width: min(420px, calc(100vw - 32px)); pointer-events: none;
}
.pwa-aviso {
    pointer-events: auto; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3);
    padding: 12px 12px 12px 14px; border-radius: var(--radius-md); box-shadow: var(--shadow-lg);
    background: var(--surface-raised); color: var(--text); border: 1px solid var(--border);
    border-left: 4px solid var(--c-signal); font-size: var(--text-sm);
}
.pwa-aviso--offline { border-left-color: var(--c-amber); }
.pwa-aviso__icono {
    display: grid; place-items: center; width: 30px; height: 30px; border-radius: 50%; flex-shrink: 0;
    background: var(--c-signal-soft); color: var(--c-signal);
}
.pwa-aviso--offline .pwa-aviso__icono { background: var(--c-amber-soft); color: var(--c-amber); }
.pwa-aviso__texto { flex: 1 1 200px; margin: 0; line-height: 1.4; }
.pwa-aviso__acciones { display: flex; gap: var(--space-2); margin-left: auto; }
.pwa-aviso__cerrar {
    display: grid; place-items: center; width: 30px; height: 30px; flex-shrink: 0; border: none; background: none;
    color: var(--text-subtle); border-radius: var(--radius-sm); cursor: pointer;
}
.pwa-aviso__cerrar:hover { background: var(--bg-subtle); color: var(--text); }

@media (max-width: 640px) {
    .pwa-avisos {
        left: 16px; right: 16px; width: auto;
        bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    }
    .pwa-avisos--con-barra { bottom: calc(var(--bottomnav-height) + 12px + env(safe-area-inset-bottom, 0px)); }
}

.pwa-aviso-enter-active, .pwa-aviso-leave-active { transition: opacity var(--transition-base), transform var(--transition-base); }
.pwa-aviso-enter-from, .pwa-aviso-leave-to { opacity: 0; transform: translateY(8px); }
@media (prefers-reduced-motion: reduce) {
    .pwa-aviso-enter-active, .pwa-aviso-leave-active { transition: none; }
}
</style>
