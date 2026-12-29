<template>
  <form class="space-y-4" autocomplete="off" @submit.prevent="save">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-slate-600">
        <Tag v-if="auth.user?.security.fixed_code_set" severity="success" value="Permanent code set" icon="pi pi-check" class="mr-2" />
        Choose or generate a 6-digit code to use at sign-in. Verify via Gmail OTP — or use <strong>Manual (password)</strong> if email could not be sent.
      </p>
      <SelectButton v-model="f.mode" :options="modes" optionLabel="l" optionValue="v" :allowEmpty="false" />
    </div>

    <div v-if="mailWarning" class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm flex flex-wrap items-center justify-between gap-2">
      <span><i class="pi pi-exclamation-triangle mr-1.5" /> {{ mailWarning }}</span>
      <Button type="button" label="Switch to manual fallback" size="small" severity="warn" outlined @click="f.mode = 'manual'" />
    </div>

    <div class="grid sm:grid-cols-3 gap-3">
      <Field label="New 6-digit code" :error="errors.code">
        <div class="flex gap-2">
          <InputText v-model="f.code" name="fixed_2fa_new" maxlength="6" inputmode="numeric" autocomplete="off" placeholder="e.g. 482913" class="flex-1 font-mono tracking-widest" @input="f.code = cleanDigits(f.code)" />
          <Button type="button" label="Generate" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="generateCode" />
        </div>
      </Field>
      <Field label="Repeat code">
        <InputText v-model="f.code_confirmation" name="fixed_2fa_repeat" maxlength="6" inputmode="numeric" autocomplete="off" placeholder="Repeat 6 digits" class="font-mono tracking-widest" @input="f.code_confirmation = cleanDigits(f.code_confirmation)" />
      </Field>

      <Field v-if="f.mode === 'email_otp'" label="Gmail verification code" :error="errors.email_otp">
        <div class="flex gap-2">
          <InputText v-model="f.email_otp" name="fixed_2fa_email_otp" maxlength="6" inputmode="numeric" autocomplete="off" placeholder="OTP from Gmail" class="flex-1 font-mono tracking-widest" @input="f.email_otp = cleanDigits(f.email_otp)" />
          <Button type="button" label="Send OTP" icon="pi pi-send" size="small" severity="secondary" outlined :loading="sending" @click="sendOtp" />
        </div>
        <span v-if="otpSentTo" class="text-xs text-teal-700 mt-1 block">Sent to {{ otpSentTo }} (valid 10 min)</span>
      </Field>
      <Field v-else label="Current password (manual fallback)" :error="errors.password">
        <InputText v-model="f.password" name="fixed_2fa_current_password" type="password" autocomplete="current-password" placeholder="Your account password" />
      </Field>
    </div>

    <div class="flex justify-end">
      <Button type="submit" :label="auth.user?.security.fixed_code_set ? 'Change 2FA code' : 'Save 2FA code'" icon="pi pi-key" :loading="busy" />
    </div>
  </form>
</template>
<script setup>
import { reactive, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import SelectButton from 'primevue/selectbutton'
import Tag from 'primevue/tag'
import { useToast } from 'primevue/usetoast'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'

const emit = defineEmits(['done'])
const auth = useAuth(); const toast = useToast()
const modes = [
  { l: 'Verify via Gmail', v: 'email_otp' },
  { l: 'Manual (password)', v: 'manual' },
]
const f = reactive({ mode: 'email_otp', code: '', code_confirmation: '', email_otp: '', password: '' })
const errors = ref({}); const busy = ref(false); const sending = ref(false)
const otpSentTo = ref(''); const mailWarning = ref('')

const cleanDigits = (v) => String(v || '').replace(/\D/g, '').slice(0, 6)
function generateCode() {
  const n = window.crypto?.getRandomValues ? window.crypto.getRandomValues(new Uint32Array(1))[0] % 1000000 : Math.floor(Math.random() * 1000000)
  const code = String(n).padStart(6, '0')
  f.code = code
  f.code_confirmation = code
}
async function sendOtp() {
  sending.value = true; mailWarning.value = ''; errors.value = {}
  try {
    const r = await http.post('/profile/two-factor/fixed-code/send-otp')
    if (r.data?.sent) {
      otpSentTo.value = r.data.recipient || 'your Gmail'
      toast.add({ severity: 'success', summary: 'OTP sent', detail: r.message, life: 5000 })
    } else {
      mailWarning.value = r.data?.error || r.message
      toast.add({ severity: 'warn', summary: 'Email not sent', detail: 'Switch to Manual (password) mode to set your 2FA code.', life: 5000 })
    }
  } catch (e) {
    mailWarning.value = e.message
  } finally { sending.value = false }
}
async function save() {
  busy.value = true; errors.value = {}
  try {
    const r = await http.put('/profile/two-factor/fixed-code', f)
    toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 5000 })
    Object.assign(f, { code: '', code_confirmation: '', email_otp: '', password: '' })
    otpSentTo.value = ''; mailWarning.value = ''
    await auth.fetch()
    emit('done')
  } catch (e) {
    errors.value = Object.fromEntries(Object.entries(e.errors || {}).map(([k, v]) => [k, v[0]]))
    if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: e.message, life: 5000 })
  } finally { busy.value = false }
}
</script>
