<template>
  <div class="vista">
    <header class="vista__cabecera">
      <div>
        <h1>Operadores de plataforma</h1>
        <p>Integrantes del equipo que administran la plataforma. El alta es <strong>privada</strong>: no hay registro público y no se usa la invitación de las organizaciones. Cada operador necesita la verificación en dos pasos y solo puede hacer lo que permiten sus permisos.</p>
      </div>
      <AppButton icono="mas" @click="abrirAlta">Nuevo operador</AppButton>
    </header>

    <p v-if="error" class="vista__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <section class="ops" :aria-busy="cargando">
      <article v-for="o in operadores" :key="o.uuid" class="op" :class="{ 'op--inactivo': !o.activo }">
        <div class="op__cabeza">
          <UserAvatar :nombre="o.nombre" :size="42" />
          <div class="op__textos">
            <strong>{{ o.nombre }}<span v-if="o.uuid === miUuid" class="op__yo">Tú</span></strong>
            <small>{{ o.email }}</small>
          </div>
          <AppBadge :tono="o.activo ? 'exito' : 'neutral'">{{ o.activo ? 'Habilitado' : 'Deshabilitado' }}</AppBadge>
        </div>
        <ul class="op__datos">
          <li><AppIcon name="candado" :size="14" />{{ o.dos_factores ? 'Verificación en dos pasos activa' : 'Sin verificación en dos pasos (no puede usar el panel)' }}</li>
          <li><AppIcon name="reloj" :size="14" />{{ o.pendiente_de_activar ? 'Aún no crea su contraseña ni ha entrado' : `Último acceso: ${haceCuanto(o.ultimo_acceso)}` }}</li>
          <li><AppIcon name="calendario" :size="14" />Alta: {{ fechaCorta(o.creado_en) }}<template v-if="o.creado_por"> · por {{ o.creado_por }}</template></li>
        </ul>
        <div class="op__permisos">
          <span v-for="p in o.permisos" :key="p" class="op__permiso">{{ nombrePermiso(p) }}</span>
        </div>
        <div class="op__botones">
          <AppButton tamano="sm" variante="secundaria" @click="abrirPermisos(o)">Permisos</AppButton>
          <AppButton v-if="o.activo && o.uuid !== miUuid" tamano="sm" variante="fantasma" @click="confirmando = o">Deshabilitar</AppButton>
          <AppButton v-if="!o.activo" tamano="sm" :cargando="ocupado === o.uuid" @click="habilitar(o)">Habilitar</AppButton>
          <AppButton v-if="o.activo && o.pendiente_de_activar" tamano="sm" variante="fantasma" :cargando="ocupado === o.uuid" @click="reenviarAcceso(o)">Reenviar acceso</AppButton>
          <RouterLink v-if="auth.puedePlataforma('bitacora.ver')" class="op__enlace" :to="{ name: 'plataforma.bitacora', query: { operador: o.uuid } }">Ver sus acciones</RouterLink>
        </div>
      </article>
      <p v-if="!cargando && !operadores.length" class="nota">Sin operadores.</p>
    </section>

    <!-- Alta -->
    <AppModal :abierto="alta.abierto" titulo="Nuevo operador de plataforma" ancho @cerrar="alta.abierto = false">
      <form class="formulario" @submit.prevent="crear">
        <AppInput v-model="alta.nombre" label="Nombre completo" requerido :error="alta.errores.nombre" />
        <AppInput v-model="alta.email" type="email" label="Correo electrónico" requerido :error="alta.errores.email"
                  ayuda="Si ya tiene una cuenta, se le da acceso. Si no, se crea y recibe un enlace para crear su contraseña." />
        <SelectorPermisos v-model="alta.permisos" :catalogo="catalogo" :error="alta.errores.permisos" />
        <p class="nota">Antes de usar el Centro de Control deberá activar la verificación en dos pasos.</p>
      </form>
      <template #footer>
        <AppButton variante="fantasma" @click="alta.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="alta.enviando" :disabled="!alta.permisos.length" @click="crear">Dar de alta</AppButton>
      </template>
    </AppModal>

    <!-- Permisos -->
    <AppModal :abierto="permisos.abierto" :titulo="`Permisos: ${permisos.op?.nombre ?? ''}`" ancho @cerrar="permisos.abierto = false">
      <SelectorPermisos v-model="permisos.lista" :catalogo="catalogo" :error="permisos.error" />
      <template #footer>
        <AppButton variante="fantasma" @click="permisos.abierto = false">Cancelar</AppButton>
        <AppButton :cargando="permisos.enviando" :disabled="!permisos.lista.length" @click="guardarPermisos">Guardar permisos</AppButton>
      </template>
    </AppModal>

    <!-- Confirmar deshabilitar -->
    <AppModal :abierto="Boolean(confirmando)" titulo="Deshabilitar operador" @cerrar="confirmando = null">
      <p class="nota"><strong>{{ confirmando?.nombre }}</strong> perderá el acceso al Centro de Control en su siguiente petición. Su cuenta y su historial se conservan; puedes habilitarlo de nuevo.</p>
      <template #footer>
        <AppButton variante="fantasma" @click="confirmando = null">Volver</AppButton>
        <AppButton variante="peligro" :cargando="ocupado === confirmando?.uuid" @click="deshabilitar(confirmando)">Deshabilitar</AppButton>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import plataformaApi from '../../api/plataforma';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppModal from '../../components/ui/AppModal.vue';
