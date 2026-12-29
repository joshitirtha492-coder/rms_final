<template>
  <Tag :severity="severity" :value="text" />
</template>
<script setup>
import { computed } from 'vue'
import Tag from 'primevue/tag'
const props = defineProps({ state: { type: String, default: 'not_set' }, label: String })
const map = {
  active: ['success', 'Active'],
  expiring_soon: ['warn', 'Expiring soon'],
  payment_due: ['warn', 'Payment due'],
  expired: ['danger', 'Expired'],
  on_hold: ['warn', 'On hold (unpaid)'],
  suspended: ['danger', 'Suspended'],
  not_set: ['secondary', 'Not set'],
}
const severity = computed(() => (map[props.state] || map.not_set)[0])
const text = computed(() => props.label || (map[props.state] || map.not_set)[1])
</script>
