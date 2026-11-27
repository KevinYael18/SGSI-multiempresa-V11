<template>
  <div>
    <div class="encabezado">
      <h1>Usuarios</h1>
      <div class="encabezado__acciones">
        <AppButton variante="secundaria" icono="correo" @click="abrirInvitacion">Invitar persona</AppButton>
        <AppButton icono="mas" @click="abrirModalCreacion">Nuevo usuario</AppButton>
      </div>
    </div>

    <!-- Multiempresa F2 (ADR-21): validaciones de identidad pendientes para recuperar la 2FA. -->
    <section v-if="recuperaciones.length" class="recuperaciones" aria-label="Solicitudes de recuperación de la verificación en dos pasos">
      <h2>Validar identidad para recuperar la verificación en dos pasos</h2>
      <p class="form__nota">Confirma por un medio confiable que la persona realmente perdió su app. Tu validación no desactiva nada: tras 24 horas un operador de la plataforma completa la recuperación.</p>
      <ul class="recuperaciones__lista">
        <li v-for="r in recuperaciones" :key="r.uuid">
          <span><strong>{{ r.usuario.nombre }}</strong> · {{ r.usuario.email }}</span>
          <AppButton tamano="sm" variante="secundaria" icono="escudo" :cargando="atestiguando === r.uuid" @click="atestiguar(r)">Validar identidad</AppButton>
        </li>
      </ul>
    </section>

    <AppTable :columnas="columnas" :filas="usuarios" :cargando="cargando" :paginacion="meta" @cambiar-pagina="cambiarPagina">
      <template #col-estado="{ fila }">
        <div class="estado-cuenta">
          <AppBadge :tono="estadoDe(fila).tono">{{ estadoDe(fila).texto }}</AppBadge>
          <span v-if="fila.suspension" class="estado-cuenta__detalle" :title="fila.suspension.motivo || ''">
            <template v-if="fila.suspension.desde">Desde {{ formatearFecha(fila.suspension.desde) }}</template>
            <template v-else>Suspendida antes del registro de fechas</template>
            <template v-if="fila.suspension.por"> · por {{ fila.suspension.por }}</template>
            <template v-if="fila.suspension.motivo"><br>Motivo: {{ fila.suspension.motivo }}</template>
          </span>
        </div>
      </template>
      <template #col-acciones="{ fila }">
        <div class="acciones-fila">
          <AppButton tamano="sm" variante="secundaria" icono="editar" @click="abrirModalEdicion(fila)">Editar</AppButton>
          <AppButton
            v-if="fila.estado_membresia !== 'revocada'"
            tamano="sm"
            :variante="fila.estado_membresia === 'activa' ? 'peligro' : 'secundaria'"
            :disabled="fila.uuid === auth.usuario?.uuid"
            @click="alternarEstado(fila)"
          >
            {{ fila.estado_membresia === 'activa' ? 'Suspender' : 'Reactivar' }}
          </AppButton>
          <AppButton
            v-if="fila.estado_membresia !== 'revocada' && fila.uuid !== auth.usuario?.uuid"
            tamano="sm"
            variante="secundaria"
            @click="revocacion.fila = fila"
          >
            Revocar
          </AppButton>
        </div>
      </template>
      <template #vacio>
        <EmptyState texto="No hay usuarios registrados." />
      </template>
    </AppTable>

    <AppModal :abierto="!!suspension.fila" titulo="Suspender en esta organización" @cerrar="suspension.fila = null">
      <form class="form" @submit.prevent="confirmarSuspension">
        <p class="form__nota">
          <strong>{{ suspension.fila?.nombre }}</strong> perderá el acceso a esta organización en su siguiente acción,
          hasta que la reactives. Su cuenta y su acceso a otras organizaciones no cambian, y sus datos se conservan.
        </p>
        <AppInput v-model="suspension.motivo" label="Motivo (opcional, queda en la bitácora)" maxlength="255" placeholder="Ej. Baja temporal, equipo extraviado…" />
        <div class="acciones-modal">
          <AppButton type="button" variante="secundaria" @click="suspension.fila = null">Cancelar</AppButton>
          <AppButton type="submit" variante="peligro" :cargando="suspension.enviando">Suspender</AppButton>
        </div>
      </form>
    </AppModal>

    <AppModal :abierto="!!revocacion.fila" titulo="Revocar membresía" @cerrar="revocacion.fila = null">
      <form class="form" @submit.prevent="confirmarRevocacion">
        <p class="form__nota">
          <strong>{{ revocacion.fila?.nombre }}</strong> dejará de ser miembro de esta organización. Su historial se conserva
          y puedes volver a invitarla más adelante. Su cuenta y otras organizaciones no cambian.
        </p>
        <AppInput v-model="revocacion.motivo" label="Motivo (opcional, queda en la bitácora)" maxlength="255" />
        <div class="acciones-modal">
          <AppButton type="button" variante="secundaria" @click="revocacion.fila = null">Cancelar</AppButton>
          <AppButton type="submit" variante="peligro" :cargando="revocacion.enviando">Revocar</AppButton>
        </div>
      </form>
    </AppModal>

    <AppModal :abierto="invitacion.abierta" titulo="Invitar persona" @cerrar="invitacion.abierta = false">
      <form class="form" @submit.prevent="enviarInvitacion">
        <p class="form__nota">Úsalo para sumar a alguien que ya tiene cuenta en otra organización o para que la persona cree su propia contraseña. Recibirá un enlace válido por 7 días.</p>
        <AppInput v-model="invitacion.email" type="email" label="Correo" requerido />
        <AppSelect v-model="invitacion.rol_id" label="Rol en esta organización" requerido placeholder="Seleccione un rol…" :opciones="opcionesRoles" />
        <AppButton type="submit" :cargando="invitacion.enviando" style="width:100%">Enviar invitación</AppButton>
      </form>
    </AppModal>

    <AppModal :abierto="modalAbierto" titulo="Nuevo usuario" @cerrar="modalAbierto = false">
      <form class="form" @submit.prevent="crear">
        <AppInput v-model="nuevo.nombre" label="Nombre completo" requerido />
        <AppInput v-model="nuevo.email" type="email" label="Correo institucional" requerido />
        <AppInput v-model="nuevo.password" type="password" label="Contraseña (mínimo 12 caracteres)" requerido ayuda="Solo tú la verás una vez; comunícasela al usuario por un canal seguro." />
        <AppSelect v-model="nuevo.rol_id" label="Rol" requerido placeholder="Seleccione un rol…" :opciones="opcionesRoles" />
        <AppButton type="submit" :cargando="creando" style="width:100%">Crear usuario</AppButton>
      </form>
    </AppModal>

    <AppModal :abierto="modalEdicion" titulo="Editar usuario" @cerrar="modalEdicion = false">
      <form class="form" @submit.prevent="guardarEdicion">
        <AppInput v-model="edicion.nombre" label="Nombre completo" requerido />
        <AppInput v-model="edicion.email" type="email" label="Correo institucional" requerido />
        <AppInput v-model="edicion.password" type="password" label="Nueva contraseña (opcional)" ayuda="Déjalo vacío para no cambiarla." />
        <AppSelect v-model="edicion.rol_id" label="Rol" requerido :opciones="opcionesRoles" />
        <AppButton type="submit" :cargando="guardando" style="width:100%">Guardar cambios</AppButton>
      </form>
    </AppModal>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import usuariosApi from '../../api/usuarios';
