<template>
  <div class="space-y-6">
    <!-- Welcome banner -->
    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-teal-600 via-teal-700 to-slate-800 text-white shadow-soft">
      <div class="absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10" aria-hidden="true" />
      <div class="absolute right-24 -bottom-24 w-56 h-56 rounded-full bg-white/5" aria-hidden="true" />
      <div class="relative p-6 md:p-8 flex flex-wrap items-center justify-between gap-4">
        <div>
          <div class="text-xs uppercase tracking-wider text-teal-100/80 font-medium">{{ todayLabel }}</div>
          <h1 class="mt-1 text-2xl md:text-3xl font-semibold tracking-tight">Welcome back, {{ auth.user?.name || 'there' }}!</h1>
          <p class="mt-1 text-sm text-teal-50/90">Here is what is happening at {{ orgName }} today.</p>
        </div>
        <router-link v-if="auth.can('patients.manage')" to="/patients/new">
          <Button label="Register patient" icon="pi pi-user-plus" severity="contrast" class="!bg-white !text-teal-800 !border-white hover:!bg-teal-50" />
        </router-link>
      </div>
    </section>

    <div v-if="error" class="card card-pad flex items-center gap-3 text-rose-700">
      <i class="pi pi-exclamation-triangle" /><span class="text-sm">{{ error }}</span>
      <Button label="Retry" size="small" text class="ml-auto" @click="load" />
    </div>

    <!-- Stat cards -->
    <div v-if="loading" class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4"><Skeleton v-for="i in 7" :key="i" height="112px" borderRadius="16px" /></div>
    <div v-else-if="!error" class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <template v-if="can.patients">
        <StatCard label="Total Patients Treated" :value="num(c.total_patients)" icon="pi-users" tone="teal" hint="All registered patients" />
        <button type="button" class="text-left rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 transition hover:-translate-y-0.5" aria-haspopup="dialog" @click="activeDialog = true">
          <StatCard label="Active Patients" :value="num(c.active_patients)" icon="pi-heart" tone="emerald" hint="Click for breakdown" />
        </button>
        <StatCard label="Total Staff" :value="num(c.total_staff)" icon="pi-id-card" tone="blue" hint="Active staff accounts" />
        <button type="button" class="text-left rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 transition hover:-translate-y-0.5" aria-haspopup="dialog" @click="dischargeDialog = true">
          <StatCard label="Discharged Patients" :value="num(c.discharged_patients)" icon="pi-sign-out" tone="violet" hint="Click for statistics" />
        </button>
      </template>
      <StatCard label="Total Fee Collection" :value="money(c.total_fee_collection)" icon="pi-wallet" tone="emerald" :hint="c.total_fee_collection === null ? 'Requires accounts access' : 'All payments received'" />
      <StatCard label="Monthly Total Income" :value="money(c.monthly_income)" icon="pi-chart-line" tone="amber" :hint="c.monthly_income === null ? 'Requires accounts access' : d.month_label" />
      <StatCard label="Cash Expenses" :value="money(c.cash_expenses)" icon="pi-money-bill" tone="rose" :hint="c.cash_expenses === null ? 'Requires expenses access' : 'Paid in cash'" />
      <StatCard label="Credit Expenses (उधारो)" :value="money(c.credit_expenses)" icon="pi-shopping-bag" tone="amber" :hint="c.credit_expenses === null ? 'Requires expenses access' : 'Payable to shops'" />
      <StatCard label="Total Expenses" :value="money(c.total_expenses)" icon="pi-shopping-cart" tone="rose" :hint="c.total_expenses === null ? 'Requires expenses access' : 'Cash + Credit'" />
      <StatCard v-if="c.net_balance !== null && c.net_balance !== undefined" label="Net Balance" :value="money(c.net_balance)" icon="pi-wallet" :tone="c.net_balance >= 0 ? 'emerald' : 'rose'" hint="Income - Cash - Credit" />
    </div>

    <template v-if="!loading && !error">
      <!-- Patient analytics -->
      <div v-if="can.patients" class="grid xl:grid-cols-3 gap-6">
        <div class="card card-pad xl:col-span-2">
          <div class="flex items-center justify-between mb-4">
            <div class="section-title"><i class="pi pi-chart-bar text-teal-600" /> Patient Admission Analytics</div>
            <span class="text-xs text-slate-400">Last 6 months</span>
          </div>
          <div class="h-64">
            <Bar v-if="admissionTotal" :data="admissionsChart" :options="stackedOpts" aria-label="Bar chart of new and returning admissions over the last six months" role="img" />
            <EmptyState v-else icon="pi-chart-bar" title="No admissions yet" text="Admissions from the last six months will appear here." />
          </div>
        </div>
        <div class="card card-pad flex flex-col">
          <div class="section-title mb-4"><i class="pi pi-users text-teal-600" /> Patient Type Overview</div>
          <div class="space-y-5 flex-1">
            <div v-for="t in typeRows" :key="t.key">
              <div class="flex items-center justify-between text-sm mb-1.5">
                <span class="flex items-center gap-2 text-slate-700"><span :class="['w-2.5 h-2.5 rounded-full', t.dot]" />{{ t.label }}</span>
                <span class="text-slate-500"><span class="font-semibold text-slate-800">{{ t.value }}</span> · {{ t.pct }}%</span>
              </div>
              <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden" role="progressbar" :aria-label="`${t.label} share of active patients`" :aria-valuenow="t.pct" aria-valuemin="0" aria-valuemax="100">
                <div :class="['h-full rounded-full transition-all duration-700', t.bar]" :style="{ width: t.pct + '%' }" />
              </div>
            </div>
            <p class="text-xs text-slate-400">Share of {{ num(c.active_patients) }} active patients.</p>
          </div>
          <router-link to="/patients?view=active" class="mt-4 text-sm text-teal-700 hover:underline inline-flex items-center gap-1">View active patients <i class="pi pi-arrow-right text-xs" /></router-link>
        </div>
      </div>

      <!-- Finance -->
      <div v-if="can.accounts || can.expenses" class="grid xl:grid-cols-3 gap-6">
        <div class="card card-pad xl:col-span-2">
          <div class="flex items-center justify-between mb-4">
            <div class="section-title"><i class="pi pi-chart-bar text-teal-600" /> Fee Collection vs Expenses</div>
            <span class="text-xs text-slate-400">Last 6 months</span>
          </div>
          <div class="h-64">
            <Bar :data="financeChart" :options="financeOpts" aria-label="Bar chart of fee collection and expenses over the last six months" role="img" />
          </div>
        </div>
        <div class="card card-pad">
          <div class="section-title mb-1"><i class="pi pi-calendar text-teal-600" /> Monthly Summary</div>
          <div class="text-xs text-slate-400 mb-5">{{ d.month_label }}</div>
          <dl class="space-y-3">
            <div class="flex items-center justify-between rounded-xl bg-emerald-50/70 px-4 py-3">
              <dt class="text-sm text-slate-600 flex items-center gap-2"><i class="pi pi-arrow-down-left text-emerald-600" /> Income</dt>
              <dd class="font-semibold" :class="m.income === null ? 'text-slate-400' : 'text-emerald-700'">{{ money(m.income) }}</dd>
            </div>
            <div class="flex items-center justify-between rounded-xl bg-rose-50/70 px-4 py-3">
              <dt class="text-sm text-slate-600 flex items-center gap-2"><i class="pi pi-arrow-up-right text-rose-600" /> Expenses</dt>
              <dd class="font-semibold" :class="m.expenses === null ? 'text-slate-400' : 'text-rose-700'">{{ money(m.expenses) }}</dd>
            </div>
            <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3">
              <dt class="text-sm font-medium text-slate-700">Net (income − expenses)</dt>
              <dd class="text-lg font-semibold" :class="netClass">{{ money(m.net) }}</dd>
            </div>
          </dl>
        </div>
      </div>

      <div class="grid xl:grid-cols-3 gap-6">
        <!-- Recent registrations -->
        <div v-if="can.patients" class="card xl:col-span-2 overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div class="section-title"><i class="pi pi-user-plus text-teal-600" /> Recent Patient Registrations</div>
            <router-link to="/patients" class="text-sm text-teal-700 hover:underline">View all</router-link>
          </div>
          <DataTable :value="d.recent_patients || []" rowHover>
            <template #empty><EmptyState icon="pi-users" title="No patients yet" text="Newly registered patients will appear here." /></template>
            <Column header="Patient"><template #body="{ data }">
              <router-link :to="`/patients/${data.id}`" class="flex items-center gap-3 group">
                <Avatar :photo="data.photo_url" :name="data.full_name" />
                <div><div class="font-medium text-slate-800 group-hover:text-teal-700">{{ data.full_name }}</div><div class="text-xs text-slate-500">{{ data.patient_code }}</div></div>
              </router-link>
            </template></Column>
            <Column header="Program"><template #body="{ data }"><span class="text-sm">{{ label(data.program) }}</span><div v-if="data.category" class="text-xs text-slate-500">{{ label(data.category) }}</div></template></Column>
            <Column header="Status"><template #body="{ data }"><Tag :value="label(data.status)" :severity="data.status === 'in_treatment' ? 'success' : 'secondary'" /></template></Column>
            <Column header="Admission"><template #body="{ data }"><span class="text-sm whitespace-nowrap">{{ date(data.admission_date) }}</span></template></Column>
            <Column header="Assigned staff"><template #body="{ data }"><span class="text-sm">{{ data.assigned_staff || '—' }}</span></template></Column>
          </DataTable>
        </div>

        <!-- Recent activity -->
        <div :class="['card', can.patients ? '' : 'xl:col-span-3']">
          <div class="px-6 py-4 border-b border-slate-100 section-title"><i class="pi pi-bolt text-teal-600" /> Recent Activity</div>
          <ul v-if="d.recent_activity?.length" class="divide-y divide-slate-100">
            <li v-for="(a, i) in d.recent_activity" :key="i">
              <component :is="a.link ? RouterLink : 'div'" :to="a.link || undefined" class="flex items-start gap-3 px-6 py-3.5 hover:bg-slate-50 transition">
                <div :class="['w-9 h-9 shrink-0 rounded-xl grid place-items-center', kinds[a.kind]?.cls || 'bg-slate-100 text-slate-500']"><i :class="['pi', kinds[a.kind]?.icon || 'pi-circle']" aria-hidden="true" /></div>
                <div class="min-w-0 flex-1">
                  <div class="text-sm font-medium text-slate-800 truncate" :title="a.title">{{ a.title }}</div>
                  <div class="text-xs text-slate-500 flex flex-wrap gap-x-2">
                    <span v-if="typeof a.detail === 'number'" class="font-medium text-slate-700">{{ npr(a.detail) }}</span>
                    <span v-else-if="a.detail">{{ a.detail }}</span>
                    <time :datetime="a.at" :title="dateTime(a.at)">{{ ago(a.at) }}</time>
                  </div>
                </div>
              </component>
            </li>
          </ul>
          <EmptyState v-else icon="pi-bolt" title="No recent activity" text="Registrations, discharges, payments and expenses will show here." />
        </div>
      </div>
    </template>

    <!-- Active patients breakdown -->
    <Dialog v-model:visible="activeDialog" modal header="Active Patients" :style="{ width: '26rem' }" :breakpoints="{ '640px': '92vw' }">
      <div class="text-center mb-5">
        <div class="text-4xl font-semibold text-slate-900">{{ num(c.active_patients) }}</div>
        <div class="text-sm text-slate-500">patients currently in treatment</div>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div v-for="t in typeRows" :key="t.key" class="rounded-xl border border-slate-200 p-3 text-center">
          <div :class="['text-2xl font-semibold', t.text]">{{ t.value }}</div>
          <div class="text-xs text-slate-500 mt-1">{{ t.label }}</div>
        </div>
      </div>
      <template #footer>
        <Button label="Close" text severity="secondary" @click="activeDialog = false" />
        <Button label="View active patients" icon="pi pi-arrow-right" iconPos="right" @click="go('/patients?view=active')" />
      </template>
    </Dialog>

    <!-- Discharge statistics -->
    <Dialog v-model:visible="dischargeDialog" modal header="Discharge Statistics" :style="{ width: '26rem' }" :breakpoints="{ '640px': '92vw' }">
      <div class="grid grid-cols-2 gap-3">
        <div class="rounded-xl bg-violet-50 p-4 text-center">
          <div class="text-3xl font-semibold text-violet-700">{{ num(c.discharged_patients) }}</div>
          <div class="text-xs text-slate-600 mt-1">Total discharged</div>
        </div>
        <div class="rounded-xl bg-amber-50 p-4 text-center">
          <div class="text-3xl font-semibold text-amber-700">{{ num(c.early_discharges) }}</div>
          <div class="text-xs text-slate-600 mt-1">Discharged before completing the programme</div>
        </div>
      </div>
      <template #footer>
        <Button label="Close" text severity="secondary" @click="dischargeDialog = false" />
        <Button label="View discharged patients" icon="pi pi-arrow-right" iconPos="right" @click="go('/patients?view=discharged')" />
      </template>
    </Dialog>
  </div>
