<template>
  <div class="card">
    <div class="p-4 flex flex-wrap gap-3 border-b border-slate-100">
      <IconField class="flex-1 min-w-[220px]"><InputIcon class="pi pi-search" />
        <InputText v-model="q" placeholder="Search name, patient code or phone" class="w-full" @input="debounced" /></IconField>
      <Select v-if="!rehabId" v-model="rehab" :options="rehabs" optionLabel="name" optionValue="id" placeholder="All rehabs" showClear class="min-w-[220px]" @change="load(1)" />
      <SelectButton v-model="status" :options="statusOptions" optionLabel="l" optionValue="v" :allowEmpty="false" @change="load(1)" />
    </div>
    <p class="px-4 pt-3 text-xs text-slate-500"><i class="pi pi-lock text-[10px] mr-1" />Identity and admission details only. Medical notes, files and accounts stay inside each rehab. Opening a patient is recorded in your activity log.</p>
    <DataTable :value="rows" :loading="loading" lazy paginator :rows="meta.per_page || 25" :totalRecords="meta.total || 0"
               @page="(e) => load(e.page + 1)" rowHover :rowGroupMode="rehabId ? undefined : 'subheader'" groupRowsBy="rehab.id"
               class="cursor-pointer" @row-click="(e) => open(e.data)">
      <template #empty><EmptyState icon="pi-users" title="No patients found" /></template>
      <template #groupheader="{ data }">
        <div class="flex items-center gap-2 font-semibold text-slate-700">
          <span class="w-7 h-7 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-[10px]">{{ data.rehab.code }}</span>
          {{ data.rehab.name }}
          <Tag v-if="data.rehab.status !== 'active'" severity="danger" :value="label(data.rehab.status)" />
        </div>
      </template>
      <Column header="Patient"><template #body="{ data }">
        <div><div class="font-medium text-slate-800">{{ data.full_name }}</div>
          <div class="text-xs text-slate-500"><span class="font-mono">{{ data.patient_code }}</span> · {{ data.age ? data.age + ' yrs' : '—' }} · {{ label(data.gender) }}</div></div>
      </template></Column>
      <Column header="Phone" field="phone" />
      <Column header="Program"><template #body="{ data }">{{ data.admission?.program_label || '—' }}<div v-if="data.admission" class="text-xs text-slate-500">Treatment #{{ data.admission.treatment_number }}</div></template></Column>
      <Column header="Status"><template #body="{ data }">
        <Tag :severity="data.status === 'in_treatment' ? 'success' : 'secondary'" :value="label(data.status)" class="mr-1" />
        <Tag v-if="data.admission" severity="info" :value="data.admission.category_label" />
      </template></Column>
      <Column header="Admitted" headerClass="whitespace-nowrap"><template #body="{ data }"><span class="whitespace-nowrap">{{ data.admission?.admission_date ? date(data.admission.admission_date) : '—' }}</span></template></Column>
      <Column header="Expected / discharged" headerClass="whitespace-nowrap"><template #body="{ data }"><span class="whitespace-nowrap">{{ data.admission ? date(data.admission.discharge_date || data.admission.expected_discharge_date) : '—' }}</span></template></Column>
    </DataTable>

    <Dialog v-model:visible="show" modal :header="detail?.full_name || 'Patient'" :style="{ width: '680px' }" :breakpoints="{ '720px': '95vw' }">
      <div v-if="detail" class="space-y-5">
        <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500"><i class="pi pi-building" /> {{ detail.rehab?.name }} ({{ detail.rehab?.code }})
          <Tag :severity="detail.status === 'in_treatment' ? 'success' : 'secondary'" :value="label(detail.status)" /></div>
        <div class="grid sm:grid-cols-2 gap-5">
          <dl class="grid grid-cols-[110px_1fr] gap-y-2 text-sm content-start">
            <dt class="text-slate-500">Patient code</dt><dd class="font-mono">{{ detail.patient_code }}</dd>
            <dt class="text-slate-500">Gender / age</dt><dd>{{ label(detail.gender) }} · {{ detail.age ? detail.age + ' yrs' : '—' }}</dd>
            <dt class="text-slate-500">Date of birth</dt><dd>{{ detail.dob_bs ? detail.dob_bs + ' BS' : '—' }}</dd>
            <dt class="text-slate-500">Blood group</dt><dd>{{ detail.blood_group || '—' }}</dd>
            <dt class="text-slate-500">Phone</dt><dd>{{ detail.phone || '—' }}</dd>
            <dt class="text-slate-500">Email</dt><dd>{{ detail.email || '—' }}</dd>
            <dt class="text-slate-500">Address</dt><dd>{{ detail.address_text || '—' }}</dd>
            <dt class="text-slate-500">Referred by</dt><dd>{{ detail.referred_by || '—' }}</dd>
            <dt class="text-slate-500">Registered</dt><dd>{{ detail.registered_at ? dateTime(detail.registered_at) : '—' }}</dd>
          </dl>
          <div>
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-2">Responsible person</div>
            <dl class="grid grid-cols-[100px_1fr] gap-y-2 text-sm">
              <dt class="text-slate-500">Name</dt><dd>{{ detail.responsible.name || '—' }}</dd>
              <dt class="text-slate-500">Relationship</dt><dd>{{ detail.responsible.relationship || '—' }}</dd>
              <dt class="text-slate-500">Mobile</dt><dd>{{ detail.responsible.phone || '—' }}</dd>
              <dt class="text-slate-500">Telephone</dt><dd>{{ detail.responsible.telephone || '—' }}</dd>
              <dt class="text-slate-500">Address</dt><dd>{{ detail.responsible.address_text || '—' }}</dd>
            </dl>
          </div>
        </div>
        <div>
          <div class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-2">Treatment history</div>
          <DataTable :value="detail.admissions" size="small">
            <Column header="#" field="treatment_number" />
            <Column header="Program" field="program_label" />
            <Column header="Category" field="category_label" />
            <Column header="Admitted"><template #body="{ data }">{{ date(data.admission_date) }}</template></Column>
            <Column header="Discharge"><template #body="{ data }">{{ data.discharge_date ? date(data.discharge_date) : 'Expected ' + date(data.expected_discharge_date) }}</template></Column>
            <Column header="Status"><template #body="{ data }">{{ label(data.status) }}</template></Column>
          </DataTable>
        </div>
      </div>
    </Dialog>
  </div>
