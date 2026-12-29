<template>
  <div class="space-y-1">
    <div class="relative">
      <InputText
        :id="inputId"
        :modelValue="bsValue"
        :placeholder="placeholder"
        maxlength="10"
        :disabled="disabled"
        :invalid="invalid || !!formatError"
        class="w-full pr-14"
        @update:modelValue="onInput"
      />
      <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-teal-700 bg-teal-50 px-1.5 py-0.5 rounded">BS</span>
    </div>
    <p v-if="formatError" class="text-xs text-rose-600">{{ formatError }}</p>
    <p v-else-if="syncedAd" class="text-xs text-slate-500">
      <span class="font-medium text-slate-700">{{ bsLong(syncedAd) }} BS</span>
      · {{ date(syncedAd) }} AD
    </p>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import InputText from 'primevue/inputtext'
import { adToBs, bsLong, bsToAd, date } from '@/utils/format'

const props = defineProps({
  modelValue: { type: String, default: '' },
  inputId: { type: String, default: undefined },
  placeholder: { type: String, default: 'YYYY-MM-DD (BS)' },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const bsValue = ref(props.modelValue ? adToBs(props.modelValue) : '')
const syncedAd = ref(props.modelValue ? String(props.modelValue).slice(0, 10) : '')
const formatError = ref('')

watch(
  () => props.modelValue,
  (val) => {
    const clean = val ? String(val).slice(0, 10) : ''
    if (clean === syncedAd.value) return
    syncedAd.value = clean
    bsValue.value = clean ? adToBs(clean) : ''
    formatError.value = ''
  }
)

function onInput(raw) {
  const v = String(raw || '').trim()
  bsValue.value = v
  if (!v) {
    syncedAd.value = ''
    formatError.value = ''
    emit('update:modelValue', '')
    return
  }
  if (/^\d{4}-\d{2}-\d{2}$/.test(v)) {
    const ad = bsToAd(v)
    if (ad) {
      syncedAd.value = ad
      formatError.value = ''
      emit('update:modelValue', ad)
    } else {
      formatError.value = 'Invalid BS date.'
    }
  } else {
    formatError.value = ''
  }
}
</script>
