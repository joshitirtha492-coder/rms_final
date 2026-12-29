<template>
  <div class="space-y-6">
    <div><h1 class="page-title">Patients across rehabs</h1><p class="page-sub">Every rehab's patients, grouped by rehab. Click a patient to see their record.</p></div>
    <PlatformPatientsTable :initialRehab="route.query.rehab ? Number(route.query.rehab) : null" :initialStatus="['in_treatment', 'discharged'].includes(route.query.status) ? route.query.status : 'all'" />
  </div>
</template>
<script setup>
import { useRoute } from 'vue-router'
import PlatformPatientsTable from '@/components/platform/PlatformPatientsTable.vue'
const route = useRoute()
</script>
