<template>
  <div class="marca">
    <div v-if="cargando" class="marca__cargando" aria-busy="true">
      <div class="skeleton" style="height: 180px" /><div class="skeleton" style="height: 300px" />
    </div>

    <template v-else-if="estado">
      <!-- 1. Logotipo -->
      <section class="marca__bloque">
        <header class="marca__titulo">
          <span class="marca__paso">1</span>
          <div><h3>Logotipo</h3><p>El sistema analiza sus colores reales. Nada se aplica hasta que lo confirmes.</p></div>
        </header>
        <div class="marca__logo">
          <label class="marca__soltar" :class="{ 'marca__soltar--activo': arrastrando }"
                 @dragover.prevent="arrastrando = true" @dragleave="arrastrando = false" @drop.prevent="soltar">
            <input ref="selector" type="file" accept="image/png,image/jpeg,image/webp" class="visually-hidden" @change="elegir" />
            <img v-if="logoMostrado" :src="logoMostrado" alt="Logotipo de la organización" class="marca__logo-img" />
            <img v-else src="../../assets/logo-uptex-completo.png" alt="Logotipo inicial" class="marca__logo-img" />
            <span class="marca__soltar-texto">
              <AppIcon name="camara" :size="16" />
              {{ analizando ? 'Analizando colores…' : 'Arrastra tu logotipo o haz clic para elegirlo' }}
            </span>
            <small>PNG, JPG o WebP · máx. {{ estado.limites.max_mb }} MB · {{ estado.limites.lado_min }}–{{ estado.limites.lado_max }} px. SVG no se admite por seguridad.</small>
          </label>

          <div v-if="analisis" class="marca__analisis" aria-live="polite">
            <strong>Colores detectados</strong>
            <ul class="marca__muestras">
              <li v-for="c in analisis.colores" :key="c.hex">
                <span class="marca__muestra" :style="{ background: c.hex }" />
                <code>{{ c.hex }}</code>
                <span>{{ Math.round(c.proporcion * 100) }} %</span>
              </li>
            </ul>
            <p class="marca__nota">
              Fondo: {{ textoFondo }}.
              <template v-if="analisis.es_monocromatico"> Logo monocromo.</template>
              <template v-if="analisis.logo_oscuro"> En modo oscuro se mostrará sobre una placa clara.</template>
            </p>
            <ul v-if="analisis.reglas?.length" class="marca__reglas">
              <li v-for="r in analisis.reglas" :key="r">{{ r }}</li>
            </ul>
          </div>
        </div>
      </section>

      <!-- 2. Paleta y estilo -->
      <section class="marca__bloque">
        <header class="marca__titulo">
          <span class="marca__paso">2</span>
          <div><h3>Paleta y estilo</h3><p>Ajusta la propuesta. Los colores de estado (éxito, advertencia, peligro) no cambian con la marca.</p></div>
        </header>
        <div class="marca__colores">
          <label v-for="campo in CAMPOS_COLOR" :key="campo.clave" class="marca__color">
            <span>{{ campo.etiqueta }}</span>
            <span class="marca__color-entrada">
              <input type="color" :value="colores[campo.clave]" :aria-label="`${campo.etiqueta} (selector)`" @input="cambiarColor(campo.clave, $event.target.value)" />
              <input type="text" :value="colores[campo.clave]" maxlength="7" spellcheck="false" :aria-label="`${campo.etiqueta} en hexadecimal`"
                     @change="cambiarColor(campo.clave, $event.target.value)" />
            </span>
            <small>{{ campo.ayuda }}</small>
          </label>
        </div>

        <div class="marca__presets" role="radiogroup" aria-label="Estilo visual">
          <button v-for="(nombre, clave) in estado.presets" :key="clave" type="button" role="radio" class="marca__preset"
                  :aria-checked="preset === clave" :class="{ 'marca__preset--activo': preset === clave }" @click="cambiarPreset(clave)">
            {{ nombre }}
          </button>
        </div>

        <details class="marca__agua">
          <summary>Marca de agua de los PDF</summary>
          <label>Opacidad: {{ Math.round(marcaAgua.opacidad * 100) }} %
            <input v-model.number="marcaAgua.opacidad" type="range" min="0.02" max="0.2" step="0.01" @change="marcarCambios" /></label>
          <label>Tamaño: {{ marcaAgua.tamano }} % del ancho
            <input v-model.number="marcaAgua.tamano" type="range" min="20" max="80" step="5" @change="marcarCambios" /></label>
          <p class="marca__nota">Se usa el logo en versión «documento». También puedes desactivarla en Preferencias.</p>
        </details>
      </section>

      <!-- 3. Vista previa y accesibilidad -->
      <section class="marca__bloque">
        <header class="marca__titulo">
          <span class="marca__paso">3</span>
          <div><h3>Vista previa</h3><p>Compara la identidad actual con la nueva antes de aplicarla.</p></div>
          <div class="marca__modos" role="group" aria-label="Modo de la vista previa">
            <button type="button" :aria-pressed="modo === 'claro'" @click="modo = 'claro'"><AppIcon name="sol" :size="14" /> Claro</button>
            <button type="button" :aria-pressed="modo === 'oscuro'" @click="modo = 'oscuro'"><AppIcon name="luna" :size="14" /> Oscuro</button>
          </div>
        </header>
        <div class="marca__comparar">
          <figure>
            <figcaption>Actual</figcaption>
            <VistaPreviaMarca :tokens="tokensActuales" :modo="modo" :logo="logoActual" :logo-oscuro="organizacion.logoOscuro" :nombre="organizacion.nombreCorto" />
          </figure>
          <figure>
            <figcaption>Nueva <AppBadge v-if="hayCambios" tono="advertencia">sin aplicar</AppBadge></figcaption>
            <VistaPreviaMarca v-if="tokensPrevios" :tokens="tokensPrevios" :modo="modo" :logo="logoMostrado" :logo-oscuro="Boolean(analisis?.logo_oscuro)" :nombre="organizacion.nombreCorto" />
          </figure>
        </div>

        <div v-if="tokensPrevios" class="marca__contraste">
          <strong>Legibilidad (WCAG)</strong>
          <ul>
            <li v-for="p in tokensPrevios.contraste" :key="p.par" :class="p.cumple ? 'ok' : 'falla'">
              <span class="marca__icono-estado" aria-hidden="true"><AppIcon :name="p.cumple ? 'check' : 'alerta'" :size="14" /></span>
              <span class="marca__par">
                <span class="marca__chip-contraste" :style="{ color: p.frente, background: p.fondo }">Aa</span>
                {{ p.par }}
              </span>
              <span class="marca__relacion">{{ p.relacion }}:1 · {{ p.cumple ? 'cumple' : 'no cumple' }} (mín. {{ p.minimo }}:1)</span>
            </li>
          </ul>
          <ul v-if="tokensPrevios.ajustes?.length" class="marca__ajustes">
            <li v-for="a in tokensPrevios.ajustes" :key="a"><AppIcon name="info" :size="14" /> {{ a }}</li>
          </ul>
        </div>
      </section>

      <footer class="marca__pie">
        <AppButton variante="fantasma" icono="historial" @click="verHistorial">Historial</AppButton>
        <AppButton v-if="estado.activa" variante="fantasma" @click="confirmar = 'restablecer'">Restablecer identidad inicial</AppButton>
        <span class="marca__espacio" />
        <AppButton v-if="estado.borrador || hayCambios" variante="secundaria" :cargando="ocupado === 'descartar'" @click="descartar">Descartar</AppButton>
        <AppButton icono="check" :disabled="!puedeAplicar" :cargando="ocupado === 'aplicar'" @click="confirmar = 'aplicar'">Aplicar en toda la plataforma</AppButton>
      </footer>
    </template>

    <AppModal :abierto="confirmar === 'aplicar'" titulo="Aplicar identidad visual" @cerrar="confirmar = null">
      <p>La nueva identidad se aplicará de inmediato en la interfaz de todos los usuarios, en los PDF, en los Excel y en los correos.</p>
      <p class="marca__nota">Queda registrada en la bitácora y puedes volver a la versión anterior desde el historial.</p>
      <template #footer>
        <AppButton variante="secundaria" @click="confirmar = null">Cancelar</AppButton>
        <AppButton icono="check" :cargando="ocupado === 'aplicar'" @click="aplicar">Aplicar</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="confirmar === 'restablecer'" titulo="Restablecer identidad inicial" @cerrar="confirmar = null">
      <p>Se volverá a la identidad visual inicial de la plataforma. La versión actual queda en el historial.</p>
      <template #footer>
        <AppButton variante="secundaria" @click="confirmar = null">Cancelar</AppButton>
        <AppButton variante="peligro" :cargando="ocupado === 'restablecer'" @click="restablecer">Restablecer</AppButton>
      </template>
    </AppModal>

    <AppModal :abierto="historialAbierto" titulo="Historial de identidad visual" @cerrar="historialAbierto = false">
      <EmptyState v-if="!historial.length" texto="Todavía no se ha aplicado ninguna identidad propia." />
      <ul v-else class="marca__historial">
        <li v-for="v in historial" :key="v.id">
          <span class="marca__historial-colores">
            <span v-for="c in [v.colores.primario, v.colores.secundario, v.colores.acento]" :key="c" class="marca__muestra" :style="{ background: c }" />
          </span>
          <span><strong>Versión {{ v.version }}</strong> · {{ estado.presets[v.preset] || v.preset }}<br />
            <small>{{ formatearFecha(v.aplicada_en) }}{{ v.autor ? ` · ${v.autor}` : '' }}</small></span>
          <AppBadge v-if="v.estado === 'activa'" tono="exito">activa</AppBadge>
          <AppButton v-else tamano="sm" variante="secundaria" :cargando="ocupado === `revertir-${v.id}`" @click="revertir(v)">Restaurar</AppButton>
        </li>
      </ul>
    </AppModal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import organizacionApi from '../../api/organizacion';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useToastStore } from '../../stores/toast';
