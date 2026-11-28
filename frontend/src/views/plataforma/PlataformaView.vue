<template>
  <div class="plat">
    <header class="plat__cabecera">
      <div>
        <p class="plat__eyebrow">Operador de plataforma</p>
        <h1>Organizaciones</h1>
        <p class="plat__intro">Alta, estado y estadísticas agregadas. Aquí nunca se ven registros de una organización: para eso existe el acceso de soporte que ella aprueba.</p>
      </div>
      <div class="plat__acciones">
        <AppButton icono="mas" @click="abrirAlta">Nueva organización</AppButton>
        <AppButton v-if="tieneOrganizaciones" variante="secundaria" @click="router.push({ name: 'dashboard' })">Ir a mi organización</AppButton>
        <AppButton variante="fantasma" :cargando="saliendo" @click="salir">Cerrar sesión</AppButton>
      </div>
    </header>

    <p v-if="error" class="plat__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <section class="plat__lista" aria-label="Organizaciones" :aria-busy="cargando">
      <p v-if="cargando && !organizaciones.length" class="plat__vacio">Cargando…</p>
      <article v-for="o in organizaciones" :key="o.uuid" class="org">
        <div class="org__titulo">
          <h2>{{ o.nombre }}</h2>
          <AppBadge :tono="tonoEstado(o.estado)">{{ etiquetaEstado(o.estado) }}</AppBadge>
          <small v-if="o.principal" class="org__principal">Instalación</small>
        </div>
        <div class="org__acceso">
          <span class="org__acceso-url" :title="origen + o.portal">{{ origen }}{{ o.portal }}</span>
          <button type="button" class="org__mini" @click="copiar(origen + o.portal)">Copiar</button>
          <button v-if="!o.principal" type="button" class="org__mini" @click="abrirPortal(o)">Cambiar</button>
        </div>
        <p v-if="o.motivo_estado" class="org__motivo">Motivo: {{ o.motivo_estado }}</p>
        <dl class="org__cifras">
          <div v-for="(etq, clave) in CIFRAS" :key="clave"><dt>{{ etq }}</dt><dd>{{ formatear(clave, o.estadisticas?.[clave]) }}</dd></div>
        </dl>
        <div class="org__botones">
          <AppButton v-if="['en_configuracion', 'suspendida', 'desactivada'].includes(o.estado)" tamano="sm" @click="pedirMotivo(o, 'activar')">{{ o.estado === 'en_configuracion' ? 'Activar' : 'Reactivar' }}</AppButton>
          <AppButton v-if="o.estado === 'activa' && !o.principal" tamano="sm" variante="secundaria" @click="pedirMotivo(o, 'suspender')">Suspender</AppButton>
          <AppButton v-if="['en_configuracion', 'suspendida'].includes(o.estado) && !o.principal" tamano="sm" variante="peligro" @click="pedirMotivo(o, 'desactivar')">Desactivar</AppButton>
          <AppButton tamano="sm" variante="fantasma" @click="abrirAdministradores(o)">Administradores</AppButton>
          <AppButton tamano="sm" variante="fantasma" @click="modulosDe = o">Módulos</AppButton>
          <AppButton tamano="sm" variante="fantasma" @click="abrirApp(o)">App Android</AppButton>
        </div>
      </article>
    </section>

    <section class="plat__soporte" aria-label="Accesos de soporte">
      <div class="plat__soporte-cabecera">
        <h2>Accesos de soporte</h2>
        <AppButton tamano="sm" variante="secundaria" @click="abrirSolicitud">Solicitar acceso</AppButton>
      </div>
      <p class="plat__nota">Solo lectura, por módulos, máximo 2 horas y con la aprobación de un administrador de la organización. Una aprobación no usada caduca en 24 horas.</p>
      <ul class="plat__accesos">
        <li v-for="a in accesos" :key="a.uuid">
          <div><strong>{{ a.organizacion_nombre }}</strong> <AppBadge :tono="a.estado === 'activo' ? 'riesgo' : a.estado === 'aprobado' ? 'exito' : 'neutral'">{{ a.estado }}</AppBadge></div>
          <small>{{ (a.modulos || []).join(', ') }}<template v-if="a.expira_en"> · expira {{ fecha(a.expira_en) }}</template></small>
          <div class="org__botones">
            <AppButton v-if="a.estado === 'aprobado'" tamano="sm" :cargando="ocupado === a.uuid" @click="iniciarAcceso(a)">Iniciar</AppButton>
            <AppButton v-if="a.estado === 'activo'" tamano="sm" @click="irAlAcceso">Continuar</AppButton>
            <AppButton v-if="['solicitado', 'aprobado', 'activo'].includes(a.estado)" tamano="sm" variante="fantasma" :cargando="ocupado === a.uuid" @click="finalizarAcceso(a)">Finalizar</AppButton>
          </div>
        </li>
        <li v-if="!accesos.length" class="plat__vacio">Sin accesos.</li>
      </ul>
    </section>

    <section class="plat__bitacora" aria-label="Bitácora de plataforma">
      <h2>Bitácora de plataforma</h2>
      <ul>
        <li v-for="e in bitacora" :key="e.id">
          <time :datetime="e.creado_en">{{ fecha(e.creado_en) }}</time>
          <strong>{{ e.evento || e.accion }}</strong>
          <span>{{ e.usuario }}</span>
        </li>
        <li v-if="!bitacora.length" class="plat__vacio">Sin eventos.</li>
      </ul>
    </section>

    <AppModal :abierto="portalEdit.abierto" :titulo="`Dirección de acceso: ${portalEdit.org?.nombre ?? ''}`" @cerrar="portalEdit.abierto = false">
      <form class="plat__form" @submit.prevent="guardarPortal">
        <AppInput v-model="portalEdit.valor" label="Dirección" requerido :error="portalEdit.error"
                  :ayuda="`Quedará así: ${origen}/acceso/${portalEdit.valor || '…'}  (minúsculas, números y guiones)`" />
        <p class="plat__nota"><strong>Importante:</strong> la dirección anterior dejará de funcionar. Avisa a sus usuarios y, si ya tienen la app Android, genera y publica una nueva versión.</p>
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="portalEdit.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="portalEdit.enviando" @click="guardarPortal">Guardar</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="app.abierto" :titulo="`App Android: ${app.org?.nombre ?? ''}`" @cerrar="app.abierto = false">
      <p class="plat__nota" v-if="app.actual?.disponible">
        Publicada: versión <strong>{{ app.actual.version }}</strong> · {{ formatear('bytes', app.actual.tamano_bytes) }} · {{ fecha(app.actual.publicada_en) }}<br />
        SHA-256: <code>{{ app.actual.sha256 }}</code>
      </p>
      <p class="plat__nota" v-else>Esta organización aún no tiene app Android publicada.</p>
      <ol class="plat__pasos">
        <li><strong>Genera la app</strong> en la Mac del proyecto (usa el nombre y el logo de esta empresa):<br />
          <code>scripts/android/generar-apk-organizacion.sh {{ app.org?.slug }} {{ origen }} 1.0.0 1</code></li>
        <li><strong>Súbela aquí</strong>: elige el archivo <code>.apk</code> que se creó en <code>android/build/apk-organizaciones/</code> y escribe la misma versión.</li>
        <li><strong>Listo</strong>: sus miembros verán <em>«Descargar app Android»</em> en el menú de su nombre. Ninguna otra empresa la ve.</li>
      </ol>
      <form class="plat__form" @submit.prevent="publicarApp">
        <AppInput v-model="app.version" label="Versión" requerido ayuda="La misma que usaste al generarla (p. ej. 1.1.0)." />
        <label class="plat__campo">Archivo APK
          <input type="file" accept=".apk,application/vnd.android.package-archive" @change="app.archivo = $event.target.files?.[0] ?? null" />
        </label>
        <p v-if="app.error" class="plat__error" role="alert">{{ app.error }}</p>
        <p class="plat__nota">Solo los miembros de esta organización la verán y podrán descargarla («Descargar app Android» en su menú).</p>
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="app.abierto = false">Cerrar</AppButton>
        <AppButton :cargando="app.enviando" :disabled="!app.archivo || !app.version" @click="publicarApp">Publicar</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="Boolean(modulosDe)" :titulo="`Módulos: ${modulosDe?.nombre ?? ''}`" ancho @cerrar="modulosDe = null">
      <ModulosEditor v-if="modulosDe" :plataforma-org="modulosDe.uuid" />
    </AppModal>

    <AppModal :abierto="solicitud.abierto" titulo="Solicitar acceso de soporte" @cerrar="solicitud.abierto = false">
      <form class="plat__form" @submit.prevent="solicitar">
        <label class="plat__campo">Organización
          <select v-model="solicitud.organizacion" required>
            <option v-for="o in organizaciones.filter((x) => x.estado === 'activa')" :key="o.uuid" :value="o.uuid">{{ o.nombre }}</option>
          </select>
        </label>
        <fieldset class="plat__modulos">
          <legend>Módulos (solo lectura)</legend>
          <label v-for="(etq, clave) in MODULOS_SOPORTE" :key="clave"><input v-model="solicitud.modulos" type="checkbox" :value="clave" /> {{ etq }}</label>
        </fieldset>
        <label class="plat__check"><input v-model="solicitud.incluye_descargas" type="checkbox" /> Incluir descargas y exportaciones</label>
        <AppInput v-model="solicitud.motivo" label="Motivo" requerido ayuda="Al menos 20 caracteres; lo verá la organización." :error="solicitud.error" />
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="solicitud.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="solicitud.enviando" @click="solicitar">Enviar solicitud</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="alta.abierto" titulo="Nueva organización" @cerrar="alta.abierto = false">
      <form class="plat__form" @submit.prevent="crear">
        <AppInput v-model="alta.nombre" label="Nombre" requerido :error="alta.errores.nombre" />
        <AppInput v-model="alta.nombre_corto" label="Nombre corto (opcional)" ayuda="Máximo 20 caracteres." :error="alta.errores.nombre_corto" />
        <p class="plat__nota">Se crea en <strong>configuración</strong> con sus roles, su matriz de riesgo y sus parámetros. Invita después a su primer administrador y actívala.</p>
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="alta.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="alta.enviando" @click="crear">Crear</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="motivo.abierto" :titulo="`${etiquetaAccion(motivo.accion)}: ${motivo.org?.nombre ?? ''}`" @cerrar="motivo.abierto = false">
      <form class="plat__form" @submit.prevent="confirmarEstado">
        <AppInput v-model="motivo.texto" label="Motivo (queda en la bitácora)" requerido
                  :ayuda="faltanMotivo > 0 ? `Escribe al menos 10 caracteres (faltan ${faltanMotivo}).` : 'Listo.'" :error="motivo.error" />
        <p v-if="motivo.accion === 'suspender'" class="plat__nota">Sus usuarios pierden el acceso en su siguiente petición. Los datos se conservan.</p>
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="motivo.abierto = false">Cancelar</AppButton>
        <AppButton :variante="motivo.accion === 'activar' ? 'primaria' : 'peligro'" :cargando="motivo.enviando" :disabled="faltanMotivo > 0" @click="confirmarEstado">{{ etiquetaAccion(motivo.accion) }}</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="admins.abierto" :titulo="`Administradores: ${admins.org?.nombre ?? ''}`" @cerrar="admins.abierto = false">
      <ul class="plat__admins">
        <li v-for="a in admins.lista" :key="a.uuid"><strong>{{ a.nombre }}</strong> <span>{{ a.email }}</span> <AppBadge :tono="a.estado === 'activa' ? 'exito' : 'neutral'">{{ a.estado }}</AppBadge></li>
        <li v-if="!admins.lista.length" class="plat__vacio">Aún no tiene administradores.</li>
      </ul>
      <form v-if="!admins.lista.some((a) => a.estado === 'activa')" class="plat__form" @submit.prevent="invitar">
        <AppInput v-model="admins.email" type="email" label="Correo del primer administrador" requerido :error="admins.error" />
        <p v-if="admins.org?.estado && admins.org.estado !== 'activa'" class="plat__nota" role="note">La organización aún no está activa: la persona invitada podrá usar el enlace del correo en cuanto la actives (el mismo enlace, durante su vigencia).</p>
      </form>
      <p v-else class="plat__nota">La organización ya tiene un administrador activo: él gestiona sus usuarios.</p>
      <template #footer>
        <AppButton variante="fantasma" @click="admins.abierto = false">Cerrar</AppButton>
        <AppButton v-if="!admins.lista.some((a) => a.estado === 'activa')" :cargando="admins.enviando" @click="invitar">Enviar invitación</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import plataformaApi from '../../api/plataforma';
