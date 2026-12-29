<template>
  <div class="space-y-6 max-w-5xl">
    <div>
      <router-link :to="backTo" class="text-sm text-slate-500 hover:text-slate-700"><i class="pi pi-arrow-left text-xs" /> Back</router-link>
      <h1 class="page-title mt-2">{{ isEdit ? 'Edit patient registration' : 'Register a new patient' }}</h1>
      <p class="page-sub">{{ isEdit ? `${form.full_name} · ${patientCode}` : 'A unique patient code is assigned automatically when you save.' }}</p>
    </div>

    <div v-if="loadingPatient" class="card card-pad space-y-3"><Skeleton height="2rem" /><Skeleton height="2rem" /><Skeleton height="2rem" /></div>

    <form v-else class="space-y-6" novalidate @submit.prevent="submit">
      <!-- 1. Personal information -->
      <section class="card card-pad">
        <div class="section-title mb-4"><span class="w-6 h-6 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs">1</span> Personal information</div>
        <div class="grid lg:grid-cols-[auto_1fr] gap-6">
          <div>
            <div class="field-label">Passport-size photo</div>
            <PhotoInput v-model="photoFile" :currentUrl="currentPhotoUrl" @remove="photoRemoved = true" />
            <p v-if="photoError" class="field-error">{{ photoError }}</p>
          </div>
          <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <Field label="Full name *" :error="errors.full_name" class="sm:col-span-2"><InputText v-model="form.full_name" aria-label="Full name" /></Field>
            <Field label="Phone number *" :error="errors.phone"><InputText v-model="form.phone" inputmode="tel" aria-label="Phone number" /></Field>
            <Field label="Email address" :error="errors.email"><InputText v-model="form.email" type="email" aria-label="Email address" /></Field>
            <Field label="Date of birth (BS)" :error="errors.dob_bs" :hint="dobHint"><InputText v-model="form.dob_bs" placeholder="YYYY-MM-DD (e.g. 2055-05-12)" aria-label="Date of birth in BS" @blur="normalizeDob" /></Field>
            <Field label="Age *" :error="errors.age"><InputNumber v-model="form.age" :min="0" :max="120" inputId="age" /></Field>
            <Field label="Gender *" :error="errors.gender" class="sm:col-span-2"><SelectButton v-model="form.gender" :options="genders" optionLabel="l" optionValue="v" :allowEmpty="false" aria-label="Gender" /></Field>
            <Field label="Blood group" :error="errors.blood_group"><Select v-model="form.blood_group" :options="bloodGroups" showClear placeholder="—" aria-label="Blood group" /></Field>
            <Field label="Citizenship / ID no." :error="errors.citizenship_number"><InputText v-model="form.citizenship_number" aria-label="Citizenship or ID number" /></Field>
          </div>
        </div>
        <div class="mt-5"><div class="field-label">Patient address</div><AddressPicker :model="form" :error="errors.address" /></div>
      </section>

      <!-- 2. Rehabilitation information -->
      <section class="card card-pad">
        <div class="section-title mb-1"><span class="w-6 h-6 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs">2</span> Rehabilitation information</div>
        <p v-if="isEdit && admissionLabel" class="text-xs text-slate-500 mb-4">Editing {{ admissionLabel }}. The treatment category changes only through “Upgrade treatment category” on the profile.</p>
        <div v-else class="mb-4" />
        <div v-if="!isEdit || hasAdmission" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <Field label="Admission date (BS) *" :error="errors.admission_date"><BsDateInput v-model="adm.admission_date" aria-label="Admission date" /></Field>
          <Field label="Rehabilitation program *" :error="errors.program"><Select v-model="adm.program" :options="programOptions" optionLabel="l" optionValue="v" aria-label="Rehabilitation program" /></Field>
          <Field v-if="adm.program === 'custom'" label="Custom duration (days) *" :error="errors.custom_days"><InputNumber v-model="adm.custom_days" :min="1" :max="3650" inputId="custom_days" /></Field>
          <Field v-if="!isEdit" label="Treatment category *" :error="errors.category"><Select v-model="adm.category" :options="categoryOptions" optionLabel="l" optionValue="v" aria-label="Treatment category" /></Field>
          <Field v-else label="Treatment category"><div class="h-[42px] flex items-center px-3 rounded-lg bg-slate-50 border border-slate-200 text-sm text-slate-700">{{ categoryLabel(currentCategory) }}</div></Field>
          <Field label="Expected discharge date" :error="errors.expected_discharge_date" :hint="expectedHint">
            <div class="flex gap-2">
              <BsDateInput v-if="overrideExpected" v-model="adm.expected_discharge_date" aria-label="Expected discharge date" />
              <div v-else class="flex-1 h-[42px] flex items-center px-3 rounded-lg bg-slate-50 border border-slate-200 text-sm text-slate-700">{{ expected ? dual(expected) : '—' }}</div>
              <Button type="button" :icon="overrideExpected ? 'pi pi-refresh' : 'pi pi-pencil'" severity="secondary" outlined
                :aria-label="overrideExpected ? 'Use the automatic date' : 'Set the date manually'" v-tooltip.top="overrideExpected ? 'Use automatic date' : 'Set manually'" @click="toggleOverride" />
            </div>
          </Field>
          <Field label="Monthly fee (Rs.)" :error="errors.monthly_fee"><InputNumber v-model="adm.monthly_fee" :min="0" mode="decimal" :minFractionDigits="0" :maxFractionDigits="2" inputId="monthly_fee" /></Field>
          <Field label="Assigned staff" :error="errors.assigned_staff_id"><Select v-model="adm.assigned_staff_id" :options="staffOptions" optionLabel="l" optionValue="v" showClear filter placeholder="Unassigned" aria-label="Assigned staff" /></Field>
          <Field label="Referred / brought by" :error="errors.referred_by">
            <Select v-model="referralChoice" :options="referralOptions" optionLabel="l" optionValue="v" showClear filter placeholder="Choose source" aria-label="Referred or brought by" />
          </Field>
          <Field v-if="referralChoice === NEW" label="New referral source *" :error="errors.referred_by"><InputText v-model="referralCustom" placeholder="e.g. Ward office, Dr. Sharma" aria-label="New referral source" /></Field>
          <Field label="Remarks / logbook note" :error="errors.remarks" class="sm:col-span-2 lg:col-span-3"><Textarea v-model="adm.remarks" rows="2" autoResize aria-label="Remarks" /></Field>
        </div>
        <div v-else class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <Field label="Referred / brought by" :error="errors.referred_by">
            <Select v-model="referralChoice" :options="referralOptions" optionLabel="l" optionValue="v" showClear filter placeholder="Choose source" aria-label="Referred or brought by" />
          </Field>
          <Field v-if="referralChoice === NEW" label="New referral source *" :error="errors.referred_by"><InputText v-model="referralCustom" aria-label="New referral source" /></Field>
        </div>
      </section>

      <!-- 3. Responsible person -->
      <section class="card card-pad">
        <div class="section-title mb-4"><span class="w-6 h-6 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs">3</span> Responsible person</div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <Field label="Full name *" :error="errors.responsible_name" class="lg:col-span-2"><InputText v-model="form.responsible_name" aria-label="Responsible person full name" /></Field>
          <Field label="Relationship with patient *" :error="errors.responsible_relationship"><Select v-model="relationChoice" :options="relationships" placeholder="Choose" aria-label="Relationship with patient" /></Field>
          <Field v-if="relationChoice === 'Other'" label="Specify custom relationship *" :error="errors.responsible_relationship"><InputText v-model="relationCustom" aria-label="Custom relationship" /></Field>
          <Field label="Mobile number *" :error="errors.responsible_phone"><InputText v-model="form.responsible_phone" inputmode="tel" aria-label="Responsible person mobile number" /></Field>
          <Field label="Telephone number" :error="errors.responsible_telephone"><InputText v-model="form.responsible_telephone" inputmode="tel" aria-label="Responsible person telephone number" /></Field>
        </div>
        <div class="mt-5"><div class="field-label">Address</div><AddressPicker :model="form" prefix="responsible_" :error="errors.responsible_address" /></div>
      </section>

      <!-- 4. Medical history -->
      <section class="card card-pad">
        <button type="button" class="w-full flex items-center justify-between gap-3 text-left" :aria-expanded="showNotes" aria-controls="sec-notes" @click="showNotes = !showNotes">
          <span class="section-title"><span class="w-6 h-6 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs">4</span> Medical history &amp; care notes
            <span v-if="!showNotes && notesFilled" class="ml-2 text-xs font-normal text-teal-700">{{ notesFilled }} filled</span></span>
          <span class="flex items-center gap-2 text-xs text-slate-500">{{ showNotes ? 'Hide' : 'Show' }}<i :class="['pi transition-transform', showNotes ? 'pi-chevron-up' : 'pi-chevron-down']" /></span>
        </button>
        <div v-show="showNotes" id="sec-notes" class="grid lg:grid-cols-2 gap-4 mt-4">
          <Field label="Patient medical history" :error="errors.medical_history"><Textarea v-model="form.medical_history" rows="3" autoResize aria-label="Medical history" /></Field>
          <Field label="Substance use history" :error="errors.substance_history"><Textarea v-model="form.substance_history" rows="3" autoResize aria-label="Substance use history" /></Field>
          <Field label="Intake & care notes" :error="errors.intake_notes" class="lg:col-span-2"><Textarea v-model="form.intake_notes" rows="3" autoResize aria-label="Intake and care notes" /></Field>
        </div>
      </section>

      <!-- 5. Files (register only; on edit files are managed on the profile) -->
      <section v-if="!isEdit" class="card card-pad">
        <div class="section-title mb-1"><span class="w-6 h-6 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs">5</span> Attach files</div>
        <p class="text-xs text-slate-500 mb-4">Optional. Choose a file type, add its files, then switch type to add more. Everything uploads when the patient is saved. More files can be added later from the profile.</p>
        <FileQueue v-model="queued" :categories="docCategories" />
      </section>

      <div class="sticky bottom-0 -mx-4 md:-mx-8 px-4 md:px-8 py-4 bg-white/90 backdrop-blur border-t border-slate-200 flex justify-end gap-2 z-10">
        <router-link :to="backTo"><Button type="button" label="Cancel" severity="secondary" text /></router-link>
        <Button type="submit" :label="isEdit ? 'Save changes' : 'Save patient'" icon="pi pi-check" :loading="busy" />
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import Textarea from 'primevue/textarea'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import Field from '@/components/Field.vue'
import AddressPicker from '@/components/AddressPicker.vue'
import BsDateInput from '@/components/BsDateInput.vue'
import PhotoInput from '@/components/PhotoInput.vue'
import FileQueue from '@/components/FileQueue.vue'
import http from '@/api/http'
import { newKey } from '@/stores/support'
import { adToBs, bsToAd, dual, label, today } from '@/utils/format'