import AppButton from '../ui/AppButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import AppBadge from '../ui/AppBadge.vue';
import AppModal from '../ui/AppModal.vue';
import EmptyState from '../ui/EmptyState.vue';
import VistaPreviaMarca from './VistaPreviaMarca.vue';

const emit = defineEmits(['aplicada']);
const organizacion = useOrganizacionStore();
const toast = useToastStore();

const CAMPOS_COLOR = [
    { clave: 'primario', etiqueta: 'Primario', ayuda: 'Botones, enlaces y elementos activos.' },
    { clave: 'secundario', etiqueta: 'Secundario', ayuda: 'Detalles, gráficas y franjas.' },
    { clave: 'acento', etiqueta: 'Acento', ayuda: 'Toques decorativos de la marca.' },
];
const HEX = /^#[0-9a-fA-F]{6}$/;

const cargando = ref(true);
const estado = ref(null);
const colores = reactive({ primario: '#0A7A3D', secundario: '#7AB51D', acento: '#C8102E' });
const preset = ref('automatica');
const marcaAgua = reactive({ opacidad: 0.05, tamano: 55 });
const tokensPrevios = ref(null);
const hayCambios = ref(false);
const analizando = ref(false);
const arrastrando = ref(false);
const ocupado = ref(null);
const confirmar = ref(null);
const modo = ref('claro');
const historial = ref([]);
const historialAbierto = ref(false);
const selector = ref(null);
let temporizador = null;

