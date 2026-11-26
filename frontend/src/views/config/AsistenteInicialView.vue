<template>
  <div class="asis">
    <header class="asis__barra">
      <div class="asis__marca">
        <img v-if="organizacion.logo('compacto')" :src="organizacion.logo('compacto')" alt="" />
        <span>{{ organizacion.nombreCorto }}</span>
      </div>
      <span class="asis__contador">Paso {{ paso }} de {{ PASOS.length }}</span>
    </header>
    <div class="asis__progreso" role="progressbar" :aria-valuenow="paso" aria-valuemin="1" :aria-valuemax="PASOS.length" :aria-label="`Paso ${paso} de ${PASOS.length}`">
      <span :style="{ width: `${(paso / PASOS.length) * 100}%` }" />
    </div>

    <div class="asis__contenido">
      <ol class="asis__pasos" aria-label="Pasos del asistente">
        <li v-for="(p, i) in PASOS" :key="p.titulo" :aria-current="paso === i + 1 ? 'step' : undefined"
            :class="{ 'asis__paso--hecho': i + 1 < paso, 'asis__paso--actual': paso === i + 1 }">
          <span class="asis__num"><AppIcon v-if="i + 1 < paso" name="check" :size="13" /><template v-else>{{ i + 1 }}</template></span>
          <span class="asis__etiqueta">{{ p.titulo }}</span>
        </li>
      </ol>

      <main class="asis__panel">
        <Transition name="asis-paso" mode="out-in">
          <section :key="paso" class="asis__seccion">
            <h1>{{ PASOS[paso - 1].titulo }}</h1>
            <p class="asis__ayuda">{{ PASOS[paso - 1].ayuda }}</p>

            <div v-if="!datos" class="skeleton" style="height: 240px" />

            <template v-else-if="paso === 1">
              <ul class="asis__beneficios">
                <li><AppIcon name="escudo" :size="20" /><span><strong>Tu identidad</strong> en la interfaz, los PDF, los Excel y los correos.</span></li>
                <li><AppIcon name="capas" :size="20" /><span><strong>Tu estructura</strong>: direcciones, áreas, sucursales o la que uses.</span></li>
                <li><AppIcon name="dashboard" :size="20" /><span><strong>Solo los módulos que necesitas</strong>, sin perder datos al cambiar de opinión.</span></li>
                <li><AppIcon name="candado" :size="20" /><span><strong>La seguridad no se negocia</strong>: el asistente no permite debilitar las protecciones.</span></li>
              </ul>
              <p class="asis__nota">Todo se puede cambiar después en Administración → Organización.</p>
            </template>

            <IdentidadForm v-else-if="paso === 2" ref="identidad" :datos="datos" :tipos="opciones.tipos" compacto @guardado="datos = $event">
              <template #acciones><span /></template>
            </IdentidadForm>

            <MarcaEditor v-else-if="paso === 3" />
            <EstructuraEditor v-else-if="paso === 4" :tipos="opciones.tipos_unidad" />
            <ModulosEditor v-else-if="paso === 5" />

            <div v-else-if="paso === 6" class="asis__seguridad">
              <ul class="asis__fijas">
                <li><AppIcon name="candado" :size="16" /> Conexión solo por HTTPS y cookies de sesión seguras</li>
                <li><AppIcon name="candado" :size="16" /> Bloqueo de la cuenta tras 5 intentos fallidos</li>
                <li><AppIcon name="candado" :size="16" /> Verificación en dos pasos disponible para cada usuario</li>
                <li><AppIcon name="candado" :size="16" /> Bitácora de auditoría de todas las acciones administrativas</li>
              </ul>
              <form class="form asis__parametros" @submit.prevent>
                <AppInput v-model="seguridad.dias_bloqueo_login_fallido" type="number" min="15" max="1440" label="Minutos de bloqueo tras 5 intentos fallidos" :error="erroresSeguridad.dias_bloqueo_login_fallido" ayuda="Mínimo 15: se puede endurecer, no debilitar." />
                <AppInput v-model="seguridad.dias_alerta_documentos_por_vencer" type="number" min="1" max="365" label="Días de aviso antes de que venza un documento" :error="erroresSeguridad.dias_alerta_documentos_por_vencer" />
              </form>
            </div>

            <dl v-else-if="paso === 7" class="asis__resumen">
              <div><dt>Organización</dt><dd>{{ datos.nombre }} <small>({{ opciones.tipos?.[datos.tipo] }})</small> <button type="button" @click="paso = 2">Editar</button></dd></div>
              <div><dt>Nombre corto</dt><dd>{{ datos.nombre_corto }}</dd></div>
              <div><dt>Identidad visual</dt><dd>
                <span v-for="c in Object.values(organizacion.publica?.colores ?? {})" :key="c" class="asis__muestra" :style="{ background: c }" />
                {{ organizacion.publica?.version === 'inicial' ? 'Identidad inicial' : 'Personalizada' }} <button type="button" @click="paso = 3">Editar</button></dd></div>
              <div><dt>Módulos activos</dt><dd>{{ organizacion.modulosActivos?.length ?? '—' }} <button type="button" @click="paso = 5">Editar</button></dd></div>
              <div><dt>Seguridad</dt><dd>Bloqueo de {{ seguridad.dias_bloqueo_login_fallido }} min · aviso de documentos {{ seguridad.dias_alerta_documentos_por_vencer }} días <button type="button" @click="paso = 6">Editar</button></dd></div>
            </dl>

            <div v-else-if="paso === 8" class="asis__final">
              <div class="asis__final-logo" :class="{ 'asis__final-logo--placa': organizacion.logoOscuro }">
                <img v-if="organizacion.logo('principal')" :src="organizacion.logo('principal')" alt="" />
                <img v-else src="../../assets/logo-uptex-completo.png" alt="" />
              </div>
              <h2>Bienvenido a {{ organizacion.nombreCorto }}</h2>
              <p>{{ organizacion.nombre }} ya tiene su plataforma de gestión de seguridad de la información lista.</p>
            </div>
          </section>
        </Transition>

        <footer class="asis__pie">
          <AppButton v-if="paso > 1 && paso < 8" variante="secundaria" icono="flecha-izq" @click="anterior">Anterior</AppButton>
          <span class="asis__espacio" />
          <AppButton v-if="paso < 7" :cargando="ocupado" icono="flecha" @click="siguiente">{{ paso === 1 ? 'Comenzar' : 'Continuar' }}</AppButton>
          <AppButton v-else-if="paso === 7" :cargando="ocupado" icono="check" @click="finalizar">Finalizar configuración</AppButton>
          <AppButton v-else icono="dashboard" @click="router.replace({ name: 'dashboard' })">Ir al dashboard</AppButton>
        </footer>
      </main>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import organizacionApi from '../../api/organizacion';
