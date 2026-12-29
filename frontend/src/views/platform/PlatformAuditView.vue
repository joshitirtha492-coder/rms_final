<template>
  <div class="space-y-6">
    <div><h1 class="page-title">Platform activity</h1><p class="page-sub">Actions taken by platform administrators.</p></div>
    <AuditTable endpoint="/platform/audit" show-rehab />
  </div>
</template>
<script setup>
import AuditTable from '@/components/AuditTable.vue'
</script>
