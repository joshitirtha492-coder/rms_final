<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Monthly Expense Management</h1>
        <p class="page-sub">Record this month's expenses and review any month's category summary and history.</p>
      </div>
      <form class="flex flex-wrap items-end gap-2" @submit.prevent="load(selMonth)">
        <div class="w-56">
          <label for="expense_month" class="field-label">Report Month</label>
          <Select v-model="selMonth" inputId="expense_month" :options="data?.months || []" optionLabel="label" optionValue="value" placeholder="Select month" :loading="loading" />
        </div>
        <Button type="submit" label="View" icon="pi pi-eye" :loading="loading" />
        <Button type="button" label="Download CSV" icon="pi pi-download" outlined :disabled="!data" @click="download" />
        <PdfExportButton endpoint="/expenses/pdf" title="Cash Expenses" filename="cash-expenses" size="normal" />
      </form>
    </div>

    <div v-if="error" class="card"><EmptyState icon="pi-exclamation-triangle" title="Could not load expenses" :text="error"><Button label="Retry" size="small" @click="load(selMonth)" /></EmptyState></div>

    <template v-else>
      <!-- Totals -->
      <div v-if="loading && !data" class="grid md:grid-cols-3 gap-4"><Skeleton v-for="i in 3" :key="i" height="112px" borderRadius="16px" /></div>
      <div v-else-if="data" class="grid md:grid-cols-3 gap-4">
        <div class="md:col-span-2 relative overflow-hidden rounded-2xl bg-gradient-to-br from-rose-500 to-rose-700 text-white p-6 shadow-soft">
          <div class="absolute -right-10 -top-10 w-40 h-40 rounded-full bg-white/10" aria-hidden="true" />
          <div class="relative">
            <div class="text-sm text-rose-50/90">Total Expenses for {{ data.month_label }}</div>
            <div class="mt-2 text-3xl font-semibold tracking-tight">{{ npr(data.total) }}</div>
            <div class="mt-2 text-xs text-rose-50/80">{{ data.expenses.length }} {{ data.expenses.length === 1 ? 'entry' : 'entries' }} across {{ data.summary.length }} {{ data.summary.length === 1 ? 'category' : 'categories' }}</div>
          </div>
        </div>
        <div class="card p-5 flex items-center gap-4">
          <div :class="['w-11 h-11 rounded-xl grid place-items-center text-white', data.is_open ? 'bg-emerald-600' : 'bg-slate-500']"><i :class="['pi', data.is_open ? 'pi-lock-open' : 'pi-lock']" /></div>
          <div>
            <div class="font-medium text-slate-800">{{ data.is_open ? 'Open month' : 'Closed month' }}</div>
            <div class="text-xs text-slate-500">{{ data.is_open ? 'New expenses are recorded in this month.' : 'This month is closed and read-only.' }}</div>
          </div>
        </div>
      </div>

      <div v-if="data && !data.is_open" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 flex items-center gap-2" role="status">
        <i class="pi pi-lock" /> This month is closed and read-only. Expenses can only be recorded in the current month.
      </div>

      <!-- Forms -->
      <div v-if="data && canManage && data.is_open" class="grid lg:grid-cols-3 gap-6">
        <form class="card card-pad space-y-4 lg:col-span-2" novalidate @submit.prevent="saveExpense">
          <div class="section-title"><i class="pi pi-plus-circle text-teal-600" /> Record Expense</div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Expense Category" :error="expErr.category_id">
              <Select v-model="exp.category_id" inputId="expense_category" :options="data.categories" optionLabel="name" optionValue="id" placeholder="Select category" filter :invalid="!!expErr.category_id" />
            </Field>
            <Field label="Amount (NPR)" :error="expErr.amount">
              <InputNumber v-model="exp.amount" inputId="expense_amount" mode="decimal" :minFractionDigits="0" :maxFractionDigits="2" :min="0" locale="en-IN" prefix="Rs " :invalid="!!expErr.amount" />
            </Field>
          </div>
          <Field label="Description" :error="expErr.description">
            <InputText id="expense_description" v-model="exp.description" maxlength="255" placeholder="What was this expense for?" :invalid="!!expErr.description" />
          </Field>
          <div class="flex items-center justify-between gap-3">
            <span class="text-xs text-slate-400">Recorded with the current date and time.</span>
            <Button type="submit" label="Save expense" icon="pi pi-check" :loading="savingExp" />
          </div>
        </form>
        <form class="card card-pad space-y-4" novalidate @submit.prevent="saveCategory">
          <div class="section-title"><i class="pi pi-tags text-teal-600" /> Custom Expense Category</div>
          <Field label="New Category Name" :error="catErr.name">
            <InputText id="category_name" v-model="cat.name" maxlength="100" placeholder="e.g. Kitchen supplies" :invalid="!!catErr.name" />
          </Field>
          <div class="flex justify-end"><Button type="submit" label="Add category" icon="pi pi-plus" outlined :loading="savingCat" /></div>
        </form>
      </div>

      <!-- Summary -->
      <div v-if="data" class="grid lg:grid-cols-3 gap-6">
        <div class="card overflow-hidden lg:col-span-2">
          <div class="px-6 py-4 border-b border-slate-100 section-title"><i class="pi pi-table text-teal-600" /> Category-wise Monthly Summary</div>
          <DataTable :value="data.summary" :loading="loading">
            <template #empty><EmptyState icon="pi-chart-pie" title="No expenses this month" :text="`Nothing has been recorded for ${data.month_label}.`" /></template>
            <Column header="Expense Category"><template #body="{ data: r, index }"><span class="flex items-center gap-2 text-sm"><span class="w-2.5 h-2.5 rounded-full" :style="{ background: colors[index % colors.length] }" aria-hidden="true" />{{ r.category || 'Uncategorised' }}</span></template></Column>
            <Column header="Entries" class="text-right"><template #body="{ data: r }"><span class="text-sm">{{ r.entries }}</span></template></Column>
            <Column header="Total Amount" class="text-right"><template #body="{ data: r }"><span class="text-sm font-medium whitespace-nowrap">{{ npr(r.total) }}</span></template></Column>
            <ColumnGroup v-if="data.summary.length" type="footer">
              <Row>
                <Column footer="Monthly Total" />
                <Column :footer="String(data.expenses.length)" footerClass="text-right" />
                <Column :footer="npr(data.total)" footerClass="text-right whitespace-nowrap" />
              </Row>
            </ColumnGroup>
          </DataTable>
        </div>
        <div class="card card-pad">
          <div class="section-title mb-4"><i class="pi pi-chart-pie text-teal-600" /> Spending by category</div>
          <div class="h-64 grid place-items-center">
            <Doughnut v-if="data.summary.length" :data="chartData" :options="chartOpts" role="img" :aria-label="`Doughnut chart of expenses by category for ${data.month_label}`" />
            <span v-else class="text-sm text-slate-400">No data for this month</span>
          </div>
        </div>
      </div>

      <!-- History -->
      <div v-if="data" class="card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
          <div class="section-title"><i class="pi pi-history text-teal-600" /> Expense Transaction History</div>
          <span class="text-xs text-slate-400">{{ data.month_label }}</span>
        </div>
        <DataTable :value="data.expenses" :loading="loading" rowHover paginator :rows="20" :alwaysShowPaginator="false">
          <template #empty><EmptyState icon="pi-receipt" title="No expense transactions" :text="data.is_open && canManage ? 'Record the first expense of the month above.' : `No expenses were recorded in ${data.month_label}.`" /></template>
          <Column header="Date & Time"><template #body="{ data: r }"><span class="text-sm whitespace-nowrap">{{ dateTime(r.expense_at) }}</span></template></Column>
          <Column header="Category"><template #body="{ data: r }"><Tag :value="r.category || 'Uncategorised'" severity="secondary" /></template></Column>
          <Column header="Description"><template #body="{ data: r }"><span class="text-sm text-slate-700">{{ r.description }}</span></template></Column>
          <Column header="Amount" class="text-right"><template #body="{ data: r }"><span class="text-sm font-medium whitespace-nowrap">{{ npr(r.amount) }}</span></template></Column>
          <Column header="Recorded By"><template #body="{ data: r }"><span class="text-sm">{{ r.recorded_by || '—' }}</span></template></Column>
        </DataTable>
      </div>
    </template>
  </div>