const NEW = '__new__'
const route = useRoute(); const router = useRouter(); const toast = useToast()
const isEdit = computed(() => !!route.params.id)
const backTo = computed(() => (isEdit.value ? `/patients/${route.params.id}` : '/patients'))
const genders = [{ l: 'Male', v: 'male' }, { l: 'Female', v: 'female' }, { l: 'Other', v: 'other' }]
const bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']

const options = ref({})
const relationships = computed(() => options.value.relationships || ['Father', 'Mother', 'Brother', 'Sister', 'Spouse', 'Son', 'Daughter', 'Guardian', 'Relative', 'Friend', 'Other'])
const programOptions = computed(() => Object.entries(options.value.programs || { four_months: 'Four Month', six_months: 'Six Month', one_year: 'One Year', custom: 'Custom' }).map(([v, l]) => ({ v, l })))
const categoryOptions = computed(() => Object.entries(options.value.categories || { in_house: 'In-house', out_house: 'Out-house', volunteer_staff: 'Volunteer staff' }).map(([v, l]) => ({ v, l })))
const categoryLabel = (c) => (options.value.categories || {})[c] || label(c)
const staffOptions = computed(() => (options.value.staff || []).map((s) => ({ v: s.id, l: s.designation ? `${s.name} — ${s.designation}` : s.name })))