import configuracionApi from '../../api/configuracion';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppInput from '../../components/ui/AppInput.vue';
import IdentidadForm from '../../components/organizacion/IdentidadForm.vue';
import MarcaEditor from '../../components/organizacion/MarcaEditor.vue';
import EstructuraEditor from '../../components/organizacion/EstructuraEditor.vue';
import ModulosEditor from '../../components/organizacion/ModulosEditor.vue';

const PASOS = [
    { titulo: 'Bienvenida', ayuda: 'En unos minutos adaptarás la plataforma a tu organización.' },
    { titulo: 'Organización', ayuda: 'Datos básicos. Solo lo indispensable es obligatorio.' },
    { titulo: 'Identidad visual', ayuda: 'Sube tu logotipo: el sistema propone una paleta a partir de sus colores. Puedes omitirlo.' },
    { titulo: 'Estructura organizacional', ayuda: 'Crea las unidades iniciales (puedes agregar más después).' },
    { titulo: 'Módulos', ayuda: 'Activa solo lo que vas a usar. Las dependencias se respetan automáticamente.' },
    { titulo: 'Seguridad', ayuda: 'Las protecciones fundamentales están siempre activas; aquí ajustas los parámetros permitidos.' },
    { titulo: 'Resumen', ayuda: 'Revisa la configuración antes de terminar.' },
    { titulo: '¡Listo!', ayuda: '' },
];