import soporteApi from '../../api/soporte';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppModal from '../../components/ui/AppModal.vue';
import ModulosEditor from '../../components/organizacion/ModulosEditor.vue';
import { useAuthStore } from '../../stores/auth';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';

/**
 * Multiempresa F9a (diseño §30): panel del operador de plataforma. Solo
 * metadatos y conteos; el backend (EsOperadorPlataforma + 2FA) es quien decide.
 */
const CIFRAS = { miembros_activos: 'Miembros', activos: 'Activos', riesgos: 'Riesgos', incidentes: 'Incidentes', archivos: 'Archivos', bytes: 'Almacenamiento', tokens_ia_hoy: 'Tokens IA hoy' };
const MODULOS_SOPORTE = { activos: 'Activos', inventario: 'Inventario', riesgos: 'Riesgos', incidentes: 'Incidentes', auditorias: 'Auditorías', documentos: 'Documentos', cumplimiento: 'Cumplimiento' };
const ESTADOS = { activa: ['Activa', 'exito'], en_configuracion: ['En configuración', 'signal'], suspendida: ['Suspendida', 'advertencia'], desactivada: ['Desactivada', 'riesgo'], en_baja: ['En baja', 'riesgo'] };

const router = useRouter();
const auth = useAuthStore();
const organizacion = useOrganizacionStore();
const toast = useToastStore();

