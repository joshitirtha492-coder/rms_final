<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="page-title">Rehabs</h1><p class="page-sub">Create rehabs and give each one its first administrator.</p></div>
      <Button label="Add rehab" icon="pi pi-plus" @click="openCreate" />
    </div>
    <div class="card">
      <div class="p-4 flex flex-wrap gap-3 border-b border-slate-100">
        <IconField class="flex-1 min-w-[220px]"><InputIcon class="pi pi-search" /><InputText v-model="q" placeholder="Search name, code or email" @input="debounced" /></IconField>
        <SelectButton v-model="status" :options="statusOptions" optionLabel="l" optionValue="v" @change="load(1)" />
      </div>
      <DataTable :value="rows" :loading="loading" lazy paginator :rows="meta.per_page || 15" :totalRecords="meta.total || 0" @page="(e) => load(e.page + 1)" rowHover @row-click="(e) => $router.push(`/platform/rehabs/${e.data.id}`)" class="cursor-pointer">
        <template #empty><EmptyState icon="pi-building" title="No rehabs found" /></template>
        <Column header="Rehab"><template #body="{ data }">
          <div class="flex items-center gap-3"><div class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 grid place-items-center font-semibold text-xs">{{ data.code }}</div>
            <div><div class="font-medium text-slate-800">{{ data.name }}</div><div class="text-xs text-slate-500">{{ data.email || data.phone || '—' }}</div></div></div>
        </template></Column>
        <Column header="Staff" field="staff_count" />
        <Column header="Patients"><template #body="{ data }">{{ data.patients_in_treatment }} <span class="text-slate-400">/ {{ data.patients_total }}</span></template></Column>
        <Column header="Subscription"><template #body="{ data }"><SubscriptionTag :state="data.subscription?.state" />
          <div v-if="data.subscription?.expires_at" class="text-xs text-slate-500 mt-1 whitespace-nowrap">Expires {{ date(data.subscription.expires_at) }}</div></template></Column>
        <Column header="Access"><template #body="{ data }"><Tag v-if="data.status === 'active'" severity="success" value="Active" /><Tag v-else-if="data.suspension_type === 'payment'" severity="warn" value="On hold" /><Tag v-else severity="danger" value="Suspended" /></template></Column>
        <Column header="Created"><template #body="{ data }">{{ date(data.created_at) }}</template></Column>
      </DataTable>
    </div>

    <Dialog v-model:visible="showCreate" modal header="Add a new rehab" :style="{ width: '780px' }" :breakpoints="{ '820px': '95vw' }">
      <form class="space-y-6" autocomplete="off" @submit.prevent="create">
        <div>
          <div class="section-title mb-3"><i class="pi pi-building text-teal-600" /> Rehab details</div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Rehab name *" :error="errors.name"><InputText v-model="form.name" name="rehab_name" autocomplete="off" placeholder="Attariya Rehabilitation Centre" /></Field>
            <Field label="Name in Nepali" :error="errors.name_ne"><InputText v-model="form.name_ne" name="rehab_name_ne" autocomplete="off" placeholder="अत्तरिया पुनर्स्थापना केन्द्र" /></Field>
            <Field label="Rehab code * (2–6 letters, used in every ID)" :error="errors.code"><InputText v-model="form.code" name="rehab_code" autocomplete="off" placeholder="ATR" maxlength="6" class="uppercase" /></Field>
            <Field label="PAN / VAT number" :error="errors.pan_vat_number"><InputText v-model="form.pan_vat_number" name="rehab_pan_vat" autocomplete="off" /></Field>
            <Field label="Email" :error="errors.email"><InputText v-model="form.email" name="rehab_contact_email" autocomplete="off" type="email" /></Field>
            <Field label="Phone" :error="errors.phone"><InputText v-model="form.phone" name="rehab_contact_phone" autocomplete="off" /></Field>
            <Field label="Address" :error="errors.address" class="sm:col-span-2"><InputText v-model="form.address" name="rehab_address" autocomplete="off" /></Field>
          </div>
        </div>
        <div class="pt-4 border-t border-slate-100">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div class="section-title"><i class="pi pi-user text-teal-600" /> First Rehab Admin (Login credentials)</div>
            <Button type="button" label="Generate all" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="generateAll" />
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Full name *" :error="errors.admin_name">
              <InputText v-model="form.admin_name" name="new_rehab_admin_name" autocomplete="off" placeholder="Admin full name" />
            </Field>
            <Field label="Phone" :error="errors.admin_phone">
              <InputText v-model="form.admin_phone" name="new_rehab_admin_phone" autocomplete="off" inputmode="tel" placeholder="98XXXXXXXX" />
            </Field>
            <Field label="Login username *" :error="errors.admin_username">
              <div class="flex gap-2">
                <InputText v-model="form.admin_username" name="new_rehab_admin_username" autocomplete="off" placeholder="e.g. atr_admin" class="flex-1 font-mono" />
                <Button type="button" label="Generate" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="generateUsername" />
              </div>
            </Field>
            <Field label="Email (optional, for alerts)" :error="errors.admin_email">
              <InputText v-model="form.admin_email" name="new_rehab_admin_email" autocomplete="off" type="email" placeholder="admin@rehab.com" />
            </Field>
            <Field label="Password *" :error="errors.admin_password">
              <div class="flex gap-2">
                <Password v-model="form.admin_password" class="flex-1" :inputProps="{ name: 'new_rehab_admin_password', autocomplete: 'new-password' }" toggleMask />
                <Button type="button" label="Generate" icon="pi pi-key" size="small" severity="secondary" outlined @click="generatePassword" />
              </div>
            </Field>
            <Field label="Confirm password *" :error="errors.admin_password_confirmation">
              <Password v-model="form.admin_password_confirmation" :feedback="false" :inputProps="{ name: 'new_rehab_admin_password_confirm', autocomplete: 'new-password' }" toggleMask />
            </Field>
            <Field label="2FA Authenticator code (6 digits) *" :error="errors.admin_fixed_otp">
              <div class="flex gap-2">
                <InputText v-model="form.admin_fixed_otp" name="new_rehab_admin_otp" autocomplete="off" maxlength="6" inputmode="numeric" placeholder="e.g. 482913" class="flex-1 font-mono tracking-widest" @input="form.admin_fixed_otp = String(form.admin_fixed_otp || '').replace(/\D/g, '').slice(0, 6)" />
                <Button type="button" label="Generate" icon="pi pi-shield" size="small" severity="secondary" outlined @click="generateOtp" />
              </div>
            </Field>
            <div class="flex items-end pb-1">
              <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                <Checkbox v-model="form.must_change_password" binary />
                <span>Require password change on first sign-in</span>
              </label>
            </div>
          </div>
          <p class="text-xs text-slate-500 mt-3">
            The rehab admin can sign in directly using this <strong>username</strong> (or email), <strong>password</strong>, and <strong>6-digit 2FA code</strong>.
          </p>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
          <Button type="button" label="Copy credentials" icon="pi pi-copy" severity="secondary" text :disabled="!form.admin_username && !form.admin_password && !form.admin_fixed_otp" @click="copyFormCreds" />
          <div class="flex gap-2">
            <Button type="button" label="Cancel" severity="secondary" text @click="showCreate = false" />
            <Button type="submit" label="Create rehab" icon="pi pi-check" :loading="busy" />
          </div>
        </div>
      </form>
    </Dialog>

    <Dialog v-model:visible="showCreds" modal header="Rehab created — Admin login credentials" :style="{ width: '520px' }" :breakpoints="{ '560px': '95vw' }">
      <div v-if="createdCreds" class="space-y-4">
        <p class="text-sm text-slate-600">Share these credentials privately with <strong>{{ createdCreds.rehabName }}</strong>. Save or copy them now — the password and 2FA code are stored hashed and will not be shown again.</p>
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2.5 text-sm">
          <div class="flex justify-between gap-3"><span class="text-slate-500">Login URL</span><span class="font-mono text-slate-800">{{ createdCreds.loginUrl }}</span></div>
          <div class="flex justify-between gap-3"><span class="text-slate-500">Username</span><span class="font-mono font-semibold text-slate-900">{{ createdCreds.username }}</span></div>
          <div v-if="createdCreds.email" class="flex justify-between gap-3"><span class="text-slate-500">Email</span><span class="font-mono text-slate-800">{{ createdCreds.email }}</span></div>
          <div class="flex justify-between gap-3"><span class="text-slate-500">Password</span><span class="font-mono font-semibold text-slate-900">{{ createdCreds.password }}</span></div>
          <div class="flex justify-between gap-3"><span class="text-slate-500">2FA Code</span><span class="font-mono font-semibold tracking-widest text-teal-700">{{ createdCreds.otp }}</span></div>
        </div>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Copy all" icon="pi pi-copy" severity="secondary" outlined @click="copyCreatedCreds" />
          <Button type="button" label="Open rehab" icon="pi pi-arrow-right" iconPos="right" @click="goToCreatedRehab" />
        </div>
      </div>
    </Dialog>
  </div>
