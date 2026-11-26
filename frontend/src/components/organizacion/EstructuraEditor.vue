<template>
  <div class="est">
    <div class="est__cabecera">
      <p>Define la estructura que use tu organización: direcciones, áreas, sucursales, coordinaciones… Las unidades se usan al registrar activos, ubicaciones y alcances de usuario.</p>
      <AppButton icono="mas" @click="abrir()">Nueva unidad</AppButton>
    </div>

    <div v-if="cargando" class="skeleton" style="height: 220px" />
    <EmptyState v-else-if="!arbol.length" texto="Aún no hay unidades. Crea la primera (por ejemplo, «Dirección General» o «Sucursal Centro»).">
      <template #accion><AppButton icono="mas" @click="abrir()">Crear unidad</AppButton></template>
    </EmptyState>

    <ul v-else class="est__arbol" role="tree" aria-label="Estructura organizacional">
      <li v-for="u in arbol" :key="u.id" role="treeitem" :aria-level="u.nivel + 1" class="est__nodo" :class="{ 'est__nodo--inactivo': !u.activo }" :style="{ '--nivel': u.nivel }">
        <span class="est__rama" aria-hidden="true" />
        <div class="est__info">
          <strong>{{ u.nombre }}</strong>
          <span class="est__meta">
            <code>{{ u.clave }}</code>
            <AppBadge v-if="u.tipo_unidad" tono="signal">{{ tipos[u.tipo_unidad] || u.tipo_unidad }}</AppBadge>
            <AppBadge v-if="!u.activo" tono="neutral">Inactiva</AppBadge>
          </span>
        </div>
        <span class="est__uso" :title="`${u.uso.activos} activos · ${u.uso.ubicaciones} ubicaciones · ${u.uso.usuarios} usuarios`">
          <span><AppIcon name="activos" :size="13" /> {{ u.uso.activos }}</span>
          <span><AppIcon name="usuarios" :size="13" /> {{ u.uso.usuarios }}</span>
        </span>
        <span class="est__acciones">
          <button type="button" class="est__btn" :aria-label="`Editar ${u.nombre}`" @click="abrir(u)"><AppIcon name="editar" :size="15" /></button>
          <button type="button" class="est__btn est__btn--peligro" :aria-label="`Eliminar ${u.nombre}`" @click="eliminar(u)"><AppIcon name="papelera" :size="15" /></button>
        </span>
      </li>
    </ul>

    <AppModal :abierto="formAbierto" :titulo="editando ? `Editar «${editando.nombre}»` : 'Nueva unidad'" @cerrar="formAbierto = false">
      <form id="form-unidad" class="form est__form" @submit.prevent="guardar">
        <AppInput v-model="form.nombre" label="Nombre" requerido maxlength="120" :error="errores.nombre" placeholder="Ej. Dirección de Tecnologías" />
        <AppInput v-model="form.clave" label="Clave" requerido maxlength="20" :error="errores.clave" ayuda="Letras, números, guion y guion bajo." placeholder="Ej. DIR-TI" />
        <AppSelect v-model="form.tipo_unidad" label="Tipo de unidad" :opciones="opcionesTipo" placeholder="Sin especificar" />
        <AppSelect v-model="form.parent_id" label="Depende de" :opciones="opcionesPadre" placeholder="Ninguna (unidad principal)" />
        <AppInput v-model="form.descripcion" label="Descripción" maxlength="255" />
        <label class="form__checkbox"><input v-model="form.activo" type="checkbox" /> Activa (se ofrece al registrar información nueva)</label>
        <p v-if="errores.parent_id" class="est__error" role="alert">{{ errores.parent_id }}</p>
      </form>
      <template #footer>
        <AppButton variante="secundaria" @click="formAbierto = false">Cancelar</AppButton>
        <AppButton type="submit" form="form-unidad" icono="check" :cargando="guardando">Guardar</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="Boolean(enUso)" titulo="La unidad está en uso" @cerrar="enUso = null">
      <template v-if="enUso">
        <p>{{ enUso.mensaje }}</p>
        <ul><li v-for="(n, que) in enUso.detalle" :key="que">{{ n }} {{ que }}</li></ul>
      </template>
      <template #footer>
        <AppButton variante="secundaria" @click="enUso = null">Cerrar</AppButton>
        <AppButton v-if="enUso?.unidad.activo" :cargando="guardando" @click="desactivar(enUso.unidad)">Desactivar unidad</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import organizacionApi from '../../api/organizacion';
import { useToastStore } from '../../stores/toast';
import AppBadge from '../ui/AppBadge.vue';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import AppInput from '../ui/AppInput.vue';
import AppModal from '../ui/AppModal.vue';
import AppSelect from '../ui/AppSelect.vue';
import EmptyState from '../ui/EmptyState.vue';

const props = defineProps({ tipos: { type: Object, default: () => ({}) } });
const toast = useToastStore();
const unidades = ref([]);
const cargando = ref(true);
const formAbierto = ref(false);
const editando = ref(null);
const guardando = ref(false);
const enUso = ref(null);
const form = reactive({ nombre: '', clave: '', tipo_unidad: '', parent_id: '', descripcion: '', activo: true });
const errores = reactive({});

