<template>
  <div class="plat">
    <header class="plat__cabecera">
      <div>
        <h1>Organizaciones</h1>
        <p class="plat__intro">Alta, estado, módulos y estadísticas agregadas de cada organización. Aquí nunca se ven sus registros: para eso existe el acceso de soporte que ella aprueba.</p>
      </div>
      <AppButton v-if="puede('organizaciones.crear')" icono="mas" @click="abrirAlta">Nueva organización</AppButton>
    </header>

    <div class="plat__herramientas" role="search">
      <label class="plat__buscar">
        <AppIcon name="buscar" :size="17" />
        <input v-model="busqueda" type="search" placeholder="Buscar por nombre o dirección…" aria-label="Buscar organizaciones" />
      </label>
      <div class="plat__filtros" role="group" aria-label="Filtrar por estado">
        <button v-for="f in FILTROS" :key="f.valor" type="button" class="plat__filtro" :class="{ 'plat__filtro--activo': filtro === f.valor }" @click="filtro = f.valor">
          {{ f.texto }}<span>{{ conteo(f.valor) }}</span>
        </button>
      </div>
      <select v-model="orden" class="plat__orden" aria-label="Ordenar">
        <option value="nombre">Nombre (A–Z)</option>
        <option value="recientes">Más recientes</option>
        <option value="miembros">Más miembros</option>
        <option value="actividad">Actividad reciente</option>
      </select>
      <div class="plat__vista" role="group" aria-label="Vista">
        <button type="button" :class="{ activo: vista === 'tarjetas' }" aria-label="Tarjetas" @click="vista = 'tarjetas'"><AppIcon name="dashboard" :size="16" /></button>
        <button type="button" :class="{ activo: vista === 'tabla' }" aria-label="Tabla" @click="vista = 'tabla'"><AppIcon name="menu" :size="16" /></button>
      </div>
    </div>

    <p v-if="error" class="plat__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <section v-if="vista === 'tarjetas'" class="plat__lista" aria-label="Organizaciones" :aria-busy="cargando">
      <p v-if="cargando && !organizaciones.length" class="plat__vacio">Cargando…</p>
      <article v-for="o in pagina" :key="o.uuid" class="org" :style="o.color ? { '--org': o.color } : null">
        <div class="org__cabeza">
          <span class="org__avatar">
            <img v-if="o.logo" :src="o.logo" alt="" />
            <template v-else>{{ iniciales(o.nombre_corto || o.nombre) }}</template>
          </span>
          <div class="org__titulo">
            <h2>{{ o.nombre }}</h2>
            <div class="org__meta">
              <AppBadge :tono="tonoEstado(o.estado)">{{ etiquetaEstado(o.estado) }}</AppBadge>
              <small v-if="o.principal" class="org__principal">Organización matriz</small>
              <small>Creada {{ fechaCorta(o.creada_en) }}</small>
            </div>
          </div>
        </div>
        <div class="org__acceso">
          <AppIcon name="externo" :size="14" />
          <span class="org__acceso-url" :title="origen + o.portal">{{ origen }}{{ o.portal }}</span>
          <button type="button" class="org__mini" @click="copiar(origen + o.portal)">Copiar</button>
          <button v-if="!o.principal && puede('organizaciones.configurar')" type="button" class="org__mini" @click="abrirPortal(o)">Cambiar</button>
        </div>
        <p v-if="o.motivo_estado && o.estado !== 'activa'" class="org__motivo">Motivo: {{ o.motivo_estado }}</p>
        <dl class="org__cifras">
          <div v-for="(etq, clave) in CIFRAS" :key="clave"><dt>{{ etq }}</dt><dd>{{ formatear(clave, o.estadisticas?.[clave]) }}</dd></div>
        </dl>
        <p class="org__actividad"><AppIcon name="reloj" :size="13" />Última actividad: {{ haceCuanto(o.ultima_actividad) }}</p>
        <div class="org__botones">
          <template v-if="puede('organizaciones.estado')">
            <AppButton v-if="['en_configuracion', 'suspendida', 'desactivada'].includes(o.estado)" tamano="sm" @click="pedirMotivo(o, 'activar')">{{ o.estado === 'en_configuracion' ? 'Activar' : 'Reactivar' }}</AppButton>
            <AppButton v-if="o.estado === 'activa' && !o.principal" tamano="sm" variante="secundaria" @click="pedirMotivo(o, 'suspender')">Suspender</AppButton>
            <AppButton v-if="['en_configuracion', 'suspendida'].includes(o.estado) && !o.principal" tamano="sm" variante="peligro" @click="pedirMotivo(o, 'desactivar')">Desactivar</AppButton>
          </template>
          <AppButton tamano="sm" variante="fantasma" @click="abrirAdministradores(o)">Administradores</AppButton>
          <AppButton v-if="puede('organizaciones.configurar')" tamano="sm" variante="fantasma" @click="modulosDe = o">Módulos</AppButton>
          <AppButton v-if="puede('organizaciones.configurar')" tamano="sm" variante="fantasma" @click="abrirApp(o)">App Android</AppButton>
        </div>
      </article>
      <p v-if="!cargando && !filtradas.length" class="plat__vacio">Ninguna organización coincide con la búsqueda.</p>
    </section>

    <div v-else class="plat__tabla-envoltura">
      <table class="plat__tabla">
        <thead>
          <tr><th>Organización</th><th>Estado</th><th>Miembros</th><th>Activos</th><th>Riesgos</th><th>Módulos</th><th>Almacenamiento</th><th>Última actividad</th><th><span class="sr-only">Acciones</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="o in pagina" :key="o.uuid">
            <td data-etq="Organización"><strong>{{ o.nombre }}</strong><small>{{ o.portal }}</small></td>
            <td data-etq="Estado"><AppBadge :tono="tonoEstado(o.estado)">{{ etiquetaEstado(o.estado) }}</AppBadge></td>
            <td data-etq="Miembros">{{ formatear('n', o.estadisticas?.miembros_activos) }}</td>
            <td data-etq="Activos">{{ formatear('n', o.estadisticas?.activos) }}</td>
            <td data-etq="Riesgos">{{ formatear('n', o.estadisticas?.riesgos) }}</td>
            <td data-etq="Módulos">{{ o.estadisticas?.modulos_activos ?? '—' }}</td>
            <td data-etq="Almacenamiento">{{ formatear('bytes', o.estadisticas?.bytes) }}</td>
            <td data-etq="Última actividad">{{ haceCuanto(o.ultima_actividad) }}</td>
            <td class="plat__tabla-acciones">
              <AppButton tamano="sm" variante="fantasma" @click="abrirAdministradores(o)">Administradores</AppButton>
              <AppButton v-if="puede('organizaciones.configurar')" tamano="sm" variante="fantasma" @click="modulosDe = o">Módulos</AppButton>
            </td>
          </tr>
          <tr v-if="!cargando && !filtradas.length"><td colspan="9" class="plat__vacio">Ninguna organización coincide con la búsqueda.</td></tr>
        </tbody>
      </table>
    </div>

    <nav v-if="paginas > 1" class="plat__paginacion" aria-label="Paginación">
      <button type="button" :disabled="paginaActual === 1" @click="paginaActual--"><AppIcon name="chevron-izq" :size="16" />Anterior</button>
      <span>Página {{ paginaActual }} de {{ paginas }} · {{ filtradas.length }} organizaciones</span>
      <button type="button" :disabled="paginaActual === paginas" @click="paginaActual++">Siguiente<AppIcon name="chevron-der" :size="16" /></button>
    </nav>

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

    <AppModal :abierto="alta.abierto" titulo="Nueva organización" @cerrar="alta.abierto = false">
      <form class="plat__form" @submit.prevent="crear">
        <AppInput v-model="alta.nombre" label="Nombre" requerido :error="alta.errores.nombre" />
        <AppInput v-model="alta.nombre_corto" label="Nombre corto (opcional)" ayuda="Máximo 20 caracteres." :error="alta.errores.nombre_corto" />
        <AppInput v-if="puede('invitaciones.gestionar')" v-model="alta.email" type="email" label="Correo del primer administrador (opcional)" ayuda="Recibirá la invitación; podrá aceptarla en cuanto actives la organización." :error="alta.errores.email" />
        <ol class="plat__pasos">
          <li>Se crea en <strong>configuración</strong> con sus roles, su matriz de riesgo y sus parámetros.</li>
          <li>Su primer administrador recibe la invitación por correo.</li>
          <li>Elige sus módulos y <strong>actívala</strong>: desde ese momento funciona su enlace.</li>
        </ol>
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
      <form v-if="!admins.lista.some((a) => a.estado === 'activa') && puede('invitaciones.gestionar')" class="plat__form" @submit.prevent="invitar">
        <AppInput v-model="admins.email" type="email" label="Correo del primer administrador" requerido :error="admins.error" />
        <p v-if="admins.org?.estado && admins.org.estado !== 'activa'" class="plat__nota" role="note">La organización aún no está activa: la persona invitada podrá usar el enlace del correo en cuanto la actives (el mismo enlace, durante su vigencia).</p>
      </form>
      <p v-else-if="admins.lista.some((a) => a.estado === 'activa')" class="plat__nota">La organización ya tiene un administrador activo: él gestiona sus usuarios.</p>
      <p v-else class="plat__nota">Tu cuenta no tiene el permiso para enviar invitaciones.</p>
      <template #footer>
        <AppButton variante="fantasma" @click="admins.abierto = false">Cerrar</AppButton>
        <AppButton v-if="!admins.lista.some((a) => a.estado === 'activa') && puede('invitaciones.gestionar')" :cargando="admins.enviando" @click="invitar">Enviar invitación</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import plataformaApi from '../../api/plataforma';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppModal from '../../components/ui/AppModal.vue';