const organizaciones = ref([]);
const bitacora = ref([]);
const cargando = ref(false);
const saliendo = ref(false);
const error = ref('');
const alta = reactive({ abierto: false, nombre: '', nombre_corto: '', errores: {}, enviando: false });
const motivo = reactive({ abierto: false, org: null, accion: '', texto: '', error: '', enviando: false });
const admins = reactive({ abierto: false, org: null, lista: [], email: '', error: '', enviando: false });
const accesos = ref([]);
const modulosDe = ref(null); // organización cuyos módulos se editan (solo la plataforma)
const portalEdit = reactive({ abierto: false, org: null, valor: '', error: '', enviando: false });
function abrirPortal(org) {
    Object.assign(portalEdit, { abierto: true, org, valor: org.slug, error: '' });
}
async function guardarPortal() {
    portalEdit.enviando = true;
    portalEdit.error = '';
    try {
        await plataformaApi.cambiarPortal(portalEdit.org.uuid, portalEdit.valor);
        portalEdit.abierto = false;
        toast.exito('Dirección de acceso actualizada.');
        await cargar();
    } catch (e) {
        portalEdit.error = errorDe(e, 'portal') || mensajeDe(e);
    } finally {
        portalEdit.enviando = false;
    }
}
async function copiar(texto) {
    try {
        await navigator.clipboard.writeText(texto);
        toast.exito('Dirección copiada. Ábrela en otro navegador o en una ventana de incógnito si ya tienes una sesión abierta.');
    } catch {
        toast.error('No se pudo copiar; selecciona la dirección y cópiala manualmente.');
    }
}
const app = reactive({ abierto: false, org: null, actual: null, version: '', archivo: null, error: '', enviando: false });

