<template>
  <div class="space-y-6">
    <div v-if="auth.can('staff.manage')" class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80 gap-1">
      <router-link
        to="/staff"
        class="px-4 py-1.5 rounded-lg text-sm font-medium transition-colors bg-white text-teal-700 shadow-sm"
      >
        <i class="pi pi-id-card mr-1.5 text-xs" />Staff
      </router-link>
      <router-link
        to="/shareholders"
        class="px-4 py-1.5 rounded-lg text-sm font-medium transition-colors text-slate-600 hover:text-slate-900"
      >
        <i class="pi pi-chart-pie mr-1.5 text-xs" />Shareholders
      </router-link>
    </div>
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="page-title">Staff</h1><p class="page-sub">Each person signs in with their own email and only sees what their role allows.</p></div>
      <Button v-if="auth.can('staff.manage')" label="Add staff" icon="pi pi-user-plus" @click="openForm()" />
    </div>
    <div class="card">
      <div class="p-4 flex flex-wrap gap-3 border-b border-slate-100">
        <IconField class="flex-1 min-w-[220px]"><InputIcon class="pi pi-search" /><InputText v-model="q" placeholder="Search name, email or staff ID" aria-label="Search staff" @input="debounced" /></IconField>
        <SelectButton v-model="status" :options="[{ l: 'Active', v: '' }, { l: 'Inactive', v: 'inactive' }, { l: 'All', v: 'all' }]" optionLabel="l" optionValue="v" :allowEmpty="false" @change="load(1)" />
      </div>
      <div class="p-5">
        <div v-if="loading" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <div v-for="i in 3" :key="i" class="h-44 rounded-2xl bg-slate-100 animate-pulse" />
        </div>
        <EmptyState v-else-if="!rows.length" icon="pi-id-card" title="No staff found" :text="q ? 'Try a different search.' : ''" />
        <div v-else class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <div v-for="data in rows" :key="data.id" class="rounded-2xl border border-slate-200 bg-white p-4 flex flex-col gap-3 hover:border-teal-300 hover:shadow-md transition">
            <div class="flex items-start gap-3">
              <button type="button" class="shrink-0 focus:outline-none" :aria-label="`Open profile of ${data.name}`" @click="openProfile(data)">
                <img v-if="data.photo_url" :key="data.photo_url" :src="data.photo_url" :alt="`Photo of ${data.name}`" class="w-16 h-20 rounded-xl object-cover border border-slate-200 hover:border-teal-400 transition" loading="lazy" />
                <div v-else class="w-16 h-20 rounded-xl bg-teal-50 text-teal-700 grid place-items-center text-lg font-bold">{{ initials(data.name) }}</div>
              </button>
              <div class="min-w-0 flex-1">
                <button type="button" class="text-left font-semibold text-slate-900 hover:text-teal-700 truncate block w-full" @click="openProfile(data)">{{ data.name }}</button>
                <div class="text-xs font-medium text-teal-700 mt-0.5">{{ data.designation || 'Staff Member' }}</div>
                <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ data.staff_code }}</div>
              </div>
            </div>
            <div class="flex flex-wrap gap-1">
              <Tag v-for="r in data.roles" :key="r" :value="r" :severity="r === 'Rehab Admin' ? 'contrast' : 'info'" />
              <Tag v-if="data.two_factor_enabled" value="2FA" severity="success" />
              <Tag v-if="data.locked" value="Locked" severity="danger" />
              <Tag v-if="!data.is_active" value="Inactive" severity="secondary" />
            </div>
            <div class="text-xs text-slate-600 space-y-1 border-t border-slate-100 pt-2.5">
              <div class="flex items-center gap-2"><i class="pi pi-phone text-slate-400 w-3.5" /><span>{{ data.phone || '—' }}</span></div>
              <div class="flex items-center gap-2 truncate"><i class="pi pi-envelope text-slate-400 w-3.5 shrink-0" /><span class="truncate">{{ data.email }}</span></div>
              <div v-if="data.clean_date" class="flex items-center gap-2 text-emerald-700 font-medium"><i class="pi pi-heart w-3.5" /><span>Clean: {{ adToBs(data.clean_date) }} BS</span></div>
            </div>
            <div class="flex items-center justify-end gap-1 border-t border-slate-100 pt-2 mt-auto">
              <Button icon="pi pi-eye" label="View" size="small" text @click="openProfile(data)" />
              <template v-if="auth.can('staff.manage')">
                <Button icon="pi pi-pencil" label="Edit" size="small" text severity="secondary" @click="openForm(data)" />
                <Button icon="pi pi-key" text rounded size="small" v-tooltip.top="'Set temporary password'" :aria-label="`Set temporary password for ${data.name}`" @click="openReset(data)" />
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Create / edit -->
    <Dialog v-model:visible="show" modal :header="editing ? `Edit staff profile: ${editing.name}` : 'Register new staff'" :style="{ width: '860px' }" :breakpoints="{ '900px': '96vw' }">
      <form class="space-y-6" autocomplete="off" @submit.prevent="save">
        <section class="grid md:grid-cols-[auto_1fr] gap-6">
          <div>
            <label class="field-label">Passport-size photo</label>
            <PhotoInput v-model="photoFile" :currentUrl="editing?.photo_url" @remove="photoRemoved = true" />
            <p v-if="errors.photo" class="field-error">{{ errors.photo[0] }}</p>
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Staff ID" :hint="editing ? '' : 'Assigned automatically when the account is created.'">
              <InputText :modelValue="editing ? editing.staff_code : 'Auto-generated'" disabled aria-label="Staff ID" />
            </Field>
            <Field label="Full name *" :error="errors.name"><InputText v-model="form.name" name="staff_full_name" autocomplete="off" aria-label="Full name" /></Field>
            <Field label="Contact number *" :error="errors.phone"><InputText v-model="form.phone" name="staff_phone" autocomplete="off" aria-label="Contact number" inputmode="tel" /></Field>
            <Field label="Designation *" :error="errors.designation"><InputText v-model="form.designation" name="staff_designation" autocomplete="off" placeholder="Counselor, Accountant…" aria-label="Designation" /></Field>
            <Field label="Joining date (BS) *" :error="errors.joining_date"><BsDateInput v-model="form.joining_date" aria-label="Joining date" /></Field>
            <Field label="Clean date (BS)" :error="errors.clean_date"><BsDateInput v-model="form.clean_date" aria-label="Clean date" /></Field>
          </div>
        </section>

        <section>
          <div class="section-title mb-3"><i class="pi pi-map-marker text-teal-600" /> Address</div>
          <AddressPicker :model="form" prefix="" :error="errors.address || errors.local_level_code || errors.ward_number || errors.province || errors.district" />
        </section>

        <section class="grid sm:grid-cols-2 gap-4">
          <div class="sm:col-span-2 section-title"><i class="pi pi-shield text-teal-600" /> Access &amp; Login Credentials</div>
          <Field label="Role *" :error="errors.role" hint="Controls which sections they can open.">
            <Select v-model="form.role" :options="roles" optionLabel="name" optionValue="name" placeholder="Choose a role" aria-label="Role" :loading="!rolesLoaded" />
          </Field>
          <Field label="Email (login) *" :error="errors.email" hint="Used to sign in and for notifications.">
            <InputText v-model="form.email" type="email" name="new_staff_login_email" autocomplete="off" aria-label="Email" placeholder="staff@example.com" />
          </Field>
          <template v-if="!editing">
            <Field label="Temporary password *" :error="errors.password" hint="They must change it at first sign-in.">
              <Password v-model="form.password" toggleMask inputId="staff-pw" :inputProps="{ autocomplete: 'new-password', name: 'new_staff_temp_pw' }" />
            </Field>
            <Field label="Confirm password *">
              <Password v-model="form.password_confirmation" :feedback="false" toggleMask inputId="staff-pw2" :inputProps="{ autocomplete: 'new-password', name: 'new_staff_temp_pw2' }" />
            </Field>
          </template>
          <div v-if="editing" class="flex items-end pb-2 sm:col-span-2">
            <label class="flex items-center gap-2 text-sm"><ToggleSwitch v-model="form.is_active" inputId="staff-active" /> Account active (inactive accounts cannot sign in)</label>
          </div>
          <p v-if="errors.is_active" class="field-error sm:col-span-2">{{ errors.is_active[0] }}</p>
        </section>

        <section>
          <div class="section-title mb-3"><i class="pi pi-folder text-teal-600" /> Identity documents &amp; certificates</div>
          <FileManager v-if="editing" :files="docs" :categories="docCategories" :uploadUrl="`/staff/${editing.id}/documents`" galleryKey="none" canUpload canDelete @changed="loadDocs(editing.id)" />
          <div v-else class="grid sm:grid-cols-2 gap-4">
            <Field v-for="(lbl, cat) in docCategories" :key="cat" :label="cat === 'identity' ? 'Identity documents' : 'Certificates'" hint="PDF, JPG, PNG, WEBP or Word, up to 10 MB each (max 10).">
              <div class="flex items-center gap-2 min-h-[42px]">
                <Button type="button" label="Choose files" icon="pi pi-paperclip" severity="secondary" outlined size="small" @click="pickers[cat].click()" />
                <span class="text-sm text-slate-600 truncate">{{ newDocs[cat].length ? newDocs[cat].map((f) => f.name).join(', ') : 'No files chosen' }}</span>
                <Button v-if="newDocs[cat].length" type="button" icon="pi pi-times" text rounded size="small" severity="secondary" aria-label="Clear chosen files" @click="newDocs[cat] = []" />
              </div>
              <input :ref="(el) => (pickers[cat] = el)" type="file" multiple class="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" @change="(e) => pickDocs(cat, e)" />
            </Field>
          </div>
        </section>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100"><Button label="Cancel" text severity="secondary" @click="show = false" /><Button type="submit" :label="editing ? 'Save changes' : 'Create account'" icon="pi pi-check" :loading="busy" /></div>
      </form>
    </Dialog>

    <!-- Profile -->
    <Dialog v-model:visible="showProfile" modal header="Staff profile" :style="{ width: '820px' }" :breakpoints="{ '860px': '96vw' }">
      <div v-if="profileLoading && !profile" class="py-12 text-center text-slate-400"><i class="pi pi-spin pi-spinner text-2xl" /></div>
      <div v-else-if="profile" class="space-y-6">
        <div class="flex flex-wrap gap-5 items-start">
          <div class="w-28 h-32 rounded-xl border border-slate-200 bg-slate-50 overflow-hidden grid place-items-center shrink-0">
            <img v-if="profile.photo_url" :key="profile.photo_url" :src="profile.photo_url" :alt="`Photo of ${profile.name}`" class="w-full h-full object-cover" />
            <i v-else class="pi pi-user text-4xl text-slate-300" />
          </div>
          <div class="flex-1 min-w-[220px]">
            <div class="text-xl font-semibold text-slate-900">{{ profile.name }}</div>
            <div class="text-sm text-slate-500 mt-0.5">{{ profile.designation || '—' }}</div>
            <div class="flex flex-wrap gap-1.5 mt-3">
              <span class="chip bg-slate-100 text-slate-700 font-mono">{{ profile.staff_code }}</span>
              <Tag v-for="r in profile.roles" :key="r" :value="r" :severity="r === 'Rehab Admin' ? 'contrast' : 'info'" />
              <Tag :value="profile.is_active ? 'Active' : 'Inactive'" :severity="profile.is_active ? 'success' : 'secondary'" />
            </div>
          </div>
          <div v-if="auth.can('staff.manage')" class="flex gap-2">
            <Button label="Edit" icon="pi pi-pencil" size="small" outlined @click="editFromProfile" />
            <Button label="Temporary password" icon="pi pi-key" size="small" severity="secondary" outlined @click="resetFromProfile" />
          </div>
        </div>

        <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-4 rounded-xl border border-slate-200 p-4">
          <div v-for="item in profileFacts" :key="item.label">
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ item.label }}</dt>
            <dd class="text-sm text-slate-800 mt-0.5 break-words">{{ item.value || '—' }}</dd>
          </div>
          <div>
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Security</dt>
            <dd class="flex flex-wrap gap-1.5 mt-1">
              <Tag :value="profile.two_factor_enabled ? '2FA on' : '2FA off'" :severity="profile.two_factor_enabled ? 'success' : 'warn'" />
              <Tag :value="profile.locked ? 'Locked' : 'Not locked'" :severity="profile.locked ? 'danger' : 'secondary'" />
            </dd>
          </div>
        </dl>

        <div>
          <div class="section-title mb-3"><i class="pi pi-folder text-teal-600" /> Identity documents &amp; certificates</div>
          <div v-if="docsLoading" class="text-sm text-slate-400 py-4"><i class="pi pi-spin pi-spinner mr-2" />Loading files…</div>
          <FileManager v-else :files="docs" :categories="docCategories" :uploadUrl="`/staff/${profile.id}/documents`" galleryKey="none" :canUpload="auth.can('staff.manage')" :canDelete="auth.can('staff.manage')" @changed="loadDocs(profile.id)" />
        </div>
      </div>
    </Dialog>

    <Dialog v-model:visible="showReset" modal :header="`Temporary password for ${editing?.name}`" :style="{ width: '460px' }">
      <p class="text-sm text-slate-600 mb-3">They will be asked to choose their own password at next sign-in. The account is also unlocked.</p>
      <div class="space-y-3"><Field label="Temporary password" :error="errors.password"><Password v-model="pw.password" toggleMask inputId="reset-pw" /></Field><Field label="Confirm"><Password v-model="pw.password_confirmation" :feedback="false" toggleMask inputId="reset-pw2" /></Field></div>
      <div class="flex justify-end gap-2 mt-4"><Button label="Cancel" text severity="secondary" @click="showReset = false" /><Button label="Set password" :loading="busy" @click="reset" /></div>
    </Dialog>
  </div>
