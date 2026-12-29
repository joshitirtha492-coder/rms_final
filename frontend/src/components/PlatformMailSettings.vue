<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <div class="section-title"><i class="pi pi-envelope text-teal-600" /> Free SMTP & Alert Gmail</div>
        <p class="text-sm text-slate-500 mt-1">
          Configure a free SMTP service (e.g. <strong>Brevo Free: 300/day</strong> or <strong>Gmail App Password</strong>) and your alert Gmail. Every 2FA change sends a notification and optional OTP code there.
        </p>
      </div>
      <div class="text-right">
        <div class="text-xs text-slate-500">Emails sent this month</div>
        <div class="text-sm font-semibold text-slate-800">{{ meta.sent_this_month }} / {{ meta.monthly_limit }}</div>
        <div class="w-36 h-2 rounded-full bg-slate-100 mt-1 overflow-hidden">
          <div class="h-full rounded-full transition-all" :class="usagePct >= 90 ? 'bg-rose-500' : usagePct >= 70 ? 'bg-amber-500' : 'bg-teal-500'" :style="{ width: `${usagePct}%` }" />
        </div>
      </div>
    </div>

    <form class="space-y-4" autocomplete="off" @submit.prevent="save">
      <div class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
        <label class="flex items-center gap-2.5 text-sm font-medium text-slate-800 cursor-pointer">
          <ToggleSwitch v-model="f.smtp_enabled" />
          <span>Enable free SMTP email & 2FA alerts</span>
        </label>
        <SelectButton v-model="f.smtp_provider" :options="providers" optionLabel="l" optionValue="v" :allowEmpty="false" @change="applyPreset" />
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <Field label="Alert / Recovery Gmail *" :error="errors.alert_email" class="sm:col-span-2 lg:col-span-2">
          <InputText v-model="f.alert_email" name="platform_alert_email" autocomplete="off" type="email" placeholder="yourname@gmail.com" />
        </Field>
        <Field label="Monthly free limit" :error="errors.monthly_limit">
          <InputNumber v-model="f.monthly_limit" :min="1" :max="10000" />
        </Field>
        <Field label="SMTP host *" :error="errors.smtp_host">
          <InputText v-model="f.smtp_host" name="platform_smtp_host" autocomplete="off" placeholder="smtp-relay.brevo.com" />
        </Field>
        <Field label="Port *" :error="errors.smtp_port">
          <InputNumber v-model="f.smtp_port" :min="1" :max="65535" :useGrouping="false" />
        </Field>
        <Field label="Encryption" :error="errors.smtp_encryption">
          <Select v-model="f.smtp_encryption" :options="encryptions" optionLabel="l" optionValue="v" />
        </Field>
        <Field label="SMTP username / login" :error="errors.smtp_username">
          <InputText v-model="f.smtp_username" name="platform_smtp_user" autocomplete="off" placeholder="SMTP login or Gmail address" />
        </Field>
        <Field :label="meta.smtp_password_set ? 'SMTP password / App key (saved)' : 'SMTP password / App key'" :error="errors.smtp_password">
          <Password v-model="f.smtp_password" :feedback="false" toggleMask :inputProps="{ name: 'platform_smtp_pass', autocomplete: 'new-password', placeholder: meta.smtp_password_set ? 'Leave blank to keep saved key' : 'App password or SMTP key' }" />
        </Field>
        <Field label="From email *" :error="errors.smtp_from_email">
          <InputText v-model="f.smtp_from_email" name="platform_smtp_from" autocomplete="off" type="email" placeholder="yourname@gmail.com" />
        </Field>
        <Field label="From name" :error="errors.smtp_from_name" class="sm:col-span-2 lg:col-span-3">
          <InputText v-model="f.smtp_from_name" name="platform_smtp_from_name" autocomplete="off" placeholder="Rehabilitation Management System" />
        </Field>
      </div>

      <p class="text-xs text-slate-500">
        <strong>Tip:</strong> For <strong>Gmail SMTP</strong>, use host <code>smtp.gmail.com</code>, port <code>587</code>, TLS, your Gmail as username &amp; From email, and a 16-character Google <em>App Password</em>. For <strong>Brevo Free (300/day)</strong>, use <code>smtp-relay.brevo.com</code>, port <code>587</code>, TLS, and your Brevo SMTP key. If mail fails, you can still update 2FA manually using your current password.
      </p>

      <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
        <Button type="button" label="Send test email" icon="pi pi-send" severity="secondary" outlined :loading="testing" :disabled="!f.alert_email" @click="sendTest" />
        <Button type="submit" label="Save email settings" icon="pi pi-check" :loading="busy" />
      </div>
    </form>

    <div v-if="meta.recent_logs?.length" class="pt-3 border-t border-slate-100">
      <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Recent platform email log</div>
      <div class="divide-y divide-slate-100 text-xs">
        <div v-for="log in meta.recent_logs" :key="log.id" class="py-2 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <Tag :severity="log.status === 'sent' ? 'success' : log.status === 'failed' ? 'danger' : 'warn'" :value="log.status" />
            <span class="font-medium text-slate-700">{{ log.type }}</span>
            <span class="text-slate-500">→ {{ log.recipient }}</span>
          </div>
          <div class="text-slate-400">
            <span v-if="log.error" class="text-rose-500 mr-2">{{ log.error.slice(0, 70) }}</span>
            {{ dateTime(log.created_at) }}
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Password from 'primevue/password'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import ToggleSwitch from 'primevue/toggleswitch'
import Tag from 'primevue/tag'
import { useToast } from 'primevue/usetoast'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { dateTime } from '@/utils/format'