async function abrirApp(org) {
    Object.assign(app, { abierto: true, org, actual: null, version: '', archivo: null, error: '' });
    try {
        app.actual = (await plataformaApi.appAndroid(org.uuid)).data.data;
    } catch (e) {
        app.error = mensajeDe(e);
    }
}
async function publicarApp() {
    app.enviando = true;
    app.error = '';
    try {
        app.actual = (await plataformaApi.publicarAppAndroid(app.org.uuid, app.archivo, app.version)).data.data;
        app.archivo = null;
        toast.exito('App Android publicada para la organización.');
    } catch (e) {
        app.error = errorDe(e, 'apk') || errorDe(e, 'version') || mensajeDe(e);
    } finally {
        app.enviando = false;
    }
}
const ocupado = ref(null);
const solicitud = reactive({ abierto: false, organizacion: '', modulos: [], incluye_descargas: false, motivo: '', error: '', enviando: false });
const origen = typeof window !== 'undefined' ? window.location.origin : '';
const faltanMotivo = computed(() => Math.max(0, 10 - (motivo.texto || '').trim().length));
const tieneOrganizaciones = computed(() => organizacion.disponibles.length > 0);

const tonoEstado = (e) => ESTADOS[e]?.[1] ?? 'neutral';
const etiquetaEstado = (e) => ESTADOS[e]?.[0] ?? e;
const etiquetaAccion = (a) => ({ activar: 'Activar', suspender: 'Suspender', desactivar: 'Desactivar' })[a] ?? a;
const fecha = (iso) => (iso ? new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' }) : '');
function formatear(clave, valor) {
    const n = Number(valor ?? 0);
    if (clave !== 'bytes') return n.toLocaleString('es-MX');
    if (n < 1024) return `${n} B`;
    return n < 1048576 ? `${(n / 1024).toFixed(1)} KB` : `${(n / 1048576).toFixed(1)} MB`;
}
// api/http.js ya normaliza el error: { status, code, message, details }.
const errorDe = (e, campo) => e?.details?.[campo]?.[0] ?? '';
const mensajeDe = (e) => {
    const detalle = Object.values(e?.details ?? {}).flat()[0];
    return detalle || e?.message || 'No se pudo completar la operación.';
};

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        const [orgs, log, sop] = await Promise.all([plataformaApi.organizaciones(), plataformaApi.bitacora(), soporteApi.misAccesos()]);
        organizaciones.value = orgs.data.data;
        bitacora.value = log.data.data;
        accesos.value = sop.data.data;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}

