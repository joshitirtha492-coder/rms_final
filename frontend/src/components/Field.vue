<template>
  <div>
    <label v-if="label" class="field-label">{{ label }}</label>
    <slot />
    <p v-if="error" class="field-error">{{ Array.isArray(error) ? error[0] : error }}</p>
    <p v-else-if="hint" class="text-xs text-slate-500 mt-1">{{ hint }}</p>
  </div>
</template>
<script setup>
defineProps({ label: String, error: [String, Array], hint: String })
</script>
