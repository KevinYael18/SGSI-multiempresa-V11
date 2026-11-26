<template>
  <AppCard titulo="Notificaciones en este dispositivo" :subtitulo="`Avisos aunque ${organizacion.nombreCorto} esté cerrado`" icono="campana" class="aparecer push">
    <p v-if="cargando" class="push__estado">Comprobando…</p>

    <template v-else>
      <p class="push__estado" :class="`push__estado--${aviso.tono}`" role="status">
        <AppIcon :name="aviso.icono" :size="16" />
        <span>{{ aviso.texto }}</span>
      </p>

      <div class="push__acciones">
        <template v-if="estado.activo">
          <AppButton variante="secundaria" icono="campana" :cargando="probando" @click="probar">Enviar prueba</AppButton>
          <AppButton variante="peligro" :cargando="trabajando" @click="desactivar">Desactivar</AppButton>
        </template>
        <AppButton v-else-if="puedeActivar" icono="campana" :cargando="trabajando" @click="activar">Activar en este dispositivo</AppButton>
      </div>
    </template>
  </AppCard>
</template>

<script setup>
import { useOrganizacionStore } from '../../stores/organizacion';
const organizacion = useOrganizacionStore();
import { computed, onMounted, ref } from 'vue';
import { activarPush, desactivarPush, estadoPush } from '../../pwa/push';
import { esIOS, esStandalone } from '../../pwa/entorno';
import pushApi from '../../api/push';
import { useToastStore } from '../../stores/toast';
import AppCard from '../ui/AppCard.vue';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';

const toast = useToastStore();
const MENSAJE_SIN_SW = 'El navegador no pudo instalar el servicio de avisos. Suele pasar cuando el certificado HTTPS del servidor no es de confianza: confía en el certificado (o usa un dominio con certificado válido) y recarga la página.';
const ESTADO_INICIAL = { soportado: false, permiso: 'default', activo: false, sinServiceWorker: false };
const estado = ref(ESTADO_INICIAL);
const cargando = ref(true);
const trabajando = ref(false);
const probando = ref(false);
const sinConfigurar = ref(false);

// iPhone/iPad: Safari solo permite push en la app instalada en la pantalla de inicio.
const requiereInstalarEnIOS = computed(() => esIOS() && !esStandalone());

const aviso = computed(() => {
    if (requiereInstalarEnIOS.value) {
        return { tono: 'info', icono: 'info', texto: 'En iPhone/iPad primero instala la app: Compartir → «Agregar a pantalla de inicio», ábrela desde ahí y vuelve a esta pantalla.' };
    }
    if (!estado.value.soportado) {
        return { tono: 'info', icono: 'info', texto: 'Este navegador no admite notificaciones push. Usa Chrome, Edge, Firefox o Safari actualizados.' };
    }
    if (estado.value.sinServiceWorker) {
        return { tono: 'alerta', icono: 'alerta', texto: MENSAJE_SIN_SW };
    }
    if (sinConfigurar.value) {
        return { tono: 'info', icono: 'info', texto: 'El administrador aún no configuró las notificaciones push en el servidor.' };
    }
    if (estado.value.permiso === 'denied') {
        return { tono: 'alerta', icono: 'alerta', texto: 'Bloqueaste las notificaciones para este sitio. Actívalas en los ajustes del navegador (icono del candado junto a la dirección) y recarga.' };
    }
    if (estado.value.activo) {
        return { tono: 'ok', icono: 'check', texto: 'Activas: recibirás aquí los incidentes y riesgos críticos aunque la app esté cerrada.' };
    }
    return { tono: 'off', icono: 'campana', texto: 'Desactivadas en este dispositivo. Solo verás los avisos dentro del sistema.' };
});

const puedeActivar = computed(() =>
    estado.value.soportado && !estado.value.sinServiceWorker && !requiereInstalarEnIOS.value && !sinConfigurar.value && estado.value.permiso !== 'denied'
);

async function actualizarEstado() {
    try {
        estado.value = await estadoPush();
    } catch {
        estado.value = ESTADO_INICIAL;
    } finally {
        cargando.value = false;
    }
}

const MENSAJES_ACTIVACION = {
    denegado: 'No se activaron: el navegador no dio permiso para mostrar notificaciones.',
    no_soportado: 'Este navegador no admite notificaciones push.',
    sin_service_worker: MENSAJE_SIN_SW,
};

async function activar() {
    trabajando.value = true;
    try {
        const resultado = await activarPush();
        if (resultado === 'activado') {
            toast.exito('Notificaciones activadas en este dispositivo.');
        } else if (resultado === 'no_configurado') {
            sinConfigurar.value = true;
        } else {
            toast.error(MENSAJES_ACTIVACION[resultado]);
        }
    } catch (e) {
        toast.error(e?.message || 'No se pudieron activar las notificaciones.');
    } finally {
        trabajando.value = false;
        await actualizarEstado();
    }
}

async function desactivar() {
    trabajando.value = true;
    await desactivarPush();
    trabajando.value = false;
    toast.exito('Notificaciones desactivadas en este dispositivo.');
    await actualizarEstado();
}

async function probar() {
    probando.value = true;
    try {
        const { data } = await pushApi.probar();
        const total = data?.data?.dispositivos ?? 0;
        if (total > 0) {
            toast.exito(total === 1 ? 'Aviso de prueba enviado.' : `Aviso de prueba enviado a ${total} dispositivos.`);
        } else {
            toast.error('No se pudo entregar el aviso de prueba. Desactiva y vuelve a activar las notificaciones.');
        }
    } catch (e) {
        toast.error(e?.message || 'No se pudo enviar el aviso de prueba.');
    } finally {
        probando.value = false;
    }
}

onMounted(actualizarEstado);
</script>

<style scoped>
.push__estado { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 var(--space-4); font-size: var(--text-sm); line-height: 1.5; }
.push__estado--ok { color: var(--c-success); }
.push__estado--alerta { color: var(--c-risk); }
.push__estado--off, .push__estado--info { color: var(--text-muted); }
.push__acciones { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: flex-end; }
</style>