import ModulosEditor from '../../components/organizacion/ModulosEditor.vue';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import { useActualizacionAutomatica } from '../../composables/useActualizacionAutomatica';
import { ESTADOS_ORG, errorDe, etiquetaEstado, fecha, fechaCorta, formatear, haceCuanto, iniciales, mensajeDe, tonoEstado } from '../../composables/usePlataforma';

/**
 * Centro de Control · Organizaciones (multiempresa F9a, diseño §30). Solo
 * metadatos y conteos. Las acciones se muestran según los permisos del operador;
 * el backend (EsOperadorPlataforma + PermisoPlataforma) es quien decide.
 */
const CIFRAS = { miembros_activos: 'Miembros', activos: 'Activos', riesgos: 'Riesgos', incidentes: 'Incidentes', archivos: 'Archivos', bytes: 'Almacenamiento', tokens_ia_hoy: 'Tokens IA hoy' };
const FILTROS = [{ valor: 'todas', texto: 'Todas' }, ...Object.entries(ESTADOS_ORG).filter(([k]) => k !== 'en_baja').map(([valor, [texto]]) => ({ valor, texto }))];
const POR_PAGINA = 12;

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();
const puede = (p) => auth.puedePlataforma(p);

const organizaciones = ref([]);
const cargando = ref(false);
const error = ref('');
const busqueda = ref('');
const filtro = ref('todas');
const orden = ref('nombre');
const vista = ref(leerVista());
const paginaActual = ref(1);
const alta = reactive({ abierto: false, nombre: '', nombre_corto: '', email: '', errores: {}, enviando: false });
const motivo = reactive({ abierto: false, org: null, accion: '', texto: '', error: '', enviando: false });
const admins = reactive({ abierto: false, org: null, lista: [], email: '', error: '', enviando: false });
const modulosDe = ref(null); // organización cuyos módulos se editan (solo la plataforma)
const portalEdit = reactive({ abierto: false, org: null, valor: '', error: '', enviando: false });
const app = reactive({ abierto: false, org: null, actual: null, version: '', archivo: null, error: '', enviando: false });
const origen = typeof window !== 'undefined' ? window.location.origin : '';
const faltanMotivo = computed(() => Math.max(0, 10 - (motivo.texto || '').trim().length));
const etiquetaAccion = (a) => ({ activar: 'Activar', suspender: 'Suspender', desactivar: 'Desactivar' })[a] ?? a;

