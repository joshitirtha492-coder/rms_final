<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="page-title">System settings</h1><p class="page-sub">Numbering, registration options, email notifications and branding for {{ data?.rehab?.name || 'this rehab' }}.</p></div>
      <router-link v-if="auth.can('roles.manage')" to="/roles" class="card px-4 py-3 flex items-center gap-3 hover:border-teal-300 transition">
        <span class="w-9 h-9 rounded-lg bg-teal-50 text-teal-700 grid place-items-center"><i class="pi pi-shield" /></span>
        <span><span class="block text-sm font-medium text-slate-800">Roles &amp; permissions</span><span class="block text-xs text-slate-500">Manage what each role can open</span></span>
        <i class="pi pi-arrow-right text-slate-400 text-xs ml-1" />
      </router-link>
    </div>

    <div v-if="loading && !data" class="card card-pad py-16 text-center text-slate-400"><i class="pi pi-spin pi-spinner text-2xl" /><div class="mt-2 text-sm">Loading settings…</div></div>
    <div v-else-if="loadError" class="card"><EmptyState icon="pi-exclamation-triangle" title="Settings could not be loaded" :text="loadError"><Button label="Try again" icon="pi pi-refresh" size="small" outlined @click="load" /></EmptyState></div>

    <template v-else-if="data">
      <Tabs v-model:value="tab">
        <TabList>
          <Tab value="general"><i class="pi pi-sliders-h mr-2" />General</Tab>
          <Tab value="email"><i class="pi pi-envelope mr-2" />Email</Tab>
          <Tab value="branding"><i class="pi pi-palette mr-2" />Branding</Tab>
        </TabList>
        <TabPanels class="!px-0 !bg-transparent">
          <!-- General + SMTP share one save, so both panels post the same form -->
          <TabPanel value="general">
            <form class="space-y-6" @submit.prevent="saveGeneral">
              <section class="card card-pad space-y-4">
                <div><div class="section-title"><i class="pi pi-id-card text-teal-600" /> Staff account settings</div>
                  <p class="text-xs text-slate-500 mt-1">New staff get the next ID automatically. Existing IDs are not changed.</p></div>
                <div class="grid sm:grid-cols-3 gap-4">
                  <Field label="Staff ID prefix *" :error="gErrors.staff_id_prefix" hint="1–6 letters or numbers.">
                    <InputText v-model="general.staff_id_prefix" maxlength="6" class="uppercase" aria-label="Staff ID prefix" @input="general.staff_id_prefix = general.staff_id_prefix.replace(/[^A-Za-z0-9]/g, '').toUpperCase()" />
                  </Field>
                  <Field label="Starting number *" :error="gErrors.staff_id_start">
                    <InputNumber v-model="general.staff_id_start" :min="1" :max="999999" :useGrouping="false" inputId="staff-id-start" />
                  </Field>
                  <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                    <div class="text-xs text-slate-500">Example staff ID</div>
                    <div class="font-mono font-semibold text-slate-800 mt-1">{{ staffExample }}</div>
                  </div>
                </div>
              </section>

              <section class="card card-pad space-y-4">
                <div class="section-title"><i class="pi pi-user-plus text-teal-600" /> Patient registration settings</div>
                <div class="grid sm:grid-cols-3 gap-4">
                  <Field label="Starting patient code *" :error="gErrors.patient_code_start" hint="Six digits, e.g. 100001.">
                    <InputNumber v-model="general.patient_code_start" :min="100000" :max="999999" :useGrouping="false" inputId="patient-code-start" />
                  </Field>
                  <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                    <div class="text-xs text-slate-500">Example patient code</div>
                    <div class="font-mono font-semibold text-slate-800 mt-1">{{ data.rehab.code }}-{{ general.patient_code_start || 100001 }}</div>
                  </div>
                  <div class="rounded-xl bg-teal-50/60 border border-teal-100 px-4 py-3">
                    <div class="text-xs text-teal-800 font-medium">Active staff email recipients</div>
                    <div class="text-sm text-slate-700 mt-1">{{ data.notified_staff_count }} of {{ data.active_staff_count }} active staff receive new-registration emails (each person can opt out in My account).</div>
                  </div>
                </div>
                <Field label="Referral / brought-by options" :error="gErrors.referral_sources" hint="One option per line. Shown in the patient registration form.">
                  <Textarea v-model="general.referral_sources" rows="6" autoResize aria-label="Referral options" placeholder="Family&#10;Self&#10;Hospital referral" />
                </Field>
              </section>

              <div class="flex justify-end"><Button type="submit" label="Save general settings" icon="pi pi-check" :loading="savingGeneral" /></div>
            </form>
          </TabPanel>

          <TabPanel value="email">
            <form class="space-y-6" @submit.prevent="saveGeneral">
              <section class="card card-pad space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div><div class="section-title"><i class="pi pi-envelope text-teal-600" /> Gmail SMTP notifications</div>
                    <p class="text-xs text-slate-500 mt-1">Used for new-registration emails and other notifications to staff.</p></div>
                  <label class="flex items-center gap-2 text-sm font-medium text-slate-700"><ToggleSwitch v-model="general.smtp_enabled" inputId="smtp-enabled" /> {{ general.smtp_enabled ? 'Email enabled' : 'Email disabled' }}</label>
                </div>
                <p v-if="gErrors.smtp_enabled" class="field-error">{{ gErrors.smtp_enabled[0] }}</p>
                <div class="grid sm:grid-cols-3 gap-4">
                  <Field label="SMTP host" :error="gErrors.smtp_host"><InputText v-model="general.smtp_host" placeholder="smtp.gmail.com" aria-label="SMTP host" /></Field>
                  <Field label="Port" :error="gErrors.smtp_port"><InputNumber v-model="general.smtp_port" :min="1" :max="65535" :useGrouping="false" inputId="smtp-port" placeholder="587" /></Field>
                  <Field label="Security" :error="gErrors.smtp_encryption"><Select v-model="general.smtp_encryption" :options="encryptionOptions" optionLabel="l" optionValue="v" aria-label="SMTP security" /></Field>
                  <Field label="Gmail account" :error="gErrors.smtp_username"><InputText v-model="general.smtp_username" type="email" placeholder="you@gmail.com" aria-label="Gmail account" autocomplete="off" /></Field>
                  <Field label="App password" :error="gErrors.smtp_password">
                    <Password v-model="general.smtp_password" :feedback="false" toggleMask inputId="smtp-password" :placeholder="data.settings.smtp_password_set ? '•••••• saved — leave blank to keep' : '16-character app password'" :inputProps="{ autocomplete: 'new-password' }" />
                  </Field>
                  <div />
                  <Field label="From email" :error="gErrors.smtp_from_email"><InputText v-model="general.smtp_from_email" type="email" aria-label="From email" /></Field>
                  <Field label="From name" :error="gErrors.smtp_from_name"><InputText v-model="general.smtp_from_name" :placeholder="data.rehab.name" aria-label="From name" /></Field>
                </div>
                <div class="rounded-xl bg-amber-50 border border-amber-100 px-4 py-3 text-sm text-amber-900">
                  <i class="pi pi-info-circle mr-1" />
                  Gmail needs an <strong>App password</strong>, not your normal password: turn on 2-Step Verification for the Google account, then open Google Account → Security → App passwords and create one for “Mail”.
                  Use host <span class="font-mono">smtp.gmail.com</span>, port <span class="font-mono">587</span> with TLS (or <span class="font-mono">465</span> with SSL). Spaces in the app password are removed automatically.
                </div>
                <div class="flex flex-wrap items-center gap-3">
                  <Button type="button" label="Send test email" icon="pi pi-envelope" severity="secondary" outlined size="small" :loading="testingEmail" @click="testEmail" />
                  <span class="text-xs text-slate-500">Save first, then send a test to your own email ({{ auth.user?.email }}).</span>
                </div>
                <p v-if="emailTest" :class="['text-sm', emailTest.ok ? 'text-emerald-700' : 'text-rose-700']">{{ emailTest.text }}</p>
              </section>
              <div class="flex justify-end"><Button type="submit" label="Save general settings" icon="pi pi-check" :loading="savingGeneral" /></div>

              <section class="card">
                <div class="px-5 pt-5 pb-3"><div class="section-title"><i class="pi pi-history text-teal-600" /> Recent email delivery logs</div><p class="text-xs text-slate-500 mt-1">The last 20 emails the system tried to send.</p></div>
                <DataTable :value="data.email_logs" size="small" rowHover>
                  <template #empty><EmptyState icon="pi-envelope" title="No emails sent yet" /></template>
                  <Column header="Logged"><template #body="{ data: l }"><span class="text-sm text-slate-600 whitespace-nowrap">{{ dateTime(l.created_at) }}</span></template></Column>
                  <Column header="Type"><template #body="{ data: l }">{{ label(l.type) }}</template></Column>
                  <Column field="recipient" header="Recipient" />
                  <Column header="Status"><template #body="{ data: l }"><Tag :value="label(l.status)" :severity="{ sent: 'success', failed: 'danger', skipped: 'secondary' }[l.status] || 'info'" /></template></Column>
                  <Column header="Details"><template #body="{ data: l }"><span class="text-xs text-slate-500 break-words">{{ l.error || '—' }}</span></template></Column>
                </DataTable>
              </section>
            </form>
          </TabPanel>

          <TabPanel value="branding">
            <div class="grid xl:grid-cols-[1fr_420px] gap-6 items-start">
              <div class="space-y-6">
                <section class="card card-pad space-y-4">
                  <div class="section-title"><i class="pi pi-language text-teal-600" /> Language &amp; tagline</div>
                  <Field label="Active branding language" :error="bErrors.brand_language" hint="Switches the organisation name and tagline shown in the app sidebar and headers between English and Nepali.">
                    <SelectButton v-model="brand.brand_language" :options="[{ l: 'English', v: 'en' }, { l: 'नेपाली', v: 'ne' }]" optionLabel="l" optionValue="v" :allowEmpty="false" aria-label="Branding language" />
                  </Field>
                  <div class="grid sm:grid-cols-2 gap-4">
                    <Field label="Tagline (English)" :error="bErrors.tagline_en"><InputText v-model="brand.tagline_en" maxlength="160" aria-label="Tagline in English" /></Field>
                    <Field label="Tagline (नेपाली)" :error="bErrors.tagline_ne"><InputText v-model="brand.tagline_ne" maxlength="160" aria-label="Tagline in Nepali" /></Field>
                  </div>
                </section>

                <section class="card card-pad space-y-5">
                  <div class="section-title"><i class="pi pi-image text-teal-600" /> Logo &amp; watermark</div>
                  <div v-for="kind in ['logo', 'watermark']" :key="kind" class="flex flex-wrap items-center gap-4">
                    <div class="w-24 h-24 rounded-xl border border-slate-200 bg-slate-50 grid place-items-center overflow-hidden shrink-0">
                      <img v-if="branding[kind + '_url']" :src="branding[kind + '_url']" :alt="kind === 'logo' ? 'System logo' : 'Watermark image'" class="max-w-full max-h-full object-contain" />
                      <i v-else class="pi pi-image text-2xl text-slate-300" />
                    </div>
                    <div class="space-y-2">
                      <div class="text-sm font-medium text-slate-800">{{ kind === 'logo' ? 'System logo' : 'Global watermark' }}</div>
                      <div class="flex flex-wrap gap-2">
                        <Button :label="branding[kind + '_url'] ? 'Replace' : 'Upload'" icon="pi pi-upload" size="small" severity="secondary" outlined :loading="imageBusy === kind" @click="pickers[kind].click()" />
                        <Button v-if="branding[kind + '_url']" label="Remove" icon="pi pi-times" size="small" severity="danger" text :disabled="!!imageBusy" @click="removeImage(kind)" />
                      </div>
                      <p class="text-xs text-slate-500">{{ kind === 'logo' ? 'Shown in the sidebar and on printouts.' : 'Faint background image on every page. Transparent PNG works best.' }} JPG, PNG or WEBP, up to 5 MB.</p>
                      <p v-if="imageErrors[kind]" class="field-error">{{ imageErrors[kind] }}</p>
                    </div>
                    <input :ref="(el) => (pickers[kind] = el)" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="(e) => uploadImage(kind, e)" />
                  </div>

                  <div class="grid sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
                    <Field label="Watermark size (px)" :error="bErrors.watermark_size" hint="80–900 px wide.">
                      <InputNumber v-model="brand.watermark_size" :min="80" :max="900" :step="10" showButtons :useGrouping="false" inputId="wm-size" />
                    </Field>
                    <Field :label="`Opacity (${(brand.watermark_opacity || 0).toFixed(2)})`" :error="bErrors.watermark_opacity" hint="0.02 (very faint) to 0.15.">
                      <Slider v-model="brand.watermark_opacity" :min="0.02" :max="0.15" :step="0.01" class="mt-4" aria-label="Watermark opacity" />
                    </Field>
                    <Field label="Position" :error="bErrors.watermark_position">
                      <Select v-model="brand.watermark_position" :options="positionOptions" optionLabel="l" optionValue="v" aria-label="Watermark position" />
                    </Field>
                  </div>
                </section>
                <div class="flex justify-end"><Button label="Save branding" icon="pi pi-check" :loading="savingBrand" @click="saveBranding" /></div>
              </div>

              <section class="card card-pad xl:sticky xl:top-6">
                <div class="section-title mb-3"><i class="pi pi-eye text-teal-600" /> Live branding preview</div>
                <div class="rounded-xl border border-slate-200 overflow-hidden">
                  <div class="flex items-center gap-3 px-4 py-3 bg-slate-900 text-white">
                    <div class="w-10 h-10 rounded-lg bg-white/10 grid place-items-center overflow-hidden shrink-0">
                      <img v-if="branding.logo_url" :src="branding.logo_url" alt="" class="max-w-full max-h-full object-contain" />
                      <i v-else class="pi pi-heart-fill text-teal-300" />
                    </div>
                    <div class="min-w-0"><div class="font-semibold truncate">{{ previewName }}</div><div class="text-xs text-slate-300 truncate">{{ previewTagline || 'No tagline' }}</div></div>
                  </div>
                  <div class="relative h-72 bg-slate-50 overflow-hidden">
                    <div v-if="branding.watermark_url" class="absolute inset-0 pointer-events-none" :style="previewWatermark" aria-hidden="true" />
                    <div class="relative p-4 space-y-2">
                      <div class="h-3 w-1/3 rounded bg-slate-200" /><div class="h-3 w-2/3 rounded bg-slate-200" />
                      <div class="h-16 rounded-lg bg-white border border-slate-200 mt-4" /><div class="h-16 rounded-lg bg-white border border-slate-200" />
                    </div>
                    <div v-if="!branding.watermark_url" class="absolute inset-x-0 bottom-3 text-center text-xs text-slate-400">No watermark uploaded</div>
                  </div>
                </div>
                <p class="text-xs text-slate-500 mt-2">Preview is scaled to about half size. Save branding to apply it for everyone.</p>
              </section>
            </div>
          </TabPanel>
        </TabPanels>
      </Tabs>
    </template>
  </div>