function abrirAlta() {
    Object.assign(alta, { abierto: true, nombre: '', nombre_corto: '', errores: {} });
}
async function crear() {
    alta.enviando = true;
    alta.errores = {};
    try {
        await plataformaApi.crear({ nombre: alta.nombre, nombre_corto: alta.nombre_corto || null });
        alta.abierto = false;
        toast.exito('Organización creada en configuración.');
        await cargar();
    } catch (e) {
        alta.errores = { nombre: errorDe(e, 'nombre'), nombre_corto: errorDe(e, 'nombre_corto') };
        if (!alta.errores.nombre && !alta.errores.nombre_corto) toast.error(mensajeDe(e));
    } finally {
        alta.enviando = false;
    }
}

function pedirMotivo(org, accion) {
    Object.assign(motivo, { abierto: true, org, accion, texto: '', error: '' });
}
async function confirmarEstado() {
    motivo.enviando = true;
    motivo.error = '';
    try {
        await plataformaApi.cambiarEstado(motivo.org.uuid, motivo.accion, motivo.texto);
        motivo.abierto = false;
        toast.exito('Estado actualizado.');
        await cargar();
    } catch (e) {
        motivo.error = errorDe(e, 'motivo') || errorDe(e, 'accion') || mensajeDe(e);
    } finally {
        motivo.enviando = false;
    }
}

