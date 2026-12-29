<template>
  <div v-if="p" class="space-y-6">
    <router-link to="/patients" class="text-sm text-slate-500 hover:text-slate-700"><i class="pi pi-arrow-left text-xs" /> Patient records</router-link>

    <!-- Header -->
    <div class="card overflow-hidden">
      <div class="h-20 bg-gradient-to-r from-teal-600 via-teal-500 to-emerald-500" />
      <div class="px-6 pb-6 -mt-10 flex flex-wrap items-end gap-5">
        <div class="w-24 h-28 rounded-2xl bg-white p-1 shadow-soft shrink-0">
          <a v-if="p.photo_url" :href="p.photo_url" target="_blank" rel="noopener"><img :src="p.photo_url" :alt="`Photo of ${p.full_name}`" class="w-full h-full rounded-xl object-cover" /></a>
          <div v-else class="w-full h-full rounded-xl bg-teal-50 text-teal-700 grid place-items-center text-2xl font-semibold" aria-hidden="true">{{ initials(p.full_name) }}</div>
        </div>
        <div class="flex-1 min-w-[220px] pb-1">
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="page-title">{{ p.full_name }}</h1>
            <Tag :value="label(p.status)" :severity="p.status === 'in_treatment' ? 'success' : 'secondary'" />
            <Tag v-if="adm" :value="categoryLabel(adm.category)" severity="info" />
          </div>
          <p class="page-sub"><code>{{ p.patient_code }}</code> · {{ label(p.gender) }}, {{ p.age }} yrs · {{ p.phone }}<span v-if="adm"> · Treatment #{{ adm.treatment_number }}</span></p>
        </div>
        <div class="flex flex-wrap gap-2 pb-1">
          <router-link v-if="auth.can('accounts.view', 'accounts.manage')" :to="`/accounts/${p.id}`"><Button label="Patient ledger" icon="pi pi-book" severity="secondary" outlined /></router-link>
          <router-link v-if="canManage" :to="`/patients/${p.id}/edit`"><Button label="Edit registration" icon="pi pi-pencil" severity="secondary" outlined /></router-link>
          <router-link :to="`/patients/${p.id}/print`"><Button label="Print" icon="pi pi-print" severity="secondary" outlined /></router-link>
          <Button v-if="canManage && p.status === 'discharged'" :label="`Start ${ordinal(nextTreatment)} treatment`" icon="pi pi-replay" @click="openReadmit" />
          <Button v-if="canManage && p.status === 'in_treatment'" label="Discharge" icon="pi pi-sign-out" severity="warn" @click="openDischarge" />
          <router-link v-if="lastDischarged" :to="`/patients/${p.id}/discharge/${lastDischarged.id}`"><Button label="Discharge form" icon="pi pi-file" severity="secondary" outlined /></router-link>
          <span v-else v-tooltip.top="'Available after the patient is discharged'" tabindex="0"><Button label="Discharge form" icon="pi pi-file" severity="secondary" outlined disabled /></span>
          <span v-if="auth.can('patients.delete')" v-tooltip.top="p.has_ledger ? 'This patient has account ledger entries and cannot be deleted.' : 'Delete permanently'" tabindex="-1">
            <Button icon="pi pi-trash" severity="danger" outlined :disabled="p.has_ledger" aria-label="Delete patient permanently" @click="remove" />
          </span>
        </div>
      </div>
    </div>

    <!-- Summary -->
    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <StatCard label="Admitted" :value="adm ? adToBs(adm.admission_date) : '—'" :hint="adm ? date(adm.admission_date) : ''" icon="pi-sign-in" tone="blue" />
      <StatCard :label="adm?.discharge_date ? 'Discharged' : 'Expected discharge'" :value="(adm?.discharge_date || adm?.expected_discharge_date) ? adToBs(adm.discharge_date || adm.expected_discharge_date) : '—'" :hint="daysLeft || date(adm?.discharge_date || adm?.expected_discharge_date)" icon="pi-flag" tone="amber" />
      <StatCard label="Program" :value="programLabel(adm)" :hint="adm?.monthly_fee != null ? `Monthly fee ${npr(adm.monthly_fee)}` : ''" icon="pi-calendar" tone="violet" />
      <StatCard v-if="p.account" label="Account balance" :value="npr(p.account.balance)" :hint="`Charged ${npr(p.account.charged)} · Paid ${npr(p.account.paid)}`" icon="pi-wallet" :tone="p.account.balance > 0 ? 'rose' : 'emerald'" />
      <StatCard v-else label="Assigned staff" :value="adm?.assigned_staff?.name || '—'" icon="pi-user" />
    </div>

    <div class="grid lg:grid-cols-2 gap-6">
      <!-- Personal info -->
      <section class="card card-pad">
        <div class="section-title mb-4"><i class="pi pi-user text-teal-600" /> Personal information</div>
        <dl class="grid grid-cols-[150px_1fr] gap-y-2.5 text-sm">
          <dt class="text-slate-500">Patient code</dt><dd><code>{{ p.patient_code }}</code></dd>
          <dt class="text-slate-500">Phone</dt><dd><a :href="`tel:${p.phone}`" class="text-teal-700">{{ p.phone }}</a></dd>
          <dt class="text-slate-500">Email</dt><dd>{{ p.email || '—' }}</dd>
          <dt class="text-slate-500">Date of birth</dt><dd>{{ p.dob_bs ? `${p.dob_bs} BS (${date(p.dob_ad)})` : '—' }}</dd>
          <dt class="text-slate-500">Age / gender</dt><dd>{{ p.age }} yrs · {{ label(p.gender) }}</dd>
          <dt class="text-slate-500">Blood group</dt><dd>{{ p.blood_group || '—' }}</dd>
          <dt class="text-slate-500">Citizenship / ID</dt><dd>{{ p.citizenship_number || '—' }}</dd>
          <dt class="text-slate-500">Address</dt><dd>{{ p.address_text || '—' }}</dd>
          <dt class="text-slate-500">Referred / brought by</dt><dd>{{ p.referred_by || '—' }}</dd>
          <dt class="text-slate-500">Registered</dt><dd>{{ dual(localDay(p.created_at)) }}<span v-if="p.creator"> · by {{ p.creator.name }}</span></dd>
        </dl>
      </section>

      <!-- Responsible person -->
      <section class="card card-pad">
        <div class="section-title mb-4"><i class="pi pi-users text-teal-600" /> Responsible person</div>
        <dl class="grid grid-cols-[150px_1fr] gap-y-2.5 text-sm">
          <dt class="text-slate-500">Name</dt><dd>{{ p.responsible_name }}</dd>
          <dt class="text-slate-500">Relationship</dt><dd>{{ p.responsible_relationship || '—' }}</dd>
          <dt class="text-slate-500">Mobile</dt><dd><a :href="`tel:${p.responsible_phone}`" class="text-teal-700">{{ p.responsible_phone }}</a></dd>
          <dt class="text-slate-500">Telephone</dt><dd>{{ p.responsible_telephone || '—' }}</dd>
          <dt class="text-slate-500">Address</dt><dd>{{ p.responsible_address_text || '—' }}</dd>
        </dl>
      </section>
    </div>

    <!-- Treatment history & logbook -->
    <section class="card">
      <div class="px-5 pt-5 pb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="section-title"><i class="pi pi-history text-teal-600" /> Treatment history &amp; logbook</div>
        <span class="chip bg-slate-100 text-slate-700">{{ p.admissions.length }} entr{{ p.admissions.length === 1 ? 'y' : 'ies' }}</span>
      </div>
      <DataTable :value="p.admissions" scrollable dataKey="id">
        <template #empty><EmptyState icon="pi-history" title="No treatment entries yet" /></template>
        <Column header="Treatment" style="min-width: 120px">
          <template #body="{ data }"><div class="font-medium">#{{ data.treatment_number }}</div><div class="text-xs text-slate-500">{{ data.treatment_number === 1 ? 'New admission' : 'Returning' }}</div></template>
        </Column>
        <Column header="Admission / return date" style="min-width: 170px"><template #body="{ data }"><span class="text-sm">{{ dual(data.admission_date) }}</span></template></Column>
        <Column header="Program" style="min-width: 120px"><template #body="{ data }"><span class="text-sm">{{ programLabel(data) }}</span><div v-if="data.monthly_fee != null" class="text-xs text-slate-500">{{ npr(data.monthly_fee) }}/month</div></template></Column>
        <Column header="Status" style="min-width: 130px">
          <template #body="{ data }"><div class="flex flex-col items-start gap-1"><Tag :value="label(data.status)" :severity="data.status === 'in_treatment' ? 'success' : 'secondary'" /><Tag :value="categoryLabel(data.category)" severity="info" /></div></template>
        </Column>
        <Column header="Expected / discharged" style="min-width: 210px">
          <template #body="{ data }">
            <template v-if="data.discharge_date">
              <div class="text-sm">{{ dual(data.discharge_date) }}</div>
              <div class="text-xs text-slate-500">{{ label(data.discharge_type) }}<span v-if="data.discharge_reason"> — {{ data.discharge_reason }}</span><span v-if="data.discharger"> · by {{ data.discharger.name }}</span></div>
              <div class="flex gap-3 mt-1 text-xs">
                <router-link :to="`/patients/${p.id}/discharge/${data.id}`" class="text-teal-700 hover:underline"><i class="pi pi-file text-[10px]" /> Discharge form</router-link>
                <button v-if="canManage" type="button" class="text-slate-500 hover:text-teal-700" @click="openEditDischarge(data)"><i class="pi pi-pencil text-[10px]" /> Edit</button>
              </div>
            </template>
            <template v-else><div class="text-sm">{{ dual(data.expected_discharge_date) }}</div><div class="text-xs text-slate-500">Expected</div></template>
          </template>
        </Column>
        <Column header="Assigned staff" style="min-width: 130px"><template #body="{ data }"><span class="text-sm">{{ data.assigned_staff?.name || '—' }}</span></template></Column>
        <Column header="Remarks" style="min-width: 180px"><template #body="{ data }"><span class="text-sm whitespace-pre-line">{{ data.remarks || '—' }}</span></template></Column>
        <Column header="Recorded by" style="min-width: 130px"><template #body="{ data }"><span class="text-sm">{{ data.recorder?.name || '—' }}</span></template></Column>
      </DataTable>
    </section>

    <div class="grid lg:grid-cols-[minmax(280px,360px)_minmax(0,1fr)] gap-6">
      <!-- Upgrade treatment category -->
      <section class="card card-pad">
        <div class="section-title mb-1"><i class="pi pi-arrow-up-right text-teal-600" /> Upgrade treatment category</div>
        <p class="text-xs text-slate-500 mb-4">Upgrades move forward only: In-house → Out-house → Volunteer staff.</p>
        <template v-if="p.status !== 'in_treatment'"><p class="text-sm text-slate-500">Discharged patients cannot be upgraded.</p></template>
        <template v-else-if="!p.allowed_upgrades?.length"><p class="text-sm text-slate-500">{{ categoryLabel(adm?.category) }} is the final category — no further upgrade.</p></template>
        <template v-else-if="!canManage"><p class="text-sm text-slate-500">You do not have permission to upgrade patients.</p></template>
        <form v-else class="space-y-4" @submit.prevent="upgrade">
          <Field label="Current category"><div class="h-[42px] flex items-center px-3 rounded-lg bg-slate-50 border border-slate-200 text-sm">{{ categoryLabel(adm?.category) }}</div></Field>
          <Field label="Upgrade to *" :error="errors.category"><Select v-model="cat.category" :options="upgradeOptions" optionLabel="l" optionValue="v" placeholder="Choose category" aria-label="Upgrade to" /></Field>
          <Field label="Reason (optional)" :error="errors.reason"><Textarea v-model="cat.reason" rows="2" autoResize aria-label="Reason for upgrade" /></Field>
          <Button type="submit" label="Upgrade & record history" icon="pi pi-check" :loading="busy === 'category'" :disabled="!cat.category" />
        </form>
      </section>

      <!-- Upgrade history -->
      <section class="card">
        <div class="px-5 pt-5 pb-3 section-title"><i class="pi pi-list text-teal-600" /> Upgrade history</div>
        <DataTable :value="p.category_changes" scrollable dataKey="id">
          <template #empty><EmptyState icon="pi-sync" title="No category upgrades yet" /></template>
          <Column header="Date" style="min-width: 150px"><template #body="{ data }"><span class="text-sm">{{ adToBs(localDay(data.created_at)) }} BS</span><div class="text-xs text-slate-500">{{ dateTime(data.created_at) }}</div></template></Column>
          <Column header="From"><template #body="{ data }">{{ categoryLabel(data.from_category) }}</template></Column>
          <Column header="To"><template #body="{ data }"><b>{{ categoryLabel(data.to_category) }}</b></template></Column>
          <Column header="Source"><template #body="{ data }"><Tag :value="label(data.source)" :severity="data.source === 'automatic' ? 'contrast' : 'secondary'" /></template></Column>
          <Column header="Reason"><template #body="{ data }"><span class="text-sm">{{ data.reason || '—' }}</span></template></Column>
          <Column header="By"><template #body="{ data }"><span class="text-sm">{{ data.changer?.name || (data.source === 'automatic' ? 'System' : '—') }}</span></template></Column>
        </DataTable>
      </section>
    </div>

    <!-- Medical / substance / intake -->
    <section class="card card-pad">
      <div class="section-title mb-4"><i class="pi pi-heart text-teal-600" /> Medical history &amp; care notes</div>
      <div class="grid md:grid-cols-3 gap-6 text-sm">
        <div><div class="text-slate-500 mb-1">Medical history</div><p class="whitespace-pre-line">{{ p.medical_history || '—' }}</p></div>
        <div><div class="text-slate-500 mb-1">Substance use history</div><p class="whitespace-pre-line">{{ p.substance_history || '—' }}</p></div>
        <div><div class="text-slate-500 mb-1">Intake &amp; care notes</div><p class="whitespace-pre-line">{{ p.intake_notes || '—' }}</p></div>
      </div>
    </section>

    <!-- Files -->
    <section class="card card-pad">
      <div class="section-title mb-4"><i class="pi pi-paperclip text-teal-600" /> Attached files &amp; documents <span class="text-slate-400 font-normal">({{ p.documents.length }})</span></div>
      <FileManager v-if="options.document_categories" :files="p.documents" :categories="options.document_categories" :uploadUrl="`/patients/${p.id}/documents`"
        :canUpload="canManage" :canDelete="canManage" @changed="load" />
      <Skeleton v-else height="80px" />
    </section>

    <!-- Discharge form (new discharge, or correcting a finished one) -->
    <Dialog v-model:visible="show.discharge" modal :header="dis.admissionId ? 'Edit discharge form' : 'Discharge patient'" :style="{ width: '760px' }" :breakpoints="{ '800px': '95vw' }">
      <form class="space-y-5" @submit.prevent="discharge">
        <p class="text-sm text-slate-600">{{ p.full_name }} · treatment #{{ disAdm?.treatment_number }}, admitted {{ dual(disAdm?.admission_date) }}</p>

        <div>
          <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Discharge</div>
          <div class="grid sm:grid-cols-3 gap-4">
            <Field label="Discharge date *" :error="errors.discharge_date" :hint="dis.discharge_date ? `BS ${adToBs(dis.discharge_date)}` : ''">
              <BsDateInput v-model="dis.discharge_date" :disabled="!!dis.admissionId" aria-label="Discharge date" />
            </Field>
            <Field label="Discharge type *" :error="errors.discharge_type"><Select v-model="dis.discharge_type" :options="dischargeTypes" optionLabel="l" optionValue="v" aria-label="Discharge type" /></Field>
            <Field label="Condition at discharge" :error="errors.discharge_condition"><Select v-model="dis.discharge_condition" :options="conditionOptions" optionLabel="l" optionValue="v" showClear placeholder="Choose" aria-label="Condition at discharge" /></Field>
          </div>
          <Field label="Reason for discharge *" :error="errors.discharge_reason" class="mt-4"><Textarea v-model="dis.discharge_reason" rows="2" autoResize maxlength="2000" aria-label="Reason for discharge" /></Field>
        </div>

        <div>
          <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Treatment &amp; follow-up</div>
          <div class="grid gap-4">
            <Field label="Treatment summary & progress" :error="errors.discharge_summary"><Textarea v-model="dis.discharge_summary" rows="3" autoResize maxlength="5000" placeholder="Therapy given, progress made, behaviour during stay…" aria-label="Treatment summary" /></Field>
            <div class="grid sm:grid-cols-2 gap-4">
              <Field label="Medicines to continue" :error="errors.discharge_medications"><Textarea v-model="dis.discharge_medications" rows="3" autoResize maxlength="3000" placeholder="Name, dose, how long (or None)" aria-label="Medicines to continue" /></Field>
              <Field label="Advice & recommendations" :error="errors.discharge_advice"><Textarea v-model="dis.discharge_advice" rows="3" autoResize maxlength="3000" placeholder="Meetings to attend, things to avoid, family support…" aria-label="Advice and recommendations" /></Field>
            </div>
            <Field label="Follow-up visit date" :error="errors.follow_up_date" :hint="dis.follow_up_date ? `BS ${adToBs(dis.follow_up_date)}` : ''" class="sm:w-1/3">
              <BsDateInput v-model="dis.follow_up_date" aria-label="Follow-up date" />
            </Field>
          </div>
        </div>

        <div>
          <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Handed over to</div>
          <div class="grid sm:grid-cols-3 gap-4">
            <Field label="Name" :error="errors.handed_over_to"><InputText v-model="dis.handed_over_to" maxlength="150" aria-label="Handed over to" /></Field>
            <Field label="Relationship" :error="errors.handed_over_relationship"><InputText v-model="dis.handed_over_relationship" maxlength="60" aria-label="Relationship" /></Field>
            <Field label="Phone" :error="errors.handed_over_phone"><InputText v-model="dis.handed_over_phone" maxlength="40" inputmode="tel" aria-label="Phone" /></Field>
          </div>
          <p class="text-xs text-slate-500 mt-1">Filled from the responsible person. Change it if someone else takes the patient home.</p>
        </div>

        <p v-if="errors.patient || errors.admission" class="field-error">{{ (errors.patient || errors.admission)[0] }}</p>
        <div class="flex justify-end gap-2 pt-1">
          <Button type="button" label="Cancel" text severity="secondary" @click="show.discharge = false" />
          <Button type="submit" :label="dis.admissionId ? 'Save discharge form' : 'Confirm discharge'" :severity="dis.admissionId ? undefined : 'warn'" :loading="busy === 'discharge'" />
        </div>
      </form>
    </Dialog>

    <!-- Returning treatment dialog -->
    <Dialog v-model:visible="show.readmit" modal :header="`Start ${ordinal(nextTreatment)} treatment`" :style="{ width: '620px' }" :breakpoints="{ '640px': '95vw' }">
      <form @submit.prevent="readmit">
        <p class="text-sm text-slate-600 mb-4">{{ p.full_name }} · last discharged {{ dual(lastDischarge) }}</p>
        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Return / admission date (BS) *" :error="errors.admission_date"><BsDateInput v-model="re.admission_date" aria-label="Return date" /></Field>
          <Field label="Rehabilitation program *" :error="errors.program"><Select v-model="re.program" :options="programOptions" optionLabel="l" optionValue="v" aria-label="Rehabilitation program" /></Field>
          <Field v-if="re.program === 'custom'" label="Custom duration (days) *" :error="errors.custom_days"><InputNumber v-model="re.custom_days" :min="1" :max="3650" inputId="re_custom_days" /></Field>
          <Field label="Expected discharge date" :error="errors.expected_discharge_date" :hint="reOverride ? 'Set manually' : 'Calculated from the date and program'">
            <div class="flex gap-2">
              <BsDateInput v-if="reOverride" v-model="re.expected_discharge_date" aria-label="Expected discharge date" />
              <div v-else class="flex-1 h-[42px] flex items-center px-3 rounded-lg bg-slate-50 border border-slate-200 text-sm">{{ reExpected ? dual(reExpected) : '—' }}</div>
              <Button type="button" :icon="reOverride ? 'pi pi-refresh' : 'pi pi-pencil'" severity="secondary" outlined :aria-label="reOverride ? 'Use the automatic date' : 'Set the date manually'" @click="toggleReOverride" />
            </div>
          </Field>
          <Field label="Treatment category *" :error="errors.category"><Select v-model="re.category" :options="categoryOptions" optionLabel="l" optionValue="v" aria-label="Treatment category" /></Field>
          <Field label="Monthly fee (Rs.)" :error="errors.monthly_fee"><InputNumber v-model="re.monthly_fee" :min="0" mode="decimal" :maxFractionDigits="2" inputId="re_monthly_fee" /></Field>
          <Field label="Assigned staff" :error="errors.assigned_staff_id" class="sm:col-span-2"><Select v-model="re.assigned_staff_id" :options="staffOptions" optionLabel="l" optionValue="v" showClear filter placeholder="Unassigned" aria-label="Assigned staff" /></Field>
          <Field label="Remarks / logbook note" :error="errors.remarks" class="sm:col-span-2"><Textarea v-model="re.remarks" rows="2" autoResize aria-label="Remarks" /></Field>
        </div>
        <p v-if="errors.patient" class="field-error mt-3">{{ errors.patient[0] }}</p>
        <div class="flex justify-end gap-2 mt-5"><Button type="button" label="Cancel" text severity="secondary" @click="show.readmit = false" /><Button type="submit" label="Save new treatment" icon="pi pi-check" :loading="busy === 'readmit'" /></div>
      </form>
    </Dialog>
  </div>

  <div v-else-if="loadError" class="card"><EmptyState icon="pi-exclamation-circle" title="Could not load this patient" :text="loadError"><router-link to="/patients"><Button label="Back to patient records" size="small" severity="secondary" /></router-link></EmptyState></div>
  <div v-else class="space-y-4"><Skeleton height="180px" borderRadius="16px" /><Skeleton height="110px" borderRadius="16px" /><Skeleton height="260px" borderRadius="16px" /></div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import Select from 'primevue/select'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Textarea from 'primevue/textarea'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import { useConfirm } from 'primevue/useconfirm'