</template>
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import PdfExportButton from '@/components/PdfExportButton.vue'
import Button from 'primevue/button'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import ColumnGroup from 'primevue/columngroup'
import Row from 'primevue/row'
import Tag from 'primevue/tag'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Select from 'primevue/select'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import { Doughnut } from 'vue-chartjs'
import { Chart, ArcElement, Tooltip, Legend } from 'chart.js'
import Field from '@/components/Field.vue'
import EmptyState from '@/components/EmptyState.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { npr, dateTime } from '@/utils/format'
Chart.register(ArcElement, Tooltip, Legend)

const auth = useAuth(); const toast = useToast()
const canManage = computed(() => auth.can('expenses.manage'))
const data = ref(null); const loading = ref(false); const error = ref(''); const selMonth = ref(null)

function newKey() {
  if (window.crypto?.randomUUID) return window.crypto.randomUUID()
  const b = new Uint8Array(16)
  if (window.crypto?.getRandomValues) window.crypto.getRandomValues(b)
  else for (let i = 0; i < 16; i++) b[i] = Math.floor(Math.random() * 256)
  return Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('')
}
const errs = (e) => Object.fromEntries(Object.entries(e.errors || {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]))

async function load(month) {
  loading.value = true; error.value = ''
  try {
    const r = await http.get('/expenses', { params: { month: month || undefined } })
    data.value = r.data; selMonth.value = r.data.month
  } catch (e) {
    error.value = e.errors?.month?.[0] || e.message || 'Request failed.'
  } finally { loading.value = false }
}
function download() {
  const m = data.value?.month || selMonth.value
  window.open(`/api/expenses/export?month=${encodeURIComponent(m)}`, '_blank', 'noopener')
}

