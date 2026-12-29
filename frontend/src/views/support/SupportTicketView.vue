<template>
  <div class="space-y-6">
    <router-link :to="base" class="inline-flex items-center gap-2 text-sm text-slate-500 hover:text-teal-700"><i class="pi pi-arrow-left text-xs" /> {{ platform ? 'Support inbox' : 'Help & support' }}</router-link>

    <div v-if="loading && !t" class="card card-pad"><Skeleton height="2rem" class="mb-3" /><Skeleton height="8rem" /></div>
    <div v-else-if="t" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
      <!-- Conversation -->
      <div class="space-y-4 min-w-0">
        <div class="card card-pad">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-xs text-slate-500 mb-1"><code>{{ t.ticket_code }}</code> · {{ t.category_label }}</div>
              <h1 class="text-lg font-semibold text-slate-900 break-words">{{ t.subject }}</h1>
            </div>
            <TicketTags :status="t.status" :statusLabel="t.status_label" :priority="t.priority" />
          </div>
        </div>

        <TicketThread :messages="t.messages" :platformView="platform" />

        <div v-if="t.status === 'closed' && !platform" class="card card-pad text-sm text-slate-600 flex items-center gap-2">
          <i class="pi pi-lock text-slate-400" /> This ticket is closed. If the problem comes back, raise a new ticket.
        </div>
        <form v-else class="card card-pad space-y-3" @submit.prevent="send">
          <Field :label="platform ? 'Reply to the rehab' : 'Add a reply'" :error="errors.body">
            <Textarea v-model="reply.body" rows="4" maxlength="5000" autoResize :placeholder="platform ? 'Write your answer…' : 'Add more details or answer the support team…'" aria-label="Reply" />
          </Field>
          <AttachPicker v-model="reply.files" :max="3" />
          <p v-if="errors.files" class="text-xs text-rose-600">{{ errors.files }}</p>
          <div class="flex flex-wrap items-center justify-end gap-2">
            <template v-if="platform">
              <span class="text-xs text-slate-500">After sending, mark as</span>
              <Select v-model="reply.status" :options="statusOptions" optionLabel="l" optionValue="v" class="w-56" aria-label="Status after reply" />
            </template>
            <Button type="submit" label="Send reply" icon="pi pi-send" :loading="busy" />
          </div>
        </form>
      </div>

      <!-- Side panel -->
      <aside class="space-y-4">
        <div class="card card-pad space-y-3 text-sm">
          <div v-if="platform && t.rehab">
            <div class="text-xs text-slate-500">Rehab</div>
            <router-link :to="`/platform/rehabs/${t.rehab.id}`" class="font-medium text-teal-700 hover:underline">{{ t.rehab.name }}</router-link>
          </div>
          <div>
            <div class="text-xs text-slate-500">Raised by</div>
            <div class="font-medium">{{ t.raised_by?.name || '—' }}<span v-if="t.raised_by?.designation" class="text-slate-500 font-normal"> · {{ t.raised_by.designation }}</span></div>
            <div v-if="platform && t.raised_by_email" class="text-xs text-slate-500 break-all">{{ t.raised_by_email }}<span v-if="t.raised_by_phone"> · {{ t.raised_by_phone }}</span></div>
          </div>
          <div><div class="text-xs text-slate-500">Opened</div><div>{{ dateTime(t.created_at) }}</div></div>
          <div v-if="t.resolved_at"><div class="text-xs text-slate-500">Resolved</div><div>{{ dateTime(t.resolved_at) }}</div></div>
        </div>

        <div v-if="platform" class="card card-pad space-y-3">
          <div class="text-sm font-semibold text-slate-800">Manage ticket</div>
          <Field label="Status"><Select v-model="manage.status" :options="statusOptions" optionLabel="l" optionValue="v" aria-label="Ticket status" /></Field>
          <Field label="Priority"><Select v-model="manage.priority" :options="priorityOptions" optionLabel="l" optionValue="v" aria-label="Ticket priority" /></Field>
          <Button label="Save changes" icon="pi pi-check" size="small" class="w-full" :disabled="manage.status === t.status && manage.priority === t.priority" :loading="saving" @click="saveManage" />
          <p class="text-xs text-slate-500">Changing the status lets the rehab know.</p>
        </div>
        <div v-else-if="t.status !== 'closed'" class="card card-pad space-y-2">
          <div class="text-sm text-slate-600">Problem solved?</div>
          <Button label="Close ticket" icon="pi pi-check-circle" severity="secondary" outlined size="small" class="w-full" @click="closeTicket" />
        </div>
      </aside>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import Select from 'primevue/select'