const fuente = computed(() => estado.value?.borrador ?? estado.value?.activa ?? null);
const analisis = computed(() => fuente.value?.analisis ?? null);
const logoMostrado = computed(() => fuente.value?.logos?.principal ?? null);
const logoActual = computed(() => estado.value?.activa?.logos?.principal ?? null);
const tokensActuales = computed(() => estado.value?.activa?.tokens ?? estado.value?.inicial.tokens ?? { claro: {}, oscuro: {}, comunes: {} });
const puedeAplicar = computed(() => (Boolean(estado.value?.borrador) || hayCambios.value) && ocupado.value === null);
const textoFondo = computed(() => ({ transparente: 'transparente', claro: `claro (${analisis.value?.fondo?.hex})`, oscuro: `oscuro (${analisis.value?.fondo?.hex})`, ninguno: 'sin fondo uniforme' }[analisis.value?.fondo?.tipo] ?? '—'));

function sincronizar(marca) {
    const base = marca ?? { colores: estado.value.inicial.colores, preset: 'automatica', marca_agua: { opacidad: 0.05, tamano: 55 }, tokens: estado.value.inicial.tokens };
    Object.assign(colores, base.colores);
    preset.value = base.preset;
    Object.assign(marcaAgua, base.marca_agua ?? { opacidad: 0.05, tamano: 55 });
    tokensPrevios.value = base.tokens;
    hayCambios.value = false;
}

async function cargar() {
    cargando.value = true;
    try {
        const { data } = await organizacionApi.marca();
        estado.value = data.data;
        sincronizar(data.data.borrador ?? data.data.activa);
    } catch (e) {
        toast.error(e.message);
    } finally {
        cargando.value = false;
    }
}

function marcarCambios() {
    hayCambios.value = true;
}