</template>
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import ToggleSwitch from 'primevue/toggleswitch'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import { useToast } from 'primevue/usetoast'
import BsDateInput from '@/components/BsDateInput.vue'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import AddressPicker from '@/components/AddressPicker.vue'
import PhotoInput from '@/components/PhotoInput.vue'
import FileManager from '@/components/FileManager.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { adToBs, date, dateTime, initials, today } from '@/utils/format'

const auth = useAuth(); const toast = useToast()
const docCategories = { identity: 'Identity document', certificate: 'Certificate' }
const rows = ref([]); const meta = ref({}); const loading = ref(false); const q = ref(''); const status = ref('')
const roles = ref([]); const rolesLoaded = ref(false)
const show = ref(false); const showReset = ref(false); const editing = ref(null); const busy = ref(false); const errors = ref({})
const form = reactive({}); const pw = reactive({ password: '', password_confirmation: '' })
const photoFile = ref(null); const photoRemoved = ref(false)
const newDocs = reactive({ identity: [], certificate: [] }); const pickers = {}
const showProfile = ref(false); const profile = ref(null); const profileLoading = ref(false)
const docs = ref([]); const docsLoading = ref(false)

const blankAddress = { province: null, district: null, local_level_code: null, ward_number: null, tole: '' }

async function load(page = 1) {
  loading.value = true
  try { const r = await http.get('/staff', { params: { page, q: q.value, status: status.value } }); rows.value = r.data; meta.value = r.meta || {} }
  catch (e) { toast.add({ severity: 'error', summary: 'Could not load staff', detail: e.message, life: 5000 }) }
  finally { loading.value = false }
}
let t; function debounced() { clearTimeout(t); t = setTimeout(() => load(1), 300) }

