<template>
  <div class="flex items-center gap-4">
    <div class="w-24 h-28 rounded-xl border border-slate-200 bg-slate-50 overflow-hidden grid place-items-center shrink-0">
      <img v-if="preview" :src="preview" class="w-full h-full object-cover" alt="Photo preview" />
      <i v-else class="pi pi-user text-3xl text-slate-300" />
    </div>
    <div class="space-y-2">
      <div class="flex flex-wrap gap-2">
        <Button :label="preview ? 'Replace' : 'Choose photo'" icon="pi pi-image" size="small" severity="secondary" outlined @click="input.click()" />
        <Button v-if="preview" label="Remove" icon="pi pi-times" size="small" severity="danger" text @click="clear" />
      </div>
      <p class="text-xs text-slate-500">{{ hint }}</p>
      <p v-if="error" class="field-error">{{ error }}</p>
    </div>
    <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pick" />
  </div>
</template>

<script setup>
// Passport-style photo picker. v-model holds the chosen File (or null); `remove` fires when an existing photo is removed.
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import Button from 'primevue/button'

const props = defineProps({ modelValue: { type: Object, default: null }, currentUrl: String, hint: { type: String, default: 'JPG, PNG or WEBP, up to 5 MB.' } })
const emit = defineEmits(['update:modelValue', 'remove'])
const input = ref()
const error = ref('')
const removed = ref(false)
const localUrl = ref('')

watch(() => props.modelValue, (f) => {
  if (localUrl.value) URL.revokeObjectURL(localUrl.value)
  localUrl.value = f ? URL.createObjectURL(f) : ''
})
watch(() => props.currentUrl, () => { removed.value = false })
onBeforeUnmount(() => localUrl.value && URL.revokeObjectURL(localUrl.value))

const preview = computed(() => localUrl.value || (!removed.value && props.currentUrl) || '')

function pick(e) {
  const f = e.target.files?.[0]
  e.target.value = ''
  error.value = ''
  if (!f) return
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) { error.value = 'Choose a JPG, PNG or WEBP image.'; return }
  if (f.size > 5 * 1024 * 1024) { error.value = 'The photo must be 5 MB or smaller.'; return }
  emit('update:modelValue', f)
}
function clear() {
  if (props.modelValue) emit('update:modelValue', null)
  else { removed.value = true; emit('remove') }
}
</script>
