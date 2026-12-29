<template>
  <div class="space-y-6">
    <div><h1 class="page-title">Staff across rehabs</h1><p class="page-sub">Every rehab's staff accounts, grouped by rehab. Click a person to see their details.</p></div>
    <PlatformStaffTable :initialRehab="route.query.rehab ? Number(route.query.rehab) : null" />
  </div>
</template>
<script setup>
import { useRoute } from 'vue-router'
import PlatformStaffTable from '@/components/platform/PlatformStaffTable.vue'
const route = useRoute()
</script>
