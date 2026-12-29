<template>
  <div class="space-y-6">
    <div><h1 class="page-title">Audit log</h1><p class="page-sub">Who signed in, viewed, created, changed or deleted what in this rehab.</p></div>
    <AuditTable endpoint="/audit-logs" />
  </div>
</template>
<script setup>
import AuditTable from '@/components/AuditTable.vue'
</script>