import StatCard from '@/components/StatCard.vue'
import Field from '@/components/Field.vue'
import BsDateInput from '@/components/BsDateInput.vue'
import EmptyState from '@/components/EmptyState.vue'
import FileManager from '@/components/FileManager.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
import { adToBs, date, dateTime, dual, initials, label, npr, today } from '@/utils/format'

const auth = useAuth(); const route = useRoute(); const router = useRouter(); const toast = useToast(); const confirm = useConfirm()
const p = ref(null); const loadError = ref(''); const options = ref({}); const busy = ref(''); const errors = ref({})
const show = reactive({ discharge: false, readmit: false })
const canManage = computed(() => auth.can('patients.manage'))
const DIS_EMPTY = { admissionId: null, discharge_date: today(), discharge_type: 'completed', discharge_reason: '', discharge_condition: null, discharge_summary: '', discharge_medications: '', discharge_advice: '', follow_up_date: '', handed_over_to: '', handed_over_relationship: '', handed_over_phone: '' }
const dis = reactive({ ...DIS_EMPTY })
const CONDITION_LABELS = { improved: 'Improved', stable: 'Stable', unchanged: 'No change', deteriorated: 'Worse' }
const conditionOptions = Object.entries(CONDITION_LABELS).map(([v, l]) => ({ v, l }))
const re = reactive({ admission_date: today(), program: 'four_months', custom_days: null, expected_discharge_date: '', category: 'in_house', monthly_fee: null, assigned_staff_id: null, remarks: '' })
const reOverride = ref(false)
const cat = reactive({ category: null, reason: '' })

