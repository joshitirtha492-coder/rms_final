<template>
  <div class="space-y-1">
    <div class="flex gap-1.5 items-center">
      <div class="relative flex-1">
        <InputText
          :id="inputId"
          :modelValue="bsValue"
          :placeholder="placeholder"
          maxlength="10"
          :disabled="disabled"
          :invalid="invalid || !!formatError"
          class="w-full pr-12"
          @update:modelValue="onInput"
          @click="openPicker"
        />
        <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-semibold text-teal-700 bg-teal-50 px-1.5 py-0.5 rounded">BS</span>
      </div>
      <Button
        type="button"
        icon="pi pi-calendar"
        severity="secondary"
        outlined
        :disabled="disabled"
        aria-label="Open Nepali calendar"
        @click="openPicker"
      />
    </div>
    <p v-if="formatError" class="text-xs text-rose-600">{{ formatError }}</p>
    <p v-else-if="syncedAd" class="text-xs text-slate-500">
      <span class="font-medium text-slate-700">{{ bsLong(syncedAd) }} BS</span>
      · {{ syncedAd }} AD
    </p>

    <Dialog
      v-model:visible="showPicker"
      modal
      header="नेपाली पात्रो (BS Calendar)"
      :style="{ width: '350px' }"
      :breakpoints="{ '400px': '95vw' }"
    >
      <div class="space-y-3">
        <!-- Year & Month selectors -->
        <div class="grid grid-cols-[1fr_1fr] gap-2">
          <Select
            v-model="draftYear"
            :options="years"
            placeholder="वर्ष"
            filter
            aria-label="BS Year"
            class="w-full"
            @change="clampDraftDay"
          />
          <Select
            v-model="draftMonth"
            :options="MONTHS"
            optionLabel="label"
            optionValue="value"
            placeholder="महिना"
            aria-label="BS Month"
            class="w-full"
            @change="clampDraftDay"
          />
        </div>

        <!-- Prev / Next Month -->
        <div class="flex items-center justify-between text-xs text-slate-600 px-1">
          <Button type="button" icon="pi pi-chevron-left" text rounded size="small" @click="shiftMonth(-1)" aria-label="Previous month" />
          <span class="font-semibold text-slate-800">{{ currentMonthLabel }} {{ draftYear }}</span>
          <Button type="button" icon="pi pi-chevron-right" text rounded size="small" @click="shiftMonth(1)" aria-label="Next month" />
        </div>

        <!-- Weekday headers -->
        <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-semibold text-slate-500">
          <div v-for="w in WEEKDAYS" :key="w">{{ w }}</div>
        </div>

        <!-- Day cells -->
        <div class="grid grid-cols-7 gap-1 text-center">
          <div v-for="blank in firstWeekday" :key="'b-' + blank" />
          <button
            v-for="d in daysInMonth"
            :key="d"
            type="button"
            class="h-9 rounded-lg text-sm font-medium transition"
            :class="dayClass(d)"
            @click="draftDay = d"
          >
            {{ d }}
          </button>
        </div>

        <!-- Preview -->
        <div v-if="draftAd" class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-xs text-slate-600 text-center">
          <div class="font-semibold text-teal-800">{{ draftBsStr }} BS ({{ bsLong(draftAd) }})</div>
          <div class="text-slate-500">{{ draftAd }} AD</div>
        </div>

        <!-- Footer actions -->
        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
          <Button type="button" label="आज" size="small" text @click="pickToday" />
          <div class="flex gap-2">
            <Button type="button" label="Cancel" size="small" severity="secondary" text @click="showPicker = false" />
            <Button type="button" label="OK" icon="pi pi-check" size="small" :disabled="!draftAd" @click="confirmPick" />
          </div>
        </div>
      </div>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import bsCalendar from '@/data/bs-calendar.json'
import { adToBs, bsLong, bsToAd, today } from '@/utils/format'

