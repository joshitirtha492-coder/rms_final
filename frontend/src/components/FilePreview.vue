<template>
  <Dialog :visible="!!file" modal :header="file?.name || 'Preview'" :style="{ width: '860px' }" :breakpoints="{ '900px': '95vw' }" @update:visible="(v) => !v && emit('close')">
    <div v-if="file" class="min-h-[200px]">
      <img v-if="kind === 'image'" :src="file.url" :alt="file.name" class="max-h-[70vh] w-auto mx-auto rounded-lg" />
      <!-- PDFs chosen on this device (blob: links) preview inline; saved PDFs open in a new tab, because the
           server never lets its files be framed. -->
      <iframe v-else-if="kind === 'pdf' && isLocal" :src="file.url" :title="file.name" class="w-full h-[70vh] rounded-lg border border-slate-200" />
      <div v-else class="py-10 text-center text-slate-500 space-y-3">
        <i :class="['pi text-4xl', kind === 'pdf' ? 'pi-file-pdf text-rose-500' : 'pi-file text-slate-400']" />
        <p class="text-sm">{{ kind === 'pdf' ? 'Open the PDF to read it.' : 'Word and Excel files cannot be previewed here. Open or download it to view.' }}</p>
        <a v-if="!isLocal" :href="file.url" target="_blank" rel="noopener"><Button label="Open file" icon="pi pi-external-link" /></a>
      </div>
    </div>
  </Dialog>
</template>
<script setup>
import { computed } from 'vue'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
// file: { name, url, mime }
const props = defineProps({ file: { type: Object, default: null } })
const emit = defineEmits(['close'])
const isLocal = computed(() => String(props.file?.url || '').startsWith('blob:'))
const kind = computed(() => {
  const m = String(props.file?.mime || ''); const n = String(props.file?.name || '').toLowerCase()
  if (m.startsWith('image/') || /\.(jpe?g|png|webp)$/.test(n)) return 'image'
  if (m === 'application/pdf' || n.endsWith('.pdf')) return 'pdf'
  return 'other'
})
</script>