const DISCHARGE_LABELS = { completed: 'Programme completed', self_discharge: 'Self discharge', referred: 'Referred elsewhere', absconded: 'Absconded', other: 'Other' }
const dischargeTypes = computed(() => (options.value.discharge_types || Object.keys(DISCHARGE_LABELS)).map((v) => ({ v, l: DISCHARGE_LABELS[v] || label(v) })))
const programOptions = computed(() => Object.entries(options.value.programs || { four_months: 'Four Month', six_months: 'Six Month', one_year: 'One Year', custom: 'Custom' }).map(([v, l]) => ({ v, l })))
const categoryOptions = computed(() => Object.entries(options.value.categories || { in_house: 'In-house', out_house: 'Out-house', volunteer_staff: 'Volunteer staff' }).map(([v, l]) => ({ v, l })))
const staffOptions = computed(() => (options.value.staff || []).map((s) => ({ v: s.id, l: s.designation ? `${s.name} — ${s.designation}` : s.name })))
const categoryLabel = (c) => (c ? (options.value.categories || {})[c] || label(c) : '—')
const programLabel = (a) => (!a ? '—' : a.program === 'custom' ? `Custom (${a.custom_days || '?'} days)` : (options.value.programs || {})[a.program] || label(a.program))
const upgradeOptions = computed(() => (p.value?.allowed_upgrades || []).map((v) => ({ v, l: categoryLabel(v) })))
const ordinal = (n) => ({ 1: 'first', 2: 'second', 3: 'third', 4: 'fourth', 5: 'fifth' }[n] || `${n}th`)
const localDay = (iso) => { if (!iso) return ''; const d = new Date(iso); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10) }