async function loadDocs(id) {
  docsLoading.value = !docs.value.length
  try { docs.value = (await http.get(`/staff/${id}/documents`)).data || [] }
  catch (e) { toast.add({ severity: 'error', summary: 'Could not load files', detail: e.message, life: 4000 }) }
  finally { docsLoading.value = false }
}

function openForm(s = null) {
  editing.value = s; errors.value = {}; photoFile.value = null; photoRemoved.value = false
  newDocs.identity = []; newDocs.certificate = []
  Object.keys(form).forEach((k) => delete form[k])
  Object.assign(form, s
    ? { name: s.name, email: s.email, phone: s.phone || '', designation: s.designation || '', joining_date: s.joining_date || '', clean_date: s.clean_date || '', role: s.roles[0] || null, is_active: s.is_active,
        province: s.province || null, district: s.district || null, local_level_code: s.local_level_code || null, ward_number: s.ward_number ? Number(s.ward_number) : null, tole: s.tole || '' }
    : { name: '', email: '', phone: '', designation: '', joining_date: '', clean_date: '', role: null, password: '', password_confirmation: '', is_active: true, ...blankAddress })
  docs.value = []
  if (s) loadDocs(s.id)
  show.value = true
}
function openReset(s) { editing.value = s; errors.value = {}; pw.password = ''; pw.password_confirmation = ''; showReset.value = true }

