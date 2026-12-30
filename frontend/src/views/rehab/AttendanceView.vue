<template>
  <div class="space-y-6">
    <div class="no-print flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Attendance Report (एटेन्डेन्स रिपोर्ट)</h1>
        <p class="page-sub">Daily headcount for staff, residents, volunteers, visits &amp; total family — synced in BS · AD.</p>
      </div>
    </div>

    <form class="no-print card card-pad space-y-5" novalidate @submit.prevent="save">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="section-title"><i class="pi pi-calendar-plus text-teal-600" /> Daily Attendance Entry</div>
        <div class="w-full sm:w-64">
          <Field label="Report Date (BS) *" :error="errors.report_date">
            <BsDateInput v-model="form.report_date" aria-label="Report date" />
          </Field>
        </div>
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <Field label="Staff Members (स्टाफ मेम्बर)">
          <InputNumber v-model="form.staff_count" :min="0" :max="9999" inputId="att_staff" />
        </Field>
        <Field label="In-House Residents (इनहाउस)">
          <InputNumber v-model="form.in_house_count" :min="0" :max="9999" inputId="att_inhouse" />
        </Field>
        <Field label="Out-House Residents (आउटहाउस)">
          <InputNumber v-model="form.out_house_count" :min="0" :max="9999" inputId="att_outhouse" />
        </Field>
        <Field label="Day Care / Volunteer Staff (डे केयर / भोलिन्टियर)">
          <InputNumber v-model="form.day_care_volunteer_count" :min="0" :max="9999" inputId="att_daycare" />
        </Field>
        <Field label="Family Visits / Outgoing Visits (भिजिट)">
          <InputNumber v-model="form.family_visit_count" :min="0" :max="9999" inputId="att_visit" />
        </Field>
        <Field label="Total Family (टोटल फ्यामिली)">
          <InputNumber v-model="form.total_family_count" :min="0" :max="9999" inputId="att_family" />
        </Field>
      </div>

      <!-- Customizable Extra Sections -->
      <div class="space-y-2 border-t border-slate-100 pt-4">
        <div class="flex items-center justify-between gap-2">
          <span class="text-sm font-semibold text-slate-700">Custom Sections (थप कस्टमाइजेबल सेक्सन)</span>
          <Button type="button" label="Add custom row" icon="pi pi-plus" size="small" outlined @click="addCustom" />
        </div>
        <div v-for="(item, idx) in form.custom_items" :key="idx" class="grid grid-cols-[1fr_140px_auto] gap-2 items-center">
          <InputText v-model="item.label" placeholder="Section name (e.g. Counselling, Guest)" maxlength="100" />
          <InputNumber v-model="item.count" :min="0" :max="9999" placeholder="0" />
          <Button type="button" icon="pi pi-trash" severity="danger" text @click="form.custom_items.splice(idx, 1)" aria-label="Remove row" />
        </div>
      </div>

      <Field label="Checked By (चेक गर्नेको नाम)">
        <InputText v-model="form.notes" maxlength="500" placeholder="Enter name of person who checked attendance" />
      </Field>

      <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
        <div class="text-sm text-slate-600">
          Grand Total: <strong class="text-lg text-teal-700">{{ grandTotal }}</strong>
        </div>
        <div class="flex gap-2">
          <Button v-if="editingId" type="button" label="Cancel Edit" severity="secondary" text @click="cancelEdit" />
          <Button type="submit" :label="editingId ? 'Update Attendance' : 'Confirm Attendance'" :icon="editingId ? 'pi pi-save' : 'pi pi-check-circle'" :loading="saving" />
        </div>
      </div>
    </form>

    <!-- Daily Logbook -->
    <div class="card overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
        <div>
          <div class="section-title"><i class="pi pi-list text-teal-600" /> Attendance Logbook (BS · AD)</div>
          <p v-if="printMonthLabel" class="text-xs text-slate-600 mt-0.5">Month: <strong>{{ printMonthLabel }}</strong></p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-2">
          <Select v-model="selectedBsMonth" :options="monthFilterOptions" optionLabel="label" optionValue="value" placeholder="All Months (BS)" showClear class="w-48" aria-label="Filter by BS month" />
          <span class="text-xs text-slate-400">{{ filteredRows.length }} entr{{ filteredRows.length === 1 ? 'y' : 'ies' }}</span>
          <PdfExportButton endpoint="/attendance/pdf" title="Attendance Report" filename="attendance-report" />
        </div>
      </div>
      <DataTable :value="filteredRows" :loading="loading" rowHover paginator :rows="35" :alwaysShowPaginator="false" class="attendance-print-table text-xs">
        <template #empty><EmptyState icon="pi-calendar" title="No attendance reports yet" text="Confirm today's headcount above to create your first logbook entry." /></template>
        <Column header="Date">
          <template #body="{ data }">
            <div class="leading-tight whitespace-nowrap">
              <div class="font-semibold text-slate-800">{{ adToBs(data.report_date) }} BS</div>
              <div class="text-[11px] text-slate-500">{{ String(data.report_date).slice(0, 10) }} AD</div>
            </div>
          </template>
        </Column>
        <Column header="Staff" field="staff_count" class="text-right" />
        <Column header="In-House" field="in_house_count" class="text-right" />
        <Column header="Out-House" field="out_house_count" class="text-right" />
        <Column header="Day Care / Vol." field="day_care_volunteer_count" class="text-right" />
        <Column header="Visit" field="family_visit_count" class="text-right" />
        <Column header="Total Family" field="total_family_count" class="text-right" />
        <Column header="Custom">
          <template #body="{ data }">
            <span v-if="data.custom_items?.length" class="text-[11px] text-slate-600">{{ data.custom_items.map((c) => `${c.label}: ${c.count}`).join(', ') }}</span>
            <span v-else class="text-slate-400">—</span>
          </template>
        </Column>
        <Column header="Grand Total" class="text-right"><template #body="{ data }"><span class="font-bold text-teal-700">{{ data.grand_total }}</span></template></Column>
        <Column header="Checked By"><template #body="{ data }"><span class="text-xs text-slate-700 font-medium">{{ data.notes || '—' }}</span></template></Column>
        <Column v-if="canEditAttendance" header="Action" class="text-right no-print">
          <template #body="{ data }">
            <Button label="Edit" icon="pi pi-pencil" size="small" text @click="startEdit(data)" />
          </template>
        </Column>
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
import BsDateInput from '@/components/BsDateInput.vue'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import PdfExportButton from '@/components/PdfExportButton.vue'
import { useAuth } from '@/stores/auth'
import http from '@/api/http'
import { adToBs, date, today } from '@/utils/format'