const props = defineProps({
  modelValue: { type: String, default: '' },
  valueFormat: { type: String, default: 'ad' }, // 'ad' or 'bs'
  inputId: { type: String, default: undefined },
  placeholder: { type: String, default: 'YYYY-MM-DD (BS)' },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const MONTHS = [
  { value: 1, label: 'बैशाख' },
  { value: 2, label: 'जेठ' },
  { value: 3, label: 'असार' },
  { value: 4, label: 'साउन' },
  { value: 5, label: 'भदौ' },
  { value: 6, label: 'असोज' },
  { value: 7, label: 'कात्तिक' },
  { value: 8, label: 'मंसिर' },
  { value: 9, label: 'पुस' },
  { value: 10, label: 'माघ' },
  { value: 11, label: 'फागुन' },
  { value: 12, label: 'चैत' },
]
const WEEKDAYS = ['आइत', 'सोम', 'मंगल', 'बुध', 'बिही', 'शुक्र', 'शनि']
const years = Object.keys(bsCalendar).map(Number)
const todayBsStr = adToBs(today())

const bsValue = ref('')
const syncedAd = ref('')
const formatError = ref('')

function syncFromModel(val) {
  const clean = String(val || '').trim().slice(0, 10)
  if (!clean) {
    bsValue.value = ''
    syncedAd.value = ''
    formatError.value = ''
    return
  }
  if (props.valueFormat === 'bs') {
    const ad = bsToAd(clean)
    bsValue.value = clean
    syncedAd.value = ad
    formatError.value = ''
  } else {
    if (clean === syncedAd.value) return
    syncedAd.value = clean
    bsValue.value = adToBs(clean)
    formatError.value = ''
  }
}

syncFromModel(props.modelValue)
watch(() => props.modelValue, syncFromModel)

function onInput(raw) {
  const v = String(raw || '').trim().replace(/[/.]/g, '-')
  bsValue.value = v
  if (!v) {
    syncedAd.value = ''
    formatError.value = ''
    emit('update:modelValue', '')
    return
  }
  if (/^\d{4}-\d{1,2}-\d{1,2}$/.test(v)) {
    const ad = bsToAd(v)
    if (ad) {
      const [y, m, d] = v.split('-')
      const padded = `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}`
      syncedAd.value = ad
      formatError.value = ''
      emit('update:modelValue', props.valueFormat === 'bs' ? padded : ad)
    } else {
      formatError.value = 'Invalid BS date.'
    }
  } else {
    formatError.value = ''
  }
}

// ---- Calendar modal state ----
const showPicker = ref(false)
const draftYear = ref(2083)
const draftMonth = ref(9)
const draftDay = ref(1)

const currentMonthLabel = computed(() => MONTHS.find((m) => m.value === draftMonth.value)?.label || '')
const daysInMonth = computed(() => bsCalendar[draftYear.value]?.[draftMonth.value - 1] || 30)
const firstWeekday = computed(() => {
  const ad = bsToAd(`${draftYear.value}-${String(draftMonth.value).padStart(2, '0')}-01`)
  if (!ad) return 0
  return new Date(ad + 'T00:00:00Z').getUTCDay()
})
const draftBsStr = computed(() => `${draftYear.value}-${String(draftMonth.value).padStart(2, '0')}-${String(draftDay.value).padStart(2, '0')}`)
const draftAd = computed(() => bsToAd(draftBsStr.value))

function clampDraftDay() {
  const max = daysInMonth.value
  if (draftDay.value > max) draftDay.value = max
  if (draftDay.value < 1) draftDay.value = 1
}

function shiftMonth(delta) {
  let y = draftYear.value
  let m = draftMonth.value + delta
  if (m < 1) { m = 12; y -= 1 }
  if (m > 12) { m = 1; y += 1 }
  if (!bsCalendar[y]) return
  draftYear.value = y
  draftMonth.value = m
  clampDraftDay()
}

function openPicker() {
  if (props.disabled) return
  const base = (bsValue.value && bsToAd(bsValue.value)) ? bsValue.value : todayBsStr
  if (base && /^\d{4}-\d{1,2}-\d{1,2}$/.test(base)) {
    const [y, m, d] = base.split('-').map(Number)
    draftYear.value = bsCalendar[y] ? y : years[years.length - 1]
    draftMonth.value = m
    draftDay.value = d
    clampDraftDay()
  }
  showPicker.value = true
}

function pickToday() {
  if (!todayBsStr) return
  const [y, m, d] = todayBsStr.split('-').map(Number)
  draftYear.value = y
  draftMonth.value = m
  draftDay.value = d
}

function dayClass(d) {
  if (d === draftDay.value) return 'bg-teal-600 text-white font-semibold shadow-sm'
  const cellBs = `${draftYear.value}-${String(draftMonth.value).padStart(2, '0')}-${String(d).padStart(2, '0')}`
  if (cellBs === todayBsStr) return 'border border-teal-500 text-teal-700 bg-teal-50/50 hover:bg-teal-100'
  return 'text-slate-700 hover:bg-slate-100'
}

function confirmPick() {
  const ad = draftAd.value
  if (!ad) return
  bsValue.value = draftBsStr.value
  syncedAd.value = ad
  formatError.value = ''
  emit('update:modelValue', props.valueFormat === 'bs' ? draftBsStr.value : ad)
  showPicker.value = false
}
</script>
