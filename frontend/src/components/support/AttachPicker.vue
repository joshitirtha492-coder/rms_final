<template>
  <div class="space-y-2">
    <div class="flex flex-wrap items-center gap-2">
      <Button type="button" icon="pi pi-paperclip" :label="`Attach (${modelValue.length}/${max})`" severity="secondary" outlined size="small" :disabled="modelValue.length >= max" @click="input.click()" />
      <span class="text-xs text-slate-500">Screenshots (JPG, PNG, WEBP) or PDF, up to 5 MB each.</span>
    </div>
    <input ref="input" type="file" multiple class="hidden" accept="image/jpeg,image/png,image/webp,application/pdf" @change="pick" />
    <p v-if="error" class="text-xs text-rose-600">{{ error }}</p>
    <div v-if="modelValue.length" class="flex flex-wrap gap-2">
      <div v-for="f in modelValue" :key="f.uid" class="flex items-center gap-2 pl-1 pr-1.5 py-1 rounded-lg border border-slate-200 bg-white text-sm max-w-[260px]">
        <button type="button" class="w-8 h-8 rounded overflow-hidden grid place-items-center bg-slate-50 shrink-0" :aria-label="`Preview ${f.file.name}`" @click="preview = { name: f.file.name, url: f.url, mime: f.file.type }">
          <img v-if="f.file.type.startsWith('image/')" :src="f.url" alt="" class="w-full h-full object-cover" />
          <i v-else class="pi pi-file-pdf text-rose-500" />
        </button>
        <span class="truncate">{{ f.file.name }}</span>
        <button type="button" class="w-6 h-6 rounded grid place-items-center text-slate-400 hover:text-rose-600 shrink-0" :aria-label="`Remove ${f.file.name}`" @click="remove(f)"><i class="pi pi-times text-xs" /></button>
      </div>
    </div>
    <FilePreview :file="preview" @close="preview = null" />
  </div>
</template>
<script setup>
// Up to `max` screenshots/PDFs for a ticket message. v-model: [{ uid, file, url }].
import { onBeforeUnmount, ref } from 'vue'
import Button from 'primevue/button'
import FilePreview from '@/components/FilePreview.vue'

const props = defineProps({ modelValue: { type: Array, default: () => [] }, max: { type: Number, default: 3 } })
const emit = defineEmits(['update:modelValue'])
const input = ref(); const error = ref(''); const preview = ref(null)
let seq = 0

function pick(e) {
  error.value = ''
  const list = Array.from(e.target.files || []); e.target.value = ''
  const added = []; const skipped = []
  for (const file of list) {
    if (props.modelValue.length + added.length >= props.max) { skipped.push(`only ${props.max} files`); break }
    if (!/\.(jpe?g|png|webp|pdf)$/i.test(file.name)) { skipped.push(`${file.name}: not a screenshot or PDF`); continue }
    if (file.size > 5 * 1048576) { skipped.push(`${file.name}: over 5 MB`); continue }
    added.push({ uid: `a${Date.now()}-${seq++}`, file, url: URL.createObjectURL(file) })
  }
  if (skipped.length) error.value = 'Skipped: ' + skipped.join('; ') + '.'
  if (added.length) emit('update:modelValue', [...props.modelValue, ...added])
}
function remove(f) {
  URL.revokeObjectURL(f.url)
  emit('update:modelValue', props.modelValue.filter((x) => x.uid !== f.uid))
}
onBeforeUnmount(() => props.modelValue.forEach((f) => URL.revokeObjectURL(f.url)))
</script>
