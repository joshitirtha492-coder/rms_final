<template>
  <AuthShell>
    <h2 class="text-2xl font-semibold text-slate-900 tracking-tight">Reset your password</h2>
    <p class="text-slate-500 mt-1 text-sm">Enter your work email and we'll send a reset link.</p>
    <Message v-if="done" severity="success" class="mt-6">{{ done }}</Message>
    <form v-else class="mt-8 space-y-5" @submit.prevent="submit">
      <div><label class="field-label">Email</label><InputText v-model="email" type="email" :invalid="!!error" />
        <p v-if="error" class="field-error">{{ error }}</p></div>
      <Button type="submit" label="Send reset link" class="w-full" :loading="busy" />
    </form>
    <router-link to="/login" class="block mt-6 text-sm text-teal-700 hover:underline"><i class="pi pi-arrow-left text-xs" /> Back to sign in</router-link>
  </AuthShell>
</template>
<script setup>
import { ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import AuthShell from '@/components/AuthShell.vue'
import http from '@/api/http'
const email = ref(''); const busy = ref(false); const done = ref(''); const error = ref('')
async function submit() {
  busy.value = true; error.value = ''
  try { const r = await http.post('/auth/forgot-password', { email: email.value }); done.value = r.message } catch (e) { error.value = e.message } finally { busy.value = false }
}
</script>