const adm = computed(() => p.value?.current_admission)
const nextTreatment = computed(() => Math.max(0, ...(p.value?.admissions || []).map((a) => a.treatment_number || 0)) + 1)
const lastDischarge = computed(() => (p.value?.admissions || []).map((a) => a.discharge_date).filter(Boolean).sort().pop() || '')
const daysLeft = computed(() => {
  if (!adm.value?.expected_discharge_date || p.value.status !== 'in_treatment') return ''
  const d = Math.round((new Date(adm.value.expected_discharge_date + 'T00:00:00') - new Date(today() + 'T00:00:00')) / 86400000)
  return d >= 0 ? `${d} days left` : `${-d} days overdue`
})
function expectedFrom(start, program, days) {
  if (!start) return ''
  const d = new Date(start + 'T00:00:00')
  const months = { four_months: 4, six_months: 6, one_year: 12 }[program]
  if (months) { const day = d.getDate(); const t = new Date(d.getFullYear(), d.getMonth() + months, 1); t.setDate(Math.min(day, new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate())); return t.toLocaleDateString('en-CA') }
  if (program === 'custom' && days) { d.setDate(d.getDate() + days); return d.toLocaleDateString('en-CA') }
  return ''
}
const reExpected = computed(() => expectedFrom(re.admission_date, re.program, re.custom_days))
function toggleReOverride() { reOverride.value = !reOverride.value; re.expected_discharge_date = reOverride.value ? reExpected.value : '' }