function leerVista() {
    try { return localStorage.getItem('sgsi_cc_vista') === 'tabla' ? 'tabla' : 'tarjetas'; } catch { return 'tarjetas'; }
}
watch(vista, (v) => { try { localStorage.setItem('sgsi_cc_vista', v); } catch { /* preferencia opcional */ } });

const normalizar = (t) => String(t || '').toLocaleLowerCase('es-MX').normalize('NFD').replace(/[̀-ͯ]/g, '');
const conteo = (estado) => (estado === 'todas' ? organizaciones.value.length : organizaciones.value.filter((o) => o.estado === estado).length);
const filtradas = computed(() => {
    const q = normalizar(busqueda.value.trim());
    const lista = organizaciones.value.filter((o) => (filtro.value === 'todas' || o.estado === filtro.value)
        && (!q || normalizar(`${o.nombre} ${o.nombre_corto} ${o.slug}`).includes(q)));
    const por = {
        nombre: (a, b) => a.nombre.localeCompare(b.nombre, 'es'),
        recientes: (a, b) => String(b.creada_en).localeCompare(String(a.creada_en)),
        miembros: (a, b) => (b.estadisticas?.miembros_activos ?? 0) - (a.estadisticas?.miembros_activos ?? 0),
        actividad: (a, b) => String(b.ultima_actividad ?? '').localeCompare(String(a.ultima_actividad ?? '')),
    }[orden.value];
    return [...lista].sort(por);
});
const paginas = computed(() => Math.max(1, Math.ceil(filtradas.value.length / POR_PAGINA)));
const pagina = computed(() => filtradas.value.slice((paginaActual.value - 1) * POR_PAGINA, paginaActual.value * POR_PAGINA));
watch([busqueda, filtro, orden], () => { paginaActual.value = 1; });
watch(paginas, (n) => { if (paginaActual.value > n) paginaActual.value = n; });

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        organizaciones.value = (await plataformaApi.organizaciones()).data.data;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}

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
        toast.exito('Dirección copiada. Puedes abrirla en otra pestaña: cada organización mantiene su propia sesión.');
    } catch {
        toast.error('No se pudo copiar; selecciona la dirección y cópiala manualmente.');
    }
}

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

