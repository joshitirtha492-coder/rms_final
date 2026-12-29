<template>
  <div class="space-y-4">
    <div class="grid gap-3 md:grid-cols-[220px_1fr] md:items-end">
      <Field label="File type"><Select v-model="category" :options="categoryOptions" optionLabel="label" optionValue="value" aria-label="File type" class="w-full" /></Field>
      <Field :label="`Add files (up to ${max} per type)`" :error="error">
        <div class="flex flex-wrap items-center gap-2 min-h-[42px]">
          <Button type="button" label="Choose files" icon="pi pi-paperclip" severity="secondary" outlined size="small" :disabled="countOf(category) >= max" @click="input.click()" />
          <span class="text-xs text-slate-500">{{ category === galleryKey ? 'Photos: JPG, PNG or WEBP, up to 5 MB each.' : 'PDF, Word, Excel or images, up to 10 MB each.' }}</span>
        </div>
      </Field>
    </div>
    <input ref="input" type="file" multiple class="hidden" :accept="category === galleryKey ? IMAGE_ACCEPT : DOC_ACCEPT" @change="pick" />

    <!-- How many of each type are ready -->
    <div class="flex flex-wrap gap-2">
      <span v-for="o in categoryOptions" :key="o.value" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium"
            :class="countOf(o.value) ? 'bg-teal-50 text-teal-800 ring-1 ring-teal-200' : 'bg-slate-100 text-slate-500'">
        <i :class="['pi text-[10px]', countOf(o.value) ? 'pi-check-circle' : 'pi-circle']" />{{ o.label }}
        <span class="min-w-[1.25rem] h-5 px-1.5 rounded-full grid place-items-center text-[11px]" :class="countOf(o.value) ? 'bg-teal-600 text-white' : 'bg-slate-200 text-slate-600'">{{ countOf(o.value) }}</span>
      </span>
    </div>

    <!-- Files waiting to be uploaded, by type -->
    <div v-for="g in grouped" :key="g.key">
      <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">{{ g.label }} · {{ g.items.length }} {{ g.items.length === 1 ? 'file' : 'files' }}</div>
      <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
        <div v-for="(f, i) in g.items" :key="f.uid" class="flex items-center gap-3 px-3 py-2">
          <span class="w-5 text-xs text-slate-400 text-right">{{ i + 1 }}</span>
          <button type="button" class="w-10 h-10 rounded-lg overflow-hidden shrink-0 grid place-items-center border border-slate-200 bg-slate-50" :aria-label="`Preview ${f.file.name}`" @click="preview = { name: f.file.name, url: f.url, mime: f.file.type }">
            <img v-if="isImage(f.file)" :src="f.url" alt="" class="w-full h-full object-cover" />
            <i v-else :class="['pi', iconOf(f.file)]" />
          </button>
          <div class="min-w-0 flex-1">
            <div class="text-sm font-medium text-slate-800 truncate">{{ f.file.name }}</div>
            <div class="text-xs text-slate-500">{{ size(f.file.size) }}</div>
          </div>
          <Button type="button" icon="pi pi-eye" text rounded size="small" :aria-label="`Preview ${f.file.name}`" @click="preview = { name: f.file.name, url: f.url, mime: f.file.type }" />
          <Button type="button" icon="pi pi-times" text rounded size="small" severity="danger" :aria-label="`Remove ${f.file.name}`" @click="removeAt(f.uid)" />
        </div>
      </div>
    </div>
    <FilePreview :file="preview" @close="preview = null" />
  </div>
</template>

<script setup>
// Pick files of several types before uploading: shows a count per type and a list with preview and remove.
// v-model is an array of { uid, category, file, url } (url is a local blob: link, revoked on remove/unmount).
import { computed, onBeforeUnmount, ref } from 'vue'
import Button from 'primevue/button'
import Select from 'primevue/select'
import Field from '@/components/Field.vue'
import FilePreview from '@/components/FilePreview.vue'

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  categories: { type: Object, required: true }, // { key: 'Label' }
  galleryKey: { type: String, default: 'patient_gallery' },
  max: { type: Number, default: 10 },
})
const emit = defineEmits(['update:modelValue'])

const IMAGE_ACCEPT = 'image/jpeg,image/png,image/webp'
const DOC_ACCEPT = '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp'
const IMAGE_EXT = /\.(jpe?g|png|webp)$/i
const DOC_EXT = /\.(pdf|docx?|xlsx?|jpe?g|png|webp)$/i

const input = ref()
const category = ref(Object.keys(props.categories)[0])
const error = ref('')
const preview = ref(null)

const categoryOptions = computed(() => Object.entries(props.categories).map(([value, label]) => ({ value, label })))
const countOf = (key) => props.modelValue.filter((f) => f.category === key).length
const grouped = computed(() => categoryOptions.value
  .map((o) => ({ key: o.value, label: o.label, items: props.modelValue.filter((f) => f.category === o.value) }))
  .filter((g) => g.items.length))

const isImage = (file) => file.type.startsWith('image/') || IMAGE_EXT.test(file.name)
const iconOf = (file) => (/\.pdf$/i.test(file.name) ? 'pi-file-pdf text-rose-500' : /\.xlsx?$/i.test(file.name) ? 'pi-file-excel text-emerald-600' : /\.docx?$/i.test(file.name) ? 'pi-file-word text-sky-600' : 'pi-file text-slate-500')
const size = (b) => (b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB')
let seq = 0

function pick(e) {
  error.value = ''
  const list = Array.from(e.target.files || []); e.target.value = ''
  const gallery = category.value === props.galleryKey
  const room = props.max - countOf(category.value)
  const problems = []
  const added = []
  for (const file of list) {
    if (added.length >= room) { problems.push(`only ${props.max} files per type`); break }
    if (gallery ? !IMAGE_EXT.test(file.name) : !DOC_EXT.test(file.name)) { problems.push(`${file.name}: ${gallery ? 'photos only' : 'type not allowed'}`); continue }
    if (file.size > (gallery ? 5 : 10) * 1048576) { problems.push(`${file.name}: too large`); continue }
    if (props.modelValue.some((f) => f.category === category.value && f.file.name === file.name && f.file.size === file.size)) continue
    added.push({ uid: `q${Date.now()}-${seq++}`, category: category.value, file, url: URL.createObjectURL(file) })
  }
  if (problems.length) error.value = 'Skipped: ' + problems.join('; ') + '.'
  if (added.length) emit('update:modelValue', [...props.modelValue, ...added])
}
function removeAt(uid) {
  const f = props.modelValue.find((x) => x.uid === uid)
  if (f) URL.revokeObjectURL(f.url)
  emit('update:modelValue', props.modelValue.filter((x) => x.uid !== uid))
}
onBeforeUnmount(() => props.modelValue.forEach((f) => URL.revokeObjectURL(f.url)))
</script>
