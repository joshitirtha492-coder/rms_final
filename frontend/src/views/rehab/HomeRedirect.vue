<template><div /></template>
<script setup>
import { useRouter } from 'vue-router'
// The dashboard is open to every rehab user; its sections are shown according to permissions.
useRouter().replace('/dashboard')
</script>
