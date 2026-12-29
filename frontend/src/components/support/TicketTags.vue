<template>
  <span class="inline-flex items-center gap-1.5 flex-wrap">
    <Tag v-if="status" :value="statusLabel || status" :severity="statusSev" />
    <Tag v-if="priority && priority !== 'normal'" :value="priorityLabel" :severity="prioritySev" icon="pi pi-flag" />
  </span>
</template>
<script setup>
import { computed } from 'vue'
import Tag from 'primevue/tag'
const props = defineProps({ status: String, statusLabel: String, priority: String })
const statusSev = computed(() => ({ open: 'info', in_progress: 'warn', waiting: 'contrast', resolved: 'success', closed: 'secondary' }[props.status] || 'secondary'))
const prioritySev = computed(() => ({ urgent: 'danger', high: 'warn', low: 'secondary' }[props.priority] || 'secondary'))
const priorityLabel = computed(() => ({ urgent: 'Urgent', high: 'High', low: 'Low' }[props.priority] || props.priority))
</script>