async function load() {
  try { p.value = (await http.get(`/patients/${route.params.id}`)).data }
  catch (e) { if (!p.value) loadError.value = e.message; else toast.add({ severity: 'error', summary: 'Could not refresh', detail: e.message, life: 4000 }) }
}

const disAdm = computed(() => (dis.admissionId ? (p.value?.admissions || []).find((a) => a.id === dis.admissionId) : adm.value))
const lastDischarged = computed(() => (p.value?.admissions || []).filter((a) => a.status === 'discharged').sort((a, b) => b.treatment_number - a.treatment_number)[0] || null)
function openDischarge() {
  errors.value = {}
  Object.assign(dis, { ...DIS_EMPTY, discharge_date: today(), handed_over_to: p.value.responsible_name || '', handed_over_relationship: p.value.responsible_relationship || '', handed_over_phone: p.value.responsible_phone || '' })
  show.discharge = true
}
function openEditDischarge(a) {
  errors.value = {}
  const pick = Object.fromEntries(Object.keys(DIS_EMPTY).filter((k) => k !== 'admissionId').map((k) => [k, a[k] ?? DIS_EMPTY[k]]))
  Object.assign(dis, { ...pick, admissionId: a.id })
  show.discharge = true
}
function openReadmit() {
  errors.value = {}; reOverride.value = false
  const last = (p.value.admissions || [])[0] || {}
  Object.assign(re, { admission_date: today(), program: last.program || 'four_months', custom_days: last.custom_days || null, expected_discharge_date: '', category: 'in_house', monthly_fee: last.monthly_fee != null ? Number(last.monthly_fee) : null, assigned_staff_id: last.assigned_staff_id || null, remarks: '' })
  show.readmit = true
}