function pickDocs(cat, e) {
  const list = Array.from(e.target.files || []); e.target.value = ''
  if (list.length > 10) { toast.add({ severity: 'warn', summary: 'Choose up to 10 files at a time.', life: 3500 }); return }
  newDocs[cat] = list
}

async function save() {
  busy.value = true; errors.value = {}
  let saved
  try {
    const body = { ...form }
    if (editing.value) { delete body.password; delete body.password_confirmation }
    const r = editing.value ? await http.put(`/staff/${editing.value.id}`, body) : await http.post('/staff', body)
    saved = r.data
    toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 4000 })
  } catch (e) {
    errors.value = e.errors || {}
    const firstErr = Object.values(errors.value)[0]
    toast.add({ severity: 'error', summary: 'Not saved', detail: (Array.isArray(firstErr) ? firstErr[0] : firstErr) || e.message, life: 5000 })
    busy.value = false
    return
  }
  // Account is saved; photo and files follow. Failures here are reported but do not undo the account.
  const problems = []
  try {
    if (photoFile.value) { const f = new FormData(); f.append('photo', photoFile.value); await http.post(`/staff/${saved.id}/photo`, f, { headers: { 'Content-Type': 'multipart/form-data' } }) }
    else if (photoRemoved.value && editing.value?.photo_url) await http.delete(`/staff/${saved.id}/photo`)
  } catch (e) { problems.push('Photo: ' + (Object.values(e.errors || {})[0]?.[0] || e.message)) }
  if (!editing.value) {
    for (const cat of Object.keys(newDocs)) {
      if (!newDocs[cat].length) continue
      try { const f = new FormData(); f.append('category', cat); newDocs[cat].forEach((x) => f.append('files[]', x)); await http.post(`/staff/${saved.id}/documents`, f) }
      catch (e) { problems.push(docCategories[cat] + ': ' + (Object.values(e.errors || {})[0]?.[0] || e.message)) }
    }
  }
  if (problems.length) toast.add({ severity: 'warn', summary: 'Account saved, but some files were not', detail: problems.join(' '), life: 8000 })
  busy.value = false; show.value = false; load(meta.value.current_page || 1)
}

