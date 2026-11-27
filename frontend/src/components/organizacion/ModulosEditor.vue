<template>
  <div class="mods">
    <p v-if="soloLectura" class="mods__intro">
      <AppIcon name="candado" :size="16" />
      Los módulos de tu organización los define el <strong>administrador de la plataforma</strong>. Si necesitas activar o desactivar alguno, solicítalo a él.
    </p>
    <p v-else class="mods__intro">
      <AppIcon name="info" :size="16" />
      Desactivar un módulo <strong>no borra nada</strong>: sus datos, su historial y su bitácora se conservan y vuelven a estar disponibles al reactivarlo.
      El servidor bloquea sus funciones mientras esté desactivado.
    </p>

    <div v-if="cargando" class="mods__grid"><div v-for="n in 6" :key="n" class="skeleton" style="height: 120px" /></div>

    <section v-for="grupo in grupos" v-else :key="grupo.nombre" class="mods__grupo">
      <h3>{{ grupo.nombre }}</h3>
      <div class="mods__grid">
        <article v-for="m in grupo.modulos" :key="m.clave" class="mods__tarjeta" :class="{ 'mods__tarjeta--inactivo': !m.activo }">
          <header>
            <div>
              <h4>{{ m.nombre }}</h4>
              <AppBadge v-if="m.esencial" tono="neutral"><AppIcon name="candado" :size="11" /> Esencial</AppBadge>
              <AppBadge v-else :tono="m.activo ? 'exito' : 'neutral'">{{ m.activo ? 'Activo' : 'Desactivado' }}</AppBadge>
            </div>
            <button
              type="button" role="switch" class="mods__switch" :aria-checked="m.activo"
              :aria-label="`${m.activo ? 'Desactivar' : 'Activar'} ${m.nombre}`"
              :disabled="soloLectura || m.esencial || procesando === m.clave"
              :title="soloLectura ? 'Lo define el administrador de la plataforma' : (m.esencial ? 'Módulo esencial: no se puede desactivar' : '')"
              @click="pedirCambio(m)"
            ><span /></button>
          </header>
          <p>{{ m.descripcion }}</p>
          <footer v-if="m.requiere.length || m.dependientes.length" class="mods__deps">
            <span v-if="m.requiere.length">Requiere: <strong>{{ nombres(m.requiere) }}</strong></span>
            <span v-if="m.dependientes.length">Lo usan: <strong>{{ nombres(m.dependientes) }}</strong></span>
          </footer>
        </article>
      </div>
    </section>

    <AppModal :abierto="Boolean(impacto)" :titulo="impacto ? `${impacto.activar ? 'Activar' : 'Desactivar'} «${nombre(impacto.clave)}»` : ''" @cerrar="impacto = null">
      <template v-if="impacto">
        <div v-if="!impacto.activar" class="mods__aviso">
          <AppIcon name="alerta" :size="18" />
          <div>
            <strong>Dejarán de estar disponibles:</strong>
            <ul><li v-for="f in impacto.funciones_afectadas" :key="f">{{ f }}</li></ul>
          </div>
        </div>
        <div v-if="cascada.length" class="mods__aviso mods__aviso--fuerte">
          <AppIcon name="capas" :size="18" />
          <div>
            <strong>{{ impacto.activar ? 'También se activarán (son requisito):' : 'También se desactivarán (dependen de este módulo):' }}</strong>
            <ul><li v-for="c in cascada" :key="c">{{ nombre(c) }}</li></ul>
          </div>
        </div>
        <div v-if="!impacto.activar && Object.keys(impacto.datos_conservados).length" class="mods__datos">
          <strong><AppIcon name="escudo" :size="14" /> Datos que se conservan intactos</strong>
          <ul><li v-for="(total, tabla) in impacto.datos_conservados" :key="tabla"><code>{{ tabla }}</code> · {{ total }} registros</li></ul>
        </div>
        <p class="mods__nota">El cambio queda registrado en la bitácora.</p>
      </template>
      <template #footer>
        <AppButton variante="secundaria" @click="impacto = null">Cancelar</AppButton>
        <AppButton :variante="impacto?.activar ? 'primaria' : 'peligro'" :cargando="procesando !== null" @click="confirmarCambio">
          {{ impacto?.activar ? 'Activar' : 'Desactivar' }}{{ cascada.length ? ` (${cascada.length + 1} módulos)` : '' }}
        </AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import organizacionApi from '../../api/organizacion';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';
import AppBadge from '../ui/AppBadge.vue';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import AppModal from '../ui/AppModal.vue';
import plataformaApi from '../../api/plataforma';

const emit = defineEmits(['cambio']);
/**
 * Multiempresa: sin `plataformaOrg` la organización SOLO consulta sus módulos; con el
 * uuid de una organización (panel de plataforma) el operador los activa o desactiva.
 */
