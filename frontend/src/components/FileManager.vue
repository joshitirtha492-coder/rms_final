<template>
  <div class="space-y-5">
    <!-- Upload: pick files of any type, check the list, then upload them all -->
    <div v-if="canUpload" class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-4 space-y-3">
      <FileQueue v-model="queued" :categories="categories" :gallery-key="galleryKey" />
      <div v-if="queued.length" class="flex items-center justify-end gap-2">
        <Button type="button" label="Clear" severity="secondary" text size="small" @click="queued = []" />
        <Button type="button" :label="`Upload ${queued.length} ${queued.length === 1 ? 'file' : 'files'}`" icon="pi pi-upload" :loading="busy" @click="upload" />
      </div>
      <p v-if="error" class="text-xs text-rose-600">{{ error }}</p>
    </div>

    <!-- Files by category -->
    <div v-if="!files.length" class="text-sm text-slate-500 py-6 text-center">No files attached yet.</div>
    <div v-for="group in grouped" :key="group.key">
      <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">{{ group.label }} <span class="text-slate-400">({{ group.items.length }})</span></div>
      <div v-if="group.key === galleryKey" class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 gap-3">
        <div v-for="f in group.items" :key="f.id" class="group relative aspect-square rounded-xl overflow-hidden border border-slate-200 bg-slate-100">
          <button type="button" class="w-full h-full" :aria-label="`Preview ${f.original_name}`" @click="show(f)"><img :src="f.url" :alt="f.original_name" class="w-full h-full object-cover" loading="lazy" /></button>
          <button v-if="canDelete" class="absolute top-1.5 right-1.5 w-7 h-7 rounded-lg bg-white/90 text-rose-600 grid place-items-center opacity-0 group-hover:opacity-100 focus:opacity-100 transition" :aria-label="`Delete ${f.original_name}`" @click="remove(f)"><i class="pi pi-trash text-xs" /></button>
        </div>
      </div>
      <div v-else class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
        <div v-for="f in group.items" :key="f.id" class="flex items-center gap-3 px-3 py-2.5">
          <div class="w-9 h-9 rounded-lg grid place-items-center shrink-0" :class="f.is_image ? 'bg-sky-50 text-sky-600' : 'bg-rose-50 text-rose-600'"><i :class="['pi', f.is_image ? 'pi-image' : /\.pdf$/i.test(f.original_name) ? 'pi-file-pdf' : /\.xlsx?$/i.test(f.original_name) ? 'pi-file-excel' : 'pi-file-word']" /></div>
          <div class="min-w-0 flex-1">
            <a :href="f.url" target="_blank" rel="noopener" class="text-sm font-medium text-slate-800 hover:text-teal-700 truncate block">{{ f.original_name }}</a>
            <div class="text-xs text-slate-500">{{ size(f.size) }} · {{ dateTime(f.created_at) }}<span v-if="f.uploaded_by"> · {{ f.uploaded_by }}</span></div>
          </div>
          <Button icon="pi pi-eye" text rounded size="small" :aria-label="`Preview ${f.original_name}`" @click="show(f)" />
          <a :href="f.url" target="_blank" rel="noopener"><Button icon="pi pi-external-link" text rounded size="small" aria-label="Open in new tab" /></a>
          <Button v-if="canDelete" icon="pi pi-trash" text rounded size="small" severity="danger" :aria-label="`Delete ${f.original_name}`" @click="remove(f)" />
        </div>
      </div>
    </div>
    <FilePreview :file="preview" @close="preview = null" />
  </div>
</template>

<script setup>
// Lists files grouped by category, with upload (multipart) and delete. Emits `changed` after any change.
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import FileQueue from '@/components/FileQueue.vue'
import FilePreview from '@/components/FilePreview.vue'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import http from '@/api/http'
import { dateTime } from '@/utils/format'

const props = defineProps({
  files: { type: Array, default: () => [] },
  categories: { type: Object, required: true }, // { key: 'Label' }
  uploadUrl: String,
  canUpload: Boolean,
  canDelete: Boolean,
  galleryKey: { type: String, default: 'patient_gallery' },
})
const emit = defineEmits(['changed'])
const toast = useToast()
const confirm = useConfirm()
const queued = ref([])
const busy = ref(false)
const error = ref('')
const preview = ref(null)
const show = (f) => { preview.value = { name: f.original_name, url: f.url, mime: f.mime_type } }

const grouped = computed(() => Object.entries(props.categories)
  .map(([key, label]) => ({ key, label, items: props.files.filter((f) => f.category === key) }))
  .filter((g) => g.items.length))

function size(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB' }
// One request per file type; files that uploaded leave the list, failures stay so they can be retried.
async function upload() {
  busy.value = true; error.value = ''
  const problems = []; let done = 0
  for (const [cat, label] of Object.entries(props.categories)) {
    const items = queued.value.filter((f) => f.category === cat)
    if (!items.length) continue
    const form = new FormData()
    form.append('category', cat)
    items.forEach((f) => form.append('files[]', f.file))
    try {
      await http.post(props.uploadUrl, form)
      done += items.length
      items.forEach((f) => URL.revokeObjectURL(f.url))
      queued.value = queued.value.filter((f) => f.category !== cat)
    } catch (e) { problems.push(label + ': ' + (Object.values(e.errors || {})[0]?.[0] || e.message)) }
  }
  busy.value = false
  if (done) { toast.add({ severity: 'success', summary: `${done} ${done === 1 ? 'file' : 'files'} uploaded.`, life: 2500 }); emit('changed') }
  if (problems.length) error.value = problems.join(' ')
}
function remove(f) {
  confirm.require({
    header: 'Delete file?', message: `“${f.original_name}” will be permanently deleted.`, icon: 'pi pi-exclamation-triangle',
    acceptProps: { label: 'Delete', severity: 'danger' }, rejectProps: { label: 'Cancel', severity: 'secondary', outlined: true },
    accept: async () => {
      try { await http.delete(`/documents/${f.id}`); toast.add({ severity: 'success', summary: 'File deleted.', life: 2000 }); emit('changed') }
      catch (e) { toast.add({ severity: 'error', summary: e.message, life: 4000 }) }
    },
  })
}
</script>