/** Vista previa en vivo: el backend calcula los tokens (misma regla que al aplicar). */
function previsualizar() {
    clearTimeout(temporizador);
    temporizador = setTimeout(async () => {
        try {
            const { data } = await organizacionApi.previsualizar({ colores: { ...colores }, preset: preset.value });
            tokensPrevios.value = data.data;
        } catch (e) {
            toast.error(e.message);
        }
    }, 250);
}

function cambiarColor(clave, valor) {
    const hex = String(valor).trim().toUpperCase();
    if (!HEX.test(hex)) {
        toast.error('Usa un color hexadecimal de 6 dígitos, por ejemplo #0A7A3D.');
        return;
    }
    colores[clave] = hex;
    marcarCambios();
    previsualizar();
}

function cambiarPreset(clave) {
    preset.value = clave;
    marcarCambios();
    previsualizar();
}

function elegir(evento) {
    const [archivo] = evento.target.files ?? [];
    if (archivo) subir(archivo);
    evento.target.value = '';
}

function soltar(evento) {
    arrastrando.value = false;
    const [archivo] = evento.dataTransfer?.files ?? [];
    if (archivo) subir(archivo);
}

async function subir(archivo) {
    analizando.value = true;
    try {
        const { data } = await organizacionApi.analizarLogo(archivo);
        estado.value = { ...estado.value, borrador: data.data };
        sincronizar(data.data);
        toast.exito(data.mensaje);
    } catch (e) {
        toast.error(e.details?.logo?.[0] ?? e.message);
    } finally {
        analizando.value = false;
    }
}

async function guardarBorrador() {
    const { data } = await organizacionApi.editarBorrador({ colores: { ...colores }, preset: preset.value, marca_agua: { ...marcaAgua } });
    estado.value = { ...estado.value, borrador: data.data };
    hayCambios.value = false;
    return data.data;
}

async function aplicar() {
    ocupado.value = 'aplicar';
    try {
        const borrador = hayCambios.value || !estado.value.borrador ? await guardarBorrador() : estado.value.borrador;
        const { data } = await organizacionApi.aplicarMarca(borrador.id);
        organizacion.aplicarPublica(data.publica);   // la interfaz cambia sin recargar
        toast.exito(data.mensaje);
        confirmar.value = null;
        emit('aplicada');
        await cargar();
    } catch (e) {
        toast.error(e.details?.colores?.[0] ?? e.message);
    } finally {
        ocupado.value = null;
    }
}

async function descartar() {
    ocupado.value = 'descartar';
    try {
        if (estado.value.borrador) await organizacionApi.descartarBorrador();
        await cargar();
    } catch (e) {
        toast.error(e.message);
    } finally {
        ocupado.value = null;
    }
}

async function restablecer() {
    ocupado.value = 'restablecer';
    try {
        const { data } = await organizacionApi.restablecerMarca();
        organizacion.aplicarPublica(data.publica);
        toast.exito(data.mensaje);
        confirmar.value = null;
        await cargar();
    } catch (e) {
        toast.error(e.message);
    } finally {
        ocupado.value = null;
    }
}

async function verHistorial() {
    historialAbierto.value = true;
    try {
        historial.value = (await organizacionApi.historialMarca()).data.data;
    } catch (e) {
        toast.error(e.message);
    }
}

async function revertir(version) {
    ocupado.value = `revertir-${version.id}`;
    try {
        const { data } = await organizacionApi.revertirMarca(version.id);
        organizacion.aplicarPublica(data.publica);
        toast.exito(data.mensaje);
        historialAbierto.value = false;
        await cargar();
    } catch (e) {
        toast.error(e.message);
    } finally {
        ocupado.value = null;
    }
}

function formatearFecha(iso) {
    return iso ? new Date(iso).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '';
}

defineExpose({ hayCambios });
onMounted(cargar);
</script>

