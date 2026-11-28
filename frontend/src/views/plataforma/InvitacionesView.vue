<template>
  <div class="vista">
    <header class="vista__cabecera">
      <div>
        <h1>Invitaciones</h1>
        <p>Invitaciones del <strong>primer administrador</strong> de cada organización, enviadas desde la plataforma. Los administradores invitan después a su propio personal desde su organización.</p>
      </div>
    </header>

    <div class="vista__herramientas">
      <div class="chips" role="group" aria-label="Filtrar por estado">
        <button v-for="f in FILTROS" :key="f.valor" type="button" class="chip" :class="{ 'chip--activo': estado === f.valor }" @click="estado = f.valor">{{ f.texto }}</button>
      </div>
      <select v-model="organizacion" class="selector" aria-label="Organización">
        <option value="">Todas las organizaciones</option>
        <option v-for="o in organizaciones" :key="o.uuid" :value="o.uuid">{{ o.nombre }}</option>
      </select>
    </div>

    <p v-if="error" class="vista__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <div class="tabla-envoltura" :aria-busy="cargando">
      <table class="tabla">
        <thead><tr><th>Organización</th><th>Correo invitado</th><th>Estado</th><th>Enviada</th><th>Vence / aceptada</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
          <tr v-for="i in lista" :key="i.uuid">
            <td data-etq="Organización"><strong>{{ i.organizacion?.nombre }}</strong><small v-if="i.organizacion?.estado !== 'activa'">{{ etiquetaEstado(i.organizacion?.estado) }}</small></td>
            <td data-etq="Correo" class="tabla__correo">{{ i.email }}</td>
            <td data-etq="Estado"><AppBadge :tono="ESTADOS_INVITACION[i.estado]?.[1]">{{ ESTADOS_INVITACION[i.estado]?.[0] ?? i.estado }}</AppBadge></td>
            <td data-etq="Enviada">{{ fecha(i.enviada_en) }}<small v-if="i.enviada_por">por {{ i.enviada_por }}</small></td>
            <td data-etq="Vence / aceptada">{{ i.estado === 'aceptada' ? fecha(i.aceptada_en) : i.estado === 'cancelada' ? fecha(i.cancelada_en) : fecha(i.expira_en) }}</td>
            <td class="tabla__acciones">
              <template v-if="auth.puedePlataforma('invitaciones.gestionar')">
                <AppButton v-if="['pendiente', 'vencida', 'cancelada'].includes(i.estado)" tamano="sm" variante="secundaria" :cargando="ocupado === i.uuid" @click="reenviar(i)">Reenviar</AppButton>
                <AppButton v-if="i.estado === 'pendiente'" tamano="sm" variante="fantasma" :disabled="ocupado === i.uuid" @click="confirmando = i">Cancelar</AppButton>
              </template>
            </td>
          </tr>
          <tr v-if="!cargando && !lista.length"><td colspan="6" class="vacio">No hay invitaciones con este filtro.</td></tr>
        </tbody>
      </table>
    </div>
    <Paginacion :meta="meta" @cambiar="ir" />

    <AppModal :abierto="Boolean(confirmando)" titulo="Cancelar invitación" @cerrar="confirmando = null">
      <p class="nota">El enlace enviado a <strong>{{ confirmando?.email }}</strong> dejará de funcionar. Podrás enviar una nueva cuando quieras.</p>
      <template #footer>
        <AppButton variante="fantasma" @click="confirmando = null">Volver</AppButton>
        <AppButton variante="peligro" :cargando="ocupado === confirmando?.uuid" @click="cancelar(confirmando)">Cancelar invitación</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import plataformaApi from '../../api/plataforma';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppModal from '../../components/ui/AppModal.vue';
import Paginacion from '../../components/plataforma/PaginacionPlataforma.vue';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import { ESTADOS_INVITACION, etiquetaEstado, fecha, mensajeDe } from '../../composables/usePlataforma';

/** Centro de Control · Invitaciones de incorporación (las del primer administrador). */
const FILTROS = [{ valor: '', texto: 'Todas' }, ...Object.entries(ESTADOS_INVITACION).map(([valor, [texto]]) => ({ valor, texto }))];
const auth = useAuthStore();
const toast = useToastStore();
const lista = ref([]);
const meta = ref(null);
const organizaciones = ref([]);
const estado = ref('');
const organizacion = ref('');
const pagina = ref(1);
const cargando = ref(false);
const error = ref('');
const ocupado = ref(null);
const confirmando = ref(null);

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await plataformaApi.invitaciones({ page: pagina.value, estado: estado.value || undefined, organizacion: organizacion.value || undefined });
        lista.value = data.data;
        meta.value = data.meta;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}
const ir = (p) => { pagina.value = p; cargar(); };
watch([estado, organizacion], () => ir(1));

async function reenviar(i) {
    ocupado.value = i.uuid;
    try {
        await plataformaApi.reenviarInvitacion(i.uuid);
        toast.exito(`Se envió un enlace nuevo a ${i.email}; el anterior dejó de funcionar.`);
        await cargar();
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}
async function cancelar(i) {
    ocupado.value = i.uuid;
    try {
        await plataformaApi.cancelarInvitacion(i.uuid);
        toast.exito('Invitación cancelada.');
        confirmando.value = null;
        await cargar();
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}

onMounted(async () => {
    cargar();
    try { organizaciones.value = (await plataformaApi.organizaciones()).data.data; } catch { /* el filtro es opcional */ }
});
</script>

<style scoped src="./centroControl.css"></style>
