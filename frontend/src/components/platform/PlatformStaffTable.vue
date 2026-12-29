<template>
  <div class="card">
    <div class="p-4 flex flex-wrap gap-3 border-b border-slate-100">
      <IconField class="flex-1 min-w-[220px]"><InputIcon class="pi pi-search" />
        <InputText v-model="q" placeholder="Search name, staff ID, email or phone" class="w-full" @input="debounced" /></IconField>
      <Select v-if="!rehabId" v-model="rehab" :options="rehabs" optionLabel="name" optionValue="id" placeholder="All rehabs" showClear class="min-w-[220px]" @change="load(1)" />
      <SelectButton v-model="status" :options="statusOptions" optionLabel="l" optionValue="v" :allowEmpty="false" @change="load(1)" />
    </div>
    <DataTable :value="rows" :loading="loading" lazy paginator :rows="meta.per_page || 25" :totalRecords="meta.total || 0"
               @page="(e) => load(e.page + 1)" rowHover :rowGroupMode="rehabId ? undefined : 'subheader'" groupRowsBy="rehab.id"
               class="cursor-pointer" @row-click="(e) => open(e.data)">
      <template #empty><EmptyState icon="pi-id-card" title="No staff found" /></template>
      <template #groupheader="{ data }">
        <div class="flex items-center gap-2 font-semibold text-slate-700">
          <span class="w-7 h-7 rounded-lg bg-teal-50 text-teal-700 grid place-items-center text-[10px]">{{ data.rehab.code }}</span>
          {{ data.rehab.name }}
          <Tag v-if="data.rehab.status !== 'active'" severity="danger" :value="label(data.rehab.status)" />
        </div>
      </template>
      <Column header="Staff member"><template #body="{ data }">
        <div class="flex items-center gap-3">
          <div class="w-9 h-9 rounded-full bg-slate-100 text-slate-600 grid place-items-center text-xs font-semibold">{{ initials(data.name) }}</div>
          <div><div class="font-medium text-slate-800">{{ data.name }}</div><div class="text-xs text-slate-500">{{ data.staff_code }} · {{ data.email }}</div></div>
        </div>
      </template></Column>
      <Column header="Phone" field="phone" />
      <Column header="Designation"><template #body="{ data }">{{ data.designation || '—' }}</template></Column>
      <Column header="Role"><template #body="{ data }"><Tag v-for="r in data.roles" :key="r" severity="info" :value="r" class="mr-1" /></template></Column>
      <Column header="Security"><template #body="{ data }">
        <Tag v-if="data.two_factor_enabled" severity="success" value="2FA" class="mr-1" />
        <Tag v-if="data.locked" severity="danger" value="Locked" class="mr-1" />
        <Tag v-if="!data.is_active" severity="secondary" value="Inactive" />
      </template></Column>
      <Column header="Last sign-in" headerClass="whitespace-nowrap"><template #body="{ data }"><span class="text-sm text-slate-600 whitespace-nowrap">{{ data.last_login_at ? dateTime(data.last_login_at) : 'Never' }}</span></template></Column>
    </DataTable>

    <Dialog v-model:visible="show" modal :header="detail?.name || 'Staff member'" :style="{ width: '560px' }" :breakpoints="{ '640px': '95vw' }">
      <div v-if="detail" class="space-y-4">
        <div class="flex items-center gap-2 text-sm text-slate-500"><i class="pi pi-building" /> {{ detail.rehab?.name }} ({{ detail.rehab?.code }})</div>
        <dl class="grid grid-cols-[140px_1fr] gap-y-2.5 text-sm">
          <dt class="text-slate-500">Staff ID</dt><dd class="font-mono">{{ detail.staff_code }}</dd>
          <dt class="text-slate-500">Email</dt><dd>{{ detail.email }}</dd>
          <dt class="text-slate-500">Phone</dt><dd>{{ detail.phone || '—' }}</dd>
          <dt class="text-slate-500">Designation</dt><dd>{{ detail.designation || '—' }}</dd>
          <dt class="text-slate-500">Role</dt><dd>{{ detail.roles.join(', ') || '—' }}</dd>
          <dt class="text-slate-500">Joining date</dt><dd>{{ detail.joining_date ? dual(detail.joining_date) : '—' }}</dd>
          <dt class="text-slate-500">Address</dt><dd>{{ detail.address_text || '—' }}</dd>
          <dt class="text-slate-500">Account</dt><dd>{{ detail.is_active ? 'Active' : 'Inactive' }}<span v-if="detail.locked"> · locked</span><span v-if="detail.must_change_password"> · must change password</span></dd>
          <dt class="text-slate-500">Two-factor</dt><dd>{{ detail.two_factor_enabled ? 'On' : 'Off' }}</dd>
          <dt class="text-slate-500">Last sign-in</dt><dd>{{ detail.last_login_at ? dateTime(detail.last_login_at) : 'Never' }}</dd>
          <dt class="text-slate-500">Account created</dt><dd>{{ detail.created_at ? dateTime(detail.created_at) : '—' }}</dd>
        </dl>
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
import { dateTime, dual, initials, label } from '@/utils/format'

const props = defineProps({ rehabId: { type: Number, default: null }, initialRehab: { type: Number, default: null } })
const rows = ref([]); const meta = ref({}); const loading = ref(false)
const q = ref(''); const status = ref('active'); const rehab = ref(props.initialRehab); const rehabs = ref([])
const statusOptions = [{ l: 'Active', v: 'active' }, { l: 'Inactive', v: 'inactive' }, { l: 'All', v: 'all' }]
const show = ref(false); const detail = ref(null)

async function load(page = 1) {
  loading.value = true
  try {
    const r = await http.get('/platform/staff', { params: { page, per_page: 25, q: q.value || undefined, status: status.value, rehab_id: props.rehabId || rehab.value || undefined } })
    rows.value = r.data; meta.value = r.meta
  } finally { loading.value = false }
}
let t; function debounced() { clearTimeout(t); t = setTimeout(() => load(1), 300) }
async function open(row) { detail.value = null; show.value = true; detail.value = (await http.get(`/platform/staff/${row.id}`)).data }

onMounted(async () => {
  load()
  if (!props.rehabId) rehabs.value = (await http.get('/platform/rehabs', { params: { per_page: 100 } })).data.map((r) => ({ id: r.id, name: `${r.name} (${r.code})` }))
})
watch(() => props.rehabId, () => load(1))
</script>