</template>
<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import Checkbox from 'primevue/checkbox'
import SelectButton from 'primevue/selectbutton'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import { useToast } from 'primevue/usetoast'
import EmptyState from '@/components/EmptyState.vue'
import SubscriptionTag from '@/components/platform/SubscriptionTag.vue'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { date, label } from '@/utils/format'

const route = useRoute(); const router = useRouter(); const toast = useToast()
const rows = ref([]); const meta = ref({}); const loading = ref(false); const q = ref(''); const status = ref('')
const statusOptions = [{ l: 'All', v: '' }, { l: 'Active', v: 'active' }, { l: 'On hold / suspended', v: 'suspended' }]
const showCreate = ref(false); const showCreds = ref(false); const createdCreds = ref(null); const busy = ref(false); const errors = ref({})
const blank = () => ({
  name: '', name_ne: '', code: '', email: '', phone: '', address: '', pan_vat_number: '',
  admin_name: '', admin_username: '', admin_email: '', admin_phone: '',
  admin_password: '', admin_password_confirmation: '', admin_fixed_otp: '', must_change_password: false,
})
const form = reactive(blank())

function randInt(max) {
  if (window.crypto?.getRandomValues) {
    const arr = new Uint32Array(1)
    window.crypto.getRandomValues(arr)
    return arr[0] % max
  }
  return Math.floor(Math.random() * max)
}
function generateUsername() {
  const prefix = (form.code || 'rehab').toLowerCase().replace(/[^a-z0-9]/g, '') || 'rehab'
  form.admin_username = `${prefix}_admin_${String(randInt(90) + 10)}`
}
function generatePassword() {
  const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'
  const lower = 'abcdefghijkmnpqrstuvwxyz'
  const nums = '23456789'
  const syms = '@#$%&*!'
  const all = upper + lower + nums + syms
  const chars = [upper[randInt(upper.length)], lower[randInt(lower.length)], nums[randInt(nums.length)], syms[randInt(syms.length)]]
  for (let i = 0; i < 8; i++) chars.push(all[randInt(all.length)])
  for (let i = chars.length - 1; i > 0; i--) { const j = randInt(i + 1); [chars[i], chars[j]] = [chars[j], chars[i]] }
  const pw = chars.join('')
  form.admin_password = pw
  form.admin_password_confirmation = pw
}
function generateOtp() {
  form.admin_fixed_otp = String(randInt(1000000)).padStart(6, '0')
}
function generateAll() {
  generateUsername()
  generatePassword()
  generateOtp()
}
async function copyText(text, labelText = 'Copied') {
  try {
    await navigator.clipboard.writeText(text)
    toast.add({ severity: 'success', summary: labelText, detail: 'Copied to clipboard.', life: 2500 })
  } catch {
    toast.add({ severity: 'warn', summary: 'Copy manually', detail: 'Clipboard permission denied.', life: 3000 })
  }
}
function formatCredsText(c) {
  return [
    `Rehab: ${c.rehabName}`,
    `Login URL: ${c.loginUrl}`,
    `Username: ${c.username}`,
    c.email ? `Email: ${c.email}` : null,
    `Password: ${c.password}`,
    `2FA Code: ${c.otp}`,
  ].filter(Boolean).join('\n')
}
const copyFormCreds = () => copyText(formatCredsText({
  rehabName: form.name || form.code || 'New Rehab',
  loginUrl: `${window.location.origin}/login`,
  username: form.admin_username,
  email: form.admin_email,
  password: form.admin_password,
  otp: form.admin_fixed_otp,
}), 'Credentials copied')
const copyCreatedCreds = () => copyText(formatCredsText(createdCreds.value), 'Credentials copied')
function goToCreatedRehab() {
  const id = createdCreds.value?.rehabId
  showCreds.value = false
  if (id) router.push(`/platform/rehabs/${id}`)
}

