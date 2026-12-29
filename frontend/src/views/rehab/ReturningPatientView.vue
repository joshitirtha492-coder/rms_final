<template>
  <div class="space-y-6">
    <div>
      <h1 class="page-title">Returning patient search</h1>
      <p class="page-sub">Search a discharged patient by patient ID or name to review their history and start their next treatment.</p>
    </div>

    <div class="card">
      <form class="p-4 flex flex-wrap gap-3 border-b border-slate-100" role="search" @submit.prevent="search">
        <IconField class="flex-1 min-w-[240px]">
          <InputIcon class="pi pi-search" />
          <InputText v-model="q" placeholder="Search by patient code, name, mobile, email or responsible person" aria-label="Search patients" @input="debounced" />
        </IconField>
        <Button type="submit" label="Search" icon="pi pi-search" :loading="loading" />
      </form>

      <DataTable :value="rows" :loading="loading" scrollable dataKey="id" rowHover :rowClass="(r) => (selected && r.id === selected.id ? '!bg-teal-50/60' : '')">
        <template #empty>
          <EmptyState icon="pi-search" :title="searched ? 'No matching discharged patients' : 'Search discharged patient'" :text="searched ? 'Check the spelling or try the patient ID or full name.' : 'Type a patient ID or name above to find a discharged patient.'" />
        </template>
        <Column header="Patient code" style="min-width: 110px"><template #body="{ data }"><code class="text-xs">{{ data.patient_code }}</code></template></Column>
        <Column header="Patient" style="min-width: 200px">
          <template #body="{ data }">
            <div class="flex items-center gap-2.5">
              <img v-if="data.photo_url" :src="data.photo_url" :alt="`Photo of ${data.full_name}`" class="w-9 h-10 rounded-lg object-cover border border-slate-200" loading="lazy" />
              <div v-else class="w-9 h-10 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-xs font-semibold" aria-hidden="true">{{ initials(data.full_name) }}</div>
              <div><div class="font-medium text-slate-800">{{ data.full_name }}</div><div class="text-xs text-slate-500">{{ data.age }} yrs · {{ label(data.gender) }}</div></div>
            </div>
          </template>
        </Column>
        <Column header="Mobile" style="min-width: 120px"><template #body="{ data }"><span class="text-sm">{{ data.phone || '—' }}</span></template></Column>
        <Column header="Email" style="min-width: 150px"><template #body="{ data }"><span class="text-sm">{{ data.email || '—' }}</span></template></Column>
        <Column header="Status" style="min-width: 120px"><template #body="{ data }"><Tag :value="label(data.status)" :severity="data.status === 'in_treatment' ? 'success' : 'secondary'" /></template></Column>
        <Column header="Last discharged" style="min-width: 170px"><template #body="{ data }"><span class="text-sm">{{ data.last_discharge_date ? dual(data.last_discharge_date) : '—' }}</span></template></Column>
        <Column header="Action" style="min-width: 110px">
          <template #body="{ data }">
            <Button :label="selected?.id === data.id ? 'Selected' : 'Select'" size="small" :outlined="selected?.id !== data.id" :aria-label="`Select ${data.full_name}`" @click="select(data)" />
          </template>
        </Column>
      </DataTable>
    </div>

    <!-- Selected patient -->
    <section v-if="selected" ref="detailEl" class="space-y-6" aria-live="polite">
      <div v-if="detailLoading" class="space-y-4"><Skeleton height="160px" borderRadius="16px" /><Skeleton height="200px" borderRadius="16px" /></div>
      <template v-else-if="detail">
        <div class="card card-pad">
          <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
            <div class="flex items-center gap-4">
              <img v-if="detail.photo_url" :src="detail.photo_url" :alt="`Photo of ${detail.full_name}`" class="w-16 h-20 rounded-xl object-cover border border-slate-200" />
              <div v-else class="w-16 h-20 rounded-xl bg-teal-50 text-teal-700 grid place-items-center text-lg font-semibold" aria-hidden="true">{{ initials(detail.full_name) }}</div>
              <div>
                <h2 class="text-lg font-semibold text-slate-900">{{ detail.full_name }} <code class="text-sm font-normal text-slate-500">{{ detail.patient_code }}</code></h2>
                <p class="text-sm text-slate-500">Personal information and complete treatment logbook</p>
                <Tag class="mt-1" :value="label(detail.status)" :severity="detail.status === 'in_treatment' ? 'success' : 'secondary'" />
              </div>
            </div>
            <div class="flex flex-wrap gap-2">
              <router-link :to="`/patients/${detail.id}`"><Button label="Open profile" icon="pi pi-external-link" severity="secondary" outlined /></router-link>
              <router-link v-if="detail.status === 'discharged' && auth.can('patients.manage')" :to="`/patients/${detail.id}?readmit=1`">
                <Button :label="`Start ${ordinal(nextTreatment)} treatment`" icon="pi pi-replay" />
              </router-link>
            </div>
          </div>
          <p v-if="detail.status === 'in_treatment'" class="mb-4 text-sm rounded-lg bg-amber-50 text-amber-800 px-3 py-2"><i class="pi pi-info-circle text-xs" /> This patient is currently in treatment. Discharge them before starting a returning treatment.</p>
          <dl class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-slate-500">Mobile number</dt><dd class="font-medium">{{ detail.phone || '—' }}</dd></div>
            <div><dt class="text-slate-500">Email</dt><dd class="font-medium">{{ detail.email || '—' }}</dd></div>
            <div><dt class="text-slate-500">Age / gender</dt><dd class="font-medium">{{ detail.age }} yrs · {{ label(detail.gender) }}</dd></div>
            <div><dt class="text-slate-500">Date of birth (BS)</dt><dd class="font-medium">{{ detail.dob_bs || '—' }}</dd></div>
            <div class="lg:col-span-2"><dt class="text-slate-500">Patient address</dt><dd class="font-medium">{{ detail.address_text || '—' }}</dd></div>
            <div><dt class="text-slate-500">Responsible person</dt><dd class="font-medium">{{ detail.responsible_name }} <span class="text-slate-500 font-normal">({{ detail.responsible_relationship }})</span></dd></div>
            <div><dt class="text-slate-500">Responsible phone</dt><dd class="font-medium">{{ detail.responsible_phone || '—' }}</dd></div>
            <div><dt class="text-slate-500">Responsible address</dt><dd class="font-medium">{{ detail.responsible_address_text || '—' }}</dd></div>
            <div><dt class="text-slate-500">Referred / brought by</dt><dd class="font-medium">{{ detail.referred_by || '—' }}</dd></div>
          </dl>
        </div>

        <div class="card">
          <div class="px-5 pt-5 pb-3 flex items-center justify-between gap-2">
            <div class="section-title"><i class="pi pi-history text-teal-600" /> Treatment history</div>
            <span class="chip bg-slate-100 text-slate-700">{{ detail.admissions.length }} logbook entr{{ detail.admissions.length === 1 ? 'y' : 'ies' }}</span>
          </div>
          <DataTable :value="detail.admissions" scrollable dataKey="id">
            <template #empty><EmptyState icon="pi-history" title="No previous treatment logbook entries" /></template>
            <Column header="Treatment" style="min-width: 110px"><template #body="{ data }"><div class="font-medium">#{{ data.treatment_number }}</div><div class="text-xs text-slate-500">{{ data.treatment_number === 1 ? 'New' : 'Returning' }}</div></template></Column>
            <Column header="Admission / return date" style="min-width: 170px"><template #body="{ data }"><span class="text-sm">{{ dual(data.admission_date) }}</span></template></Column>
            <Column header="Program" style="min-width: 120px"><template #body="{ data }"><span class="text-sm">{{ programLabel(data) }}</span></template></Column>
            <Column header="Status / track" style="min-width: 130px"><template #body="{ data }"><div class="flex flex-col items-start gap-1"><Tag :value="label(data.status)" :severity="data.status === 'in_treatment' ? 'success' : 'secondary'" /><Tag :value="categoryLabel(data.category)" severity="info" /></div></template></Column>
            <Column header="Expected / discharged" style="min-width: 190px">
              <template #body="{ data }">
                <div class="text-sm">{{ dual(data.discharge_date || data.expected_discharge_date) }}</div>
                <div class="text-xs text-slate-500">{{ data.discharge_date ? `Discharged · ${label(data.discharge_type)}` : 'Expected' }}</div>
              </template>
            </Column>
            <Column header="Assigned staff" style="min-width: 130px"><template #body="{ data }"><span class="text-sm">{{ data.assigned_staff?.name || '—' }}</span></template></Column>
            <Column header="Logbook note" style="min-width: 180px"><template #body="{ data }"><span class="text-sm whitespace-pre-line">{{ data.remarks || data.discharge_reason || '—' }}</span></template></Column>
          </DataTable>
        </div>
      </template>
    </section>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import InputText from 'primevue/inputtext'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import EmptyState from '@/components/EmptyState.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { dual, initials, label } from '@/utils/format'

