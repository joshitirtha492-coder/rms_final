<template>
  <div>
    <div v-if="codes.length">
      <Message severity="success">Two-factor authentication is on.</Message>
      <p class="text-sm text-slate-600 mt-4">Save these one-time recovery codes somewhere safe. Each works once if you lose your phone.</p>
      <div class="grid grid-cols-2 gap-2 mt-3 font-mono text-sm">
        <div v-for="c in codes" :key="c" class="rounded-lg bg-slate-100 px-3 py-2 text-center">{{ c }}</div>
      </div>
      <Button class="mt-4" label="I saved them — continue" @click="$emit('done')" />
    </div>
    <div v-else-if="setup" class="grid sm:grid-cols-[220px_1fr] gap-6 items-start">
      <div class="rounded-2xl border border-slate-200 p-2 bg-white" v-html="setup.qr_svg" />
      <div class="space-y-4">
        <ol class="text-sm text-slate-600 space-y-1.5 list-decimal pl-4">
          <li>Open Google Authenticator, Microsoft Authenticator or Authy.</li>
          <li>Scan the QR code (or type the key below).</li>
          <li>Enter the 6-digit code it shows.</li>
        </ol>
        <div class="text-xs text-slate-500">Setup key: <span class="font-mono text-slate-700 break-all">{{ setup.secret }}</span></div>
        <div class="flex flex-wrap items-center gap-3">
          <OtpBoxes v-model="code" :invalid="!!error" :disabled="busy" @complete="confirm" />
          <Button label="Confirm" :loading="busy" :disabled="code.length !== 6" @click="confirm" />
        </div>
        <p v-if="error" class="field-error">{{ error }}</p>
      </div>
    </div>
    <Button v-else label="Set up authenticator app" icon="pi pi-qrcode" :loading="busy" @click="begin" />
  </div>
</template>
<script setup>
import { ref } from 'vue'
import Button from 'primevue/button'
import OtpBoxes from '@/components/OtpBoxes.vue'
import Message from 'primevue/message'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
defineEmits(['done'])
const auth = useAuth()
const setup = ref(null); const code = ref(''); const busy = ref(false); const error = ref(''); const codes = ref([])
async function begin() { busy.value = true; try { setup.value = (await http.post('/profile/two-factor')).data } finally { busy.value = false } }
async function confirm() {
  if (busy.value) return
  busy.value = true; error.value = ''
  try { const r = await http.post('/profile/two-factor/confirm', { code: code.value }); codes.value = r.data.recovery_codes; auth.setUser(r.data.user) }
  catch (e) { error.value = e.message; code.value = '' } finally { busy.value = false }
}
</script>