const router = useRouter();
const organizacion = useOrganizacionStore();
const toast = useToastStore();
const paso = ref(Math.min(Math.max(organizacion.asistente.paso || 1, 1), 7));
const datos = ref(null);
const opciones = ref({});
const ocupado = ref(false);
const identidad = ref(null);
const seguridad = reactive({ dias_bloqueo_login_fallido: 15, dias_alerta_documentos_por_vencer: 30 });
const erroresSeguridad = reactive({});

async function guardarSeguridad() {
    Object.keys(erroresSeguridad).forEach((k) => delete erroresSeguridad[k]);
    try {
        await configuracionApi.actualizar({
            dias_bloqueo_login_fallido: String(seguridad.dias_bloqueo_login_fallido),
            dias_alerta_documentos_por_vencer: String(seguridad.dias_alerta_documentos_por_vencer),
        });
        return true;
    } catch (e) {
        Object.entries(e.details ?? {}).forEach(([campo, m]) => { erroresSeguridad[campo.replace('valores.', '')] = Array.isArray(m) ? m[0] : m; });
        toast.error(Object.keys(erroresSeguridad).length ? 'Revisa los parámetros de seguridad.' : e.message);
        return false;
    }
}

async function siguiente() {
    ocupado.value = true;
    try {
        if (paso.value === 2 && !(await identidad.value?.guardar())) return;
        if (paso.value === 6 && !(await guardarSeguridad())) return;
        paso.value += 1;
    } finally {
        ocupado.value = false;
    }
}

function anterior() {
    paso.value = Math.max(1, paso.value - 1);
}

async function finalizar() {
    ocupado.value = true;
    try {
        await organizacionApi.finalizarAsistente();
        organizacion.asistente = { ...organizacion.asistente, pendiente: false };
        paso.value = 8;
    } catch (e) {
        toast.error(e.message);
    } finally {
        ocupado.value = false;
    }
}

// Reanudable: el avance se guarda en el servidor (solo hacia adelante).
watch(paso, (nuevo) => {
    if (nuevo <= 7) organizacionApi.avanzarAsistente(nuevo).catch(() => {});
    window.scrollTo({ top: 0, behavior: 'smooth' });
});

onMounted(async () => {
    try {
        const [{ data: org }, { data: config }] = await Promise.all([organizacionApi.obtener(), configuracionApi.listar()]);
        datos.value = org.data;
        opciones.value = org.opciones;
        for (const c of config.data) if (c.clave in seguridad) seguridad[c.clave] = Number(c.valor);
    } catch (e) {
        toast.error(e.message);
    }
});
</script>

