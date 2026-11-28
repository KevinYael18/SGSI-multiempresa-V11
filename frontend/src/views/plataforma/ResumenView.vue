<template>
  <div class="res">
    <section class="res__heroe">
      <div class="res__heroe-texto">
        <p class="res__eyebrow">{{ organizacion.nombre || 'Plataforma' }} · Centro de operaciones</p>
        <h1>Centro de Control</h1>
        <p>Administra, supervisa y organiza el ecosistema de organizaciones de {{ organizacion.nombreCorto || organizacion.nombre }} desde un único centro de operaciones.</p>
      </div>
      <div class="res__acciones">
        <AppButton v-if="auth.puedePlataforma('organizaciones.crear')" icono="mas" @click="router.push({ name: 'plataforma.organizaciones', query: { nueva: '1' } })">Nueva organización</AppButton>
        <AppButton v-if="tieneOrganizacion" variante="secundaria" icono="externo" @click="irAMiOrganizacion">Ir a mi organización</AppButton>
        <AppButton v-if="auth.puedePlataforma('operadores.gestionar')" variante="fantasma" icono="usuarios" @click="router.push({ name: 'plataforma.operadores' })">Operadores</AppButton>
        <AppButton v-if="auth.puedePlataforma('soporte.gestionar')" variante="fantasma" icono="bandeja" @click="router.push({ name: 'plataforma.soporte' })">Soporte</AppButton>
      </div>
    </section>

    <p v-if="error" class="res__error" role="alert"><AppIcon name="alerta" :size="18" />{{ error }}</p>

    <section class="res__kpis" aria-label="Indicadores globales" :aria-busy="cargando">
      <article v-for="k in kpis" :key="k.clave" class="kpi" :class="`kpi--${k.tono}`">
        <span class="kpi__icono"><AppIcon :name="k.icono" :size="18" /></span>
        <span class="kpi__etiqueta">{{ k.etiqueta }}</span>
        <strong class="kpi__valor">{{ cargando && !resumen ? '·' : k.valor }}</strong>
        <span class="kpi__detalle">{{ k.detalle }}</span>
      </article>
    </section>

    <div class="res__rejilla">
      <section class="panel">
        <header class="panel__cabecera">
          <h2>Estado de las organizaciones</h2>
          <RouterLink :to="{ name: 'plataforma.organizaciones' }" class="panel__ver">Ver todas<AppIcon name="chevron-der" :size="14" /></RouterLink>
        </header>
        <div v-if="resumen" class="distribucion" role="img" :aria-label="textoDistribucion">
          <span v-for="s in segmentos" :key="s.estado" class="distribucion__tramo" :class="`distribucion__tramo--${s.estado}`" :style="{ flexGrow: s.n }" />
        </div>
        <ul class="leyenda">
          <li v-for="s in segmentos" :key="s.estado"><span class="leyenda__punto" :class="`distribucion__tramo--${s.estado}`" />{{ etiquetaEstado(s.estado) }}<strong>{{ s.n }}</strong></li>
        </ul>

        <h3 class="panel__sub">Organizaciones recientes</h3>
        <ul class="recientes">
          <li v-for="o in recientes" :key="o.uuid">
            <span class="avatar-org" :style="o.color ? { '--org': o.color } : null">
              <img v-if="o.logo" :src="o.logo" alt="" />
              <template v-else>{{ iniciales(o.nombre_corto || o.nombre) }}</template>
            </span>
            <span class="recientes__textos"><strong>{{ o.nombre }}</strong><small>Creada {{ fechaCorta(o.creada_en) }} · {{ o.estadisticas?.miembros_activos ?? 0 }} miembros</small></span>
            <AppBadge :tono="tonoEstado(o.estado)">{{ etiquetaEstado(o.estado) }}</AppBadge>
          </li>
          <li v-if="!cargando && !recientes.length" class="vacio">Aún no hay organizaciones.</li>
        </ul>
      </section>

      <section class="panel">
        <header class="panel__cabecera">
          <h2>Actividad de plataforma</h2>
          <RouterLink v-if="auth.puedePlataforma('bitacora.ver')" :to="{ name: 'plataforma.bitacora' }" class="panel__ver">Bitácora<AppIcon name="chevron-der" :size="14" /></RouterLink>
        </header>
        <ol v-if="auth.puedePlataforma('bitacora.ver')" class="linea">
          <li v-for="e in actividad" :key="e.id">
            <span class="linea__punto" aria-hidden="true" />
            <div>
              <strong>{{ etiquetaEvento(e.evento, e.accion) }}</strong>
              <small>{{ e.organizacion_nombre ? `${e.organizacion_nombre} · ` : '' }}{{ e.usuario }} · {{ haceCuanto(e.creado_en) }}</small>
            </div>
          </li>
          <li v-if="!actividad.length" class="vacio">Sin actividad registrada.</li>
        </ol>
        <p v-else class="vacio">Tu cuenta no tiene el permiso para consultar la bitácora.</p>

        <div class="atencion">
          <h3 class="panel__sub">Requiere atención</h3>
          <ul>
            <li v-if="(resumen?.organizaciones?.por_estado?.en_configuracion ?? 0) > 0">
              <AppIcon name="info" :size="16" />{{ resumen.organizaciones.por_estado.en_configuracion }} organización(es) en configuración pendientes de activar.
            </li>
            <li v-if="(resumen?.invitaciones?.vencidas ?? 0) > 0"><AppIcon name="reloj" :size="16" />{{ resumen.invitaciones.vencidas }} invitación(es) vencida(s) sin aceptar.</li>
            <li v-if="(resumen?.soporte?.solicitadas ?? 0) > 0"><AppIcon name="bandeja" :size="16" />{{ resumen.soporte.solicitadas }} solicitud(es) de soporte esperando aprobación de la organización.</li>
            <li v-if="(resumen?.operadores?.sin_dos_factores ?? 0) > 0"><AppIcon name="candado" :size="16" />{{ resumen.operadores.sin_dos_factores }} operador(es) aún sin verificación en dos pasos.</li>
            <li v-if="resumen && !hayPendientes" class="atencion__ok"><AppIcon name="exito" :size="16" />Todo en orden.</li>
          </ul>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import plataformaApi from '../../api/plataforma';