import rolesApi from '../../api/roles';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import AppTable from '../../components/ui/AppTable.vue';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppModal from '../../components/ui/AppModal.vue';
import EmptyState from '../../components/ui/EmptyState.vue';

const columnas = [
    { key: 'nombre', label: 'Nombre' },
    { key: 'email', label: 'Correo' },
    { key: 'rol', label: 'Rol', width: '160px' },
    { key: 'estado', label: 'Estado', width: '220px' },
    { key: 'acciones', label: '', width: '300px' },
];

const auth = useAuthStore();
const toast = useToastStore();

const usuarios = ref([]);
const meta = ref(null);
const pagina = ref(1);
const cargando = ref(false);
const opcionesRoles = ref([]);

const modalAbierto = ref(false);
const creando = ref(false);
const modalEdicion = ref(false);
const guardando = ref(false);
const usuarioEditando = ref(null);

const nuevo = reactive({ nombre: '', email: '', password: '', rol_id: '' });
const edicion = reactive({ nombre: '', email: '', password: '', rol_id: '' });

async function cargarRoles() {
    try {
        const { data } = await rolesApi.listar();
        opcionesRoles.value = data.data.map((r) => ({ value: r.id, label: r.nombre }));
    } catch (e) {
        toast.error('No se pudo cargar el catálogo de roles.');
    }
}

function abrirModalCreacion() {
    Object.assign(nuevo, { nombre: '', email: '', password: '', rol_id: '' });
    modalAbierto.value = true;
}

function abrirModalEdicion(fila) {
    usuarioEditando.value = fila;
    edicion.nombre = fila.nombre;
    edicion.email = fila.email;
    edicion.password = '';
    // F2: el rol es el de la membresía en esta organización (por id, no por nombre).
    edicion.rol_id = fila.rol_id ?? opcionesRoles.value.find((r) => r.label === fila.rol)?.value ?? '';
    modalEdicion.value = true;
}

function cambiarPagina(nuevaPagina) {
    pagina.value = nuevaPagina;
    cargar();
}

async function cargar() {
    cargando.value = true;
    try {
        const { data } = await usuariosApi.listar({ page: pagina.value });
        usuarios.value = data.data;
        meta.value = data.meta;
    } catch (e) {
        toast.error(e.message);
    } finally {
        cargando.value = false;
    }
}

async function crear() {
    creando.value = true;
    try {
        await usuariosApi.crear(nuevo);
        toast.exito('Usuario creado.');
        modalAbierto.value = false;
        await cargar();
    } catch (e) {
        toast.error(e.message);
    } finally {
        creando.value = false;
    }
}

