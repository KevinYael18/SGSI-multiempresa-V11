<template>
  <AppCard id="dos-factores" titulo="Verificación en dos pasos" subtitulo="Un código de tu celular además de la contraseña" icono="escudo" class="aparecer dos-factores">
    <!-- Estado actual -->
    <p class="dos-factores__estado" :class="activo ? 'dos-factores__estado--ok' : 'dos-factores__estado--off'">
      <AppIcon :name="activo ? 'check' : 'alerta'" :size="16" />
      {{ activo ? 'Activa: al iniciar sesión se pedirá un código de tu app autenticadora.' : 'Desactivada: basta la contraseña para entrar a tu cuenta.' }}
    </p>

    <!-- 1. Confirmar contraseña antes de una acción sensible -->
    <form v-if="fase === 'password'" class="form" novalidate @submit.prevent="continuarConPassword">
      <AppInput v-model="password" label="Contraseña actual" type="password" icono="candado" autocomplete="current-password" requerido autofocus :error="errorCampo" />
      <div class="dos-factores__acciones">
        <AppButton variante="secundaria" @click="reiniciar">Cancelar</AppButton>
        <AppButton type="submit" :variante="accion === 'desactivar' ? 'peligro' : 'primaria'" :cargando="cargando">{{ TEXTO_ACCION[accion] }}</AppButton>
      </div>
    </form>

    <!-- 2. Escanear el QR y confirmar con el primer código -->
    <form v-else-if="fase === 'configurar'" class="form" novalidate @submit.prevent="confirmar">
      <ol class="dos-factores__pasos">
        <li>Instala una app autenticadora (Google Authenticator, Microsoft Authenticator, Authy…).</li>
        <li>Escanea este código QR con la app.</li>
        <li>Escribe el código de 6 dígitos que aparece.</li>
      </ol>
      <img :src="configuracion.qr" alt="Código QR para la app autenticadora" class="dos-factores__qr" width="220" height="220" />
      <p class="dos-factores__secreto">
        ¿No puedes escanear? Escribe esta clave en la app:
        <code>{{ secretoAgrupado }}</code>
      </p>
      <AppInput v-model="codigo" label="Código de 6 dígitos" placeholder="123456" icono="escudo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" requerido autofocus :error="errorCampo" />
      <div class="dos-factores__acciones">
        <AppButton variante="secundaria" @click="reiniciar">Cancelar</AppButton>
        <AppButton type="submit" icono="check" :cargando="cargando">Activar</AppButton>
      </div>
    </form>

    <!-- 3. Códigos de recuperación (se muestran UNA sola vez) -->
    <div v-else-if="fase === 'codigos'">
      <p class="dos-factores__aviso" role="alert">
        <AppIcon name="alerta" :size="16" />
        Guarda estos códigos en un lugar seguro. Cada uno sirve una sola vez si pierdes tu celular. No se volverán a mostrar.
      </p>
      <ul class="dos-factores__codigos" aria-label="Códigos de recuperación">
        <li v-for="c in codigos" :key="c"><code>{{ c }}</code></li>
      </ul>
      <div class="dos-factores__acciones">
        <AppButton variante="secundaria" icono="descargar" @click="descargarCodigos">Descargar .txt</AppButton>
        <AppButton icono="check" @click="terminarCodigos">{{ continuarTrasActivar ? 'Ya los guardé, continuar' : 'Ya los guardé' }}</AppButton>
      </div>
    </div>

    <!-- Reposo -->
    <div v-else class="dos-factores__acciones">
      <AppButton v-if="!activo" icono="escudo" @click="pedirPassword('activar')">Activar verificación en dos pasos</AppButton>
      <template v-else>
        <AppButton variante="secundaria" @click="pedirPassword('regenerar')">Nuevos códigos de recuperación</AppButton>
        <AppButton variante="peligro" @click="pedirPassword('desactivar')">Desactivar</AppButton>
      </template>
    </div>
  </AppCard>
</template>

<script setup>
import { useOrganizacionStore } from '../../stores/organizacion';
import { useAuthStore } from '../../stores/auth';
import { useRouter } from 'vue-router';
const organizacion = useOrganizacionStore();
const auth = useAuthStore();
const router = useRouter();
// La 2FA era OBLIGATORIA (enrolamiento): al guardar los códigos se continúa solo
// (al asistente inicial de una organización nueva o al tablero).
const continuarTrasActivar = ref(false);
import { computed, ref } from 'vue';
import perfilApi from '../../api/perfil';
import { useToastStore } from '../../stores/toast';
import AppCard from '../ui/AppCard.vue';
import AppInput from '../ui/AppInput.vue';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';

defineProps({
    activo: { type: Boolean, default: false },
});
const emit = defineEmits(['cambio']);

const TEXTO_ACCION = { activar: 'Continuar', regenerar: 'Generar códigos', desactivar: 'Desactivar' };
const TAMANO_GRUPO_SECRETO = 4;

const toast = useToastStore();
// fase: 'reposo' | 'password' | 'configurar' | 'codigos'
const fase = ref('reposo');
const accion = ref('activar');
const password = ref('');
const codigo = ref('');
const configuracion = ref({ qr: '', secreto: '' });
const codigos = ref([]);
const cargando = ref(false);
const errorCampo = ref('');

