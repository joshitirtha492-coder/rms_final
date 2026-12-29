<template>
  <div class="space-y-1">
    <div class="grid grid-cols-[110px_1fr] gap-2">
      <Select
        v-model="bsYear"
        :options="years"
        :disabled="disabled"
        :invalid="invalid"
        placeholder="Year"
        aria-label="BS Year"
        @change="emitAd"
      />
      <Select
        v-model="bsMonth"
        :options="months"
        optionLabel="label"
        optionValue="value"
        :disabled="disabled"
        :invalid="invalid"
        placeholder="Month (BS)"
        aria-label="BS Month"
        @change="emitAd"
      />
    </div>
    <p v-if="adLabel" class="text-xs text-slate-500">
      <span class="font-medium text-slate-700">{{ selectedMonthLabel }} {{ bsYear }} BS</span>
      · {{ adLabel }} AD
    </p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import Select from 'primevue/select'
import { adToBs, bsToAd } from '@/utils/format'

const props = defineProps({
  modelValue: { type: [Date, String], default: null },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'change'])

const MONTHS = [
  { value: 1, label: 'बैशाख (Baishakh)' },
  { value: 2, label: 'जेठ (Jestha)' },
  { value: 3, label: 'असार (Asar)' },
  { value: 4, label: 'साउन (Shrawan)' },
  { value: 5, label: 'भदौ (Bhadra)' },
  { value: 6, label: 'असोज (Ashwin)' },
  { value: 7, label: 'कात्तिक (Kartik)' },
  { value: 8, label: 'मंसिर (Mangsir)' },
  { value: 9, label: 'पुस (Poush)' },
  { value: 10, label: 'माघ (Magh)' },
  { value: 11, label: 'फागुन (Falgun)' },
  { value: 12, label: 'चैत (Chaitra)' },
]
const months = MONTHS
const years = Array.from({ length: 16 }, (_, i) => 2075 + i)

const bsYear = ref(null)
const bsMonth = ref(null)

function syncFromAd(val) {
  if (!val) { bsYear.value = null; bsMonth.value = null; return }
  const d = val instanceof Date ? val : new Date(String(val).slice(0, 10) + 'T00:00:00')
  if (isNaN(d.getTime())) return
  const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  const b = adToBs(iso)
  if (!b) return
  const [y, m] = b.split('-').map(Number)
  bsYear.value = y
  bsMonth.value = m
}

syncFromAd(props.modelValue)
watch(() => props.modelValue, syncFromAd)

const selectedMonthLabel = computed(() => MONTHS.find((m) => m.value === bsMonth.value)?.label?.split(' ')[0] || '')
const adDate = computed(() => {
  if (!bsYear.value || !bsMonth.value) return null
  const ad = bsToAd(`${bsYear.value}-${String(bsMonth.value).padStart(2, '0')}-01`)
  return ad ? new Date(ad + 'T00:00:00') : null
})
const adLabel = computed(() => (adDate.value ? adDate.value.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }) : ''))

function emitAd() {
  if (!adDate.value) return
  emit('update:modelValue', adDate.value)
  emit('change', adDate.value)
}
</script>
