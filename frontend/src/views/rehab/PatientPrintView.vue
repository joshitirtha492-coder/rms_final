<template>
  <div class="patient-print-page space-y-4">
    <div class="no-print flex flex-wrap items-center justify-between gap-3 max-w-[210mm] mx-auto">
      <router-link :to="route.query.from === 'register' ? '/patients/new' : `/patients/${route.params.id}`">
        <Button :label="route.query.from === 'register' ? 'Done (New patient)' : 'Back'" :icon="route.query.from === 'register' ? 'pi pi-check' : 'pi pi-arrow-left'" :severity="route.query.from === 'register' ? 'success' : 'secondary'" :text="route.query.from !== 'register'" />
      </router-link>
      <div class="flex flex-wrap gap-2">
        <Button label="Download PDF / Print A4" icon="pi pi-print" :disabled="!p" @click="print" />
      </div>
    </div>

    <div v-if="loadError" class="card no-print"><EmptyState icon="pi-exclamation-circle" title="Could not load this patient" :text="loadError" /></div>
    <div v-else-if="!p" class="max-w-[210mm] mx-auto"><Skeleton height="900px" borderRadius="8px" /></div>

    <article v-else class="print-sheet bg-white mx-auto shadow-soft border border-slate-200 text-slate-900" aria-label="Patient registration record">
      <header class="flex items-start justify-between gap-6 border-b-2 border-slate-800 pb-4">
        <div class="flex items-center gap-4">
          <img v-if="logo" :src="logo" alt="" class="w-16 h-16 object-contain" />
          <div>
            <h1 class="text-xl font-bold leading-tight">{{ brandName }}</h1>
            <p v-if="rehabAddress" class="text-xs text-slate-600">{{ rehabAddress }}</p>
            <p v-if="brand.tagline" class="text-xs text-slate-600">{{ brand.tagline }}</p>
            <p class="mt-1 text-sm font-semibold uppercase tracking-wide">Patient Registration Record</p>
          </div>
        </div>
        <div class="w-[35mm] h-[45mm] border border-slate-400 grid place-items-center shrink-0 overflow-hidden">
          <img v-if="p.photo_url" :src="p.photo_url" :alt="`Photo of ${p.full_name}`" class="w-full h-full object-cover" />
          <span v-else class="text-[10px] text-slate-400 text-center px-2">Passport-size photo</span>
        </div>
      </header>

      <section>
        <h2>Personal Information</h2>
        <dl class="sheet-grid">
          <div><dt>Patient code</dt><dd>{{ p.patient_code }}</dd></div>
          <div><dt>Full name</dt><dd>{{ p.full_name }}</dd></div>
          <div><dt>Phone number</dt><dd>{{ p.phone || '—' }}</dd></div>
          <div><dt>Email address</dt><dd>{{ p.email || '—' }}</dd></div>
          <div><dt>Date of birth (BS)</dt><dd>{{ p.dob_bs || '—' }}</dd></div>
          <div><dt>Age / gender</dt><dd>{{ p.age }} yrs · {{ label(p.gender) }}</dd></div>
          <div><dt>Blood group</dt><dd>{{ p.blood_group || '—' }}</dd></div>
          <div><dt>Citizenship / ID no.</dt><dd>{{ p.citizenship_number || '—' }}</dd></div>
          <div class="wide"><dt>Patient address</dt><dd>{{ p.address_text || '—' }}</dd></div>
        </dl>
      </section>

      <section>
        <h2>Rehabilitation Information</h2>
        <dl class="sheet-grid">
          <div><dt>Treatment</dt><dd>{{ adm ? `#${adm.treatment_number}` : '—' }}</dd></div>
          <div><dt>Program</dt><dd>{{ programText }}</dd></div>
          <div><dt>Admission date</dt><dd>{{ dual(adm?.admission_date) }}</dd></div>
          <div><dt>{{ adm?.discharge_date ? 'Discharge date' : 'Expected discharge date' }}</dt><dd>{{ dual(adm?.discharge_date || adm?.expected_discharge_date) }}</dd></div>
          <div><dt>Treatment category</dt><dd>{{ label(adm?.category) }}</dd></div>
          <div><dt>Monthly fee</dt><dd>{{ adm?.monthly_fee != null ? npr(adm.monthly_fee) : '—' }}</dd></div>
          <div><dt>Assigned staff</dt><dd>{{ adm?.assigned_staff?.name || '—' }}</dd></div>
          <div><dt>Referred / brought by</dt><dd>{{ p.referred_by || '—' }}</dd></div>
          <div v-if="adm?.remarks" class="wide"><dt>Remarks</dt><dd class="whitespace-pre-line">{{ adm.remarks }}</dd></div>
        </dl>
      </section>

      <section>
        <h2>Responsible Person</h2>
        <dl class="sheet-grid">
          <div><dt>Full name</dt><dd>{{ p.responsible_name }}</dd></div>
          <div><dt>Relationship</dt><dd>{{ p.responsible_relationship || '—' }}</dd></div>
          <div><dt>Mobile number</dt><dd>{{ p.responsible_phone || '—' }}</dd></div>
          <div><dt>Telephone number</dt><dd>{{ p.responsible_telephone || '—' }}</dd></div>
          <div class="wide"><dt>Address</dt><dd>{{ p.responsible_address_text || '—' }}</dd></div>
        </dl>
      </section>

      <section>
        <h2>Medical History &amp; Care Notes</h2>
        <dl class="sheet-grid">
          <div class="wide"><dt>Medical history</dt><dd class="whitespace-pre-line">{{ p.medical_history || '—' }}</dd></div>
          <div class="wide"><dt>Substance use history</dt><dd class="whitespace-pre-line">{{ p.substance_history || '—' }}</dd></div>
          <div class="wide"><dt>Intake &amp; care notes</dt><dd class="whitespace-pre-line">{{ p.intake_notes || '—' }}</dd></div>
        </dl>
      </section>

      <footer class="grid grid-cols-3 gap-8 pt-14 text-xs text-center">
        <div><div class="border-t border-slate-700 pt-1">Patient signature</div></div>
        <div><div class="border-t border-slate-700 pt-1">Responsible person signature</div></div>
        <div><div class="border-t border-slate-700 pt-1">Authorised signature &amp; stamp</div></div>
      </footer>
      <p class="mt-6 text-[10px] text-slate-500 text-right">Printed {{ todayBs }} BS ({{ date(today()) }})<span v-if="auth.user"> by {{ auth.user.name }}</span></p>
    </article>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import Skeleton from 'primevue/skeleton'
