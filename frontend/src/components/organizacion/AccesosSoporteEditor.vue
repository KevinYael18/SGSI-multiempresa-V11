<template>
  <div class="sop">
    <header>
      <h2>Accesos de soporte</h2>
      <p>El operador de la plataforma solo puede consultar los datos de la organización con un acceso que tú apruebes: de solo lectura, por módulos y como máximo 2 horas. Puedes revocarlo en cualquier momento; surte efecto en su siguiente petición.</p>
    </header>
    <p v-if="error" class="sop__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>
    <p v-if="!cargando && !accesos.length" class="sop__vacio">No hay solicitudes de soporte.</p>
    <ul class="sop__lista">
      <li v-for="a in accesos" :key="a.uuid" class="sop__item">
        <div class="sop__fila">
          <strong>{{ a.operador }}</strong>
          <AppBadge :tono="TONOS[a.estado] ?? 'neutral'">{{ a.estado }}</AppBadge>
        </div>
        <p class="sop__motivo">{{ a.motivo }}</p>
        <p class="sop__meta">
          Módulos: {{ (a.modulos || []).join(', ') }} · Descargas: {{ a.incluye_descargas ? 'sí' : 'no' }}
          <template v-if="a.expira_en"> · Expira: {{ fecha(a.expira_en) }}</template>
          <template v-if="a.aprobado_por"> · Aprobó: {{ a.aprobado_por }}</template>
        </p>
        <div class="sop__botones">
          <template v-if="a.estado === 'solicitado'">
            <AppButton tamano="sm" :cargando="ocupado === a.uuid" @click="decidir(a, 'aprobar')">Aprobar</AppButton>
            <AppButton tamano="sm" variante="secundaria" :disabled="Boolean(ocupado)" @click="decidir(a, 'rechazar')">Rechazar</AppButton>
          </template>
          <AppButton v-if="['aprobado', 'activo'].includes(a.estado)" tamano="sm" variante="peligro" :cargando="ocupado === a.uuid" @click="decidir(a, 'revocar')">Revocar</AppButton>
        </div>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import soporteApi from '../../api/soporte';
import AppBadge from '../ui/AppBadge.vue';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import { useToastStore } from '../../stores/toast';

/** Multiempresa F9b: la organización decide sobre el acceso de soporte a sus datos. */
const TONOS = { solicitado: 'signal', aprobado: 'advertencia', activo: 'riesgo', finalizado: 'neutral', expirado: 'neutral', revocado: 'neutral', rechazado: 'neutral', caducado: 'neutral' };
const toast = useToastStore();
const accesos = ref([]);
const cargando = ref(false);
const ocupado = ref(null);
const error = ref('');
const fecha = (iso) => new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });

async function cargar() {
    cargando.value = true;
    try {
        accesos.value = (await soporteApi.deLaOrganizacion()).data.data;
    } catch (e) {
        error.value = e?.response?.data?.error?.message || 'No se pudieron cargar los accesos de soporte.';
    } finally {
        cargando.value = false;
    }
}

async function decidir(acceso, accion) {
    ocupado.value = acceso.uuid;
    try {
        await soporteApi.decidir(acceso.uuid, accion);
        toast.exito({ aprobar: 'Acceso aprobado.', rechazar: 'Solicitud rechazada.', revocar: 'Acceso revocado.' }[accion]);
        await cargar();
    } catch (e) {
        toast.error(e?.response?.data?.error?.message || 'No se pudo completar la acción.');
    } finally {
        ocupado.value = null;
    }
}

onMounted(cargar);
</script>

<style scoped>
.sop { display: grid; gap: var(--space-4, 16px); }
.sop h2 { margin: 0 0 4px; font-size: 1.1rem; }
.sop header p { margin: 0; color: var(--text-muted); max-width: 70ch; }
.sop__error { display: flex; gap: 8px; align-items: center; color: var(--c-danger, #c8102e); margin: 0; }
.sop__vacio { color: var(--text-muted); margin: 0; }
.sop__lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.sop__item { border: 1px solid var(--border, #e3e7e4); border-radius: 12px; padding: 12px 14px; display: grid; gap: 6px; }
.sop__fila { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.sop__motivo { margin: 0; }
.sop__meta { margin: 0; font-size: var(--text-sm, 14px); color: var(--text-muted); }
.sop__botones { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