const toast = useToast()
const busy = ref(false)
const testing = ref(false)
const errors = ref({})
const meta = ref({ smtp_password_set: false, sent_this_month: 0, monthly_limit: 300, recent_logs: [] })

const providers = [
  { l: 'Brevo (300/day)', v: 'brevo' },
  { l: 'Gmail SMTP', v: 'gmail' },
  { l: 'Custom', v: 'custom' },
]
const encryptions = [
  { l: 'TLS (587)', v: 'tls' },
  { l: 'SSL (465)', v: 'ssl' },
  { l: 'None', v: 'none' },
]

const f = reactive({
  smtp_enabled: false,
  smtp_provider: 'brevo',
  smtp_host: 'smtp-relay.brevo.com',
  smtp_port: 587,
  smtp_encryption: 'tls',
  smtp_username: '',
  smtp_password: '',
  smtp_from_email: '',
  smtp_from_name: 'Rehabilitation Management System',
  alert_email: '',
  monthly_limit: 300,
})

const usagePct = computed(() => Math.min(100, Math.round(((meta.value.sent_this_month || 0) / Math.max(1, meta.value.monthly_limit || 300)) * 100)))

function applyPreset() {
  if (f.smtp_provider === 'brevo') {
    f.smtp_host = 'smtp-relay.brevo.com'
    f.smtp_port = 587
    f.smtp_encryption = 'tls'
  } else if (f.smtp_provider === 'gmail') {
    f.smtp_host = 'smtp.gmail.com'
    f.smtp_port = 587
    f.smtp_encryption = 'tls'
    if (f.alert_email && !f.smtp_username) f.smtp_username = f.alert_email
    if (f.alert_email && !f.smtp_from_email) f.smtp_from_email = f.alert_email
  }
}

function hydrate(d) {
  meta.value = d
  Object.assign(f, {
    smtp_enabled: !!d.smtp_enabled,
    smtp_provider: d.smtp_provider || 'brevo',
    smtp_host: d.smtp_host || '',
    smtp_port: d.smtp_port || 587,
    smtp_encryption: d.smtp_encryption || 'tls',
    smtp_username: d.smtp_username || '',
    smtp_password: '',
    smtp_from_email: d.smtp_from_email || '',
    smtp_from_name: d.smtp_from_name || 'Rehabilitation Management System',
    alert_email: d.alert_email || '',
    monthly_limit: d.monthly_limit || 300,
  })
}

async function load() {
  try {
    const r = await http.get('/platform/mail-settings')
    hydrate(r.data)
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not load email settings', detail: e.message, life: 4000 })
  }
}

async function save() {
  busy.value = true; errors.value = {}
  try {
    const r = await http.put('/platform/mail-settings', f)
    hydrate(r.data)
    toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 4000 })
  } catch (e) {
    errors.value = Object.fromEntries(Object.entries(e.errors || {}).map(([k, v]) => [k, v[0]]))
    if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Not saved', detail: e.message, life: 4000 })
  } finally { busy.value = false }
}

async function sendTest() {
  testing.value = true
  try {
    const r = await http.post('/platform/mail-settings/test', { to: f.alert_email })
    if (r.data?.view) hydrate(r.data.view)
    toast.add({ severity: r.data?.sent ? 'success' : 'warn', summary: r.data?.sent ? 'Email sent' : 'Email not sent', detail: r.message, life: 6000 })
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Test failed', detail: e.message, life: 5000 })
  } finally { testing.value = false }
}

onMounted(load)
</script>
