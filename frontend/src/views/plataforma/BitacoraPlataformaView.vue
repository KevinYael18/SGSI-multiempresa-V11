<template>
  <div class="vista">
    <header class="vista__cabecera">
      <div>
        <h1>Bitácora de plataforma</h1>
        <p>Acciones administrativas del Centro de Control. Los registros no se pueden modificar y solo muestran metadatos (nunca datos de las organizaciones).</p>
      </div>
    </header>

    <div class="vista__herramientas">
      <select v-model="filtros.evento" class="selector" aria-label="Tipo de evento">
        <option value="">Todos los eventos</option>
        <option v-for="(texto, clave) in EVENTOS" :key="clave" :value="clave">{{ texto }}</option>
      </select>
      <select v-model="filtros.organizacion" class="selector" aria-label="Organización">
        <option value="">Todas las organizaciones</option>
        <option v-for="o in organizaciones" :key="o.uuid" :value="o.uuid">{{ o.nombre }}</option>
      </select>
      <label class="campo-etq">Desde <input v-model="filtros.desde" type="date" class="campo-fecha" /></label>
      <label class="campo-etq">Hasta <input v-model="filtros.hasta" type="date" class="campo-fecha" :min="filtros.desde || undefined" /></label>
      <button v-if="hayFiltros" type="button" class="chip" @click="limpiar">Quitar filtros</button>
    </div>
    <p v-if="filtros.operador" class="nota">Mostrando las acciones de un operador. <button type="button" class="chip" @click="filtros.operador = ''">Ver todas</button></p>

    <p v-if="error" class="vista__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <div class="tabla-envoltura" :aria-busy="cargando">
      <table class="tabla">
        <thead><tr><th>Fecha</th><th>Evento</th><th>Organización</th><th>Realizado por</th><th>Origen</th></tr></thead>
        <tbody>
          <tr v-for="e in eventos" :key="e.id">
            <td data-etq="Fecha"><time :datetime="e.creado_en">{{ fecha(e.creado_en) }}</time></td>
            <td data-etq="Evento"><span class="evento" :class="`evento--${familia(e.evento)}`">{{ etiquetaEvento(e.evento, e.accion) }}</span></td>
            <td data-etq="Organización">{{ e.organizacion_nombre || '—' }}</td>
            <td data-etq="Realizado por">{{ e.usuario }}</td>
            <td data-etq="Origen">{{ e.origen || 'web' }}</td>
          </tr>
          <tr v-if="!cargando && !eventos.length"><td colspan="5" class="vacio">Sin eventos con estos filtros.</td></tr>
        </tbody>
      </table>
    </div>
    <Paginacion :meta="meta" @cambiar="ir" />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import plataformaApi from '../../api/plataforma';
import AppIcon from '../../components/ui/AppIcon.vue';
import Paginacion from '../../components/plataforma/PaginacionPlataforma.vue';
import { EVENTOS, etiquetaEvento, fecha, mensajeDe } from '../../composables/usePlataforma';

/** Centro de Control · Bitácora de plataforma (solo lectura, con filtros y paginación en el servidor). */
const route = useRoute();
const eventos = ref([]);
const meta = ref(null);
const organizaciones = ref([]);
const cargando = ref(false);
const error = ref('');
const pagina = ref(1);
const filtros = reactive({ evento: '', organizacion: '', desde: '', hasta: '', operador: typeof route.query.operador === 'string' ? route.query.operador : '' });
const hayFiltros = computed(() => Boolean(filtros.evento || filtros.organizacion || filtros.desde || filtros.hasta));
const familia = (e = '') => (e.startsWith('operador') ? 'operador' : e.startsWith('soporte') ? 'soporte' : /suspend|desactiv|cancel/.test(e) ? 'alerta' : 'org');

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        const params = { page: pagina.value, por_pagina: 25 };
        for (const [k, v] of Object.entries(filtros)) if (v) params[k] = v;
        const { data } = await plataformaApi.bitacora(params);
        eventos.value = data.data;
        meta.value = data.meta;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}
const ir = (p) => { pagina.value = p; cargar(); };
watch(filtros, () => ir(1));
function limpiar() {
    Object.assign(filtros, { evento: '', organizacion: '', desde: '', hasta: '' });
}
onMounted(async () => {
    cargar();
    try { organizaciones.value = (await plataformaApi.organizaciones()).data.data; } catch { /* filtro opcional */ }
});
</script>

<style scoped src="./centroControl.css"></style>
<style scoped>
.evento { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; }
.evento::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c-primary); }
.evento--operador::before { background: var(--c-signal, #1D4ED8); }
.evento--soporte::before { background: var(--c-amber, #B86E00); }
.evento--alerta::before { background: var(--c-risk); }
.nota { display: flex; align-items: center; gap: 8px; }
</style>
