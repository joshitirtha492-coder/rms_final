<template>
  <div class="space-y-6">
    <div class="no-print flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Credit Expenses (उधारो खर्च)</h1>
        <p class="page-sub">Track items purchased on credit from shops/suppliers — automatically synced with Dashboard.</p>
      </div>
      <div class="chip bg-rose-50 text-rose-700 text-sm px-4 py-2 font-semibold">
        Total Credit Payable: {{ npr(totalCredit) }}
      </div>
    </div>

    <form class="no-print card card-pad space-y-4" novalidate @submit.prevent="save">
      <div class="section-title"><i class="pi pi-shopping-bag text-teal-600" /> Record Credit Purchase</div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <Field label="Shop / Supplier Name (कुन पसल) *" :error="errors.shop_name">
          <InputText v-model="form.shop_name" maxlength="200" placeholder="e.g. Kalika Kirana Store" />
        </Field>
        <Field label="Item / Description (के ल्याएको) *" :error="errors.description">
          <InputText v-model="form.description" maxlength="255" placeholder="e.g. Rice, oil, vegetables" />
        </Field>
        <Field label="Amount (NPR) *" :error="errors.amount">
          <InputNumber v-model="form.amount" mode="decimal" :minFractionDigits="0" :maxFractionDigits="2" :min="0" locale="en-IN" prefix="Rs " />
        </Field>
      </div>
      <div class="flex justify-end">
        <Button type="submit" label="Save Credit Expense" icon="pi pi-check" :loading="saving" />
      </div>
    </form>

    <div class="card overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
        <div>
          <div class="section-title"><i class="pi pi-list text-teal-600" /> Credit Expense Logbook (BS · AD)</div>
          <p v-if="printMonthLabel" class="text-xs text-slate-600 mt-0.5">Month: <strong>{{ printMonthLabel }}</strong></p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-2">
          <Select v-model="selectedBsMonth" :options="monthFilterOptions" optionLabel="label" optionValue="value" placeholder="All Months (BS)" showClear class="w-48" />
          <PdfExportButton endpoint="/credit-expenses/pdf" title="Credit Expenses" filename="credit-expenses" />
        </div>
      </div>
      <DataTable :value="filteredRows" :loading="loading" rowHover paginator :rows="30" :alwaysShowPaginator="false" class="text-xs">
        <template #empty><EmptyState icon="pi-shopping-bag" title="No credit expenses recorded" text="Add your first credit purchase above." /></template>
        <Column header="Date & Time (BS · AD)"><template #body="{ data }"><span class="whitespace-nowrap">{{ dateTime(data.expense_at) }}</span></template></Column>
        <Column header="Shop / Supplier"><template #body="{ data }"><span class="font-semibold text-slate-800">{{ data.shop_name || '—' }}</span></template></Column>
        <Column header="Item / Description"><template #body="{ data }">{{ data.description }}</template></Column>
        <Column header="Amount" class="text-right"><template #body="{ data }"><span class="font-semibold text-rose-700 whitespace-nowrap">{{ npr(data.amount) }}</span></template></Column>
        <Column header="By"><template #body="{ data }">{{ data.creator?.name || '—' }}</template></Column>
      </DataTable>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useToast } from 'primevue/usetoast'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import PdfExportButton from '@/components/PdfExportButton.vue'
import http from '@/api/http'
import { adToBs, dateTime, npr } from '@/utils/format'

const toast = useToast()
const rows = ref([])
const totalCredit = ref(0)
const loading = ref(false)
const saving = ref(false)
const errors = ref({})
const selectedBsMonth = ref(null)

const form = reactive({ shop_name: '', description: '', amount: null })

const monthFilterOptions = [
  { value: '01', label: 'बैशाख (Baishakh)' },
  { value: '02', label: 'जेठ (Jestha)' },
  { value: '03', label: 'असार (Asar)' },
  { value: '04', label: 'साउन (Shrawan)' },
  { value: '05', label: 'भदौ (Bhadra)' },
  { value: '06', label: 'असोज (Ashwin)' },
  { value: '07', label: 'कात्तिक (Kartik)' },
  { value: '08', label: 'मंसिर (Mangsir)' },
  { value: '09', label: 'पुस (Poush)' },
  { value: '10', label: 'माघ (Magh)' },
  { value: '11', label: 'फागुन (Falgun)' },
  { value: '12', label: 'चैत (Chaitra)' },
]
const printMonthLabel = computed(() => monthFilterOptions.find((m) => m.value === selectedBsMonth.value)?.label || '')
const filteredRows = computed(() => {
  if (!selectedBsMonth.value) return rows.value
  return rows.value.filter((r) => {
    const b = adToBs(String(r.expense_at || '').slice(0, 10))
    return b && b.split('-')[1] === selectedBsMonth.value
  })
})

async function load() {
  loading.value = true
  try {
    const r = await http.get('/credit-expenses')
    rows.value = r.data?.rows || []
    totalCredit.value = r.data?.total_credit || 0
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not load credit expenses', detail: e.message, life: 4000 })
  } finally {
    loading.value = false
  }
}

async function save() {
  errors.value = {}
  if (!form.shop_name.trim()) { errors.value.shop_name = 'Enter shop/supplier name.'; return }
  if (!form.description.trim()) { errors.value.description = 'Enter item description.'; return }
  if (!form.amount || form.amount <= 0) { errors.value.amount = 'Enter a positive amount.'; return }
  saving.value = true
  try {
    await http.post('/credit-expenses', {
      shop_name: form.shop_name.trim(),
      description: form.description.trim(),
      amount: form.amount,
    })
    toast.add({ severity: 'success', summary: 'Credit expense saved!', life: 3000 })
    form.shop_name = ''; form.description = ''; form.amount = null
    await load()
  } catch (e) {
    errors.value = e.errors || {}
    toast.add({ severity: 'error', summary: 'Could not save', detail: e.message, life: 4000 })
  } finally {
    saving.value = false
  }
}

function printPdf() {
  window.print()
}

onMounted(load)
</script>