<style scoped>
.marca { display: flex; flex-direction: column; gap: var(--space-5); }
.marca__cargando { display: grid; gap: var(--space-4); }
.marca__bloque { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); display: flex; flex-direction: column; gap: var(--space-4); }
.marca__titulo { display: flex; align-items: flex-start; gap: var(--space-3); flex-wrap: wrap; }
.marca__titulo h3 { margin: 0; font-size: var(--text-lg); }
.marca__titulo p { margin: 2px 0 0; color: var(--text-muted); font-size: var(--text-sm); }
.marca__titulo > div { flex: 1; min-width: 200px; }
.marca__paso { flex-shrink: 0; width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; background: var(--c-primary-soft); color: var(--c-primary); font-weight: 700; }
.marca__logo { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-4); }
.marca__soltar { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: var(--space-2); padding: var(--space-5); text-align: center; border: 2px dashed var(--border-strong); border-radius: var(--radius-md); cursor: pointer; transition: border-color var(--transition-fast), background var(--transition-fast); }
.marca__soltar:hover, .marca__soltar:focus-within, .marca__soltar--activo { border-color: var(--c-primary); background: var(--c-primary-soft); }
.marca__soltar small { color: var(--text-muted); }
.marca__soltar-texto { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: var(--c-primary); }
.marca__logo-img { max-width: 220px; max-height: 110px; object-fit: contain; }
.marca__analisis { display: flex; flex-direction: column; gap: var(--space-2); }
.marca__muestras { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: var(--space-2); }
.marca__muestras li { display: flex; align-items: center; gap: 6px; font-size: var(--text-sm); }
.marca__muestra { width: 22px; height: 22px; border-radius: 6px; border: 1px solid var(--border); flex-shrink: 0; }
.marca__nota { color: var(--text-muted); font-size: var(--text-sm); margin: 0; }
.marca__reglas { margin: 0; padding-left: 18px; color: var(--text-muted); font-size: var(--text-xs); }
.marca__colores { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-4); }
.marca__color { display: flex; flex-direction: column; gap: 4px; font-weight: 600; }
.marca__color small { font-weight: 400; color: var(--text-muted); }
.marca__color-entrada { display: flex; gap: var(--space-2); }
.marca__color-entrada input[type='color'] { width: 44px; height: 40px; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--surface); padding: 2px; cursor: pointer; }
.marca__color-entrada input[type='text'] { flex: 1; min-width: 0; font-family: var(--font-mono); padding: 8px 10px; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--surface); color: var(--text); }
.marca__presets { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.marca__preset { padding: 8px 14px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface); color: var(--text); cursor: pointer; font: inherit; transition: all var(--transition-fast); }
.marca__preset:hover { border-color: var(--c-primary); }
.marca__preset--activo { background: var(--c-primary); color: var(--on-primary); border-color: var(--c-primary); }
.marca__preset:focus-visible, .marca__modos button:focus-visible { outline: none; box-shadow: var(--focus-ring); }
.marca__agua summary { cursor: pointer; font-weight: 600; }
.marca__agua label { display: flex; flex-direction: column; gap: 4px; margin-top: var(--space-3); font-size: var(--text-sm); }
.marca__modos { display: inline-flex; border: 1px solid var(--border); border-radius: 999px; overflow: hidden; }
.marca__modos button { display: inline-flex; align-items: center; gap: 4px; border: 0; background: transparent; color: var(--text-muted); padding: 6px 12px; cursor: pointer; font: inherit; }
.marca__modos button[aria-pressed='true'] { background: var(--c-primary-soft); color: var(--c-primary); font-weight: 600; }
.marca__comparar { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: var(--space-4); }
.marca__comparar figure { margin: 0; display: flex; flex-direction: column; gap: var(--space-2); }
.marca__comparar figcaption { font-weight: 600; display: flex; align-items: center; gap: var(--space-2); }
.marca__contraste ul { list-style: none; margin: var(--space-2) 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.marca__contraste li { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: var(--space-2); font-size: var(--text-sm); }
.marca__contraste li.ok .marca__icono-estado { color: var(--c-success); }
.marca__contraste li.falla { color: var(--c-risk); font-weight: 600; }
.marca__par { display: inline-flex; align-items: center; gap: 6px; }
.marca__chip-contraste { display: inline-grid; place-items: center; width: 28px; height: 22px; border-radius: 5px; font-weight: 700; border: 1px solid var(--border); }
.marca__relacion { color: var(--text-muted); font-family: var(--font-mono); font-size: var(--text-xs); }
.marca__ajustes { margin-top: var(--space-3) !important; color: var(--text-muted); }
.marca__ajustes li { display: flex !important; gap: 6px; }
.marca__pie { position: sticky; bottom: 0; display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; padding: var(--space-3) var(--space-4); background: var(--surface-raised); border: 1px solid var(--border); border-radius: var(--radius-lg); box-shadow: var(--shadow-md); }
.marca__espacio { flex: 1; }
.marca__historial { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-3); }
.marca__historial li { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: var(--space-3); }
.marca__historial-colores { display: inline-flex; gap: 3px; }
@media (max-width: 720px) {
    .marca__logo { grid-template-columns: 1fr; }
    .marca__contraste li { grid-template-columns: auto 1fr; }
    .marca__relacion { grid-column: 2; }
    .marca__pie { position: static; }
    .marca__espacio { display: none; }
}
</style>