async function post(path, body, key) {
  busy.value = key; errors.value = {}
  try {
    const r = await http.post(`/patients/${p.value.id}/${path}`, body)
    toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 4000 })
    await load(); return true
  } catch (e) {
    errors.value = e.errors || {}
    if (!Object.keys(errors.value).length || errors.value.patient) toast.add({ severity: 'error', summary: 'Not saved', detail: errors.value.patient?.[0] || e.message, life: 6000 })
    return false
  } finally { busy.value = '' }
}
async function discharge() {
  const { admissionId, ...body } = dis
  if (!body.follow_up_date) body.follow_up_date = null
  if (admissionId) {
    busy.value = 'discharge'; errors.value = {}
    try {
      const r = await http.put(`/patients/${p.value.id}/admissions/${admissionId}/discharge`, body)
      toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 4000 })
      show.discharge = false; await load()
    } catch (e) {
      errors.value = e.errors || {}
      if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Not saved', detail: e.message, life: 6000 })
    } finally { busy.value = '' }
    return
  }
  const admissionIdNow = adm.value?.id
  if (await post('discharge', body, 'discharge')) {
    show.discharge = false
    // Straight to the printable discharge summary.
    if (admissionIdNow) router.push(`/patients/${p.value.id}/discharge/${admissionIdNow}`)
  }
}
async function readmit() {
  const body = { admission_date: re.admission_date, program: re.program, custom_days: re.program === 'custom' ? re.custom_days : null, category: re.category, monthly_fee: re.monthly_fee, assigned_staff_id: re.assigned_staff_id, remarks: re.remarks }
  if (reOverride.value && re.expected_discharge_date) body.expected_discharge_date = re.expected_discharge_date
  if (await post('readmit', body, 'readmit')) show.readmit = false
}
async function upgrade() {
  const to = categoryLabel(cat.category)
  confirm.require({
    header: 'Upgrade treatment category?', message: `${p.value.full_name} will move from ${categoryLabel(adm.value?.category)} to ${to}. Upgrades cannot be reversed.`, icon: 'pi pi-arrow-up-right',
    acceptProps: { label: 'Upgrade' }, rejectProps: { label: 'Cancel', severity: 'secondary', text: true },
    accept: async () => { if (await post('category', { category: cat.category, reason: cat.reason || null }, 'category')) Object.assign(cat, { category: null, reason: '' }) },
  })
}
function remove() {
  confirm.require({
    header: 'Permanently delete patient?', message: `${p.value.full_name} (${p.value.patient_code}), their treatment history and all attached files will be permanently deleted. This cannot be undone.`, icon: 'pi pi-exclamation-triangle',
    acceptProps: { label: 'Delete permanently', severity: 'danger' }, rejectProps: { label: 'Cancel', severity: 'secondary', text: true },
    accept: async () => {
      try { const r = await http.delete(`/patients/${p.value.id}`); toast.add({ severity: 'success', summary: 'Deleted', detail: r.message, life: 4000 }); router.push('/patients') }
      catch (e) { toast.add({ severity: 'error', summary: 'Not deleted', detail: Object.values(e.errors || {})[0]?.[0] || e.message, life: 7000 }) }
    },
  })
}

onMounted(async () => {
  http.get('/patients/options').then((r) => (options.value = r.data)).catch(() => { options.value = { document_categories: { admission_form: 'Admission form', medical_report: 'Medical report', medical_history: 'Medical history', patient_gallery: 'Patient gallery' } } })
  await load()
  // Opened from Returning patient search: /patients/:id?readmit=1
  if (route.query.readmit && p.value?.status === 'discharged' && canManage.value) openReadmit()
})
</script>
