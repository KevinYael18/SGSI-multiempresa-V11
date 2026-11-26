<template>
  <!-- Réplica a escala de la interfaz con los tokens recibidos (sin tocar la página real). -->
  <div class="vp" :style="variables" :data-modo="modo" role="img" :aria-label="`Vista previa de la interfaz en modo ${modo}`">
    <aside class="vp__sidebar">
      <div class="vp__franja" />
      <div class="vp__marca">
        <img v-if="logo" :src="logo" alt="" class="vp__logo" :class="{ 'vp__logo--placa': logoOscuro && modo === 'oscuro' }" />
        <img v-else src="../../assets/logo-uptex-completo.png" alt="" class="vp__logo" />
      </div>
      <span v-for="(item, i) in menu" :key="item" class="vp__item" :class="{ 'vp__item--activo': i === 0 }">
        <span class="vp__punto" aria-hidden="true" />{{ item }}
      </span>
    </aside>
    <div class="vp__cuerpo">
      <header class="vp__topbar">
        <strong>{{ nombre }}</strong>
        <span class="vp__chip">ISO/IEC 27001</span>
      </header>
      <div class="vp__hero">
        <span>Buenos días</span>
        <strong>Panel de seguridad</strong>
      </div>
      <div class="vp__kpis">
        <div class="vp__kpi"><span>Cumplimiento</span><strong class="vp__primario">82 %</strong></div>
        <div class="vp__kpi"><span>Riesgos críticos</span><strong class="vp__peligro">3</strong></div>
        <div class="vp__kpi"><span>Incidentes</span><strong>5</strong></div>
      </div>
      <div class="vp__panel">
        <div class="vp__acciones">
          <span class="vp__boton">Guardar</span>
          <span class="vp__boton vp__boton--sec">Cancelar</span>
          <span class="vp__enlace">Ver detalle →</span>
        </div>
        <label class="vp__campo"><span>Nombre del activo</span><span class="vp__input vp__input--foco">Servidor principal</span></label>
        <div class="vp__tabla">
          <span class="vp__fila vp__fila--cab"><span>Activo</span><span>Estado</span></span>
          <span class="vp__fila"><span>Correo</span><span class="vp__estado vp__estado--ok">✓ Activo</span></span>
          <span class="vp__fila"><span>Respaldo</span><span class="vp__estado vp__estado--alerta">! Revisar</span></span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    tokens: { type: Object, required: true },   // { claro, oscuro, comunes } de GeneradorPaleta
    modo: { type: String, default: 'claro' },   // claro | oscuro
    logo: { type: String, default: null },
    logoOscuro: { type: Boolean, default: false },
    nombre: { type: String, default: 'SGSI' },
});

// Neutros de tokens.css: la vista previa está DENTRO de la página real, así que
// el modo oscuro de la muestra necesita sus propios fondos y textos.
const NEUTROS = {
    claro: { '--bg': '#F4F6F5', '--surface': '#FFFFFF', '--border': '#E2E7E4', '--text': '#161B1D', '--text-muted': '#59656A', '--c-risk': '#C8102E', '--c-success': '#15803D', '--c-amber': '#B86E00' },
    oscuro: { '--bg': '#0F1214', '--surface': '#171B1E', '--border': '#272D31', '--text': '#E8ECEE', '--text-muted': '#A2ACB2', '--c-risk': '#F06373', '--c-success': '#4CC47D', '--c-amber': '#E6A743' },
};

const menu = ['Dashboard', 'Activos', 'Riesgos', 'Incidentes'];
const variables = computed(() => ({
    ...NEUTROS[props.modo === 'oscuro' ? 'oscuro' : 'claro'],
    ...(props.tokens?.comunes ?? {}),
    ...(props.tokens?.[props.modo === 'oscuro' ? 'oscuro' : 'claro'] ?? {}),
}));
</script>

<style scoped>
.vp {
    display: grid; grid-template-columns: 132px 1fr; min-height: 300px; overflow: hidden;
    background: var(--bg); color: var(--text); border: 1px solid var(--border); border-radius: var(--radius-lg, 16px);
    font-size: 11px; font-family: var(--font-body); box-shadow: var(--shadow-md);
}
.vp__sidebar { position: relative; background: var(--surface); border-right: 1px solid var(--border); padding: 14px 8px; display: flex; flex-direction: column; gap: 4px; }
.vp__franja { position: absolute; inset: 0 0 auto 0; height: 3px; background: var(--brand-stripe); }
.vp__marca { display: flex; justify-content: center; padding: 4px 4px 10px; }
.vp__logo { max-width: 100%; max-height: 44px; object-fit: contain; }
.vp__logo--placa { background: #fff; border-radius: 6px; padding: 3px; }
.vp__item { display: flex; align-items: center; gap: 6px; padding: 6px 8px; border-radius: var(--radius-sm, 8px); color: var(--text-muted); }
.vp__item--activo { background: var(--c-primary-soft); color: var(--c-primary); font-weight: 600; }
.vp__punto { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.vp__cuerpo { display: flex; flex-direction: column; gap: 8px; padding: 10px; min-width: 0; }
.vp__topbar { display: flex; justify-content: space-between; align-items: center; gap: 6px; }
.vp__topbar strong { font-family: var(--font-display); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.vp__chip { padding: 2px 8px; border-radius: 999px; background: var(--c-lime-soft); color: var(--text); border: 1px solid var(--c-lime); font-size: 10px; white-space: nowrap; }
.vp__hero { background: var(--brand-gradient); color: #fff; border-radius: var(--radius-md, 12px); padding: 10px 12px; display: flex; flex-direction: column; box-shadow: var(--shadow-brand); }
.vp__hero strong { font-family: var(--font-display); font-size: 14px; }
.vp__kpis { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; }
.vp__kpi { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md, 12px); padding: 8px; display: flex; flex-direction: column; gap: 2px; color: var(--text-muted); }
.vp__kpi strong { font-size: 16px; color: var(--text); }
.vp__primario { color: var(--c-primary) !important; }
.vp__peligro { color: var(--c-risk) !important; }
.vp__panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md, 12px); padding: 10px; display: flex; flex-direction: column; gap: 8px; }
.vp__acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.vp__boton { background: var(--c-primary); color: var(--on-primary); padding: 5px 12px; border-radius: var(--radius-sm, 8px); font-weight: 600; }
.vp__boton--sec { background: transparent; color: var(--text); border: 1px solid var(--border); }
.vp__enlace { color: var(--c-signal); font-weight: 600; }
.vp__campo { display: flex; flex-direction: column; gap: 3px; color: var(--text-muted); }
.vp__input { border: 1px solid var(--c-primary); border-radius: var(--radius-sm, 8px); padding: 5px 8px; color: var(--text); background: var(--surface); }
.vp__input--foco { box-shadow: var(--focus-ring); }
.vp__tabla { display: flex; flex-direction: column; border: 1px solid var(--border); border-radius: var(--radius-sm, 8px); overflow: hidden; }
.vp__fila { display: flex; justify-content: space-between; padding: 5px 8px; border-top: 1px solid var(--border); }
.vp__fila--cab { border-top: 0; background: var(--c-primary-soft); color: var(--c-primary); font-weight: 600; }
.vp__estado--ok { color: var(--c-success); font-weight: 600; }
.vp__estado--alerta { color: var(--c-amber); font-weight: 600; }
@media (max-width: 520px) {
    .vp { grid-template-columns: 1fr; }
    .vp__sidebar { flex-direction: row; flex-wrap: wrap; border-right: 0; border-bottom: 1px solid var(--border); }
    .vp__marca { width: 100%; }
}
</style>
