<template>
  <div class="space-y-4">
    <div v-for="m in messages" :key="m.id" :class="['flex', mine(m) ? 'justify-end' : 'justify-start']">
      <div :class="['max-w-[85%] md:max-w-[75%] rounded-2xl px-4 py-3 shadow-sm', m.is_platform ? 'bg-teal-50 ring-1 ring-teal-100' : 'bg-white ring-1 ring-slate-200']">
        <div class="flex items-center gap-2 mb-1 text-xs">
          <span :class="['font-semibold', m.is_platform ? 'text-teal-800' : 'text-slate-700']"><i v-if="m.is_platform" class="pi pi-headphones mr-1 text-[10px]" />{{ m.author }}</span>
          <span class="text-slate-400">{{ dateTime(m.created_at) }}</span>
        </div>
        <div class="text-sm text-slate-800 whitespace-pre-wrap break-words">{{ m.body }}</div>
        <div v-if="m.attachments.length" class="mt-2 flex flex-wrap gap-2">
          <button v-for="a in m.attachments" :key="a.id" type="button" class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-1.5 py-1 text-xs hover:border-teal-300 max-w-[220px]" :aria-label="`Preview ${a.name}`" @click="preview = { name: a.name, url: a.url, mime: a.mime_type }">
            <img v-if="a.is_image" :src="a.url" alt="" class="w-10 h-10 rounded object-cover" loading="lazy" />
            <i v-else class="pi pi-file-pdf text-rose-500 text-lg px-1" />
            <span class="truncate">{{ a.name }}</span>
          </button>
        </div>
      </div>
    </div>
    <FilePreview :file="preview" @close="preview = null" />
  </div>
</template>
<script setup>
import { ref } from 'vue'
import FilePreview from '@/components/FilePreview.vue'
import { dateTime } from '@/utils/format'
// platformView: the viewer is the support team, so support messages sit on the right.
const props = defineProps({ messages: { type: Array, default: () => [] }, platformView: Boolean })
const preview = ref(null)
const mine = (m) => (props.platformView ? m.is_platform : !m.is_platform)
</script>