</template>
<script setup>
import { computed, defineComponent, h, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import Skeleton from 'primevue/skeleton'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import { Bar } from 'vue-chartjs'
import { Chart, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js'
import StatCard from '@/components/StatCard.vue'
import EmptyState from '@/components/EmptyState.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { npr, label, date, dateTime, initials } from '@/utils/format'
Chart.register(BarElement, CategoryScale, LinearScale, Tooltip, Legend)

// Small photo-or-initials avatar (falls back to initials if the photo fails to load).
const Avatar = defineComponent({
  props: { photo: String, name: String },
  setup(props) {
    const failed = ref(false)
    return () => (props.photo && !failed.value
      ? h('img', { src: props.photo, alt: '', class: 'w-9 h-9 rounded-full object-cover bg-slate-100', onError: () => { failed.value = true } })
      : h('div', { class: 'w-9 h-9 rounded-full bg-teal-50 text-teal-700 grid place-items-center text-xs font-semibold', 'aria-hidden': 'true' }, initials(props.name)))
  },
})

const auth = useAuth(); const router = useRouter()
const d = ref({}); const loading = ref(true); const error = ref('')
const activeDialog = ref(false); const dischargeDialog = ref(false)
const c = computed(() => d.value.cards || {})
const m = computed(() => d.value.monthly || { income: null, expenses: null, net: null })
const can = computed(() => d.value.can || {})
const orgName = computed(() => auth.rehab?.branding?.name || auth.rehab?.name || 'your centre')
const todayLabel = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

const num = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('en-IN'))
const money = (v) => (v === null || v === undefined ? 'Restricted' : npr(v))
const netClass = computed(() => (m.value.net === null ? 'text-slate-400' : m.value.net < 0 ? 'text-rose-600' : 'text-emerald-600'))

const typeRows = computed(() => {
  const t = d.value.patient_types || c.value.active_by_category || {}
  const total = (t.in_house || 0) + (t.out_house || 0) + (t.volunteer_staff || 0)
  const pct = (v) => (total ? Math.round(((v || 0) / total) * 100) : 0)
  return [
    { key: 'in_house', label: 'In-house', value: t.in_house || 0, pct: pct(t.in_house), dot: 'bg-teal-500', bar: 'bg-teal-500', text: 'text-teal-700' },
    { key: 'out_house', label: 'Out-house', value: t.out_house || 0, pct: pct(t.out_house), dot: 'bg-indigo-500', bar: 'bg-indigo-500', text: 'text-indigo-700' },
    { key: 'volunteer_staff', label: 'Volunteer', value: t.volunteer_staff || 0, pct: pct(t.volunteer_staff), dot: 'bg-amber-500', bar: 'bg-amber-500', text: 'text-amber-700' },
  ]
})

const kinds = {
  patient: { icon: 'pi-user-plus', cls: 'bg-teal-50 text-teal-600' },
  discharge: { icon: 'pi-sign-out', cls: 'bg-violet-50 text-violet-600' },
  payment: { icon: 'pi-wallet', cls: 'bg-emerald-50 text-emerald-600' },
  expense: { icon: 'pi-shopping-cart', cls: 'bg-rose-50 text-rose-600' },
}

function ago(v) {
  if (!v) return ''
  const s = Math.round((Date.now() - new Date(v).getTime()) / 1000)
  if (s < 0 || s > 7 * 86400) return dateTime(v)
  if (s < 60) return 'just now'
  if (s < 3600) return `${Math.floor(s / 60)} min ago`
  if (s < 86400) return `${Math.floor(s / 3600)} h ago`
  const days = Math.floor(s / 86400)
  return days === 1 ? 'yesterday' : `${days} days ago`
}

const baseScales = { y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { precision: 0 } }, x: { grid: { display: false } } }
const legend = { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } }
const stackedOpts = {
  responsive: true, maintainAspectRatio: false,
  plugins: { legend, tooltip: { callbacks: { title: (items) => d.value.admissions_chart?.[items[0].dataIndex]?.month } } },
  scales: { y: { ...baseScales.y, stacked: true }, x: { ...baseScales.x, stacked: true } },
}
const financeOpts = {
  responsive: true, maintainAspectRatio: false,
  plugins: { legend, tooltip: { callbacks: { title: (items) => d.value.finance_chart?.[items[0].dataIndex]?.month, label: (ctx) => `${ctx.dataset.label}: ${npr(ctx.raw)}` } } },
  scales: { y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { callback: (v) => npr(v, false).replace(/\.00$/, '') } }, x: baseScales.x },
}
const admissionTotal = computed(() => (d.value.admissions_chart || []).reduce((a, r) => a + r.new + r.returning, 0))
const admissionsChart = computed(() => {
  const rows = d.value.admissions_chart || []
  return { labels: rows.map((r) => r.label), datasets: [
    { label: 'New', data: rows.map((r) => r.new), backgroundColor: '#14b8a6', borderRadius: 6, maxBarThickness: 40 },
    { label: 'Returning', data: rows.map((r) => r.returning), backgroundColor: '#6366f1', borderRadius: 6, maxBarThickness: 40 },
  ] }
})
const financeChart = computed(() => {
  const rows = d.value.finance_chart || []
  const sets = []
  if (can.value.accounts) sets.push({ label: 'Fee collection', data: rows.map((r) => r.fees ?? 0), backgroundColor: '#10b981', borderRadius: 6, maxBarThickness: 28 })
  if (can.value.expenses) sets.push({ label: 'Expenses', data: rows.map((r) => r.expenses ?? 0), backgroundColor: '#f43f5e', borderRadius: 6, maxBarThickness: 28 })
  return { labels: rows.map((r) => r.label), datasets: sets }
})

function go(to) { activeDialog.value = false; dischargeDialog.value = false; router.push(to) }

async function load() {
  loading.value = true; error.value = ''
  try { d.value = (await http.get('/dashboard')).data || {} } catch (e) { error.value = e.message || 'Could not load the dashboard.' } finally { loading.value = false }
}
onMounted(load)
</script>