<style scoped>
.asis { min-height: 100vh; min-height: 100dvh; background: var(--bg); display: flex; flex-direction: column; }
.asis__barra { display: flex; justify-content: space-between; align-items: center; padding: var(--space-3) var(--page-pad); background: var(--surface); border-bottom: 1px solid var(--border); }
.asis__marca { display: inline-flex; align-items: center; gap: var(--space-2); font-family: var(--font-display); font-weight: 700; }
.asis__marca img { height: 28px; }
.asis__contador { color: var(--text-muted); font-size: var(--text-sm); }
.asis__progreso { height: 4px; background: var(--border); }
.asis__progreso span { display: block; height: 100%; background: var(--brand-gradient); transition: width 420ms var(--ease); }
.asis__contenido { flex: 1; display: grid; grid-template-columns: 240px minmax(0, 1fr); gap: var(--space-6); padding: var(--space-6) var(--page-pad); max-width: 1280px; width: 100%; margin: 0 auto; }
.asis__pasos { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); position: sticky; top: var(--space-5); align-self: start; }
.asis__pasos li { display: flex; align-items: center; gap: var(--space-3); padding: var(--space-2) var(--space-3); border-radius: var(--radius-md); color: var(--text-muted); }
.asis__num { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; border: 2px solid var(--border-strong); font-size: var(--text-xs); font-weight: 700; flex-shrink: 0; }
.asis__paso--actual { background: var(--c-primary-soft); color: var(--text); font-weight: 600; }
.asis__paso--actual .asis__num { border-color: var(--c-primary); color: var(--c-primary); }
.asis__paso--hecho .asis__num { background: var(--c-primary); border-color: var(--c-primary); color: var(--on-primary); }
.asis__panel { display: flex; flex-direction: column; gap: var(--space-5); min-width: 0; }
.asis__seccion h1 { margin: 0; font-size: var(--text-2xl); }
.asis__ayuda { margin: 4px 0 var(--space-5); color: var(--text-muted); }
.asis__beneficios { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-3); }
.asis__beneficios li { display: flex; gap: var(--space-3); padding: var(--space-4); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.asis__beneficios :deep(svg) { color: var(--c-primary); flex-shrink: 0; }
.asis__nota { color: var(--text-muted); font-size: var(--text-sm); }
.asis__seguridad { display: grid; gap: var(--space-5); }
.asis__fijas { list-style: none; margin: 0; padding: var(--space-4); display: grid; gap: var(--space-2); background: var(--c-success-soft); border-radius: var(--radius-lg); }
.asis__fijas li { display: flex; align-items: center; gap: var(--space-2); }
.asis__fijas :deep(svg) { color: var(--c-success); }
.asis__parametros { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: var(--space-4); }
.asis__resumen { margin: 0; display: grid; gap: var(--space-2); }
.asis__resumen > div { display: grid; grid-template-columns: 200px 1fr; gap: var(--space-3); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); }
.asis__resumen dt { color: var(--text-muted); font-weight: 600; }
.asis__resumen dd { margin: 0; display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; }
.asis__resumen button { margin-left: auto; border: 0; background: none; color: var(--c-signal); font: inherit; font-weight: 600; cursor: pointer; }
.asis__muestra { width: 16px; height: 16px; border-radius: 4px; border: 1px solid var(--border); }
.asis__final { text-align: center; padding: var(--space-6) 0; display: flex; flex-direction: column; align-items: center; gap: var(--space-3); }
.asis__final-logo { padding: var(--space-4); border-radius: var(--radius-xl); background: var(--surface); box-shadow: var(--shadow-lg); animation: asis-entrada 600ms var(--ease) both; }
.asis__final-logo--placa { background: #fff; }
.asis__final-logo img { max-width: 260px; max-height: 120px; }
.asis__pie { display: flex; gap: var(--space-2); align-items: center; padding-top: var(--space-4); border-top: 1px solid var(--border); }
.asis__espacio { flex: 1; }
.asis-paso-enter-active, .asis-paso-leave-active { transition: opacity 200ms var(--ease), transform 200ms var(--ease); }
.asis-paso-enter-from { opacity: 0; transform: translateX(12px); }
.asis-paso-leave-to { opacity: 0; transform: translateX(-12px); }
@keyframes asis-entrada { from { opacity: 0; transform: scale(0.94); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    .asis-paso-enter-active, .asis-paso-leave-active, .asis__final-logo, .asis__progreso span { transition: none; animation: none; }
}
@media (max-width: 860px) {
    .asis__contenido { grid-template-columns: 1fr; gap: var(--space-4); padding-top: var(--space-4); }
    .asis__pasos { position: static; flex-direction: row; overflow-x: auto; }
    .asis__etiqueta { display: none; }
    .asis__paso--actual .asis__etiqueta { display: inline; }
    .asis__resumen > div { grid-template-columns: 1fr; }
}
</style>
