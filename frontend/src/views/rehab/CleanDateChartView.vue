<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Clean Date Chart</h1>
        <p class="page-sub">Track clean dates and relapse status for all staff, in-treatment residents, and discharged patients.</p>
      </div>
      <div class="flex gap-2">
        <Button label="All" size="small" :outlined="filter !== 'all'" @click="filter = 'all'" />
        <Button label="Clean" size="small" severity="success" :outlined="filter !== 'clean'" @click="filter = 'clean'" />
        <Button label="Relapsed" size="small" severity="danger" :outlined="filter !== 'relapsed'" @click="filter = 'relapsed'" />
      </div>
    </div>

    <div class="card overflow-hidden">
      <DataTable :value="filteredRows" :loading="loading" rowHover paginator :rows="25" :alwaysShowPaginator="false"
        :rowClass="(r) => (r.is_relapsed ? '!bg-rose-50 text-rose-900' : '')" dataKey="key">
        <template #empty><EmptyState icon="pi-heart" title="No records found" text="Staff and patient clean dates will appear here." /></template>
        <Column header="Name">
          <template #body="{ data }">
            <div class="font-semibold" :class="data.is_relapsed ? 'text-rose-700' : 'text-slate-800'">{{ data.name }}</div>
            <div class="text-[11px] text-slate-500">{{ data.code }} · {{ data.type_label }}</div>
          </template>
        </Column>
        <Column header="Clean Date (BS / AD)">
          <template #body="{ data }">
            <div v-if="data.clean_date" class="leading-tight whitespace-nowrap">
              <div class="font-semibold text-slate-800">{{ adToBs(data.clean_date) }} BS</div>
              <div class="text-[11px] text-slate-500">{{ data.clean_date }} AD</div>
            </div>
            <span v-else class="text-slate-400">—</span>
          </template>
        </Column>
        <Column header="Days Clean" class="text-right">
          <template #body="{ data }">
            <span v-if="!data.is_relapsed" class="font-semibold text-emerald-700">{{ data.days_clean }} days</span>
            <span v-else class="text-xs text-rose-600 font-medium">Reset</span>
          </template>
        </Column>
        <Column header="Status">
          <template #body="{ data }">
            <Tag v-if="!data.is_relapsed" value="Clean" severity="success" />
            <div v-else class="space-y-0.5">
              <Tag value="Relapsed" severity="danger" />
              <div v-if="data.relapsed_at" class="text-[10px] text-rose-700 font-medium">{{ adToBs(data.relapsed_at) }} BS</div>
            </div>
          </template>
        </Column>
        <Column header="Action" class="text-right">
          <template #body="{ data }">
            <Button v-if="!data.is_relapsed" label="Relapse" icon="pi pi-exclamation-triangle" size="small" severity="danger" outlined @click="openRelapse(data)" />
            <span v-else class="text-xs text-rose-600 font-semibold">Relapsed</span>
          </template>
        </Column>
      </DataTable>
    </div>

    <Dialog v-model:visible="showRelapse" modal header="Mark as Relapsed" :style="{ width: '420px' }" :breakpoints="{ '480px': '95vw' }">
      <p class="text-sm text-slate-600 mb-4">Record relapse date (BS) for <strong>{{ target?.name }}</strong>. This row will be highlighted in red.</p>
      <Field label="Relapse Date (BS) *">
        <BsDateInput v-model="relapseDate" aria-label="Relapse date" />
      </Field>
      <div class="flex justify-end gap-2 mt-4">
        <Button label="Cancel" text severity="secondary" @click="showRelapse = false" />
        <Button label="Confirm Relapse" icon="pi pi-check" severity="danger" :loading="saving" @click="confirmRelapse" />
      </div>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'primevue/usetoast'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Dialog from 'primevue/dialog'
import Tag from 'primevue/tag'
import BsDateInput from '@/components/BsDateInput.vue'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { adToBs, today } from '@/utils/format'

const toast = useToast()
const rows = ref([])
const loading = ref(false)
const filter = ref('all')

const showRelapse = ref(false)
const target = ref(null)
const relapseDate = ref(today())
const saving = ref(false)

const filteredRows = computed(() => {
  if (filter.value === 'all') return rows.value
  return rows.value.filter((r) => r.status === filter.value)
})

async function load() {
  loading.value = true
  try {
    const r = await http.get('/clean-dates')
    rows.value = r.data || []
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not load clean date chart', detail: e.message, life: 4000 })
  } finally {
    loading.value = false
  }
}

function openRelapse(row) {
  target.value = row
  relapseDate.value = today()
  showRelapse.value = true
}

async function confirmRelapse() {
  if (!target.value) return
  saving.value = true
  try {
    await http.post('/clean-dates/relapse', {
      type: target.value.type,
      id: target.value.id,
      relapsed_at: relapseDate.value || today(),
    })
    toast.add({ severity: 'warn', summary: 'Marked as relapsed', detail: target.value.name, life: 3500 })
    showRelapse.value = false
    await load()
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not update', detail: e.message, life: 4000 })
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>