</template>
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Textarea from 'primevue/textarea'
import Password from 'primevue/password'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import ToggleSwitch from 'primevue/toggleswitch'
import Slider from 'primevue/slider'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import Tabs from 'primevue/tabs'
import TabList from 'primevue/tablist'
import Tab from 'primevue/tab'
import TabPanels from 'primevue/tabpanels'
import TabPanel from 'primevue/tabpanel'
import { useToast } from 'primevue/usetoast'
import { useConfirm } from 'primevue/useconfirm'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { dateTime, label } from '@/utils/format'

const auth = useAuth(); const toast = useToast(); const confirm = useConfirm()
const tab = ref('general')
const data = ref(null); const loading = ref(false); const loadError = ref('')
const general = reactive({}); const gErrors = ref({}); const savingGeneral = ref(false)
const brand = reactive({}); const bErrors = ref({}); const savingBrand = ref(false)
const branding = ref({}); const imageBusy = ref(''); const imageErrors = reactive({ logo: '', watermark: '' }); const pickers = {}

const encryptionOptions = [{ l: 'TLS (port 587)', v: 'tls' }, { l: 'SSL (port 465)', v: 'ssl' }, { l: 'None', v: 'none' }]
const positionOptions = [{ l: 'Center', v: 'center' }, { l: 'Top left', v: 'top-left' }, { l: 'Top right', v: 'top-right' }, { l: 'Bottom left', v: 'bottom-left' }, { l: 'Bottom right', v: 'bottom-right' }]