const auth = useAuth()
const canEditAttendance = computed(() => !!(auth.user?.is_platform_admin || auth.can('roles.manage') || auth.can('staff.manage')))

const toast = useToast()
const rows = ref([])
const loading = ref(false)
const saving = ref(false)
const errors = ref({})
const editingId = ref(null)
const selectedBsMonth = ref(null)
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
  return rows.value.filter((row) => {
    const b = adToBs(String(row.report_date).slice(0, 10))
    return b && b.split('-')[1] === selectedBsMonth.value
  })
})

function startEdit(row) {
  editingId.value = row.id
  errors.value = {}
  Object.assign(form, {
    report_date: String(row.report_date).slice(0, 10),
    staff_count: row.staff_count || 0,
    in_house_count: row.in_house_count || 0,
    out_house_count: row.out_house_count || 0,
    day_care_volunteer_count: row.day_care_volunteer_count || 0,
    family_visit_count: row.family_visit_count || 0,
    total_family_count: row.total_family_count || 0,
    custom_items: Array.isArray(row.custom_items) ? row.custom_items.map((c) => ({ ...c })) : [],
    notes: row.notes || '',
  })
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function cancelEdit() {
  editingId.value = null
  errors.value = {}
  Object.assign(form, {
    report_date: today(),
    staff_count: 0,
    in_house_count: 0,
    out_house_count: 0,
    day_care_volunteer_count: 0,
    family_visit_count: 0,
    total_family_count: 0,
    custom_items: [],
    notes: '',
  })
}

function printPdf() {
  window.print()
}

const form = reactive({
  report_date: today(),
  staff_count: 0,
  in_house_count: 0,
  out_house_count: 0,
  day_care_volunteer_count: 0,
  family_visit_count: 0,
  total_family_count: 0,
  custom_items: [],
  notes: '',
})

const grandTotal = computed(() => {
  const custom = form.custom_items.reduce((s, i) => s + Number(i.count || 0), 0)
  return Number(form.staff_count || 0)
    + Number(form.in_house_count || 0)
    + Number(form.out_house_count || 0)
    + Number(form.day_care_volunteer_count || 0)
    + Number(form.family_visit_count || 0)
    + Number(form.total_family_count || 0)
    + custom
})

function addCustom() {
  form.custom_items.push({ label: '', count: 0 })
}

async function load() {
  loading.value = true
  try {
    const r = await http.get('/attendance')
    rows.value = r.data || []
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Could not load attendance', detail: e.message, life: 4000 })
  } finally {
    loading.value = false
  }
}

async function save() {
  errors.value = {}
  if (!form.report_date) { errors.value.report_date = 'Select a report date.'; return }
  saving.value = true
  try {
    const payload = {
      ...form,
      custom_items: form.custom_items.filter((i) => i.label?.trim()),
    }
    if (editingId.value) {
      await http.put(`/attendance/${editingId.value}`, payload)
      toast.add({ severity: 'success', summary: 'Attendance updated!', life: 3000 })
    } else {
      await http.post('/attendance', payload)
      toast.add({ severity: 'success', summary: 'Attendance confirmed!', life: 3000 })
    }
    cancelEdit()
    await load()
  } catch (e) {
    errors.value = e.errors || {}
    toast.add({ severity: 'error', summary: 'Could not save attendance', detail: e.message, life: 5000 })
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
@media print {
  @page { size: A4 portrait; margin: 8mm; }
  .attendance-print-table :deep(.p-datatable-table) { font-size: 9.5px !important; }
  .attendance-print-table :deep(th),
  .attendance-print-table :deep(td) { padding: 3px 5px !important; }
  .attendance-print-table :deep(.p-paginator) { display: none !important; }
}
</style>