// ---------- record expense ----------
const exp = reactive({ category_id: null, description: '', amount: null, key: newKey() })
const expErr = ref({}); const savingExp = ref(false)
async function saveExpense() {
  const local = {}
  if (!exp.category_id) local.category_id = 'Select an expense category.'
  if (!exp.description?.trim()) local.description = 'Enter a description.'
  if (!exp.amount || exp.amount <= 0) local.amount = 'Enter a positive amount with up to two decimal places.'
  expErr.value = local
  if (Object.keys(local).length) return
  savingExp.value = true
  try {
    const r = await http.post('/expenses', { category_id: exp.category_id, description: exp.description.trim(), amount: Number(exp.amount).toFixed(2) }, { headers: { 'Idempotency-Key': exp.key } })
    toast.add({ severity: 'success', summary: r.message || 'Expense saved.', life: 3000 })
    Object.assign(exp, { category_id: null, description: '', amount: null, key: newKey() })
    await load(data.value?.month)
  } catch (e) {
    expErr.value = errs(e)
    if (!Object.keys(expErr.value).length) toast.add({ severity: 'error', summary: 'Could not save expense', detail: e.message, life: 5000 })
  } finally { savingExp.value = false }
}

// ---------- custom category ----------
const cat = reactive({ name: '' }); const catErr = ref({}); const savingCat = ref(false)
async function saveCategory() {
  catErr.value = {}
  const name = cat.name.trim()
  if (name.length < 2) { catErr.value = { name: 'Enter a category name of at least 2 characters.' }; return }
  savingCat.value = true
  try {
    const r = await http.post('/expenses/categories', { name })
    toast.add({ severity: 'success', summary: r.message || 'Category added.', life: 3000 })
    cat.name = ''
    await load(data.value?.month)
    if (r.data?.id) exp.category_id = r.data.id
  } catch (e) {
    catErr.value = errs(e)
    if (!Object.keys(catErr.value).length) toast.add({ severity: 'error', summary: 'Could not add category', detail: e.message, life: 5000 })
  } finally { savingCat.value = false }
}

// ---------- chart ----------
const colors = ['#14b8a6', '#6366f1', '#f59e0b', '#f43f5e', '#0ea5e9', '#8b5cf6', '#10b981', '#ec4899', '#64748b', '#84cc16']
const chartData = computed(() => {
  const s = data.value?.summary || []
  return { labels: s.map((r) => r.category || 'Uncategorised'), datasets: [{ data: s.map((r) => r.total), backgroundColor: s.map((_, i) => colors[i % colors.length]), borderWidth: 0 }] }
})
const chartOpts = {
  responsive: true, maintainAspectRatio: false, cutout: '62%',
  plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } }, tooltip: { callbacks: { label: (ctx) => `${ctx.label}: ${npr(ctx.raw)}` } } },
}

onMounted(() => load())
</script>