const form = reactive({
  full_name: '', phone: '', email: '', dob_bs: '', age: null, gender: 'male', blood_group: null, citizenship_number: '',
  province: null, district: null, local_level_code: null, ward_number: null, tole: '',
  responsible_name: '', responsible_relationship: null, responsible_phone: '', responsible_telephone: '',
  responsible_province: null, responsible_district: null, responsible_local_level_code: null, responsible_ward_number: null, responsible_tole: '',
  referred_by: '', substance_history: '', medical_history: '', intake_notes: '',
})
const adm = reactive({ admission_date: today(), program: 'four_months', custom_days: null, category: 'in_house', expected_discharge_date: '', monthly_fee: null, assigned_staff_id: null, remarks: '' })
const overrideExpected = ref(false)
const errors = ref({}); const busy = ref(false); const loadingPatient = ref(false)
const patientCode = ref(''); const hasAdmission = ref(false); const currentCategory = ref(''); const admissionLabel = ref('')

// Photo
const photoFile = ref(null); const photoRemoved = ref(false); const currentPhotoUrl = ref(''); const photoError = ref('')
watch(photoFile, (f) => { if (f) photoRemoved.value = false })

// Referral: choose a known source or add a new one
const referralChoice = ref(null); const referralCustom = ref('')
const referralOptions = computed(() => {
  const list = [...(options.value.referral_sources || [])]
  if (form.referred_by && !list.includes(form.referred_by)) list.unshift(form.referred_by)
  return [...list.map((s) => ({ l: s, v: s })), { l: '+ Add new…', v: NEW }]
})
// Relationship: list + "Other" → custom text
const relationChoice = ref(null); const relationCustom = ref('')

