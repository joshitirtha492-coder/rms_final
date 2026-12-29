<template>
  <div class="py-14 text-center">
    <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 grid place-items-center mx-auto"><i :class="['pi', icon, 'text-xl']" /></div>
    <div class="mt-4 font-medium text-slate-700">{{ title }}</div>
    <div v-if="text" class="text-sm text-slate-500 mt-1">{{ text }}</div>
    <div class="mt-4"><slot /></div>
  </div>
</template>
<script setup>
defineProps({ icon: { type: String, default: 'pi-inbox' }, title: String, text: String })
</script>