const staffExample = computed(() => `${data.value?.rehab?.code || 'CODE'}-${general.staff_id_prefix || 'ST'}-${String(general.staff_id_start || 1).padStart(4, '0')}`)
const previewName = computed(() => (brand.brand_language === 'ne' && data.value?.rehab?.name_ne) ? data.value.rehab.name_ne : data.value?.rehab?.name)
const previewTagline = computed(() => (brand.brand_language === 'ne' ? brand.tagline_ne : brand.tagline_en))
const previewWatermark = computed(() => {
  const scale = 0.5
  const pos = { center: 'center', 'top-left': 'left 12px top 12px', 'top-right': 'right 12px top 12px', 'bottom-left': 'left 12px bottom 12px', 'bottom-right': 'right 12px bottom 12px' }[brand.watermark_position] || 'center'
  return { backgroundImage: `url(${branding.value.watermark_url})`, backgroundRepeat: 'no-repeat', backgroundPosition: pos, backgroundSize: `${Math.round((brand.watermark_size || 320) * scale)}px auto`, opacity: brand.watermark_opacity || 0.06 }
})

function fillGeneral(s) {
  Object.assign(general, {
    staff_id_prefix: s.staff_id_prefix || '', staff_id_start: Number(s.staff_id_start) || 1, patient_code_start: Number(s.patient_code_start) || 100001,
    referral_sources: s.referral_sources || '', smtp_enabled: String(s.smtp_enabled) === '1' || s.smtp_enabled === true,
    smtp_host: s.smtp_host || '', smtp_port: s.smtp_port ? Number(s.smtp_port) : null, smtp_encryption: s.smtp_encryption || 'tls',
    smtp_username: s.smtp_username || '', smtp_password: '', smtp_from_email: s.smtp_from_email || '', smtp_from_name: s.smtp_from_name || '',
  })
}
function fillBrand(s) {
  Object.assign(brand, {
    brand_language: s.brand_language || 'en', tagline_en: s.tagline_en || '', tagline_ne: s.tagline_ne || '',
    watermark_size: Number(s.watermark_size) || 320, watermark_opacity: Number(s.watermark_opacity) || 0.06, watermark_position: s.watermark_position || 'center',
  })
}