async function abrirAdministradores(org) {
    Object.assign(admins, { abierto: true, org, lista: [], email: '', error: '' });
    try {
        const { data } = await plataformaApi.organizacion(org.uuid);
        admins.lista = data.data.administradores ?? [];
    } catch (e) {
        admins.error = mensajeDe(e);
    }
}
async function invitar() {
    admins.enviando = true;
    admins.error = '';
    try {
        await plataformaApi.invitarAdministrador(admins.org.uuid, admins.email);
        admins.abierto = false;
        toast.exito(admins.org?.estado === 'activa' ? 'Invitación enviada.' : 'Invitación enviada. Activa la organización para que pueda aceptarla.');
    } catch (e) {
        admins.error = errorDe(e, 'email') || mensajeDe(e);
    } finally {
        admins.enviando = false;
    }
}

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
async function iniciarAcceso(a) {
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
async function finalizarAcceso(a) {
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

async function salir() {
    saliendo.value = true;
    try {
        await auth.cerrarSesion();
    } finally {
        router.replace({ name: 'login' });
    }
}

onMounted(cargar);
</script>

<style scoped>
.plat { max-width: 1100px; margin: 0 auto; padding: var(--space-6, 24px) var(--space-4, 16px) 64px; display: grid; gap: var(--space-6, 24px); }
.plat__cabecera { display: flex; flex-wrap: wrap; gap: var(--space-4, 16px); justify-content: space-between; align-items: flex-end; }
.plat__eyebrow { margin: 0; font-size: var(--text-xs, 12px); font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--c-primary-strong); }
.plat h1 { margin: 4px 0; }
.plat__intro { margin: 0; max-width: 60ch; color: var(--text-muted); }
.plat__acciones { display: flex; flex-wrap: wrap; gap: var(--space-2, 8px); }
.plat__error { display: flex; gap: 8px; align-items: center; color: var(--c-danger, #c8102e); margin: 0; }
.plat__lista { display: grid; gap: var(--space-4, 16px); grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); }
.plat__vacio { color: var(--text-muted); }
.org { background: var(--surface, #fff); border: 1px solid var(--border, #e3e7e4); border-radius: 14px; padding: var(--space-4, 16px); display: grid; gap: var(--space-3, 12px); }
.org__titulo { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.org__titulo h2 { margin: 0; font-size: 1.05rem; }
.org__principal { color: var(--text-muted); font-weight: 600; }
.org__motivo { margin: 0; font-size: var(--text-sm, 14px); color: var(--text-muted); }
.org__cifras { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 8px; margin: 0; }
.org__cifras div { background: var(--surface-2, #f4f6f5); border-radius: 10px; padding: 8px 10px; }
.org__cifras dt { font-size: var(--text-xs, 12px); color: var(--text-muted); }
.org__cifras dd { margin: 2px 0 0; font-weight: 700; font-variant-numeric: tabular-nums; }
.org__botones { display: flex; flex-wrap: wrap; gap: 8px; }
.plat__bitacora h2 { font-size: 1.05rem; }
.plat__bitacora ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.plat__bitacora li { display: flex; flex-wrap: wrap; gap: 12px; font-size: var(--text-sm, 14px); border-bottom: 1px solid var(--border, #e3e7e4); padding-bottom: 6px; }
.plat__bitacora time { color: var(--text-muted); font-variant-numeric: tabular-nums; }
.org__acceso { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: var(--text-sm, 14px); }
.org__acceso-url { flex: 1 1 200px; min-width: 0; overflow-wrap: anywhere; color: var(--text-muted); font-family: var(--font-mono, monospace); font-size: 12px; }
.org__mini { border: 1px solid var(--border, #d6dbd8); background: transparent; color: inherit; border-radius: 8px; padding: 2px 8px; font-size: 12px; cursor: pointer; }
.org__mini:hover { border-color: var(--c-primary); color: var(--c-primary); }
.plat__pasos { margin: 0 0 var(--space-3, 12px); padding-left: 1.2em; display: grid; gap: 6px; font-size: var(--text-sm, 14px); }
.plat__pasos code { overflow-wrap: anywhere; }
.plat__soporte-cabecera { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; }
.plat__soporte h2 { font-size: 1.05rem; margin: 0; }
.plat__accesos { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 10px; }
.plat__accesos li { border: 1px solid var(--border, #e3e7e4); border-radius: 12px; padding: 10px 12px; display: grid; gap: 6px; }
.plat__accesos small { color: var(--text-muted); }
.plat__campo { display: grid; gap: 6px; font-weight: 600; font-size: var(--text-sm, 14px); }
.plat__campo select { padding: 8px 10px; border-radius: 10px; border: 1px solid var(--border, #d6dbd8); background: var(--surface, #fff); color: inherit; font: inherit; }
.plat__modulos { border: 1px solid var(--border, #e3e7e4); border-radius: 10px; padding: 8px 12px; display: flex; flex-wrap: wrap; gap: 8px 16px; }
.plat__modulos legend { font-weight: 600; font-size: var(--text-sm, 14px); padding: 0 4px; }
.plat__modulos label, .plat__check { display: inline-flex; gap: 6px; align-items: center; font-size: var(--text-sm, 14px); }
.plat__form { display: grid; gap: var(--space-3, 12px); }
.plat__nota { margin: 0; font-size: var(--text-sm, 14px); color: var(--text-muted); }
.plat__admins { list-style: none; padding: 0; margin: 0 0 var(--space-3, 12px); display: grid; gap: 6px; }
.plat__admins li { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
</style>
