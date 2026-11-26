<template>
  <form class="form prefs" @submit.prevent="guardar">
    <fieldset>
      <legend>Fechas en documentos</legend>
      <div class="prefs__grid">
        <AppSelect v-model="form.zona_horaria" label="Zona horaria" :opciones="opcionesZona" ayuda="Fecha y hora de generación en PDF y Excel." />
        <AppSelect v-model="form.formato_fecha" label="Formato de fecha" :opciones="opcionesFormato" />
      </div>
    </fieldset>
    <fieldset>
      <legend>Reportes PDF y Excel</legend>
      <label class="form__checkbox"><input v-model="form.preferencias.reportes_marca_agua" type="checkbox" /> Marca de agua con el logotipo en los PDF</label>
      <label class="form__checkbox"><input v-model="form.preferencias.reportes_mostrar_contacto" type="checkbox" /> Mostrar los datos de contacto en el pie de los PDF</label>
      <AppInput v-model="form.preferencias.reportes_pie" label="Aviso del pie de los PDF" maxlength="240" ayuda="Vacío = «Información de uso interno de [organización]…»." />
    </fieldset>
    <fieldset>
      <legend>Correos</legend>
      <AppInput v-model="form.preferencias.correo_pie" label="Texto del pie de las notificaciones" maxlength="240" ayuda="Vacío = aviso automático estándar." />
    </fieldset>
    <div class="prefs__pie"><AppButton type="submit" icono="check" :cargando="guardando">Guardar preferencias</AppButton></div>
  </form>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import organizacionApi from '../../api/organizacion';
import { useToastStore } from '../../stores/toast';
import AppButton from '../ui/AppButton.vue';
import AppInput from '../ui/AppInput.vue';
import AppSelect from '../ui/AppSelect.vue';

const props = defineProps({ datos: { type: Object, required: true }, opciones: { type: Object, required: true } });
const emit = defineEmits(['guardado']);
const toast = useToastStore();
const guardando = ref(false);
const form = reactive({
    zona_horaria: props.datos.zona_horaria,
    formato_fecha: props.datos.formato_fecha,
    preferencias: { reportes_pie: '', correo_pie: '', ...props.datos.preferencias },
});
const opcionesZona = computed(() => props.opciones.zonas_horarias.map((z) => ({ value: z, label: z.replace('_', ' ') })));
const opcionesFormato = computed(() => Object.entries(props.opciones.formatos_fecha).map(([value, ejemplo]) => ({ value, label: ejemplo })));

async function guardar() {
    guardando.value = true;
    try {
        const p = form.preferencias;
        const { data } = await organizacionApi.actualizar({
            zona_horaria: form.zona_horaria,
            formato_fecha: form.formato_fecha,
            preferencias: { ...p, reportes_pie: p.reportes_pie || null, correo_pie: p.correo_pie || null },
        });
        toast.exito('Preferencias guardadas.');
        emit('guardado', data.data);
    } catch (e) {
        toast.error(e.message);
    } finally {
        guardando.value = false;
    }
}
</script>

<style scoped>
.prefs { display: flex; flex-direction: column; gap: var(--space-5); }
fieldset { border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-4) var(--space-5) var(--space-5); margin: 0; background: var(--surface); display: flex; flex-direction: column; gap: var(--space-3); }
legend { padding: 0 var(--space-2); font-weight: 700; font-family: var(--font-display); }
.prefs__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-4); }
.prefs__pie { display: flex; justify-content: flex-end; }
</style>
