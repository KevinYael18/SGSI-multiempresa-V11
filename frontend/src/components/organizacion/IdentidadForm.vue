<template>
  <form class="form ident" @submit.prevent="guardar">
    <fieldset>
      <legend>Organización</legend>
      <div class="ident__grid">
        <AppInput v-model="form.nombre" label="Nombre de la organización" requerido :error="errores.nombre" placeholder="Ej. Universidad Politécnica de Texcoco" />
        <AppInput v-model="form.nombre_comercial" label="Nombre comercial" :error="errores.nombre_comercial" ayuda="Opcional." />
        <AppSelect v-model="form.tipo" label="Tipo de organización" requerido :opciones="opcionesTipo" />
        <AppInput v-model="form.sector" label="Sector" :error="errores.sector" placeholder="Ej. Educación superior, Comercio, Salud" ayuda="Opcional." />
      </div>
      <label class="form__campo ident__area">
        <span>Descripción <small>(opcional)</small></span>
        <textarea v-model="form.descripcion" rows="3" maxlength="2000" />
      </label>
    </fieldset>

    <fieldset>
      <legend>Plataforma</legend>
      <div class="ident__grid">
        <AppInput v-model="form.nombre_corto" label="Nombre corto" requerido :error="errores.nombre_corto" ayuda="Título del navegador, menú, pie de los PDF y asunto de los correos." placeholder="Ej. SGSI Valle" />
        <AppInput v-model="form.nombre_sistema" label="Nombre del sistema" requerido :error="errores.nombre_sistema" />
      </div>
    </fieldset>

    <fieldset v-if="!compacto">
      <legend>Contacto <small>(todo opcional)</small></legend>
      <div class="ident__grid">
        <AppInput v-model="form.correo" type="email" label="Correo institucional" :error="errores.correo" icono="correo" />
        <AppInput v-model="form.telefono" label="Teléfono" :error="errores.telefono" />
        <AppInput v-model="form.sitio_web" label="Sitio web" :error="errores.sitio_web" placeholder="https://…" ayuda="Debe empezar con https://" />
        <AppInput v-model="form.direccion" label="Dirección" :error="errores.direccion" />
      </div>
    </fieldset>

    <fieldset v-if="!compacto">
      <legend>Responsables</legend>
      <div class="ident__grid">
        <AppSelect v-model="form.responsable_seguridad_id" label="Responsable de seguridad de la información" :opciones="opcionesUsuarios" placeholder="Sin asignar" />
        <AppSelect v-model="form.responsable_sgsi_id" label="Responsable del SGSI" :opciones="opcionesUsuarios" placeholder="Sin asignar" />
      </div>
    </fieldset>

    <div class="ident__pie">
      <slot name="acciones" :guardando="guardando">
        <AppButton type="submit" icono="check" :cargando="guardando">Guardar identidad</AppButton>
      </slot>
    </div>
  </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import organizacionApi from '../../api/organizacion';
import catalogosApi from '../../api/catalogos';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';
import AppButton from '../ui/AppButton.vue';
import AppInput from '../ui/AppInput.vue';
import AppSelect from '../ui/AppSelect.vue';

const props = defineProps({
    datos: { type: Object, required: true },
    tipos: { type: Object, default: () => ({}) },
    compacto: { type: Boolean, default: false },   // asistente inicial: solo lo esencial
});
const emit = defineEmits(['guardado']);
const organizacion = useOrganizacionStore();
const toast = useToastStore();
const CAMPOS = ['nombre', 'nombre_comercial', 'nombre_sistema', 'nombre_corto', 'descripcion', 'tipo', 'sector', 'correo', 'telefono', 'direccion', 'sitio_web', 'responsable_seguridad_id', 'responsable_sgsi_id'];
const form = reactive(Object.fromEntries(CAMPOS.map((c) => [c, props.datos[c] ?? ''])));
const errores = reactive({});
const guardando = ref(false);
const usuarios = ref([]);

const opcionesTipo = computed(() => Object.entries(props.tipos).map(([value, label]) => ({ value, label })));
const opcionesUsuarios = computed(() => usuarios.value.map((u) => ({ value: u.id, label: u.nombre })));

async function guardar() {
    guardando.value = true;
    Object.keys(errores).forEach((k) => delete errores[k]);
    const campos = props.compacto ? ['nombre', 'nombre_comercial', 'nombre_sistema', 'nombre_corto', 'descripcion', 'tipo', 'sector'] : CAMPOS;
    // Vacío = sin dato (null), así no se guardan cadenas vacías como información.
    const datos = Object.fromEntries(campos.map((c) => [c, form[c] === '' ? null : form[c]]));
    try {
        const { data } = await organizacionApi.actualizar(datos);
        await organizacion.cargarPublica();   // nombre corto en título, menú y login
        toast.exito(data.mensaje);
        emit('guardado', data.data);
        return true;
    } catch (e) {
        Object.entries(e.details ?? {}).forEach(([campo, m]) => { errores[campo] = Array.isArray(m) ? m[0] : m; });
        toast.error(Object.keys(errores).length ? 'Revisa los campos marcados.' : e.message);
        return false;
    } finally {
        guardando.value = false;
    }
}

defineExpose({ guardar });
onMounted(async () => {
    if (props.compacto) return;
    try {
        usuarios.value = (await catalogosApi.usuarios()).data.data;
    } catch {
        // Sin catálogo de usuarios se pueden guardar los demás datos.
    }
});
</script>

<style scoped>
.ident { display: flex; flex-direction: column; gap: var(--space-5); }
fieldset { border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-4) var(--space-5) var(--space-5); margin: 0; background: var(--surface); }
legend { padding: 0 var(--space-2); font-weight: 700; font-family: var(--font-display); }
legend small { font-weight: 400; color: var(--text-muted); font-family: var(--font-body); }
.ident__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-4); }
.ident__area { margin-top: var(--space-4); display: flex; flex-direction: column; gap: 6px; }
.ident__area textarea { font: inherit; padding: 10px 12px; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--surface); color: var(--text); resize: vertical; }
.ident__area textarea:focus { outline: none; border-color: var(--c-primary); box-shadow: var(--focus-ring); }
.ident__pie { display: flex; justify-content: flex-end; gap: var(--space-2); flex-wrap: wrap; }
</style>