</template>
<script setup>
import { onMounted, ref, watch } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import EmptyState from '@/components/EmptyState.vue'
import http from '@/api/http'
import { date, dateTime, label } from '@/utils/format'

const props = defineProps({ rehabId: { type: Number, default: null }, initialRehab: { type: Number, default: null }, initialStatus: { type: String, default: 'all' } })
const rows = ref([]); const meta = ref({}); const loading = ref(false)
const q = ref(''); const status = ref(props.initialStatus); const rehab = ref(props.initialRehab); const rehabs = ref([])
const statusOptions = [{ l: 'All', v: 'all' }, { l: 'In treatment', v: 'in_treatment' }, { l: 'Discharged', v: 'discharged' }]
const show = ref(false); const detail = ref(null)

async function load(page = 1) {
  loading.value = true
  try {
    const r = await http.get('/platform/patients', { params: { page, per_page: 25, q: q.value || undefined, status: status.value, rehab_id: props.rehabId || rehab.value || undefined } })
    rows.value = r.data; meta.value = r.meta
  } finally { loading.value = false }
}
let t; function debounced() { clearTimeout(t); t = setTimeout(() => load(1), 300) }
async function open(row) { detail.value = null; show.value = true; detail.value = (await http.get(`/platform/patients/${row.id}`)).data }

onMounted(async () => {
  load()
  if (!props.rehabId) rehabs.value = (await http.get('/platform/rehabs', { params: { per_page: 100 } })).data.map((r) => ({ id: r.id, name: `${r.name} (${r.code})` }))
})
watch(() => props.rehabId, () => load(1))
</script>