// «ABCD EFGH …»: más fácil de copiar a mano en la app.
const secretoAgrupado = computed(() =>
    (configuracion.value.secreto.match(new RegExp(`.{1,${TAMANO_GRUPO_SECRETO}}`, 'g')) ?? []).join(' ')
);

/** Primer mensaje de validación del backend o el mensaje general del error normalizado (api/http.js). */
function mensajeDe(e) {
    const detalle = Object.values(e?.details ?? {})[0];
    return (Array.isArray(detalle) ? detalle[0] : detalle) || e?.message || 'No se pudo completar la acción.';
}

function terminarCodigos() {
    reiniciar();
    if (continuarTrasActivar.value) {
        continuarTrasActivar.value = false;
        router.push('/'); // el router decide: asistente inicial pendiente → asistente; si no → tablero
    }
}

function reiniciar() {
    fase.value = 'reposo';
    password.value = '';
    codigo.value = '';
    codigos.value = [];
    configuracion.value = { qr: '', secreto: '' };
    errorCampo.value = '';
}

function pedirPassword(nuevaAccion) {
    reiniciar();
    accion.value = nuevaAccion;
    fase.value = 'password';
}

async function ejecutar(tarea) {
    cargando.value = true;
    errorCampo.value = '';
    try {
        await tarea();
    } catch (e) {
        errorCampo.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}

const ACCIONES_CON_PASSWORD = {
    async activar() {
        const { data } = await perfilApi.iniciarDosFactores(password.value);
        password.value = '';
        configuracion.value = { qr: data.data.qr, secreto: data.data.secreto };
        fase.value = 'configurar';
    },
    async regenerar() {
        const { data } = await perfilApi.regenerarCodigosRecuperacion(password.value);
        password.value = '';
        codigos.value = data.data.codigos_recuperacion;
        fase.value = 'codigos';
        toast.exito('Se generaron nuevos códigos; los anteriores ya no sirven.');
    },
    async desactivar() {
        await perfilApi.desactivarDosFactores(password.value);
        reiniciar();
        emit('cambio', false);
        toast.exito('La verificación en dos pasos se desactivó.');
    },
};

function continuarConPassword() {
    return ejecutar(ACCIONES_CON_PASSWORD[accion.value]);
}

function confirmar() {
    return ejecutar(async () => {
        const eraObligatoria = auth.dosFactoresRequerido;
        const { data } = await perfilApi.confirmarDosFactores(codigo.value.trim());
        continuarTrasActivar.value = eraObligatoria;
        codigos.value = data.data.codigos_recuperacion;
        configuracion.value = { qr: '', secreto: '' };
        codigo.value = '';
        fase.value = 'codigos';
        emit('cambio', true);
        toast.exito('Verificación en dos pasos activada.');
        // Relee la sesión: ya no está «2FA pendiente» y la navegación queda libre
        // (p. ej. hacia el asistente inicial de una organización nueva) sin recargar.
        await auth.resolverSesion();
    });
}

function descargarCodigos() {
    const contenido = [
        `${organizacion.nombreCorto} — Códigos de recuperación (verificación en dos pasos)`,
        'Cada código sirve una sola vez. Guárdalos en un lugar seguro.',
        '',
        ...codigos.value,
    ].join('\n');
    const url = URL.createObjectURL(new Blob([contenido], { type: 'text/plain;charset=utf-8' }));
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = `${(organizacion.nombreCorto || 'sgsi').toLowerCase().replace(/[^a-z0-9]+/g, '-')}-codigos-recuperacion.txt`;
    enlace.click();
    URL.revokeObjectURL(url);
}
</script>

<style scoped>
.dos-factores__estado { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 var(--space-4); font-size: var(--text-sm); line-height: 1.5; }
.dos-factores__estado--ok { color: var(--c-success); }
.dos-factores__estado--off { color: var(--text-muted); }
.dos-factores__acciones { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: flex-end; }
.dos-factores__pasos { margin: 0; padding-left: 1.2em; color: var(--text-muted); font-size: var(--text-sm); line-height: 1.6; }
/* Fondo blanco fijo: los lectores de QR fallan con módulos claros sobre fondo oscuro. */
.dos-factores__qr {
    display: block; margin: var(--space-3) auto; padding: var(--space-2);
    background: #fff; border: 1px solid var(--border); border-radius: var(--radius-md);
    max-width: 100%; height: auto;
}
.dos-factores__secreto { margin: 0; font-size: var(--text-xs); color: var(--text-muted); text-align: center; overflow-wrap: anywhere; }
.dos-factores__secreto code, .dos-factores__codigos code { font-family: var(--font-mono); color: var(--text); }
.dos-factores__secreto code { display: block; margin-top: 4px; font-size: var(--text-sm); letter-spacing: 0.05em; }
.dos-factores__aviso { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 var(--space-3); font-size: var(--text-sm); color: var(--c-risk); font-weight: 600; line-height: 1.5; }
.dos-factores__codigos {
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2);
    margin: 0 0 var(--space-4); padding: var(--space-3); list-style: none;
    background: var(--bg-subtle); border: 1px solid var(--border); border-radius: var(--radius-md);
}
.dos-factores__codigos li { text-align: center; font-size: var(--text-sm); }
</style>
