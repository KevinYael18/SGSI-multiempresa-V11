<template>
  <fieldset class="perm">
    <legend>Permisos</legend>
    <div class="perm__atajos">
      <button type="button" @click="$emit('update:modelValue', catalogo.map((p) => p.clave))">Todos</button>
      <button type="button" @click="$emit('update:modelValue', [])">Ninguno</button>
    </div>
    <label v-for="p in catalogo" :key="p.clave" class="perm__opcion" :class="{ 'perm__opcion--activa': modelValue.includes(p.clave) }">
      <input type="checkbox" :checked="modelValue.includes(p.clave)" @change="alternar(p.clave, $event.target.checked)" />
      <span><strong>{{ p.nombre }}</strong><small>{{ p.descripcion }}</small></span>
    </label>
    <p class="perm__nota">Todo operador habilitado consulta el resumen, las organizaciones y las invitaciones.</p>
    <p v-if="error" class="perm__error" role="alert">{{ error }}</p>
  </fieldset>
</template>

<script setup>
const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    catalogo: { type: Array, default: () => [] },
    error: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);
function alternar(clave, marcado) {
    const actual = new Set(props.modelValue);
    if (marcado) actual.add(clave);
    else actual.delete(clave);
    emit('update:modelValue', props.catalogo.map((p) => p.clave).filter((k) => actual.has(k)));
}
</script>

<style scoped>
.perm { border: 0; margin: 0; padding: 0; display: grid; gap: 8px; }
.perm legend { font-weight: 600; font-size: 14px; margin-bottom: 6px; }
.perm__atajos { display: flex; gap: 6px; }
.perm__atajos button { border: 1px solid var(--border); background: transparent; color: var(--text-muted); border-radius: 8px; padding: 3px 10px; font: inherit; font-size: 12px; cursor: pointer; }
.perm__opcion { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border-radius: 12px; border: 1px solid var(--border); cursor: pointer; transition: border-color 150ms, background 150ms; }
.perm__opcion--activa { border-color: color-mix(in srgb, var(--c-primary) 45%, var(--border)); background: var(--c-primary-soft); }
.perm__opcion input { margin-top: 3px; accent-color: var(--c-primary); }
.perm__opcion span { display: grid; gap: 2px; }
.perm__opcion strong { font-size: 14px; }
.perm__opcion small { font-size: 12.5px; color: var(--text-muted); }
.perm__nota { margin: 4px 0 0; font-size: 12.5px; color: var(--text-muted); }
.perm__error { margin: 0; color: var(--c-risk); font-size: 13px; }
</style>
