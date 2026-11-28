<template>
  <div class="vista">
    <header class="vista__cabecera">
      <div>
        <h1>Solicitudes de soporte</h1>
        <p>Acceso de <strong>solo lectura</strong>, por módulos, máximo 2 horas y siempre con la aprobación de un administrador de la organización. Una aprobación no usada caduca en 24 horas. Todo queda en la bitácora.</p>
      </div>
      <AppButton icono="mas" @click="abrirSolicitud">Solicitar acceso</AppButton>
    </header>

    <div class="vista__herramientas">
      <div class="chips" role="group" aria-label="Alcance">
        <button type="button" class="chip" :class="{ 'chip--activo': alcance === '' }" @click="alcance = ''">Mis solicitudes</button>
        <button type="button" class="chip" :class="{ 'chip--activo': alcance === 'equipo' }" @click="alcance = 'equipo'">Todo el equipo</button>
      </div>
      <div class="chips" role="group" aria-label="Estado">
        <button v-for="f in FILTROS" :key="f.valor" type="button" class="chip" :class="{ 'chip--activo': estado === f.valor }" @click="estado = f.valor">{{ f.texto }}</button>
      </div>
    </div>

    <p v-if="error" class="vista__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <div class="tabla-envoltura" :aria-busy="cargando">
      <table class="tabla">
        <thead><tr><th>Organización</th><th>Estado</th><th>Módulos</th><th>Solicitada</th><th>Aprobada</th><th>Expira</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <tr v-for="a in filtradas" :key="a.uuid">
            <td data-etq="Organización"><strong>{{ a.organizacion_nombre }}</strong><small v-if="alcance === 'equipo'">{{ a.operador }}</small></td>
            <td data-etq="Estado"><AppBadge :tono="ESTADOS_SOPORTE[a.estado]?.[1]">{{ ESTADOS_SOPORTE[a.estado]?.[0] ?? a.estado }}</AppBadge></td>
            <td data-etq="Módulos">{{ (a.modulos || []).map((m) => MODULOS[m] ?? m).join(', ') }}<small v-if="a.incluye_descargas">con descargas</small></td>
            <td data-etq="Solicitada">{{ fecha(a.solicitado_en) }}</td>
            <td data-etq="Aprobada">{{ a.aprobado_en ? fecha(a.aprobado_en) : '—' }}<small v-if="a.aprobado_por">por {{ a.aprobado_por }}</small></td>
            <td data-etq="Expira">{{ a.expira_en ? fecha(a.expira_en) : '—' }}</td>
            <td class="tabla__acciones">
              <template v-if="a.propio">
                <AppButton v-if="a.estado === 'aprobado'" tamano="sm" :cargando="ocupado === a.uuid" @click="iniciar(a)">Iniciar</AppButton>
                <AppButton v-if="a.estado === 'activo'" tamano="sm" @click="irAlAcceso">Continuar</AppButton>
                <AppButton v-if="['solicitado', 'aprobado', 'activo'].includes(a.estado)" tamano="sm" variante="fantasma" :cargando="ocupado === a.uuid" @click="finalizar(a)">Finalizar</AppButton>
              </template>
            </td>
          </tr>
          <tr v-if="!cargando && !filtradas.length"><td colspan="7" class="vacio">Sin solicitudes con este filtro.</td></tr>
        </tbody>
      </table>
    </div>

    <AppModal :abierto="solicitud.abierto" titulo="Solicitar acceso de soporte" @cerrar="solicitud.abierto = false">
      <form class="formulario" @submit.prevent="solicitar">
        <label class="campo">Organización
          <select v-model="solicitud.organizacion" class="selector" required>
            <option value="" disabled>Elige una organización activa</option>
            <option v-for="o in organizaciones.filter((x) => x.estado === 'activa' && !x.principal)" :key="o.uuid" :value="o.uuid">{{ o.nombre }}</option>
          </select>
        </label>
        <fieldset class="modulos">
          <legend>Módulos (solo lectura)</legend>
          <label v-for="(etq, clave) in MODULOS" :key="clave"><input v-model="solicitud.modulos" type="checkbox" :value="clave" /> {{ etq }}</label>
        </fieldset>
        <label class="check"><input v-model="solicitud.incluye_descargas" type="checkbox" /> Incluir descargas y exportaciones</label>
        <AppInput v-model="solicitud.motivo" label="Motivo" requerido :ayuda="faltan > 0 ? `Al menos 20 caracteres (faltan ${faltan}); lo verá la organización.` : 'Lo verá la organización.'" :error="solicitud.error" />
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="solicitud.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="solicitud.enviando" :disabled="faltan > 0 || !solicitud.organizacion || !solicitud.modulos.length" @click="solicitar">Enviar solicitud</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import plataformaApi from '../../api/plataforma';
import soporteApi from '../../api/soporte';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppModal from '../../components/ui/AppModal.vue';
import { useToastStore } from '../../stores/toast';
import { ESTADOS_SOPORTE, errorDe, fecha, mensajeDe } from '../../composables/usePlataforma';