async function reset() {
  busy.value = true; errors.value = {}
  try { const r = await http.put(`/staff/${editing.value.id}/password`, pw); toast.add({ severity: 'success', summary: 'Done', detail: r.message, life: 4000 }); showReset.value = false; load(meta.value.current_page || 1) }
  catch (e) { errors.value = e.errors || {}; if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Not saved', detail: e.message, life: 5000 }) }
  finally { busy.value = false }
}

async function openProfile(s) {
  profile.value = s; docs.value = []; showProfile.value = true; profileLoading.value = true
  loadDocs(s.id)
  try { profile.value = (await http.get(`/staff/${s.id}`)).data } catch { /* keep the list row */ } finally { profileLoading.value = false }
}
const profileFacts = computed(() => {
  const p = profile.value || {}
  return [
    { label: 'Staff ID', value: p.staff_code },
    { label: 'Contact number', value: p.phone },
    { label: 'Email (login)', value: p.email },
    { label: 'Joining date', value: p.joining_date ? date(p.joining_date) : '' },
    { label: 'Designation', value: p.designation },
    { label: 'Role', value: (p.roles || []).join(', ') },
    { label: 'Address', value: p.address_text },
    { label: 'Last sign-in', value: p.last_login_at ? dateTime(p.last_login_at) : 'Never' },
  ]
})
function editFromProfile() { const p = profile.value; showProfile.value = false; openForm(p) }
function resetFromProfile() { const p = profile.value; showProfile.value = false; openReset(p) }

onMounted(() => {
  load()
  if (auth.can('staff.manage', 'roles.manage')) http.get('/roles').then((r) => (roles.value = r.data.roles)).catch(() => {}).finally(() => (rolesLoaded.value = true))
  else rolesLoaded.value = true
})
</script>
