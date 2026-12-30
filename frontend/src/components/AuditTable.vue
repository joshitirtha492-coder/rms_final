<template>
  <div class="card">
    <div class="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
      <IconField><InputIcon class="pi pi-search" /><InputText v-model="q" placeholder="Search activity" @input="debounced" /></IconField>
      <PdfExportButton v-if="!showRehab" endpoint="/audit-logs/pdf" title="Audit Logbook" filename="audit-log" />
    </div>
    <DataTable :value="rows" :loading="loading" lazy paginator :rows="meta.per_page || 15" :totalRecords="meta.total || 0" @page="(e) => load(e.page + 1)" rowHover>
      <template #empty><EmptyState icon="pi-history" title="No activity yet" /></template>
      <Column header="When" style="width: 170px"><template #body="{ data }"><span class="text-sm text-slate-600">{{ dateTime(data.created_at) }}</span></template></Column>
      <Column header="Who"><template #body="{ data }"><div class="text-sm font-medium">{{ data.user?.name || 'System' }}</div><div class="text-xs text-slate-500">{{ data.user?.email }}</div></template></Column>
      <Column v-if="showRehab" header="Rehab"><template #body="{ data }">{{ data.rehab?.name || '—' }}</template></Column>
      <Column header="Action"><template #body="{ data }"><Tag :value="label(data.action)" :severity="sev(data.action)" /></template></Column>
      <Column header="Details"><template #body="{ data }"><span class="text-sm">{{ data.description }}</span></template></Column>
      <Column header="IP"><template #body="{ data }"><span class="text-xs text-slate-500 font-mono">{{ data.ip_address }}</span></template></Column>
    </DataTable>
  </div>
</template>
<script setup>
import { onMounted, ref } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import InputText from 'primevue/inputtext'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import EmptyState from '@/components/EmptyState.vue'
import PdfExportButton from '@/components/PdfExportButton.vue'
import http from '@/api/http'
import { dateTime, label } from '@/utils/format'
const props = defineProps({ endpoint: String, showRehab: Boolean })
const rows = ref([]); const meta = ref({}); const loading = ref(false); const q = ref('')
async function load(page = 1) { loading.value = true; try { const r = await http.get(props.endpoint, { params: { page, q: q.value } }); rows.value = r.data; meta.value = r.meta } finally { loading.value = false } }
let t; function debounced() { clearTimeout(t); t = setTimeout(() => load(1), 300) }
const sev = (a) => (/failed|locked|deleted|suspend|void/.test(a) ? 'danger' : /created|login|enabled|active/.test(a) ? 'success' : /viewed/.test(a) ? 'secondary' : 'info')
onMounted(load)
</script>
