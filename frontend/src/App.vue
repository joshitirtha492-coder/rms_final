<template>
  <Toast position="top-right" />
  <ConfirmDialog />
  <router-view v-slot="{ Component }">
    <transition name="fade" mode="out-in"><component :is="Component" /></transition>
  </router-view>
</template>

<script setup>
import Toast from 'primevue/toast'
import ConfirmDialog from 'primevue/confirmdialog'
import { useToast } from 'primevue/usetoast'
import { useRouter } from 'vue-router'
import { onApiEvent } from '@/api/http'
import { useAuth } from '@/stores/auth'

const toast = useToast()
const router = useRouter()
const auth = useAuth()

onApiEvent((err) => {
  if (err.status === 401 && auth.user) {
    auth.user = null
    router.push({ name: 'login' })
    toast.add({ severity: 'warn', summary: 'Signed out', detail: err.message, life: 4000 })
  } else if (err.status === 403 && ['password_change_required', 'two_factor_setup_required'].includes(err.code)) {
    router.push({ name: 'secure-account' })
  } else if (err.status && err.status !== 422 && err.status !== 401) {
    toast.add({ severity: 'error', summary: 'Error', detail: err.message, life: 5000 })
  } else if (!err.status) {
    toast.add({ severity: 'error', summary: 'Offline', detail: err.message, life: 5000 })
  }
})
</script>