import AppBadge from '../../components/ui/AppBadge.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import { useAuthStore } from '../../stores/auth';
import { useOrganizacionStore } from '../../stores/organizacion';
import { entrarAOrganizacion } from '../../contextoTrabajo';
import { etiquetaEstado, etiquetaEvento, fechaCorta, haceCuanto, iniciales, mensajeDe, tonoEstado } from '../../composables/usePlataforma';
import { useActualizacionAutomatica } from '../../composables/useActualizacionAutomatica';

/** Centro de Control · Resumen: indicadores GLOBALES reales (conteos), nunca registros de una organización. */
const router = useRouter();
const auth = useAuthStore();
const organizacion = useOrganizacionStore();
const resumen = ref(null);
const organizaciones = ref([]);
const actividad = ref([]);
const cargando = ref(true);
const error = ref('');
const tieneOrganizacion = computed(() => organizacion.disponibles.length > 0 && Boolean(organizacion.activa));

const kpis = computed(() => {
    const r = resumen.value;
    const e = r?.organizaciones?.por_estado ?? {};
    return [
        { clave: 'total', etiqueta: 'Organizaciones', valor: r?.organizaciones?.total ?? 0, detalle: `${r?.organizaciones?.creadas_30_dias ?? 0} nuevas en 30 días`, icono: 'capas', tono: 'primario' },
        { clave: 'activas', etiqueta: 'Activas', valor: e.activa ?? 0, detalle: 'Operando normalmente', icono: 'exito', tono: 'exito' },
        { clave: 'config', etiqueta: 'Pendientes de activar', valor: e.en_configuracion ?? 0, detalle: 'En configuración', icono: 'reloj', tono: 'signal' },
        { clave: 'suspendidas', etiqueta: 'Suspendidas', valor: e.suspendida ?? 0, detalle: `${e.desactivada ?? 0} desactivadas`, icono: 'alerta', tono: 'advertencia' },
        { clave: 'inv', etiqueta: 'Invitaciones pendientes', valor: r?.invitaciones?.pendientes ?? 0, detalle: `${r?.invitaciones?.aceptadas ?? 0} aceptadas`, icono: 'correo', tono: 'primario' },
        { clave: 'ops', etiqueta: 'Operadores activos', valor: r?.operadores?.activos ?? 0, detalle: 'Equipo de la plataforma', icono: 'usuarios', tono: 'primario' },
        { clave: 'sop', etiqueta: 'Soporte por aprobar', valor: r?.soporte?.solicitadas ?? 0, detalle: `${r?.soporte?.aprobadas ?? 0} aprobadas sin iniciar`, icono: 'bandeja', tono: 'signal' },
        { clave: 'curso', etiqueta: 'Soporte en curso', valor: r?.soporte?.en_curso ?? 0, detalle: 'Solo lectura, máx. 2 h', icono: 'escudo', tono: 'riesgo' },
    ];
});
const segmentos = computed(() => Object.entries(resumen.value?.organizaciones?.por_estado ?? {})
    .filter(([, n]) => n > 0).map(([estado, n]) => ({ estado, n })));