import EmptyState from '@/components/EmptyState.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { adToBs, date, dual, label, npr, today } from '@/utils/format'

const auth = useAuth(); const route = useRoute()
const p = ref(null); const loadError = ref(''); const programs = ref({})
const brand = computed(() => auth.rehab?.branding || {})
const brandName = computed(() => brand.value.name || auth.rehab?.name || 'Rehabilitation Centre')
const rehabAddress = computed(() => brand.value.address || auth.rehab?.address || '')
const logo = computed(() => brand.value.logo_url || auth.rehab?.logo_url)
const adm = computed(() => p.value?.current_admission)
const programText = computed(() => { const a = adm.value; if (!a) return '—'; return a.program === 'custom' ? `Custom (${a.custom_days || '?'} days)` : programs.value[a.program] || label(a.program) })
const todayBs = adToBs(today())

function print() { window.print() }

onMounted(async () => {
  http.get('/patients/options').then((r) => (programs.value = r.data.programs || {})).catch(() => {})
  try { p.value = (await http.get(`/patients/${route.params.id}`)).data } catch (e) { loadError.value = e.message }
})
</script>

<style scoped>
.print-sheet { width: 210mm; min-height: 297mm; padding: 14mm 16mm; box-sizing: border-box; }
.print-sheet section { margin-top: 18px; break-inside: avoid; }
.print-sheet h2 { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; background: #f1f5f9; padding: 5px 8px; margin-bottom: 8px; border-left: 3px solid #0f766e; }
.sheet-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 20px; font-size: 12.5px; }
.sheet-grid > div { display: grid; grid-template-columns: 42mm 1fr; gap: 6px; border-bottom: 1px dotted #cbd5e1; padding-bottom: 3px; }
.sheet-grid > div.wide { grid-column: 1 / -1; }
.sheet-grid dt { color: #475569; }
.sheet-grid dd { font-weight: 500; }
@media screen and (max-width: 860px) { .print-sheet { width: 100%; min-height: 0; padding: 18px; } .sheet-grid { grid-template-columns: 1fr; } }
</style>

<style>
@media print {
  @page { size: A4; margin: 0; }
  body { background: #fff !important; }
  aside, header.sticky, .no-print, .p-toast { display: none !important; }
  main { padding: 0 !important; max-width: none !important; }
  main > * { margin: 0 !important; }
  .lg\:pl-\[264px\] { padding-left: 0 !important; }
  .lg\:left-\[264px\].fixed { display: none !important; }
  .patient-print-page .print-sheet { box-shadow: none !important; border: 0 !important; width: 210mm !important; margin: 0 !important; }
  .patient-print-page .print-sheet header { display: flex !important; }
}
</style>
