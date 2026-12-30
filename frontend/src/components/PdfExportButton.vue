<template>
  <span class="inline-block">
    <Button
      type="button"
      :label="label"
      icon="pi pi-file-pdf"
      :size="size"
      severity="secondary"
      outlined
      @click="open"
    />

    <!-- Period Picker Dialog -->
    <Dialog
      v-model:visible="show"
      modal
      :header="`PDF Report — ${title}`"
      :style="{ width: '430px' }"
      :breakpoints="{ '480px': '95vw' }"
    >
      <div class="space-y-4">
        <p class="text-xs text-slate-500">
          Select Nepali Calendar (BS) year and month to preview or download the PDF report.
        </p>

        <div class="grid grid-cols-[110px_1fr] gap-3">
          <div>
            <label class="field-label text-xs">BS Year</label>
            <Select v-model="year" :options="years" class="w-full" aria-label="PDF BS Year" />
          </div>
          <div>
            <label class="field-label text-xs">BS Month</label>
            <Select
              v-model="month"
              :options="monthOptions"
              optionLabel="label"
              optionValue="value"
              class="w-full"
              aria-label="PDF BS Month"
            />
          </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2 pt-2 border-t border-slate-100">
          <Button type="button" label="Cancel" severity="secondary" text @click="show = false" />
          <Button
            type="button"
            label="Preview PDF"
            icon="pi pi-eye"
            severity="info"
            outlined
            :loading="loadingPreview"
            @click="preview"
          />
          <Button
            type="button"
            label="Download"
            icon="pi pi-download"
            :loading="downloading"
            @click="downloadDirect"
          />
        </div>
      </div>
    </Dialog>

    <!-- Embedded PDF Preview Modal -->
    <Dialog
      v-model:visible="showPreview"
      modal
      :header="`Preview — ${title} (${periodSuffix})`"
      :style="{ width: '920px', maxWidth: '96vw' }"
      :contentStyle="{ padding: '0' }"
      @hide="cleanupPreview"
    >
      <div class="bg-slate-100 h-[72vh] w-full relative">
        <iframe
          v-if="previewUrl"
          ref="previewFrame"
          :src="previewUrl"
          class="w-full h-full border-0"
          :title="`${title} PDF Preview`"
        />
      </div>
      <template #footer>
        <div class="flex flex-wrap items-center justify-between w-full gap-2">
          <Button type="button" label="Change Month" icon="pi pi-calendar" severity="secondary" text @click="changeMonth" />
          <div class="flex items-center gap-2">
            <Button type="button" label="Close" severity="secondary" text @click="showPreview = false" />
            <Button type="button" label="Print" icon="pi pi-print" severity="secondary" outlined @click="printPreview" />
            <Button type="button" label="Download PDF" icon="pi pi-download" @click="saveCurrentBlob" />
          </div>
        </div>
      </template>
    </Dialog>
  </span>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import axios from 'axios'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import Select from 'primevue/select'
import { useToast } from 'primevue/usetoast'
import { adToBs, today } from '@/utils/format'

const props = defineProps({
  endpoint: { type: String, required: true },
  title: { type: String, default: 'Report' },
  filename: { type: String, default: 'report' },
  label: { type: String, default: 'Download PDF' },
  size: { type: String, default: 'small' },
})

const toast = useToast()
const show = ref(false)
const showPreview = ref(false)
const loadingPreview = ref(false)
const downloading = ref(false)
const previewUrl = ref('')
const previewBlob = ref(null)
const previewFrame = ref(null)
const year = ref(2083)
const month = ref(9)
const years = Array.from({ length: 16 }, (_, i) => 2075 + i)

const monthOptions = [
  { value: 0, label: 'All Months (पूरा वर्ष)' },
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

const periodSuffix = computed(() =>
  month.value > 0 ? `${year.value}-${String(month.value).padStart(2, '0')} BS` : `Year ${year.value} BS`
)

function fileSuffix() {
  return month.value > 0 ? `${year.value}-${String(month.value).padStart(2, '0')}` : `year-${year.value}`
}

function open() {
  const cur = adToBs(today())
  if (cur) {
    const [y, m] = cur.split('-').map(Number)
    year.value = y
    month.value = m
  }
  show.value = true
}

function cleanupPreview() {
  if (previewUrl.value) {
    window.URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
  previewBlob.value = null
}

function changeMonth() {
  showPreview.value = false
  show.value = true
}

async function fetchPdfBlob(inline = false) {
  const res = await axios.get(`/api${props.endpoint}`, {
    params: { bs_year: year.value, bs_month: month.value, preview: inline ? 1 : 0 },
    withCredentials: true,
    responseType: 'blob',
  })
  return new Blob([res.data], { type: 'application/pdf' })
}

async function preview() {
  loadingPreview.value = true
  try {
    cleanupPreview()
    const blob = await fetchPdfBlob(true)
    previewBlob.value = blob
    previewUrl.value = window.URL.createObjectURL(blob)
    show.value = false
    showPreview.value = true
  } catch {
    toast.add({ severity: 'error', summary: 'PDF Error', detail: 'Could not generate PDF preview.', life: 4000 })
  } finally {
    loadingPreview.value = false
  }
}

function printPreview() {
  try {
    previewFrame.value?.contentWindow?.focus()
    previewFrame.value?.contentWindow?.print()
  } catch {
    saveCurrentBlob()
  }
}

function triggerDownload(blob) {
  const url = window.URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `${props.filename}-${fileSuffix()}.pdf`
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.URL.revokeObjectURL(url)
}

function saveCurrentBlob() {
  if (!previewBlob.value) return
  triggerDownload(previewBlob.value)
  toast.add({ severity: 'success', summary: 'PDF downloaded', detail: `${props.title} saved.`, life: 3000 })
}

async function downloadDirect() {
  downloading.value = true
  try {
    const blob = await fetchPdfBlob(false)
    triggerDownload(blob)
    show.value = false
    toast.add({ severity: 'success', summary: 'PDF downloaded', detail: `${props.title} saved.`, life: 3000 })
  } catch {
    toast.add({ severity: 'error', summary: 'PDF Error', detail: 'Could not generate PDF. Please try again.', life: 4000 })
  } finally {
    downloading.value = false
  }
}

onBeforeUnmount(cleanupPreview)
</script>
