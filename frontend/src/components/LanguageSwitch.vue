<template>
  <div
    role="group"
    :aria-label="i18n.lang === 'ne' ? 'भाषा' : 'Language'"
    translate="no"
    class="inline-flex items-center rounded-full p-0.5 text-xs font-semibold select-none ring-1"
    :class="dark ? 'bg-white/10 ring-white/20' : 'bg-slate-100 ring-slate-200'"
  >
    <button
      v-for="o in options"
      :key="o.value"
      type="button"
      :lang="o.value"
      :aria-pressed="i18n.lang === o.value ? 'true' : 'false'"
      :title="o.title"
      class="min-w-[2.25rem] h-7 px-2.5 rounded-full leading-none transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
      :class="i18n.lang === o.value
        ? 'bg-teal-600 text-white shadow-sm'
        : dark ? 'text-slate-200 hover:text-white' : 'text-slate-600 hover:text-slate-900'"
      @click="choose(o.value)"
    >{{ o.label }}</button>
  </div>
</template>

<script setup>
import { i18n, setLang } from '@/i18n'

defineProps({ dark: { type: Boolean, default: false } })

const options = [
  { value: 'en', label: 'EN', title: 'English' },
  { value: 'ne', label: 'ने', title: 'नेपाली' },
]

// The choice is remembered on this device (localStorage) by setLang.
function choose(lang) {
  if (lang !== i18n.lang) setLang(lang)
}
</script>
