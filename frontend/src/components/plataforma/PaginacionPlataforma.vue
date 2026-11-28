<template>
  <nav v-if="meta && meta.last_page > 1" class="pag" aria-label="Paginación">
    <button type="button" :disabled="meta.current_page <= 1" @click="$emit('cambiar', meta.current_page - 1)"><AppIcon name="chevron-izq" :size="16" />Anterior</button>
    <span>Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} registros</span>
    <button type="button" :disabled="meta.current_page >= meta.last_page" @click="$emit('cambiar', meta.current_page + 1)">Siguiente<AppIcon name="chevron-der" :size="16" /></button>
  </nav>
</template>

<script setup>
import AppIcon from '../ui/AppIcon.vue';

defineProps({ meta: { type: Object, default: null } });
defineEmits(['cambiar']);
</script>

<style scoped>
.pag { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 13px; color: var(--text-muted); }
.pag button { display: inline-flex; align-items: center; gap: 4px; height: 34px; padding: 0 12px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; cursor: pointer; }
.pag button:disabled { opacity: 0.45; cursor: default; }
@media (max-width: 640px) { .pag { justify-content: center; } }
</style>
