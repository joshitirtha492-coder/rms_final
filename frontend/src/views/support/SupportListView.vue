<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">{{ platform ? 'Support inbox' : 'Help & support' }}</h1>
        <p class="page-sub">{{ platform ? 'Tickets raised by every rehab. Urgent first, then newest activity.' : (auth.user?.is_rehab_admin ? 'Tickets raised by anyone in your rehab.' : 'Your tickets to the software support team.') }}</p>
      </div>
      <Button v-if="!platform" label="New ticket" icon="pi pi-plus" @click="openNew" />
    </div>

    <!-- Platform: counts per status -->
    <div v-if="platform && summary" class="flex flex-wrap gap-2">
      <button v-for="s in statusChips" :key="s.v" type="button" class="px-3 py-1.5 rounded-full text-xs font-medium ring-1 transition"
              :class="filters.status === s.v ? 'bg-teal-600 text-white ring-teal-600' : 'bg-white text-slate-600 ring-slate-200 hover:ring-teal-300'" @click="filters.status = s.v; load(1)">
        {{ s.l }} <span class="ml-1 opacity-80">{{ s.n }}</span>
      </button>
      <span v-if="summary.urgent_open" class="px-3 py-1.5 rounded-full text-xs font-medium bg-rose-50 text-rose-700 ring-1 ring-rose-200"><i class="pi pi-flag text-[10px] mr-1" />{{ summary.urgent_open }} urgent open</span>
    </div>

    <div class="card">
      <form class="p-4 grid gap-3 items-center border-b border-slate-100" :class="platform ? 'md:grid-cols-[1fr_220px_160px_auto]' : 'md:grid-cols-[1fr_200px_auto]'" @submit.prevent="load(1)">
        <IconField>
          <InputIcon class="pi pi-search" />
          <InputText v-model="filters.q" placeholder="Search subject or ticket number" aria-label="Search tickets" />
        </IconField>
        <Select v-if="platform" v-model="filters.rehab_id" :options="rehabs" optionLabel="name" optionValue="id" placeholder="All rehabs" showClear filter aria-label="Rehab" />
        <Select v-model="filters.status" :options="statusOptions" optionLabel="l" optionValue="v" aria-label="Status" />
        <Button type="submit" label="Filter" icon="pi pi-filter" :loading="loading" />
      </form>

      <DataTable :value="rows" :loading="loading" lazy paginator :first="((meta.current_page || 1) - 1) * (meta.per_page || 15)" :rows="meta.per_page || 15"
        :totalRecords="meta.total || 0" @page="(e) => load(e.page + 1)" rowHover scrollable dataKey="id" :rowClass="(r) => (r.unread ? 'font-semibold bg-teal-50/40' : '')"
        @row-click="(e) => router.push(`${base}/${e.data.id}`)" class="cursor-pointer">
        <template #empty>
          <EmptyState icon="pi-comments" :title="platform ? 'No tickets here' : 'No tickets yet'" :text="platform ? 'Try another status filter.' : 'Facing a problem? Raise a ticket and the support team will reply here.'">
            <Button v-if="!platform" label="New ticket" icon="pi pi-plus" size="small" @click="openNew" />
          </EmptyState>
        </template>
        <Column header="" style="width: 28px"><template #body="{ data }"><span v-if="data.unread" class="block w-2.5 h-2.5 rounded-full bg-teal-500" title="New reply" /></template></Column>
        <Column header="Ticket" style="min-width: 110px"><template #body="{ data }"><code class="text-xs">{{ data.ticket_code }}</code></template></Column>
        <Column header="Subject" style="min-width: 240px">
          <template #body="{ data }">
            <div class="text-slate-800">{{ data.subject }}</div>
            <div class="text-xs text-slate-500 font-normal">{{ data.category_label }}</div>
          </template>
        </Column>
        <Column v-if="platform" header="Rehab" style="min-width: 180px"><template #body="{ data }"><span class="font-normal">{{ data.rehab?.name }}</span></template></Column>
        <Column header="Raised by" style="min-width: 150px"><template #body="{ data }"><span class="font-normal">{{ data.raised_by?.name || '—' }}</span></template></Column>
        <Column header="Status" style="min-width: 170px"><template #body="{ data }"><TicketTags :status="data.status" :statusLabel="data.status_label" :priority="data.priority" /></template></Column>
        <Column header="Last activity" style="min-width: 160px">
          <template #body="{ data }">
            <div class="text-sm font-normal whitespace-nowrap">{{ dateTime(data.last_activity_at) }}</div>
            <div class="text-xs text-slate-500 font-normal">{{ data.last_reply_by_platform ? 'Support replied' : 'Rehab wrote' }}</div>
          </template>
        </Column>
      </DataTable>
    </div>

    <!-- New ticket (rehab side) -->
    <Dialog v-model:visible="showNew" modal header="Raise a support ticket" :style="{ width: '640px' }" :breakpoints="{ '700px': '95vw' }">
      <form class="space-y-4" @submit.prevent="submit">
        <Field label="Subject" :error="errors.subject">
          <InputText v-model="form.subject" maxlength="150" placeholder="e.g. Expense export shows the wrong month" aria-label="Subject" />
        </Field>
        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="What is it about?" :error="errors.category"><Select v-model="form.category" :options="categoryOptions" optionLabel="l" optionValue="v" aria-label="Category" /></Field>
          <Field label="How urgent?" :error="errors.priority"><Select v-model="form.priority" :options="priorityOptions" optionLabel="l" optionValue="v" aria-label="Priority" /></Field>
        </div>
        <Field label="Describe the problem" :error="errors.body">
          <Textarea v-model="form.body" rows="6" maxlength="5000" autoResize placeholder="What were you doing, what did you expect, and what happened instead? Avoid sharing patient medical details." aria-label="Describe the problem" />
          <div class="text-[11px] text-slate-400 text-right mt-1">{{ form.body.length }}/5000</div>
        </Field>
        <AttachPicker v-model="form.files" :max="3" />
        <p v-if="errors.files" class="text-xs text-rose-600">{{ errors.files }}</p>
        <div class="flex justify-end gap-2 pt-2">
          <Button type="button" label="Cancel" severity="secondary" text @click="showNew = false" />
          <Button type="submit" label="Send ticket" icon="pi pi-send" :loading="busy" />
        </div>
      </form>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Dialog from 'primevue/dialog'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Textarea from 'primevue/textarea'