async function load() {
  loading.value = true; loadError.value = ''
  try {
    const r = (await http.get('/settings')).data
    data.value = r; branding.value = r.branding || {}
    fillGeneral(r.settings); fillBrand(r.settings)
  } catch (e) { loadError.value = e.message } finally { loading.value = false }
}

const testingEmail = ref(false); const emailTest = ref(null)
async function testEmail() {
  testingEmail.value = true; emailTest.value = null
  try { const r = await http.post('/settings/email/test'); emailTest.value = { ok: true, text: r.message } }
  catch (e) { emailTest.value = { ok: false, text: e.message } }
  finally { testingEmail.value = false }
}
async function saveGeneral() {
  savingGeneral.value = true; gErrors.value = {}
  const body = { ...general, smtp_enabled: !!general.smtp_enabled }
  if (!body.smtp_password) delete body.smtp_password
  try {
    const r = await http.put('/settings/general', body)
    toast.add({ severity: 'success', summary: r.message || 'Settings saved.', life: 3000 })
    if (r.data) { data.value.settings = { ...data.value.settings, ...r.data }; fillGeneral(data.value.settings) }
    refreshLogs()
  } catch (e) {
    gErrors.value = e.errors || {}
    const keys = Object.keys(gErrors.value)
    if (keys.some((k) => k.startsWith('smtp_'))) tab.value = 'email'
    else if (keys.length) tab.value = 'general'
    toast.add({ severity: 'error', summary: 'Not saved', detail: keys.length ? 'Check the highlighted fields.' : e.message, life: 5000 })
  } finally { savingGeneral.value = false }
}
async function refreshLogs() {
  try { const r = (await http.get('/settings')).data; data.value.email_logs = r.email_logs; data.value.notified_staff_count = r.notified_staff_count; data.value.active_staff_count = r.active_staff_count } catch { /* not critical */ }
}