async function load(page = 1) {
  loading.value = true
  try { const r = await http.get('/platform/rehabs', { params: { page, q: q.value, status: status.value } }); rows.value = r.data; meta.value = r.meta } finally { loading.value = false }
}
let t; function debounced() { clearTimeout(t); t = setTimeout(() => load(1), 300) }
function openCreate() { Object.assign(form, blank()); errors.value = {}; showCreate.value = true }
async function create() {
  busy.value = true; errors.value = {}
  try {
    const r = await http.post('/platform/rehabs', { ...form, code: form.code.toUpperCase() })
    createdCreds.value = {
      rehabId: r.data.rehab.id,
      rehabName: r.data.rehab.name,
      loginUrl: `${window.location.origin}/login`,
      username: r.data.admin.username,
      email: r.data.admin.email,
      password: form.admin_password,
      otp: form.admin_fixed_otp,
    }
    showCreate.value = false
    showCreds.value = true
    toast.add({ severity: 'success', summary: 'Rehab created', detail: r.message, life: 5000 })
    load(1)
  } catch (e) { errors.value = e.errors; if (!Object.keys(e.errors).length) toast.add({ severity: 'error', summary: 'Not created', detail: e.message }) } finally { busy.value = false }
}
onMounted(() => { load(); if (route.query.new) openCreate() })
</script>
