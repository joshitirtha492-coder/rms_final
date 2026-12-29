<template>
  <div class="card"><EmptyState icon="pi-lock" title="No access to this section" text="Your role does not include this area. Ask your Rehab Admin if you need it.">
    <router-link to="/profile"><Button label="My profile" severity="secondary" outlined /></router-link></EmptyState></div>
</template>
<script setup>
import Button from 'primevue/button'
import EmptyState from '@/components/EmptyState.vue'
</script>
