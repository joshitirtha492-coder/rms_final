<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="page-title">Platform overview</h1><p class="page-sub">Rehabs, their software subscriptions, staff and patients. Click a card to open the list.</p></div>
      <router-link to="/platform/rehabs?new=1"><Button label="Add rehab" icon="pi pi-plus" /></router-link>
    </div>

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <router-link to="/platform/rehabs" class="block hover:-translate-y-0.5 transition"><StatCard label="Rehabs" :value="d.rehabs_total ?? '—'" :hint="`${d.rehabs_active ?? 0} active · ${d.rehabs_suspended ?? 0} suspended`" icon="pi-building" /></router-link>
      <a href="#subscriptions" class="block hover:-translate-y-0.5 transition"><StatCard label="Active subscriptions" :value="d.subscriptions ? running : '—'" :hint="subHint" icon="pi-calendar" tone="amber" /></a>
      <router-link to="/platform/staff" class="block hover:-translate-y-0.5 transition"><StatCard label="Active staff accounts" :value="d.staff_total ?? '—'" hint="Click to see staff by rehab" icon="pi-id-card" tone="blue" /></router-link>
      <router-link to="/platform/patients" class="block hover:-translate-y-0.5 transition"><StatCard label="Patients (all rehabs)" :value="d.patients_total ?? '—'" hint="Click to see patients by rehab" icon="pi-users" tone="violet" /></router-link>
    </div>

    <div id="subscriptions" class="card scroll-mt-24">
      <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div class="section-title"><i class="pi pi-calendar text-teal-600" /> Software subscriptions</div>
        <div class="flex flex-wrap gap-2 text-xs">
          <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700">{{ s.active ?? 0 }} active</span>
          <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700">{{ s.expiring_soon ?? 0 }} expiring within {{ s.expiring_soon_days ?? 15 }} days</span>
          <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700">{{ s.payment_due ?? 0 }} payment due</span>
          <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700">{{ s.expired ?? 0 }} expired</span>
          <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700">{{ s.on_hold ?? 0 }} on hold (unpaid)</span>
          <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700">{{ s.suspended ?? 0 }} suspended</span>
          <span v-if="s.not_set" class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600">{{ s.not_set }} not set</span>
        </div>
      </div>
      <DataTable :value="d.subscription_list || []" rowHover class="cursor-pointer" @row-click="(e) => $router.push(`/platform/rehabs/${e.data.id}`)">
        <template #empty><EmptyState icon="pi-calendar" title="No rehabs yet" text="Create the first rehab, then record its subscription." /></template>
        <Column header="Rehab"><template #body="{ data }">
          <div class="flex items-center gap-3"><div class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 grid place-items-center font-semibold text-xs">{{ data.code }}</div>
            <div><div class="font-medium text-slate-800">{{ data.name }}</div><div class="text-xs text-slate-500">{{ data.subscription.plan || 'No plan recorded' }}<span v-if="data.subscription.fee"> · {{ npr(data.subscription.fee) }}</span></div></div></div>
        </template></Column>
        <Column header="Started" headerClass="whitespace-nowrap"><template #body="{ data }"><span class="whitespace-nowrap text-sm">{{ data.subscription.starts_at ? dateTime(data.subscription.starts_at) : '—' }}</span></template></Column>
        <Column header="Payment due" headerClass="whitespace-nowrap"><template #body="{ data }"><span class="whitespace-nowrap text-sm">{{ data.subscription.due_at ? dateTime(data.subscription.due_at) : '—' }}</span></template></Column>
        <Column header="Expires" headerClass="whitespace-nowrap"><template #body="{ data }">
          <span class="whitespace-nowrap text-sm">{{ data.subscription.expires_at ? dateTime(data.subscription.expires_at) : '—' }}</span>
          <div v-if="data.subscription.days_left !== null" class="text-xs" :class="data.subscription.days_left < 0 ? 'text-rose-600' : data.subscription.days_left <= (s.expiring_soon_days ?? 15) ? 'text-amber-600' : 'text-slate-500'">
            {{ data.subscription.days_left < 0 ? `Expired ${-data.subscription.days_left} days ago` : `${data.subscription.days_left} days left` }}</div>
        </template></Column>
        <Column header="Status"><template #body="{ data }"><SubscriptionTag :state="data.subscription.state" /></template></Column>
      </DataTable>
    </div>
  </div>
</template>
<script setup>
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import StatCard from '@/components/StatCard.vue'
import EmptyState from '@/components/EmptyState.vue'
import SubscriptionTag from '@/components/platform/SubscriptionTag.vue'
import http from '@/api/http'
import { dateTime, npr } from '@/utils/format'
const d = ref({})
const s = computed(() => d.value.subscriptions || {})
// Every subscription still running (not expired, suspended or unset), including those that need attention.
const running = computed(() => (s.value.active ?? 0) + (s.value.expiring_soon ?? 0) + (s.value.payment_due ?? 0))
const subHint =computed(() => `${(s.value.expiring_soon ?? 0) + (s.value.payment_due ?? 0)} need attention · ${(s.value.expired ?? 0) + (s.value.on_hold ?? 0)} expired or on hold`)
onMounted(async () => { d.value = (await http.get('/platform/dashboard')).data })
</script>