import UserAvatar from '../../components/ui/UserAvatar.vue';
import SelectorPermisos from '../../components/plataforma/SelectorPermisos.vue';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import { errorDe, fechaCorta, haceCuanto, mensajeDe } from '../../composables/usePlataforma';

/** Centro de Control · Operadores de plataforma (permiso operadores.gestionar; la API lo exige). */
const auth = useAuthStore();
const toast = useToastStore();
const operadores = ref([]);
const catalogo = ref([]);
const cargando = ref(false);
const error = ref('');
const ocupado = ref(null);
const confirmando = ref(null);
const alta = reactive({ abierto: false, nombre: '', email: '', permisos: [], errores: {}, enviando: false });
const permisos = reactive({ abierto: false, op: null, lista: [], error: '', enviando: false });
const miUuid = computed(() => auth.usuario?.uuid);
const nombrePermiso = (clave) => catalogo.value.find((p) => p.clave === clave)?.nombre ?? clave;

async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
        const { data } = await plataformaApi.operadores();
        operadores.value = data.data;
        catalogo.value = data.permisos;
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}
function abrirAlta() {
    Object.assign(alta, { abierto: true, nombre: '', email: '', permisos: [], errores: {} });
}
async function crear() {
    alta.enviando = true;
    alta.errores = {};
    try {
        const { data } = await plataformaApi.crearOperador({ nombre: alta.nombre, email: alta.email, permisos: alta.permisos });
        alta.abierto = false;
        toast.exito(data.cuenta_nueva
            ? `Operador creado. ${alta.email} recibió un enlace para crear su contraseña.`
            : 'Operador creado con su cuenta existente.');
        await cargar();
    } catch (e) {
        alta.errores = { nombre: errorDe(e, 'nombre'), email: errorDe(e, 'email'), permisos: errorDe(e, 'permisos') || errorDe(e, 'permisos.0') };
        if (!Object.values(alta.errores).some(Boolean)) toast.error(mensajeDe(e));
    } finally {
        alta.enviando = false;
    }
}
function abrirPermisos(o) {
    Object.assign(permisos, { abierto: true, op: o, lista: [...o.permisos], error: '' });
}
async function guardarPermisos() {
    permisos.enviando = true;
    permisos.error = '';
    try {
        await plataformaApi.permisosOperador(permisos.op.uuid, permisos.lista);
        permisos.abierto = false;
        toast.exito('Permisos actualizados.');
        await cargar();
        if (permisos.op.uuid === miUuid.value) await auth.resolverSesion();
    } catch (e) {
        permisos.error = errorDe(e, 'operador') || errorDe(e, 'permisos') || mensajeDe(e);
    } finally {
        permisos.enviando = false;
    }
}
async function deshabilitar(o) {
    ocupado.value = o.uuid;
    try {
        await plataformaApi.deshabilitarOperador(o.uuid);
        toast.exito(`${o.nombre} ya no tiene acceso al Centro de Control.`);
        confirmando.value = null;
        await cargar();
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}
async function reenviarAcceso(o) {
    ocupado.value = o.uuid;
    try {
        await plataformaApi.reenviarAccesoOperador(o.uuid);
        toast.exito(`Se envió de nuevo a ${o.email} el enlace para crear su contraseña.`);
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}
async function habilitar(o) {
    ocupado.value = o.uuid;
    try {
        await plataformaApi.habilitarOperador(o.uuid);
        toast.exito(`${o.nombre} vuelve a tener acceso.`);
        await cargar();
    } catch (e) {
        toast.error(mensajeDe(e));
    } finally {
        ocupado.value = null;
    }
}
onMounted(cargar);
</script>

<style scoped src="./centroControl.css"></style>
<style scoped>
.ops { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); }
.op { display: grid; gap: 12px; padding: 18px; border-radius: 18px; background: var(--surface); border: 1px solid var(--border); box-shadow: var(--shadow-sm); }
.op--inactivo { opacity: 0.72; }
.op__cabeza { display: flex; align-items: center; gap: 12px; }
.op__textos { display: grid; min-width: 0; flex: 1; }
.op__textos strong { display: flex; align-items: center; gap: 8px; }
.op__textos small { color: var(--text-muted); overflow-wrap: anywhere; }
.op__yo { font-size: 10.5px; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: var(--c-primary-soft); color: var(--c-primary); }
.op__datos { list-style: none; margin: 0; padding: 0; display: grid; gap: 5px; font-size: 13px; color: var(--text-muted); }
.op__datos li { display: flex; gap: 7px; align-items: center; }
.op__permisos { display: flex; flex-wrap: wrap; gap: 6px; }
.op__permiso { font-size: 12px; padding: 3px 9px; border-radius: 999px; background: var(--bg-subtle); color: var(--text); border: 1px solid var(--border); }
.op__botones { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding-top: 10px; border-top: 1px solid var(--border); }
.op__enlace { margin-left: auto; font-size: 13px; font-weight: 600; color: var(--c-primary); text-decoration: none; }
@media (max-width: 640px) { .ops { grid-template-columns: minmax(0, 1fr); } }
</style>