const auth = useAuth(); const route = useRoute(); const toast = useToast()
const q = ref(route.query.q || ''); const rows = ref([]); const loading = ref(false); const searched = ref(false)
const selected = ref(null); const detail = ref(null); const detailLoading = ref(false); const detailEl = ref()
const options = ref({})

const programLabel = (a) => (!a ? '—' : a.program === 'custom' ? `Custom (${a.custom_days || '?'} days)` : (options.value.programs || {})[a.program] || label(a.program))
const categoryLabel = (c) => (options.value.categories || {})[c] || label(c)
const ordinal = (n) => ({ 1: 'first', 2: 'second', 3: 'third', 4: 'fourth', 5: 'fifth' }[n] || `${n}th`)
const nextTreatment = computed(() => Math.max(0, ...(detail.value?.admissions || []).map((a) => a.treatment_number || 0)) + 1)

async function search() {
  clearTimeout(t)
  const term = q.value.trim()
  if (!term) { rows.value = []; searched.value = false; return }
  loading.value = true
  try {
    const r = await http.get('/patients', { params: { q: term, status: 'discharged', per_page: 20 } })
    rows.value = r.data || []; searched.value = true
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Search failed', detail: e.message, life: 5000 })
  } finally { loading.value = false }
}
let t; function debounced() { clearTimeout(t); t = setTimeout(search, 350) }

async function select(row) {
  selected.value = row; detail.value = null; detailLoading.value = true
  await nextTick(); detailEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  try { detail.value = (await http.get(`/patients/${row.id}`)).data }
  catch (e) { toast.add({ severity: 'error', summary: 'Could not load patient', detail: e.message, life: 5000 }); selected.value = null }
  finally { detailLoading.value = false }
}

onMounted(() => {
  http.get('/patients/options').then((r) => (options.value = r.data)).catch(() => {})
  if (q.value.trim()) search()
})
</script>