// Files attached on register
const queued = ref([])
const docCategories = computed(() => options.value.document_categories || { admission_form: 'Admission form', medical_report: 'Medical report', patient_gallery: 'Patient gallery' })

// Section 4 opens and closes; it starts open when editing a patient who already has notes.
const showNotes = ref(false)
const notesFilled = computed(() => ['medical_history', 'substance_history', 'intake_notes'].filter((k) => String(form[k] || '').trim()).length)
// Open the section if the server rejects one of its fields, so the message is visible.
watch(errors, (e) => { if (e && (e.medical_history || e.substance_history || e.intake_notes)) showNotes.value = true })

// Clear a field's error as soon as the user edits that field.
const clearErrors = (n, o) => { Object.keys(n).forEach((k) => { if (n[k] !== o[k] && errors.value[k]) delete errors.value[k] }) }
watch(() => ({ ...form }), clearErrors)
watch(() => ({ ...adm }), clearErrors)
watch([relationChoice, relationCustom], () => { delete errors.value.responsible_relationship })
watch([referralChoice, referralCustom], () => { delete errors.value.referred_by })

const bsHint = (ad) => (ad ? `BS ${adToBs(ad)}` : '')
const dobHint = computed(() => {
  if (!form.dob_bs) return 'Optional — enter BS date (YYYY-MM-DD) to auto-fill AD & age'
  const ad = bsToAd(form.dob_bs)
  return ad ? `AD: ${ad} (synced)` : 'Use BS format YYYY-MM-DD (e.g. 2055-05-12)'
})
function normalizeDob() {
  const clean = String(form.dob_bs || '').trim().replace(/[/.]/g, '-')
  const m = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(clean)
  if (m) form.dob_bs = `${m[1]}-${m[2].padStart(2, '0')}-${m[3].padStart(2, '0')}`
}
function syncAge() {
  const ad = bsToAd(form.dob_bs)
  if (!ad) return
  const [by, bm, bd] = ad.split('-').map(Number)
  const n = new Date()
  let a = n.getFullYear() - by
  const curMonth = n.getMonth() + 1
  const curDay = n.getDate()
  if (curMonth < bm || (curMonth === bm && curDay < bd)) a--
  form.age = Math.max(0, a)
}
watch(() => form.dob_bs, syncAge)

// Automatic expected discharge (same rule as the server: programme months, or custom days).
const expected = computed(() => {
  if (!adm.admission_date) return ''
  const d = new Date(adm.admission_date + 'T00:00:00')
  const months = { four_months: 4, six_months: 6, one_year: 12 }[adm.program]
  if (months) { const day = d.getDate(); const t = new Date(d.getFullYear(), d.getMonth() + months, 1); t.setDate(Math.min(day, new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate())); return t.toLocaleDateString('en-CA') }
  if (adm.program === 'custom' && adm.custom_days) { d.setDate(d.getDate() + adm.custom_days); return d.toLocaleDateString('en-CA') }
  return ''
})
const expectedHint = computed(() => (overrideExpected.value ? (adm.expected_discharge_date ? `BS ${adToBs(adm.expected_discharge_date)} · set manually` : 'Set manually') : 'Calculated from the admission date and program'))
function toggleOverride() {
  overrideExpected.value = !overrideExpected.value
  if (overrideExpected.value && !adm.expected_discharge_date) adm.expected_discharge_date = expected.value
  if (!overrideExpected.value) { adm.expected_discharge_date = ''; delete errors.value.expected_discharge_date }
}

// One key per form: a retried or double-clicked save returns the first patient instead of a duplicate.
const saveKey = newKey()

function payload() {
  const body = { ...form }
  body.responsible_relationship = relationChoice.value === 'Other' ? relationCustom.value.trim() : relationChoice.value
  body.referred_by = referralChoice.value === NEW ? referralCustom.value.trim() : referralChoice.value || ''
  if (!isEdit.value || hasAdmission.value) {
    const a = { admission_date: adm.admission_date, program: adm.program, custom_days: adm.program === 'custom' ? adm.custom_days : null, monthly_fee: adm.monthly_fee, assigned_staff_id: adm.assigned_staff_id, remarks: adm.remarks }
    if (!isEdit.value) a.category = adm.category
    if (overrideExpected.value && adm.expected_discharge_date) a.expected_discharge_date = adm.expected_discharge_date
    Object.assign(body, a)
  }
  return body
}
function localCheck() {
  const e = {}
  if (relationChoice.value === 'Other' && !relationCustom.value.trim()) e.responsible_relationship = 'Specify the custom relationship.'
  if (referralChoice.value === NEW && !referralCustom.value.trim()) e.referred_by = 'Enter the new referral source, or choose an existing one.'
  return e
}

