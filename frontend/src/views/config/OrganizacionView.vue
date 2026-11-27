<template>
  <div class="org">
    <header class="org__hero">
      <div class="org__logo" :class="{ 'org__logo--placa': organizacion.logoOscuro }">
        <img v-if="organizacion.logo('principal')" :src="organizacion.logo('principal')" :alt="organizacion.nombre" />
        <img v-else-if="organizacion.esInstalacion" src="../../assets/logo-uptex-completo.png" :alt="organizacion.nombre" />
        <span v-else class="logo-texto">{{ organizacion.nombreCorto }}</span>
      </div>
      <div class="org__texto">
        <span class="org__eyebrow">Configuración de la organización</span>
        <h1>{{ organizacion.nombre }}</h1>
        <p>{{ organizacion.nombreCorto }} · {{ organizacion.nombreSistema }}</p>
      </div>
      <ul v-if="datos" class="org__resumen" aria-label="Resumen">
        <li><strong>{{ opciones.tipos?.[datos.tipo] ?? datos.tipo }}</strong><span>Tipo</span></li>
        <li><strong>{{ organizacion.modulosActivos?.length ?? '—' }}</strong><span>Módulos activos</span></li>
        <li><strong>{{ organizacion.publica?.version === 'inicial' ? 'Inicial' : `v${String(organizacion.publica?.version ?? '').split('-')[0]}` }}</strong><span>Identidad</span></li>
      </ul>
    </header>

    <nav class="org__tabs" role="tablist" aria-label="Secciones de configuración">
      <button v-for="t in SECCIONES" :id="`tab-${t.clave}`" :key="t.clave" type="button" role="tab" class="org__tab"
              :aria-selected="seccion === t.clave" :aria-controls="`panel-${t.clave}`" :tabindex="seccion === t.clave ? 0 : -1"
              @click="ir(t.clave)" @keydown.right.prevent="mover(1)" @keydown.left.prevent="mover(-1)">
        <AppIcon :name="t.icono" :size="16" /> {{ t.etiqueta }}
      </button>
    </nav>

    <div v-if="cargando" class="skeleton" style="height: 320px" />
    <section v-else-if="datos" :id="`panel-${seccion}`" role="tabpanel" :aria-labelledby="`tab-${seccion}`" class="org__panel aparecer">
      <IdentidadForm v-if="seccion === 'identidad'" :datos="datos" :tipos="opciones.tipos" @guardado="datos = $event" />
      <MarcaEditor v-else-if="seccion === 'marca'" />
      <EstructuraEditor v-else-if="seccion === 'estructura'" :tipos="opciones.tipos_unidad" />
      <ModulosEditor v-else-if="seccion === 'modulos'" />
      <PreferenciasForm v-else-if="seccion === 'preferencias'" :datos="datos" :opciones="opciones" @guardado="datos = $event" />
      <AccesosSoporteEditor v-else-if="seccion === 'soporte'" />
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import organizacionApi from '../../api/organizacion';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';
import AppIcon from '../../components/ui/AppIcon.vue';
import IdentidadForm from '../../components/organizacion/IdentidadForm.vue';
import MarcaEditor from '../../components/organizacion/MarcaEditor.vue';
import EstructuraEditor from '../../components/organizacion/EstructuraEditor.vue';
import ModulosEditor from '../../components/organizacion/ModulosEditor.vue';
import PreferenciasForm from '../../components/organizacion/PreferenciasForm.vue';
import AccesosSoporteEditor from '../../components/organizacion/AccesosSoporteEditor.vue';

const SECCIONES = [
    { clave: 'identidad', etiqueta: 'Identidad', icono: 'escudo' },
    { clave: 'marca', etiqueta: 'Identidad visual', icono: 'chispa' },
    { clave: 'estructura', etiqueta: 'Estructura', icono: 'capas' },
    { clave: 'modulos', etiqueta: 'Módulos', icono: 'dashboard' },
    { clave: 'preferencias', etiqueta: 'Preferencias', icono: 'configuracion' },
    { clave: 'soporte', etiqueta: 'Soporte', icono: 'candado' },
];