/** Centro de Control · Solicitudes de soporte (mecanismo F9b sin cambios: la organización aprueba). */
const MODULOS = { activos: 'Activos', inventario: 'Inventario', riesgos: 'Riesgos', incidentes: 'Incidentes', auditorias: 'Auditorías', documentos: 'Documentos', cumplimiento: 'Cumplimiento' };
const FILTROS = [{ valor: '', texto: 'Todas' }, { valor: 'vigentes', texto: 'Vigentes' }, { valor: 'solicitado', texto: 'Por aprobar' }, { valor: 'activo', texto: 'En curso' }, { valor: 'cerradas', texto: 'Cerradas' }];
const toast = useToastStore();
const accesos = ref([]);
const organizaciones = ref([]);
const alcance = ref('');
const estado = ref('');
const cargando = ref(false);
const error = ref('');
const ocupado = ref(null);
const solicitud = reactive({ abierto: false, organizacion: '', modulos: [], incluye_descargas: false, motivo: '', error: '', enviando: false });
const faltan = computed(() => Math.max(0, 20 - (solicitud.motivo || '').trim().length));
const filtradas = computed(() => accesos.value.filter((a) => {
    if (estado.value === 'vigentes') return ['solicitado', 'aprobado', 'activo'].includes(a.estado);
    if (estado.value === 'cerradas') return !['solicitado', 'aprobado', 'activo'].includes(a.estado);
    return !estado.value || a.estado === estado.value;
}));

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        accesos.value = (await soporteApi.misAccesos(alcance.value || undefined)).data.data;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}
watch(alcance, cargar);

function abrirSolicitud() {
    Object.assign(solicitud, { abierto: true, organizacion: '', modulos: [], incluye_descargas: false, motivo: '', error: '' });
}
async function solicitar() {
    solicitud.enviando = true;
    solicitud.error = '';
    try {
        await soporteApi.solicitar({ organizacion: solicitud.organizacion, modulos: solicitud.modulos, incluye_descargas: solicitud.incluye_descargas, motivo: solicitud.motivo });
        solicitud.abierto = false;
        toast.exito('Solicitud enviada a los administradores de la organización.');
        await cargar();
    } catch (e) {
        solicitud.error = errorDe(e, 'motivo') || errorDe(e, 'modulos') || errorDe(e, 'organizacion') || mensajeDe(e);
    } finally {
        solicitud.enviando = false;
    }
}
// Al iniciar, la sesión cambia al contexto de soporte: se recarga la app completa.
const irAlAcceso = () => window.location.assign('/');
async function iniciar(a) {
    ocupado.value = a.uuid;
    try {
        await soporteApi.iniciar(a.uuid);
        irAlAcceso();
    } catch (e) {
        toast.error(mensajeDe(e));
        ocupado.value = null;
        await cargar();
    }
}
async function finalizar(a) {
    ocupado.value = a.uuid;
    try {
        await soporteApi.finalizar(a.uuid);
        await cargar();
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}
onMounted(async () => {
    cargar();
    try { organizaciones.value = (await plataformaApi.organizaciones()).data.data; } catch { /* sin lista, no se puede solicitar */ }
});
</script>

<style scoped src="./centroControl.css"></style>
<style scoped>
.campo { display: grid; gap: 6px; font-weight: 600; font-size: 14px; }
.modulos { border: 1px solid var(--border); border-radius: 12px; padding: 10px 12px; display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 0; }
.modulos legend { font-weight: 600; font-size: 14px; padding: 0 4px; }
.modulos label, .check { display: inline-flex; gap: 6px; align-items: center; font-size: 14px; }
</style>