function abrirAlta() {
    Object.assign(alta, { abierto: true, nombre: '', nombre_corto: '', email: '', errores: {} });
}
// «Crear organización» del menú o «Nueva organización» del resumen: ?nueva=1 abre el alta.
watch(() => route.query.nueva, (v) => {
    if (v === '1' && puede('organizaciones.crear')) {
        abrirAlta();
        router.replace({ name: 'plataforma.organizaciones' });
    }
}, { immediate: true });
async function crear() {
    alta.enviando = true;
    alta.errores = {};
    let creada = null;
    try {
        creada = (await plataformaApi.crear({ nombre: alta.nombre, nombre_corto: alta.nombre_corto || null })).data.data;
    } catch (e) {
        alta.errores = { nombre: errorDe(e, 'nombre'), nombre_corto: errorDe(e, 'nombre_corto') };
        if (!alta.errores.nombre && !alta.errores.nombre_corto) toast.error(mensajeDe(e));
        alta.enviando = false;
        return;
    }
    // Mismo flujo de incorporación de siempre: invitación del primer administrador (opcional aquí).
    if (alta.email.trim()) {
        try {
            await plataformaApi.invitarAdministrador(creada.uuid, alta.email.trim());
            toast.exito('Organización creada e invitación enviada. Actívala para que pueda aceptarla.');
        } catch (e) {
            toast.error(`La organización se creó, pero la invitación no se envió: ${mensajeDe(e)}`);
        }
    } else {
        toast.exito('Organización creada en configuración.');
    }
    alta.enviando = false;
    alta.abierto = false;
    await cargar();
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

useActualizacionAutomatica(cargar);
onMounted(cargar);
</script>

<style scoped>
.plat { display: grid; gap: 20px; }
.plat__cabecera { display: flex; flex-wrap: wrap; gap: 16px; justify-content: space-between; align-items: flex-end; }
.plat h1 { margin: 0 0 4px; font-size: clamp(1.35rem, 1.1rem + 1vw, 1.75rem); letter-spacing: -0.01em; }
.plat__intro { margin: 0; max-width: 70ch; color: var(--text-muted); }
.plat__error { display: flex; gap: 8px; align-items: center; color: var(--c-risk); margin: 0; }
.plat__vacio { color: var(--text-muted); }

.plat__herramientas { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 10px; border-radius: 16px; background: var(--surface); border: 1px solid var(--border); }
.plat__buscar { flex: 1 1 240px; display: flex; align-items: center; gap: 8px; padding: 0 12px; height: 40px; border-radius: 11px; background: var(--bg-subtle); color: var(--text-muted); }
.plat__buscar input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: var(--text); font: inherit; font-size: 14px; }
.plat__buscar:focus-within { box-shadow: var(--focus-ring); }
.plat__filtros { display: flex; flex-wrap: wrap; gap: 4px; }
.plat__filtro { display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 11px; border-radius: 999px; border: 1px solid transparent; background: transparent; color: var(--text-muted); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
.plat__filtro span { font-size: 11px; padding: 0 6px; border-radius: 999px; background: var(--bg-subtle); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.plat__filtro:hover { color: var(--text); }
.plat__filtro--activo { background: var(--c-primary-soft); color: var(--c-primary-strong, var(--c-primary)); border-color: color-mix(in srgb, var(--c-primary) 30%, transparent); }
.plat__orden { height: 36px; padding: 0 10px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; font-size: 13px; }
.plat__vista { display: flex; padding: 3px; border-radius: 10px; background: var(--bg-subtle); }
.plat__vista button { display: grid; place-items: center; width: 32px; height: 30px; border: 0; border-radius: 8px; background: transparent; color: var(--text-muted); cursor: pointer; }
.plat__vista button.activo { background: var(--surface); color: var(--c-primary); box-shadow: var(--shadow-sm); }

.plat__lista { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); }
.org {
    --org: var(--c-primary); position: relative; overflow: hidden; display: grid; gap: 12px; padding: 18px; border-radius: 18px;
    background: var(--surface); border: 1px solid var(--border); box-shadow: var(--shadow-sm); transition: box-shadow 180ms, transform 180ms, border-color 180ms;
}
.org::before { content: ''; position: absolute; inset: 0 0 auto 0; height: 3px; background: linear-gradient(90deg, var(--org), color-mix(in srgb, var(--org) 30%, transparent)); }
.org:hover { box-shadow: var(--shadow-md); border-color: color-mix(in srgb, var(--org) 35%, var(--border)); }
.org__cabeza { display: flex; gap: 12px; align-items: center; }
.org__avatar {
    flex: none; display: grid; place-items: center; width: 46px; height: 46px; border-radius: 13px; overflow: hidden;
    background: color-mix(in srgb, var(--org) 14%, var(--surface)); color: var(--org); font-weight: 800; border: 1px solid color-mix(in srgb, var(--org) 25%, transparent);
}
.org__avatar img { width: 100%; height: 100%; object-fit: contain; background: #fff; padding: 4px; }
.org__titulo { min-width: 0; display: grid; gap: 4px; }
.org__titulo h2 { margin: 0; font-size: 1.02rem; line-height: 1.3; }
.org__meta { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; font-size: 12px; color: var(--text-muted); }
.org__principal { color: var(--c-primary); font-weight: 700; }
.org__motivo { margin: 0; font-size: 13px; color: var(--text-muted); padding: 8px 10px; border-radius: 10px; background: var(--bg-subtle); }
.org__cifras { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 6px; margin: 0; }
.org__cifras div { background: var(--bg-subtle); border-radius: 10px; padding: 7px 9px; }
.org__cifras dt { font-size: 11px; color: var(--text-muted); }
.org__cifras dd { margin: 2px 0 0; font-weight: 700; font-variant-numeric: tabular-nums; font-size: 14px; }
.org__actividad { display: flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: var(--text-muted); }
.org__botones { display: flex; flex-wrap: wrap; gap: 6px; padding-top: 4px; border-top: 1px solid var(--border); }
.org__botones > :first-child { margin-top: 8px; } .org__botones > * { margin-top: 8px; }
.org__acceso { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; color: var(--text-muted); }
.org__acceso-url { flex: 1 1 180px; min-width: 0; overflow-wrap: anywhere; font-family: var(--font-mono, monospace); font-size: 12px; }
.org__mini { border: 1px solid var(--border); background: transparent; color: inherit; border-radius: 8px; padding: 2px 9px; font-size: 12px; cursor: pointer; }
.org__mini:hover { border-color: var(--c-primary); color: var(--c-primary); }

.plat__tabla-envoltura { overflow-x: auto; border-radius: 16px; border: 1px solid var(--border); background: var(--surface); }
.plat__tabla { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.plat__tabla th { text-align: left; font-size: 11.5px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--text-muted); padding: 12px 14px; border-bottom: 1px solid var(--border); white-space: nowrap; }
.plat__tabla td { padding: 12px 14px; border-bottom: 1px solid var(--border); vertical-align: middle; font-variant-numeric: tabular-nums; }
.plat__tabla tbody tr:hover { background: var(--surface-hover); }
.plat__tabla td small { display: block; color: var(--text-muted); font-size: 12px; font-family: var(--font-mono, monospace); }
.plat__tabla-acciones { white-space: nowrap; text-align: right; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }

.plat__paginacion { display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: 13px; color: var(--text-muted); }
.plat__paginacion button { display: inline-flex; align-items: center; gap: 4px; height: 34px; padding: 0 12px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; cursor: pointer; }
.plat__paginacion button:disabled { opacity: 0.45; cursor: default; }

.plat__pasos { margin: 0; padding-left: 1.2em; display: grid; gap: 6px; font-size: var(--text-sm, 14px); color: var(--text-muted); }
.plat__pasos code { overflow-wrap: anywhere; }
.plat__campo { display: grid; gap: 6px; font-weight: 600; font-size: var(--text-sm, 14px); }
.plat__form { display: grid; gap: var(--space-3, 12px); }
.plat__nota { margin: 0; font-size: var(--text-sm, 14px); color: var(--text-muted); }
.plat__admins { list-style: none; padding: 0; margin: 0 0 var(--space-3, 12px); display: grid; gap: 6px; }
.plat__admins li { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }

@media (max-width: 760px) {
    .plat__lista { grid-template-columns: minmax(0, 1fr); }
    .plat__tabla thead { display: none; }
    .plat__tabla, .plat__tabla tbody, .plat__tabla tr, .plat__tabla td { display: block; width: 100%; }
    .plat__tabla tr { padding: 10px 0; border-bottom: 1px solid var(--border); }
    .plat__tabla td { border: 0; padding: 4px 14px; display: flex; justify-content: space-between; gap: 12px; }
    .plat__tabla td[data-etq]::before { content: attr(data-etq); color: var(--text-muted); font-size: 12px; }
    .plat__tabla-acciones { justify-content: flex-start !important; flex-wrap: wrap; }
    .plat__paginacion { flex-wrap: wrap; justify-content: center; }
}
</style>