async function uploadExtras(id) {
  const problems = []
  if (photoFile.value) {
    const fd = new FormData(); fd.append('photo', photoFile.value)
    try { await http.post(`/patients/${id}/photo`, fd) } catch (e) { problems.push('Photo: ' + (Object.values(e.errors || {})[0]?.[0] || e.message)) }
  } else if (isEdit.value && photoRemoved.value && currentPhotoUrl.value) {
    try { await http.delete(`/patients/${id}/photo`) } catch (e) { problems.push('Photo: ' + e.message) }
  }
  if (!isEdit.value && queued.value.length) {
    // One request per file type (the server takes up to 10 files of one type at a time).
    for (const [cat, label] of Object.entries(docCategories.value)) {
      const items = queued.value.filter((f) => f.category === cat)
      if (!items.length) continue
      const fd = new FormData(); fd.append('category', cat); items.forEach((f) => fd.append('files[]', f.file))
      try { await http.post(`/patients/${id}/documents`, fd) } catch (e) { problems.push(label + ': ' + (Object.values(e.errors || {})[0]?.[0] || e.message)) }
    }
  }
  return problems
}

async function submit() {
  errors.value = localCheck()
  if (Object.keys(errors.value).length) { toast.add({ severity: 'warn', summary: 'Please check the form', life: 4000 }); return }
  busy.value = true
  try {
    const r = isEdit.value ? await http.put(`/patients/${route.params.id}`, payload()) : await http.post('/patients', { ...payload(), idempotency_key: saveKey })
    const id = r.data.id
    const problems = await uploadExtras(id)
    toast.add({ severity: 'success', summary: isEdit.value ? 'Saved' : 'Patient registered', detail: r.message, life: 5000 })
    if (problems.length) toast.add({ severity: 'warn', summary: 'Some uploads failed', detail: problems.join(' ') + ' You can retry from the profile.', life: 9000 })
    router.push(isEdit.value ? `/patients/${id}` : `/patients/${id}/print?from=register`)
  } catch (e) {
    errors.value = e.errors || {}
    toast.add({ severity: 'warn', summary: 'Please check the form', detail: e.message, life: 5000 })
  } finally { busy.value = false }
}

function applyRelationship(v) {
  if (!v) { relationChoice.value = null; relationCustom.value = ''; return }
  if (relationships.value.includes(v) && v !== 'Other') { relationChoice.value = v; relationCustom.value = '' } else { relationChoice.value = 'Other'; relationCustom.value = v === 'Other' ? '' : v }
}

onMounted(async () => {
  const opts = http.get('/patients/options').then((r) => { options.value = r.data }).catch(() => {})
  if (!isEdit.value) return
  loadingPatient.value = true
  try {
    const p = (await http.get(`/patients/${route.params.id}`)).data
    await opts
    Object.keys(form).forEach((k) => { if (k in p) form[k] = p[k] ?? (typeof form[k] === 'string' ? '' : null) })
    if (notesFilled.value) showNotes.value = true
    patientCode.value = p.patient_code
    currentPhotoUrl.value = p.photo_url || ''
    applyRelationship(p.responsible_relationship)
    referralChoice.value = p.referred_by || null
    const a = p.current_admission
    if (a) {
      hasAdmission.value = true
      currentCategory.value = a.category
      admissionLabel.value = `treatment #${a.treatment_number} (${p.status === 'discharged' ? 'discharged' : 'current'})`
      Object.assign(adm, {
        admission_date: a.admission_date, program: a.program, custom_days: a.custom_days, category: a.category,
        monthly_fee: a.monthly_fee != null ? Number(a.monthly_fee) : null, assigned_staff_id: a.assigned_staff_id, remarks: a.remarks || '',
      })
      // Treat a stored date that differs from the automatic one as a manual override.
      if (a.expected_discharge_date && a.expected_discharge_date !== expected.value) { overrideExpected.value = true; adm.expected_discharge_date = a.expected_discharge_date }
    }
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not load patient', detail: e.message, life: 5000 })
  } finally { loadingPatient.value = false }
  errors.value = {}
})
</script>