const textoDistribucion = computed(() => segmentos.value.map((s) => `${s.n} ${etiquetaEstado(s.estado)}`).join(', '));
const recientes = computed(() => [...organizaciones.value].sort((a, b) => String(b.creada_en).localeCompare(String(a.creada_en))).slice(0, 5));
const hayPendientes = computed(() => {
    const r = resumen.value;
    return (r?.organizaciones?.por_estado?.en_configuracion ?? 0) + (r?.invitaciones?.vencidas ?? 0) + (r?.soporte?.solicitadas ?? 0) + (r?.operadores?.sin_dos_factores ?? 0) > 0;
});

async function cargar() {
    error.value = '';
    try {
        const [res, orgs, log] = await Promise.all([
            plataformaApi.resumen(), plataformaApi.organizaciones(),
            auth.puedePlataforma('bitacora.ver') ? plataformaApi.bitacora({ por_pagina: 7 }) : Promise.resolve(null),
        ]);
        resumen.value = res.data.data;
        organizaciones.value = orgs.data.data;
        actividad.value = log?.data?.data ?? [];
    } catch (e) {
        error.value = mensajeDe(e);
    } finally {
        cargando.value = false;
    }
}
function irAMiOrganizacion() {
    entrarAOrganizacion();
    router.push({ name: 'dashboard' });
}
useActualizacionAutomatica(cargar);
onMounted(cargar);
</script>