async function guardarEdicion() {
    guardando.value = true;
    try {
        const payload = { ...edicion };
        if (!payload.password) delete payload.password;
        await usuariosApi.actualizar(usuarioEditando.value.uuid, payload);
        toast.exito('Usuario actualizado.');
        modalEdicion.value = false;
        await cargar();
    } catch (e) {
        toast.error(e.details?.usuario?.[0] || e.details?.rol_id?.[0] || e.message);
    } finally {
        guardando.value = false;
    }
}

const suspension = reactive({ fila: null, motivo: '', enviando: false });
const revocacion = reactive({ fila: null, motivo: '', enviando: false });
const invitacion = reactive({ abierta: false, email: '', rol_id: '', enviando: false });
const recuperaciones = ref([]);
const atestiguando = ref(null);

/** Estado mostrado: la cuenta global suspendida (operador) prevalece sobre la membresía. */
function estadoDe(fila) {
    if (fila.estado !== 'activo') return { tono: 'riesgo', texto: 'Cuenta suspendida' };
    if (fila.estado_membresia === 'revocada') return { tono: 'neutral', texto: 'Revocado' };
    if (fila.estado_membresia === 'suspendida') return { tono: 'riesgo', texto: 'Suspendido aquí' };
    return { tono: 'exito', texto: 'Activo' };
}

async function confirmarRevocacion() {
    revocacion.enviando = true;
    try {
        await usuariosApi.revocar(revocacion.fila.uuid, revocacion.motivo.trim() || null);
        toast.exito('Membresía revocada.');
        revocacion.fila = null;
        await cargar();
    } catch (e) {
        toast.error(e.details?.usuario?.[0] || e.message);
    } finally {
        revocacion.enviando = false;
    }
}

function abrirInvitacion() {
    Object.assign(invitacion, { abierta: true, email: '', rol_id: '', enviando: false });
}

async function enviarInvitacion() {
    invitacion.enviando = true;
    try {
        const { data } = await usuariosApi.invitar(invitacion.email, invitacion.rol_id);
        toast.exito(data.mensaje || 'Invitación enviada.');
        invitacion.abierta = false;
    } catch (e) {
        toast.error(e.details?.rol_id?.[0] || e.message);
    } finally {
        invitacion.enviando = false;
    }
}

async function cargarRecuperaciones() {
    try {
        const { data } = await usuariosApi.recuperaciones2fa();
        recuperaciones.value = data.data;
    } catch {
        recuperaciones.value = []; // sin permiso o sin solicitudes: la sección no se muestra
    }
}

async function atestiguar(solicitud) {
    atestiguando.value = solicitud.uuid;
    try {
        const { data } = await usuariosApi.atestiguarRecuperacion2fa(solicitud.uuid);
        toast.exito(data.mensaje || 'Identidad validada.');
        await cargarRecuperaciones();
    } catch (e) {
        toast.error(e.message);
    } finally {
        atestiguando.value = null;
    }
}

function formatearFecha(iso) {
    return iso ? new Date(iso).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '';
}

async function confirmarSuspension() {
    suspension.enviando = true;
    try {
        await usuariosApi.suspender(suspension.fila.uuid, suspension.motivo.trim() || null);
        toast.exito('Membresía suspendida. La persona perdió el acceso a esta organización.');
        suspension.fila = null;
        await cargar();
    } catch (e) {
        toast.error(e.details?.usuario?.[0] || e.message);
    } finally {
        suspension.enviando = false;
    }
}

async function alternarEstado(fila) {
    // Suspender pide confirmación y motivo; reactivar es directo.
    if (fila.estado_membresia === 'activa') {
        Object.assign(suspension, { fila, motivo: '', enviando: false });
        return;
    }
    try {
        await usuariosApi.suspender(fila.uuid);
        toast.exito('Membresía reactivada.');
        await cargar();
    } catch (e) {
        toast.error(e.message);
    }
}

onMounted(() => {
    cargar();
    cargarRoles();
    cargarRecuperaciones();
});
</script>

<style scoped>
.estado-cuenta { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; }
.estado-cuenta__detalle { font-size: var(--text-xs); color: var(--text-muted); line-height: 1.4; overflow-wrap: anywhere; }
.acciones-modal { display: flex; justify-content: flex-end; gap: var(--space-3); flex-wrap: wrap; }
.encabezado__acciones { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.recuperaciones { margin-bottom: var(--space-4); padding: var(--space-4); border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface); }
.recuperaciones h2 { font-size: var(--text-base, 1rem); margin: 0 0 var(--space-2); }
.recuperaciones__lista { list-style: none; margin: var(--space-3) 0 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); }
.recuperaciones__lista li { display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); flex-wrap: wrap; overflow-wrap: anywhere; }

.acciones-fila { display: flex; gap: var(--space-2); flex-wrap: wrap; justify-content: flex-end; }
@media (min-width: 721px) { .acciones-fila { justify-content: flex-start; } }
</style>