const route = useRoute();
const router = useRouter();
const organizacion = useOrganizacionStore();
const toast = useToastStore();
const datos = ref(null);
const opciones = ref({});
const cargando = ref(true);
const seccion = computed(() => (SECCIONES.some((s) => s.clave === route.query.seccion) ? route.query.seccion : 'identidad'));

function ir(clave) {
    router.replace({ query: { ...route.query, seccion: clave } });
}

function mover(paso) {
    const i = SECCIONES.findIndex((s) => s.clave === seccion.value);
    const siguiente = SECCIONES[(i + paso + SECCIONES.length) % SECCIONES.length].clave;
    ir(siguiente);
    requestAnimationFrame(() => document.getElementById(`tab-${siguiente}`)?.focus());
}

onMounted(async () => {
    try {
        const { data } = await organizacionApi.obtener();
        datos.value = data.data;
        opciones.value = data.opciones;
    } catch (e) {
        toast.error(e.message);
    } finally {
        cargando.value = false;
    }
});
</script>

<style scoped>
.org { display: flex; flex-direction: column; gap: var(--space-5); }
.org__hero { display: grid; grid-template-columns: auto 1fr auto; gap: var(--space-5); align-items: center; padding: var(--space-5); border-radius: var(--radius-xl); background: var(--surface); border: 1px solid var(--border); position: relative; overflow: hidden; box-shadow: var(--shadow-sm); }
.org__hero::before { content: ''; position: absolute; inset: 0 0 auto 0; height: 4px; background: var(--brand-stripe); }
.org__logo { width: 132px; height: 84px; display: grid; place-items: center; border-radius: var(--radius-md); background: var(--bg-subtle); padding: var(--space-2); }
.org__logo--placa { background: #fff; }
.org__logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.org__eyebrow { font-size: var(--text-xs); text-transform: uppercase; letter-spacing: 0.08em; color: var(--c-primary); font-weight: 700; }
.org__texto h1 { margin: 2px 0; font-size: var(--text-2xl); line-height: 1.15; }
.org__texto p { margin: 0; color: var(--text-muted); }
.org__resumen { list-style: none; margin: 0; padding: 0; display: flex; gap: var(--space-3); }
.org__resumen li { display: flex; flex-direction: column; align-items: center; min-width: 92px; padding: var(--space-3); border-radius: var(--radius-md); background: var(--c-primary-soft); }
.org__resumen strong { font-family: var(--font-display); font-size: var(--text-lg); color: var(--c-primary); }
.org__resumen span { font-size: var(--text-xs); color: var(--text-muted); }
.org__tabs { display: flex; gap: var(--space-1); overflow-x: auto; border-bottom: 1px solid var(--border); scrollbar-width: none; }
.org__tab { display: inline-flex; align-items: center; gap: 6px; padding: var(--space-3) var(--space-4); border: 0; background: transparent; color: var(--text-muted); font: inherit; font-weight: 600; cursor: pointer; white-space: nowrap; border-bottom: 3px solid transparent; margin-bottom: -1px; transition: color var(--transition-fast), border-color var(--transition-fast); }
.org__tab:hover { color: var(--text); }
.org__tab[aria-selected='true'] { color: var(--c-primary); border-bottom-color: var(--c-primary); }
.org__tab:focus-visible { outline: none; box-shadow: var(--focus-ring); border-radius: var(--radius-sm); }
@media (max-width: 900px) {
    .org__hero { grid-template-columns: auto 1fr; }
    .org__resumen { grid-column: 1 / -1; }
    .org__resumen li { flex: 1; min-width: 0; }
}
@media (max-width: 560px) {
    .org__hero { grid-template-columns: 1fr; text-align: center; justify-items: center; }
}
</style>