/** Lista plana ordenada como árbol (padre seguido de sus hijos) con su nivel. */
const arbol = computed(() => {
    const hijos = new Map();
    for (const u of unidades.value) {
        const clave = u.parent_id ?? 0;
        if (!hijos.has(clave)) hijos.set(clave, []);
        hijos.get(clave).push(u);
    }
    const ids = new Set(unidades.value.map((u) => u.id));
    const resultado = [];
    const visitar = (padre, nivel) => {
        for (const u of hijos.get(padre) ?? []) {
            resultado.push({ ...u, nivel });
            if (nivel < 8) visitar(u.id, nivel + 1);
        }
    };
    visitar(0, 0);
    // Huérfanos (padre fuera de la lista): se muestran en la raíz.
    for (const u of unidades.value) if (u.parent_id && !ids.has(u.parent_id)) resultado.push({ ...u, nivel: 0 });
    return resultado;
});
const opcionesTipo = computed(() => Object.entries(props.tipos).map(([value, label]) => ({ value, label })));
const opcionesPadre = computed(() => arbol.value
    .filter((u) => !editando.value || u.id !== editando.value.id)
    .map((u) => ({ value: u.id, label: `${'— '.repeat(u.nivel)}${u.nombre}` })));

async function cargar() {
    try {
        unidades.value = (await organizacionApi.unidades()).data.data;
    } catch (e) {
        toast.error(e.message);
    } finally {
        cargando.value = false;
    }
}

function abrir(unidad = null) {
    editando.value = unidad;
    Object.keys(errores).forEach((k) => delete errores[k]);
    Object.assign(form, unidad
        ? { nombre: unidad.nombre, clave: unidad.clave, tipo_unidad: unidad.tipo_unidad ?? '', parent_id: unidad.parent_id ?? '', descripcion: unidad.descripcion ?? '', activo: unidad.activo }
        : { nombre: '', clave: '', tipo_unidad: '', parent_id: '', descripcion: '', activo: true });
    formAbierto.value = true;
}

async function guardar() {
    guardando.value = true;
    Object.keys(errores).forEach((k) => delete errores[k]);
    const datos = { ...form, tipo_unidad: form.tipo_unidad || null, parent_id: form.parent_id ? Number(form.parent_id) : null, descripcion: form.descripcion || null };
    try {
        if (editando.value) await organizacionApi.actualizarUnidad(editando.value.id, datos);
        else await organizacionApi.crearUnidad(datos);
        toast.exito('Unidad guardada.');
        formAbierto.value = false;
        await cargar();
    } catch (e) {
        Object.entries(e.details ?? {}).forEach(([campo, mensajes]) => { errores[campo] = Array.isArray(mensajes) ? mensajes[0] : mensajes; });
        if (!Object.keys(errores).length) toast.error(e.message);
    } finally {
        guardando.value = false;
    }
}

async function eliminar(unidad) {
    if (!window.confirm(`¿Eliminar la unidad «${unidad.nombre}»?`)) return;
    try {
        await organizacionApi.eliminarUnidad(unidad.id);
        toast.exito('Unidad eliminada.');
        await cargar();
    } catch (e) {
        if (e.code === 'UNIDAD_EN_USO') enUso.value = { unidad, mensaje: e.message, detalle: e.details };
        else toast.error(e.message);
    }
}

async function desactivar(unidad) {
    guardando.value = true;
    try {
        await organizacionApi.actualizarUnidad(unidad.id, { activo: false });
        toast.exito('Unidad desactivada. Sus registros se conservan.');
        enUso.value = null;
        await cargar();
    } catch (e) {
        toast.error(e.message);
    } finally {
        guardando.value = false;
    }
}

onMounted(cargar);
</script>

<style scoped>
.est { display: flex; flex-direction: column; gap: var(--space-4); }
.est__cabecera { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--space-4); flex-wrap: wrap; }
.est__cabecera p { margin: 0; color: var(--text-muted); max-width: 640px; font-size: var(--text-sm); }
.est__arbol { list-style: none; margin: 0; padding: 0; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; }
.est__nodo { display: grid; grid-template-columns: auto 1fr auto auto; align-items: center; gap: var(--space-3); padding: var(--space-3) var(--space-4); padding-left: calc(var(--space-4) + var(--nivel) * 22px); border-top: 1px solid var(--border); }
.est__nodo:first-child { border-top: 0; }
.est__nodo:hover { background: var(--surface-hover); }
.est__nodo--inactivo { opacity: 0.6; }
.est__rama { width: 10px; height: 10px; border-left: 2px solid var(--border-strong); border-bottom: 2px solid var(--border-strong); border-radius: 0 0 0 4px; }
.est__info { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.est__info strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.est__meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: var(--text-xs); }
.est__uso { display: inline-flex; gap: var(--space-3); color: var(--text-muted); font-size: var(--text-sm); }
.est__uso span { display: inline-flex; align-items: center; gap: 3px; }
.est__acciones { display: inline-flex; gap: 2px; }
.est__btn { width: 36px; height: 36px; display: grid; place-items: center; border: 0; border-radius: var(--radius-sm); background: transparent; color: var(--text-muted); cursor: pointer; }
.est__btn:hover { background: var(--c-primary-soft); color: var(--c-primary); }
.est__btn--peligro:hover { background: var(--c-risk-soft); color: var(--c-risk); }
.est__btn:focus-visible { outline: none; box-shadow: var(--focus-ring); }
.est__form { display: flex; flex-direction: column; gap: var(--space-3); }
.est__error { color: var(--c-risk); margin: 0; font-size: var(--text-sm); }
@media (max-width: 600px) {
    .est__nodo { grid-template-columns: auto 1fr auto; padding-left: calc(var(--space-3) + var(--nivel) * 14px); }
    .est__uso { display: none; }
}
</style>