import { useToast } from 'primevue/usetoast'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import TicketTags from '@/components/support/TicketTags.vue'
import AttachPicker from '@/components/support/AttachPicker.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { useSupport, newKey } from '@/stores/support'
import { dateTime } from '@/utils/format'

const auth = useAuth()
const support = useSupport()
const router = useRouter()
const toast = useToast()
const platform = computed(() => auth.isPlatform)
const base = computed(() => (platform.value ? '/platform/support' : '/support'))

const STATUS = { open: 'Open', in_progress: 'In progress', waiting: 'Waiting for reply', resolved: 'Resolved', closed: 'Closed' }
const statusOptions = computed(() => [
  { v: 'active', l: platform.value ? 'Needs work (open / in progress)' : 'Not finished' },
  ...Object.entries(STATUS).map(([v, l]) => ({ v, l })),
  { v: 'all', l: 'All tickets' },
])
const filters = reactive({ q: '', status: platform.value ? 'active' : 'all', rehab_id: null })
const rows = ref([]); const meta = ref({}); const loading = ref(false)
const summary = ref(null); const rehabs = ref([])
const statusChips = computed(() => summary.value ? [
  { v: 'active', l: 'Needs work', n: (summary.value.by_status.open || 0) + (summary.value.by_status.in_progress || 0) },
  ...Object.entries(STATUS).map(([v, l]) => ({ v, l, n: summary.value.by_status[v] || 0 })),
] : [])

async function load(page = 1) {
  loading.value = true
  try {
    const params = { page, q: filters.q || undefined, status: filters.status, rehab_id: filters.rehab_id || undefined }
    const r = await http.get(platform.value ? '/platform/support' : '/support', { params })
    rows.value = r.data; meta.value = r.meta
    if (platform.value) summary.value = (await http.get('/platform/support/summary')).data
    support.refresh(true)
  } catch (e) { toast.add({ severity: 'error', summary: e.message, life: 4000 }) } finally { loading.value = false }
}

// New ticket
const options = ref({ categories: {}, priorities: {} })
const categoryOptions = computed(() => Object.entries(options.value.categories).map(([v, l]) => ({ v, l })))
const priorityOptions = computed(() => Object.entries(options.value.priorities).map(([v, l]) => ({ v, l })))
const showNew = ref(false); const busy = ref(false); const errors = ref({})
const form = reactive({ subject: '', category: 'technical', priority: 'normal', body: '', files: [], key: '' })
function openNew() {
  Object.assign(form, { subject: '', category: 'technical', priority: 'normal', body: '', files: [], key: newKey() })
  errors.value = {}; showNew.value = true
}
async function submit() {
  errors.value = {}
  if (form.subject.trim().length < 5) errors.value.subject = 'Write a short subject (at least 5 letters).'
  if (form.body.trim().length < 10) errors.value.body = 'Describe the problem (at least 10 letters).'
  if (Object.keys(errors.value).length) return
  busy.value = true
  const fd = new FormData()
  fd.append('subject', form.subject.trim()); fd.append('category', form.category); fd.append('priority', form.priority)
  fd.append('body', form.body.trim()); fd.append('idempotency_key', form.key)
  form.files.forEach((f) => fd.append('files[]', f.file))
  try {
    const r = await http.post('/support', fd)
    toast.add({ severity: 'success', summary: r.message, life: 5000 })
    showNew.value = false
    router.push(`/support/${r.data.id}`)
  } catch (e) {
    const er = e.errors || {}
    errors.value = Object.fromEntries(Object.entries(er).map(([k, v]) => [k.startsWith('files') ? 'files' : k, v[0]]))
    if (!Object.keys(er).length) toast.add({ severity: 'error', summary: e.message, life: 5000 })
  } finally { busy.value = false }
}

onMounted(async () => {
  load(1)
  if (platform.value) {
    try { rehabs.value = (await http.get('/platform/rehabs', { params: { per_page: 100 } })).data } catch { /* filter optional */ }
  } else {
    options.value = (await http.get('/support/options')).data
  }
})
</script>