const props = defineProps({ plataformaOrg: { type: String, default: null } });
const soloLectura = computed(() => !props.plataformaOrg);
const api = {
    modulos: () => (props.plataformaOrg ? plataformaApi.modulos(props.plataformaOrg) : organizacionApi.modulos()),
    impacto: (clave, activar) => plataformaApi.impactoModulo(props.plataformaOrg, clave, activar),
    cambiar: (clave, activar, cascada) => plataformaApi.cambiarModulo(props.plataformaOrg, clave, activar, cascada),
};
const organizacion = useOrganizacionStore();
const toast = useToastStore();
const modulos = ref([]);
const cargando = ref(true);
const impacto = ref(null);
const procesando = ref(null);

const grupos = computed(() => {
    const resultado = [];
    for (const m of modulos.value) {
        let g = resultado.find((x) => x.nombre === m.grupo);
        if (!g) resultado.push((g = { nombre: m.grupo, modulos: [] }));
        g.modulos.push(m);
    }
    return resultado;
});
const cascada = computed(() => (impacto.value ? (impacto.value.activar ? impacto.value.requeridos_inactivos : impacto.value.dependientes_activos) : []));

const nombre = (clave) => modulos.value.find((m) => m.clave === clave)?.nombre ?? clave;
const nombres = (claves) => claves.map(nombre).join(', ');

async function cargar() {
    try {
        modulos.value = (await api.modulos()).data.data;
    } catch (e) {
        toast.error(e.message);
    } finally {
        cargando.value = false;
    }
}

async function pedirCambio(modulo) {
    if (soloLectura.value) return;
    procesando.value = modulo.clave;
    try {
        impacto.value = (await api.impacto(modulo.clave, !modulo.activo)).data.data;
    } catch (e) {
        toast.error(e.message);
    } finally {
        procesando.value = null;
    }
}

async function confirmarCambio() {
    const { clave, activar } = impacto.value;
    procesando.value = clave;
    try {
        const { data } = await api.cambiar(clave, activar, cascada.value.length > 0);
        modulos.value = data.data;
        toast.exito(data.mensaje);
        impacto.value = null;
        emit('cambio', data.modulos_activos);
    } catch (e) {
        toast.error(e.message);
    } finally {
        procesando.value = null;
    }
}

onMounted(cargar);
</script>

<style scoped>
.mods { display: flex; flex-direction: column; gap: var(--space-5); }
.mods__intro { display: flex; gap: var(--space-2); align-items: flex-start; margin: 0; padding: var(--space-3) var(--space-4); border-radius: var(--radius-md); background: var(--c-primary-soft); color: var(--text); font-size: var(--text-sm); }
.mods__intro :deep(svg) { flex-shrink: 0; margin-top: 2px; color: var(--c-primary); }
.mods__grupo h3 { margin: 0 0 var(--space-3); font-size: var(--text-sm); text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-muted); }
.mods__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: var(--space-3); }
.mods__tarjeta { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-4); display: flex; flex-direction: column; gap: var(--space-2); transition: opacity var(--transition-base), border-color var(--transition-base); }
.mods__tarjeta:hover { border-color: var(--border-strong); }
.mods__tarjeta--inactivo { opacity: 0.72; background: var(--bg-subtle); }
.mods__tarjeta header { display: flex; justify-content: space-between; gap: var(--space-3); align-items: flex-start; }
.mods__tarjeta header > div { display: flex; flex-direction: column; gap: 4px; align-items: flex-start; }
.mods__tarjeta h4 { margin: 0; font-size: var(--text-base); }
.mods__tarjeta p { margin: 0; color: var(--text-muted); font-size: var(--text-sm); }
.mods__deps { display: flex; flex-direction: column; gap: 2px; font-size: var(--text-xs); color: var(--text-muted); border-top: 1px solid var(--border); padding-top: var(--space-2); margin-top: auto; }
.mods__switch { flex-shrink: 0; width: 44px; height: 26px; border-radius: 999px; border: 0; background: var(--c-gray-300); position: relative; cursor: pointer; transition: background var(--transition-fast); }
.mods__switch span { position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; box-shadow: var(--shadow-sm); transition: transform var(--transition-fast); }
.mods__switch[aria-checked='true'] { background: var(--c-primary); }
.mods__switch[aria-checked='true'] span { transform: translateX(18px); }
.mods__switch:disabled { cursor: not-allowed; opacity: 0.55; }
.mods__switch:focus-visible { outline: none; box-shadow: var(--focus-ring); }
.mods__aviso { display: flex; gap: var(--space-3); padding: var(--space-3); border-radius: var(--radius-md); background: var(--c-amber-soft); margin-bottom: var(--space-3); }
.mods__aviso--fuerte { background: var(--c-risk-soft); }
.mods__aviso ul, .mods__datos ul { margin: 4px 0 0; padding-left: 18px; }
.mods__datos { padding: var(--space-3); border: 1px solid var(--border); border-radius: var(--radius-md); font-size: var(--text-sm); }
.mods__datos strong { display: inline-flex; gap: 6px; align-items: center; color: var(--c-success); }
.mods__nota { color: var(--text-muted); font-size: var(--text-sm); }
</style>
