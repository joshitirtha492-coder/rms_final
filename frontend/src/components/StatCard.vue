<template>
  <div class="card p-5 relative overflow-hidden">
    <div :class="['absolute -right-6 -top-6 w-24 h-24 rounded-full opacity-10', bg]" />
    <div class="flex items-start justify-between">
      <div>
        <div class="text-[12.5px] font-medium text-slate-500">{{ label }}</div>
        <div class="mt-2 text-2xl font-semibold text-slate-900 tracking-tight">{{ value }}</div>
        <div v-if="hint" class="mt-1 text-xs text-slate-400">{{ hint }}</div>
      </div>
      <div :class="['w-10 h-10 rounded-xl grid place-items-center text-white shadow-sm', bg]"><i :class="['pi', icon]" /></div>
    </div>
  </div>
</template>
<script setup>
import { computed } from 'vue'
const props = defineProps({ label: String, value: [String, Number], icon: { type: String, default: 'pi-chart-bar' }, hint: String, tone: { type: String, default: 'teal' } })
const tones = { teal: 'bg-teal-600', blue: 'bg-sky-600', amber: 'bg-amber-500', rose: 'bg-rose-500', violet: 'bg-violet-600', emerald: 'bg-emerald-600', slate: 'bg-slate-700' }
const bg = computed(() => tones[props.tone] || tones.teal)
</script>