async function saveBranding() {
  savingBrand.value = true; bErrors.value = {}
  try {
    const r = await http.put('/settings/branding', brand)
    branding.value = r.data || branding.value
    data.value.settings = { ...data.value.settings, ...brand }
    toast.add({ severity: 'success', summary: r.message || 'Branding saved.', life: 3000 })
    await auth.fetch()
  } catch (e) {
    bErrors.value = e.errors || {}
    toast.add({ severity: 'error', summary: 'Not saved', detail: Object.keys(bErrors.value).length ? 'Check the highlighted fields.' : e.message, life: 5000 })
  } finally { savingBrand.value = false }
}

async function uploadImage(kind, e) {
  const f = e.target.files?.[0]; e.target.value = ''; imageErrors[kind] = ''
  if (!f) return
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) { imageErrors[kind] = 'Choose a JPG, PNG or WEBP image.'; return }
  if (f.size > 5 * 1024 * 1024) { imageErrors[kind] = 'The image must be 5 MB or smaller.'; return }
  imageBusy.value = kind
  try {
    const form = new FormData(); form.append('image', f)
    const r = await http.post(`/settings/${kind}`, form)
    branding.value = r.data || branding.value
    toast.add({ severity: 'success', summary: r.message, life: 2500 })
    await auth.fetch()
  } catch (err) { imageErrors[kind] = Object.values(err.errors || {})[0]?.[0] || err.message } finally { imageBusy.value = '' }
}
function removeImage(kind) {
  confirm.require({
    header: kind === 'logo' ? 'Remove the system logo?' : 'Remove the watermark?', message: 'You can upload a new image at any time.', icon: 'pi pi-exclamation-triangle',
    acceptProps: { label: 'Remove', severity: 'danger' }, rejectProps: { label: 'Cancel', severity: 'secondary', outlined: true },
    accept: () => doRemoveImage(kind),
  })
}
async function doRemoveImage(kind) {
  imageBusy.value = kind; imageErrors[kind] = ''
  try {
    const r = await http.delete(`/settings/${kind}`)
    branding.value = r.data || { ...branding.value, [kind + '_url']: null }
    toast.add({ severity: 'success', summary: r.message, life: 2500 })
    await auth.fetch()
  } catch (err) { imageErrors[kind] = err.message } finally { imageBusy.value = '' }
}

onMounted(load)
</script>