import Skeleton from 'primevue/skeleton'
import Textarea from 'primevue/textarea'
import { useToast } from 'primevue/usetoast'
import { useConfirm } from 'primevue/useconfirm'
import Field from '@/components/Field.vue'
import TicketTags from '@/components/support/TicketTags.vue'
import TicketThread from '@/components/support/TicketThread.vue'
import AttachPicker from '@/components/support/AttachPicker.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { useSupport, newKey } from '@/stores/support'
import { dateTime } from '@/utils/format'

const auth = useAuth(); const support = useSupport()
const route = useRoute(); const toast = useToast(); const confirm = useConfirm()
const platform = computed(() => auth.isPlatform)
const base = computed(() => (platform.value ? '/platform/support' : '/support'))
const api = computed(() => `${base.value}/${route.params.id}`)

const statusOptions = [
  { v: 'open', l: 'Open' }, { v: 'in_progress', l: 'In progress' }, { v: 'waiting', l: 'Waiting for rehab reply' },
  { v: 'resolved', l: 'Resolved' }, { v: 'closed', l: 'Closed' },
]
const priorityOptions = [{ v: 'low', l: 'Low' }, { v: 'normal', l: 'Normal' }, { v: 'high', l: 'High' }, { v: 'urgent', l: 'Urgent' }]

const t = ref(null); const loading = ref(false); const busy = ref(false); const saving = ref(false); const errors = ref({})
const reply = reactive({ body: '', files: [], status: 'waiting', key: newKey() })
const manage = reactive({ status: 'open', priority: 'normal' })

async function load() {
  loading.value = true
  try {
    t.value = (await http.get(api.value)).data
    manage.status = t.value.status; manage.priority = t.value.priority
    support.refresh(true)
  } catch (e) { toast.add({ severity: 'error', summary: e.message, life: 4000 }) } finally { loading.value = false }
}

async function send() {
  errors.value = {}
  if (reply.body.trim().length < 2) { errors.value.body = 'Write a reply first.'; return }
  busy.value = true
  const fd = new FormData()
  fd.append('body', reply.body.trim()); fd.append('idempotency_key', reply.key)
  if (platform.value) fd.append('status', reply.status)
  reply.files.forEach((f) => fd.append('files[]', f.file))
  try {
    const r = await http.post(`${api.value}/reply`, fd)
    toast.add({ severity: 'success', summary: r.message, life: 3000 })
    reply.files.forEach((f) => URL.revokeObjectURL(f.url))
    Object.assign(reply, { body: '', files: [], key: newKey() })
    await load()
  } catch (e) {
    const er = e.errors || {}
    errors.value = Object.fromEntries(Object.entries(er).map(([k, v]) => [k.startsWith('files') ? 'files' : k, v[0]]))
    if (!Object.keys(er).length) toast.add({ severity: 'error', summary: e.message, life: 5000 })
  } finally { busy.value = false }
}

async function saveManage() {
  saving.value = true
  try {
    const r = await http.put(api.value, { status: manage.status, priority: manage.priority })
    toast.add({ severity: 'success', summary: r.message, life: 2500 }); await load()
  } catch (e) { toast.add({ severity: 'error', summary: e.message, life: 4000 }) } finally { saving.value = false }
}

function closeTicket() {
  confirm.require({
    header: 'Close this ticket?', message: 'Close it only if the problem is solved. You can raise a new ticket later.', icon: 'pi pi-check-circle',
    acceptProps: { label: 'Close ticket' }, rejectProps: { label: 'Cancel', severity: 'secondary', outlined: true },
    accept: async () => {
      try { const r = await http.post(`${api.value}/close`); toast.add({ severity: 'success', summary: r.message, life: 2500 }); await load() }
      catch (e) { toast.add({ severity: 'error', summary: e.message, life: 4000 }) }
    },
  })
}

onMounted(load)
</script>
