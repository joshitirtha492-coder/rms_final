<template>
  <AuthShell>
    <h2 class="text-2xl font-semibold text-slate-900 tracking-tight">Choose a new password</h2>
    <p class="text-slate-500 mt-1 text-sm">At least 9 characters with upper and lower case letters, a number and a symbol.</p>
    <Message v-if="done" severity="success" class="mt-6">{{ done }}</Message>
    <form v-else class="mt-8 space-y-5" @submit.prevent="submit">
      <div><label class="field-label">New password</label><Password v-model="form.password" toggleMask :invalid="!!errors.password" />
        <p v-if="errors.password" class="field-error">{{ errors.password[0] }}</p></div>
      <div><label class="field-label">Confirm new password</label><Password v-model="form.password_confirmation" :feedback="false" toggleMask /></div>
      <p v-if="errors.token" class="field-error">{{ errors.token[0] }}</p>
      <Button type="submit" label="Save password" class="w-full" :loading="busy" />
    </form>
    <router-link to="/login" class="block mt-6 text-sm text-teal-700 hover:underline"><i class="pi pi-arrow-left text-xs" /> Back to sign in</router-link>
  </AuthShell>
</template>
<script setup>
import { reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import Password from 'primevue/password'
import Message from 'primevue/message'
import AuthShell from '@/components/AuthShell.vue'
import http from '@/api/http'
const route = useRoute()
const form = reactive({ email: route.query.email || '', token: route.query.token || '', password: '', password_confirmation: '' })
const busy = ref(false); const done = ref(''); const errors = ref({})
async function submit() {
  busy.value = true; errors.value = {}
  try { const r = await http.post('/auth/reset-password', form); done.value = r.message } catch (e) { errors.value = e.errors } finally { busy.value = false }
}
</script>