<style scoped>
.res { display: grid; gap: 24px; }
.res__heroe {
    position: relative; overflow: hidden; display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-end; justify-content: space-between;
    padding: 30px 32px; border-radius: 20px; color: #fff;
    background:
        radial-gradient(90% 140% at 100% 0%, color-mix(in srgb, var(--c-primary) 55%, transparent) 0%, transparent 55%),
        linear-gradient(135deg, #0D1419 0%, #13212A 60%, color-mix(in srgb, var(--c-primary) 40%, #13212A) 100%);
    box-shadow: var(--shadow-md);
}
.res__heroe::after {
    content: ''; position: absolute; inset: 0; pointer-events: none; opacity: 0.5;
    background: linear-gradient(rgba(255, 255, 255, 0.04) 1px, transparent 1px) 0 0 / 28px 28px, linear-gradient(90deg, rgba(255, 255, 255, 0.04) 1px, transparent 1px) 0 0 / 28px 28px;
}
.res__heroe-texto { position: relative; z-index: 1; max-width: 62ch; }
.res__eyebrow { margin: 0 0 6px; font-size: 12px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: color-mix(in srgb, var(--c-primary) 50%, #ffffff); }
.res__heroe h1 { margin: 0 0 8px; font-size: clamp(1.6rem, 1.2rem + 1.6vw, 2.25rem); letter-spacing: -0.02em; color: #fff; }
.res__heroe p { margin: 0; color: rgba(255, 255, 255, 0.78); line-height: 1.55; }
.res__acciones { position: relative; z-index: 1; display: flex; flex-wrap: wrap; gap: 8px; }
.res__acciones :deep(.app-btn--fantasma), .res__acciones :deep(.app-btn--secundaria) { color: #fff; border-color: rgba(255, 255, 255, 0.28); background: rgba(255, 255, 255, 0.06); }
.res__error { display: flex; gap: 8px; align-items: center; margin: 0; color: var(--c-risk); }

.res__kpis { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); }
.kpi {
    --tono: var(--c-primary); position: relative; display: grid; gap: 4px; padding: 16px 18px; border-radius: 16px;
    background: var(--surface); border: 1px solid var(--border); box-shadow: var(--shadow-sm); overflow: hidden;
}
.kpi::before { content: ''; position: absolute; inset: 0 auto 0 0; width: 3px; background: var(--tono); opacity: 0.85; }
.kpi--exito { --tono: var(--c-success); } .kpi--signal { --tono: var(--c-signal, #1D4ED8); }
.kpi--advertencia { --tono: var(--c-amber, #B86E00); } .kpi--riesgo { --tono: var(--c-risk); }
.kpi__icono { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 10px; margin-bottom: 6px; color: var(--tono); background: color-mix(in srgb, var(--tono) 12%, transparent); }
.kpi__etiqueta { font-size: 12.5px; font-weight: 600; color: var(--text-muted); }
.kpi__valor { font-size: 1.9rem; line-height: 1.1; font-variant-numeric: tabular-nums; letter-spacing: -0.02em; }
.kpi__detalle { font-size: 12px; color: var(--text-subtle, var(--text-muted)); }

.res__rejilla { display: grid; gap: 18px; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); }
.panel { background: var(--surface); border: 1px solid var(--border); border-radius: 18px; padding: 20px 22px; box-shadow: var(--shadow-sm); min-width: 0; }
.panel__cabecera { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
.panel__cabecera h2 { margin: 0; font-size: 1.02rem; }
.panel__ver { display: inline-flex; align-items: center; gap: 2px; font-size: 13px; font-weight: 600; color: var(--c-primary); text-decoration: none; }
.panel__sub { margin: 20px 0 10px; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--text-muted); }

.distribucion { display: flex; gap: 3px; height: 12px; border-radius: 999px; overflow: hidden; background: var(--bg-subtle); }
.distribucion__tramo { flex-basis: 0; min-width: 8px; }
.distribucion__tramo--activa { background: var(--c-success); }
.distribucion__tramo--en_configuracion { background: var(--c-signal, #1D4ED8); }
.distribucion__tramo--suspendida { background: var(--c-amber, #B86E00); }
.distribucion__tramo--desactivada, .distribucion__tramo--en_baja { background: var(--c-risk); }
.leyenda { list-style: none; margin: 12px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 13px; color: var(--text-muted); }
.leyenda li { display: inline-flex; align-items: center; gap: 7px; }
.leyenda strong { color: var(--text); }
.leyenda__punto { width: 9px; height: 9px; border-radius: 3px; }

.recientes { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; }
.recientes li { display: flex; align-items: center; gap: 12px; padding: 8px 6px; border-radius: 12px; }
.recientes li:hover { background: var(--surface-hover); }
.recientes__textos { display: grid; min-width: 0; flex: 1; }
.recientes__textos strong { font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.recientes__textos small { font-size: 12px; color: var(--text-muted); }
.avatar-org {
    --org: var(--c-primary); flex: none; display: grid; place-items: center; width: 38px; height: 38px; border-radius: 11px; overflow: hidden;
    background: color-mix(in srgb, var(--org) 14%, var(--surface)); color: var(--org); font-weight: 800; font-size: 13px;
    border: 1px solid color-mix(in srgb, var(--org) 25%, transparent);
}
.avatar-org img { width: 100%; height: 100%; object-fit: contain; background: #fff; padding: 3px; }

.linea { list-style: none; margin: 0; padding: 0 0 0 4px; display: grid; gap: 14px; position: relative; }
.linea::before { content: ''; position: absolute; left: 8px; top: 6px; bottom: 6px; width: 1px; background: var(--border); }
.linea li { position: relative; display: flex; gap: 14px; }
.linea__punto { flex: none; position: relative; z-index: 1; width: 9px; height: 9px; margin-top: 5px; border-radius: 50%; background: var(--c-primary); box-shadow: 0 0 0 4px var(--surface); }
.linea strong { display: block; font-size: 13.5px; }
.linea small { font-size: 12px; color: var(--text-muted); }
.atencion ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.atencion li { display: flex; gap: 9px; align-items: flex-start; font-size: 13.5px; padding: 10px 12px; border-radius: 12px; background: var(--bg-subtle); color: var(--text); }
.atencion li :deep(svg) { flex: none; margin-top: 1px; color: var(--c-primary); }
.atencion__ok { color: var(--c-success) !important; }
.vacio { color: var(--text-muted); font-size: 13.5px; }

@media (max-width: 1180px) { .res__kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 900px) { .res__rejilla { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) {
    .res__heroe { padding: 22px 18px; border-radius: 16px; }
    .res__kpis { gap: 10px; }
    .kpi { padding: 14px; }
    .kpi__valor { font-size: 1.55rem; }
    .panel { padding: 16px; }
}
</style>
