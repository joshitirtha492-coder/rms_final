<template>
  <div class="space-y-6">
    <!-- Top Section Switcher (Staff / Shareholders) -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80 gap-1">
        <router-link
          to="/staff"
          class="px-4 py-1.5 rounded-lg text-sm font-medium transition-colors text-slate-600 hover:text-slate-900"
        >
          <i class="pi pi-id-card mr-1.5 text-xs" />Staff
        </router-link>
        <router-link
          to="/shareholders"
          class="px-4 py-1.5 rounded-lg text-sm font-medium transition-colors bg-white text-teal-700 shadow-sm"
        >
          <i class="pi pi-chart-pie mr-1.5 text-xs" />Shareholders
        </router-link>
      </div>

      <label class="flex items-center gap-2 text-sm text-slate-700 bg-white border border-slate-200 rounded-xl px-3 py-1.5 cursor-pointer">
        <ToggleSwitch v-model="enabled" inputId="shareholders-enabled" :disabled="toggling" @change="toggleEnabled" />
        <span class="font-medium">{{ enabled ? 'Module enabled' : 'Optional (disabled)' }}</span>
      </label>
    </div>

    <!-- Header -->
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Shareholders</h1>
        <p class="page-sub">
          Add any investor (custom name or staff), set Total Capital, and automatically calculate each share % and profit share from real income and expenses.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <PdfExportButton endpoint="/shareholders/pdf" title="Shareholders Report" filename="shareholders" size="normal" />
        <Button label="Add shareholder" icon="pi pi-plus" :disabled="migrationPending" @click="openForm()" />
      </div>
    </div>

    <!-- Nepali Calendar (BS) Date / Month / Day Filter -->
    <div class="card p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-sm font-semibold text-slate-800">
          <i class="pi pi-calendar text-teal-600" />
          <span>Period Filter (नेपाली पात्रो / BS)</span>
        </div>
        <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80 gap-1">
          <button
            type="button"
            class="px-3 py-1 rounded-lg text-xs font-medium transition-colors"
            :class="filterMode === 'month' ? 'bg-white text-teal-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
            @click="switchFilterMode('month')"
          >
            BS Month
          </button>
          <button
            type="button"
            class="px-3 py-1 rounded-lg text-xs font-medium transition-colors"
            :class="filterMode === 'range' ? 'bg-white text-teal-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
            @click="switchFilterMode('range')"
          >
            BS Date (Year / Month / Day)
          </button>
        </div>
      </div>

      <!-- BS Year / Month / Day Picker -->
      <div v-if="filterMode === 'month'" class="flex flex-wrap items-end gap-3">
        <div class="w-28">
          <label class="field-label text-xs">BS Year</label>
          <Select v-model="bsYear" :options="bsYears" class="w-full" aria-label="BS Year" @change="applyBsMonth" />
        </div>
        <div class="w-48">
          <label class="field-label text-xs">BS Month</label>
          <Select
            v-model="bsMonth"
            :options="BS_MONTHS"
            optionLabel="label"
            optionValue="value"
            class="w-full"
            aria-label="BS Month"
            @change="applyBsMonth"
          />
        </div>
        <div class="w-36">
          <label class="field-label text-xs">BS Day (गते)</label>
          <Select
            v-model="bsDay"
            :options="bsDayOptions"
            optionLabel="label"
            optionValue="value"
            class="w-full"
            aria-label="BS Day"
            @change="applyBsMonth"
          />
        </div>
        <Button label="This BS Month" icon="pi pi-refresh" severity="secondary" outlined size="small" @click="setCurrentBsMonth" />
        <div class="text-xs text-slate-500 pb-2">
          Showing: <strong class="text-slate-700">{{ periodLabel }}</strong>
        </div>
      </div>

      <!-- Full BS Date Range Picker (Year / Month / Day) -->
      <div v-else class="flex flex-wrap items-end gap-3">
        <div class="min-w-[260px]">
          <label class="field-label text-xs">From Date (BS: Year / Month / Day)</label>
          <BsDateInput v-model="fromDateAd" aria-label="From Date" />
        </div>
        <div class="min-w-[260px]">
          <label class="field-label text-xs">To Date (BS: Year / Month / Day)</label>
          <BsDateInput v-model="toDateAd" aria-label="To Date" />
        </div>
        <Button label="Apply" icon="pi pi-check" size="small" @click="applyDateRange" />
        <Button label="This BS Month" severity="secondary" text size="small" @click="setCurrentBsMonth" />
      </div>
    </div>

    <!-- Migration Pending Banner (prevents crash if migration hasn't been run yet) -->
    <div
      v-if="migrationPending"
      class="rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 space-y-2"
    >
      <div class="flex items-center gap-2 font-semibold">
        <i class="pi pi-exclamation-triangle text-amber-600" />
        <span>Database table is not created yet</span>
      </div>
      <p class="text-sm text-amber-800">
        Please run the migration command once in your terminal, then refresh this page:
      </p>
      <code class="block bg-amber-100/80 border border-amber-200 rounded-lg px-3 py-2 text-xs font-mono select-all">
        cd /Users/durgadhami/Desktop/rms/rehab_management/backend &amp;&amp; php artisan migrate
      </code>
    </div>

    <!-- Disabled / Optional Info Banner -->
    <div
      v-if="!loading && !migrationPending && !enabled && !shareholders.length"
      class="card p-5 bg-slate-50/80 border-dashed border-2 border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
    >
      <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-600 grid place-items-center shrink-0">
          <i class="pi pi-chart-pie text-lg" />
        </div>
        <div>
          <div class="font-semibold text-slate-900">Shareholder tracking is optional</div>
          <p class="text-sm text-slate-600 mt-0.5">
            Leave this off if your rehab does not track investor shares. Enabling it never modifies existing staff, patient, or account records.
          </p>
        </div>
      </div>
      <Button label="Enable &amp; add shareholder" icon="pi pi-check" @click="openForm()" class="shrink-0" />
    </div>

    <!-- Summary Cards -->
    <div v-if="loading" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div v-for="i in 4" :key="i" class="h-28 rounded-2xl bg-slate-100 animate-pulse" />
    </div>
    <div v-else class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <StatCard
        :label="summary.has_custom_capital ? 'Total Capital' : 'Total Investment'"
        :value="npr(summary.has_custom_capital ? summary.total_capital : summary.total_investment)"
        icon="pi-wallet"
        tone="teal"
        :hint="summary.has_custom_capital ? `Invested: ${npr(summary.total_investment)}` : `${summary.active_shareholders} active shareholder(s)`"
      />
      <StatCard
        label="Income"
        :value="canAccounts ? npr(summary.monthly_income) : 'Restricted'"
        icon="pi-arrow-down-left"
        tone="emerald"
        :hint="periodLabel"
      />
      <StatCard
        label="Expenses"
        :value="canExpenses ? npr(summary.monthly_expenses) : 'Restricted'"
        icon="pi-arrow-up-right"
        tone="rose"
        :hint="canExpenses ? `Cash: ${npr(summary.cash_expenses)} · Credit: ${npr(summary.credit_expenses)}` : periodLabel"
      />
      <StatCard
        :label="summary.net_profit !== null && summary.net_profit < 0 ? 'Net Loss' : 'Net Profit'"
        :value="canFinance ? npr(summary.net_profit) : 'Restricted'"
        icon="pi-chart-line"
        :tone="summary.net_profit === null ? 'slate' : summary.net_profit >= 0 ? 'blue' : 'rose'"
        :hint="canFinance ? 'Income − Expenses (synced live)' : 'Needs accounts & expenses view'"
      />
    </div>

    <!-- Total Capital Setup Card -->
    <div v-if="!loading && !migrationPending" class="card p-5 space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="font-semibold text-slate-900 flex items-center gap-2">
            <i class="pi pi-sliders-h text-teal-600 text-sm" />
            Total Capital (टोटल पुँजी)
          </h2>
          <p class="text-xs text-slate-500 mt-0.5">
            Set the total company capital (e.g. 20,00,000) to calculate each investor's exact share %. Leave as 0 to auto-calculate from the sum of active investments.
          </p>
        </div>

        <form class="flex flex-wrap items-center gap-2" @submit.prevent="saveTotalCapital">
          <InputNumber
            v-model="capitalInput"
            mode="decimal"
            :min="0"
            :maxFractionDigits="2"
            placeholder="e.g. 2000000"
            class="w-48"
            aria-label="Total Capital"
          />
          <Button type="submit" label="Save Capital" icon="pi pi-check" size="small" :loading="savingCapital" />
          <Button
            v-if="summary.has_custom_capital"
            type="button"
            label="Auto mode"
            severity="secondary"
            text
            size="small"
            :loading="savingCapital"
            @click="clearTotalCapital"
          />
        </form>
      </div>

      <!-- Allocation Bar -->
      <div v-if="summary.has_custom_capital" class="space-y-2 pt-3 border-t border-slate-100">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <span class="font-medium text-slate-700">
            Allocated: <strong>{{ npr(summary.total_investment) }}</strong> of <strong>{{ npr(summary.total_capital) }}</strong>
            ({{ summary.total_share_percent.toFixed(2) }}%)
          </span>
          <span
            v-if="summary.is_over_allocated"
            class="font-semibold text-rose-600 flex items-center gap-1"
          >
            <i class="pi pi-exclamation-circle text-xs" />
            Over-allocated by {{ npr(Math.abs(summary.remaining_capital)) }} ({{ Math.abs(summary.remaining_share_percent).toFixed(2) }}%)
          </span>
          <span v-else-if="summary.remaining_capital > 0" class="font-medium text-slate-600">
            Remaining: <strong class="text-teal-700">{{ npr(summary.remaining_capital) }}</strong> ({{ summary.remaining_share_percent.toFixed(2) }}%)
          </span>
          <span v-else class="font-semibold text-emerald-700 flex items-center gap-1">
            <i class="pi pi-check-circle text-xs" /> 100% allocated
          </span>
        </div>
        <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
          <div
            class="h-full rounded-full transition-all duration-300"
            :class="summary.is_over_allocated ? 'bg-rose-500' : summary.remaining_capital === 0 ? 'bg-emerald-500' : 'bg-teal-500'"
            :style="{ width: `${Math.min(100, Math.max(0, summary.total_share_percent))}%` }"
          />
        </div>
      </div>
    </div>

    <!-- Notice if user lacks finance permissions -->
    <div
      v-if="!loading && !canFinance"
      class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 flex items-center gap-2"
    >
      <i class="pi pi-lock" />
      <span>You can manage investments here, but viewing monthly income, expenses, and profit share requires Accounts &amp; Expenses access.</span>
    </div>

    <!-- Shareholders Table -->
    <div class="card overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="font-semibold text-slate-900">Investment &amp; Profit Distribution</h2>
          <p class="text-xs text-slate-500 mt-0.5">
            Share % = (Individual Investment ÷ {{ summary.has_custom_capital ? 'Total Capital' : 'Total Active Investment' }}) × 100 · Profit Share = Net Profit × Share %
          </p>
        </div>
        <Tag
          v-if="summary.active_shareholders > 0"
          :value="`Allocated: ${summary.total_share_percent.toFixed(2)}%`"
          :severity="summary.is_over_allocated ? 'danger' : Math.abs(summary.total_share_percent - 100) < 0.05 ? 'success' : 'warn'"
        />
      </div>

      <div v-if="loading" class="p-6 space-y-3">
        <div v-for="i in 3" :key="i" class="h-12 rounded-xl bg-slate-100 animate-pulse" />
      </div>
      <div v-else-if="!shareholders.length" class="p-8">
        <EmptyState
          icon="pi-chart-pie"
          title="No shareholders added yet"
          text="You can add anyone's name (staff or external investor) along with their investment amount."
        >
          <Button label="Add first shareholder" icon="pi pi-plus" size="small" class="mt-3" :disabled="migrationPending" @click="openForm()" />
        </EmptyState>
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider">
            <tr>
              <th class="text-left px-5 py-3 font-semibold">Shareholder</th>
              <th class="text-left px-4 py-3 font-semibold">Since Date (BS)</th>
              <th class="text-right px-4 py-3 font-semibold">Investment</th>
              <th class="text-left px-4 py-3 font-semibold min-w-[180px]">Share %</th>
              <th class="text-right px-4 py-3 font-semibold">Share Profit ({{ monthShort }})</th>
              <th class="text-center px-4 py-3 font-semibold">Status</th>
              <th class="text-right px-5 py-3 font-semibold">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="s in shareholders"
              :key="s.id"
              :class="s.is_active ? 'hover:bg-slate-50/70' : 'bg-slate-50/50 text-slate-400'"
            >
              <td class="px-5 py-3.5">
                <div class="font-medium" :class="s.is_active ? 'text-slate-900' : 'text-slate-500'">
                  {{ s.name }}
                </div>
                <div class="flex flex-wrap items-center gap-2 mt-0.5 text-xs text-slate-500">
                  <span v-if="s.phone"><i class="pi pi-phone text-[10px] mr-1" />{{ s.phone }}</span>
                  <span v-if="s.staff" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-teal-50 text-teal-700 font-medium">
                    <i class="pi pi-id-card text-[10px]" />{{ s.staff.designation || 'Staff' }}
                  </span>
                  <span v-else class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium">
                    External
                  </span>
                </div>
                <div v-if="s.notes" class="text-xs text-slate-400 mt-0.5 max-w-xs truncate">{{ s.notes }}</div>
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap text-xs text-slate-600">
                <span v-if="s.joined_date" class="font-medium text-slate-700">{{ adToBs(s.joined_date) }} BS</span>
                <span v-else class="text-slate-400">—</span>
                <div v-if="s.joined_date" class="text-[11px] text-slate-400">{{ s.joined_date }} AD</div>
              </td>
              <td class="px-4 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums" :class="s.is_active ? 'text-slate-900' : 'text-slate-400'">
                {{ npr(s.investment_amount) }}
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center gap-2">
                  <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                    <div
                      class="h-full rounded-full transition-all duration-300"
                      :class="s.is_active ? 'bg-teal-500' : 'bg-slate-300'"
                      :style="{ width: `${Math.min(100, Math.max(0, s.share_percentage))}%` }"
                    />
                  </div>
                  <span class="text-xs font-semibold tabular-nums w-14 text-right">
                    {{ s.is_active ? `${s.share_percentage.toFixed(2)}%` : '0.00%' }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums">
                <span v-if="!s.is_active" class="text-slate-400">—</span>
                <span v-else-if="!canFinance" class="text-slate-400">Restricted</span>
                <span v-else-if="s.profit_share === null" class="text-slate-400">—</span>
                <span v-else :class="s.profit_share >= 0 ? 'text-emerald-700' : 'text-rose-600'">
                  {{ npr(s.profit_share) }}
                </span>
              </td>
              <td class="px-4 py-3.5 text-center">
                <Tag :value="s.is_active ? 'Active' : 'Inactive'" :severity="s.is_active ? 'success' : 'secondary'" />
              </td>
              <td class="px-5 py-3.5 text-right whitespace-nowrap">
                <Button icon="pi pi-pencil" text rounded size="small" severity="secondary" aria-label="Edit shareholder" @click="openForm(s)" />
                <Button icon="pi pi-trash" text rounded size="small" severity="danger" aria-label="Remove shareholder" @click="confirmDelete(s)" />
              </td>
            </tr>
          </tbody>
          <tfoot class="bg-slate-50 border-t-2 border-slate-200 font-semibold text-slate-900">
            <tr>
              <td class="px-5 py-3" colspan="2">Total (Active shareholders)</td>
              <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">{{ npr(summary.total_investment) }}</td>
              <td class="px-4 py-3">
                <span class="text-xs font-bold tabular-nums">{{ summary.total_share_percent.toFixed(2) }}%</span>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                <span v-if="canFinance && summary.distributed_total !== null" :class="summary.distributed_total >= 0 ? 'text-emerald-700' : 'text-rose-600'">
                  {{ npr(summary.distributed_total) }}
                </span>
                <span v-else class="text-slate-400">—</span>
              </td>
              <td colspan="2" />
            </tr>
            <tr v-if="summary.has_custom_capital && Math.abs(summary.remaining_capital) >= 0.01" class="border-t border-slate-200/80 text-xs" :class="summary.is_over_allocated ? 'bg-rose-50 text-rose-700' : 'bg-slate-50/70 text-slate-600'">
              <td class="px-5 py-2.5 font-medium" colspan="2">
                {{ summary.is_over_allocated ? 'Over-allocated above Total Capital' : 'Unallocated Capital (Remaining)' }}
              </td>
              <td class="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                {{ npr(summary.remaining_capital) }}
              </td>
              <td class="px-4 py-2.5 tabular-nums">
                {{ summary.remaining_share_percent.toFixed(2) }}%
              </td>
              <td class="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                <span v-if="canFinance && summary.unallocated_profit !== null">
                  {{ npr(summary.unallocated_profit) }}
                </span>
                <span v-else>—</span>
              </td>
              <td colspan="2" />
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <!-- Add / Edit Dialog -->
    <Dialog
      v-model:visible="showForm"
      modal
      :header="editing ? `Edit shareholder: ${editing.name}` : 'Add shareholder'"
      :style="{ width: '540px' }"
      :breakpoints="{ '640px': '96vw' }"
    >
      <form class="space-y-4" @submit.prevent="save">
        <!-- Investor Type Toggle -->
        <div class="space-y-1.5">
          <label class="field-label">Shareholder type</label>
          <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
            <button
              type="button"
              class="py-2 px-3 rounded-lg text-sm font-medium transition-colors"
              :class="investorType === 'custom' ? 'bg-white text-teal-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
              @click="setInvestorType('custom')"
            >
              <i class="pi pi-user mr-1.5 text-xs" />Custom / External
            </button>
            <button
              type="button"
              class="py-2 px-3 rounded-lg text-sm font-medium transition-colors"
              :class="investorType === 'staff' ? 'bg-white text-teal-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
              @click="setInvestorType('staff')"
            >
              <i class="pi pi-id-card mr-1.5 text-xs" />Link to Staff
            </button>
          </div>
        </div>

        <Field v-if="investorType === 'staff'" label="Select staff member" hint="Selecting a staff member auto-fills their name.">
          <Select
            v-model="form.user_id"
            :options="staffOptions"
            optionLabel="label"
            optionValue="id"
            showClear
            filter
            placeholder="Choose a staff member"
            @change="onPickStaff"
          />
        </Field>

        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Full name *" :error="errors.name">
            <InputText v-model="form.name" placeholder="Enter any name" />
          </Field>
          <Field label="Phone" :error="errors.phone">
            <InputText v-model="form.phone" placeholder="98XXXXXXXX" inputmode="tel" />
          </Field>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Investment amount (Rs.) *" :error="errors.investment_amount">
            <InputNumber
              v-model="form.investment_amount"
              mode="decimal"
              :min="0"
              :maxFractionDigits="2"
              placeholder="500000"
              class="w-full"
            />
          </Field>
          <Field label="Shareholder since date (BS) *" :error="errors.joined_date" hint="Date from which this person became a shareholder.">
            <BsDateInput v-model="form.joined_date" />
          </Field>
        </div>

        <!-- Live estimated share preview -->
        <div
          v-if="form.is_active && Number(form.investment_amount) > 0"
          class="rounded-xl px-4 py-3 text-sm flex items-center justify-between border"
          :class="previewOverAllocated ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-teal-50 border-teal-200/70 text-teal-900'"
        >
          <div>
            <div>Estimated share {{ summary.has_custom_capital ? `of ${npr(summary.total_capital)}` : 'after saving' }}:</div>
            <div v-if="previewOverAllocated" class="text-xs text-rose-600 mt-0.5">
              Total investments will exceed Total Capital.
            </div>
          </div>
          <strong class="text-base tabular-nums" :class="previewOverAllocated ? 'text-rose-700' : 'text-teal-700'">
            {{ previewPercent.toFixed(2) }}%
          </strong>
        </div>

        <Field label="Notes" :error="errors.notes">
          <Textarea v-model="form.notes" rows="2" placeholder="Optional remarks (e.g. bank reference, share agreement)" />
        </Field>

        <label class="flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
          <ToggleSwitch v-model="form.is_active" inputId="sh-active" />
          <span>Active shareholder (included in % &amp; monthly profit calculation)</span>
        </label>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <Button type="button" label="Cancel" severity="secondary" text @click="showForm = false" />
          <Button type="submit" :label="editing ? 'Save changes' : 'Add shareholder'" icon="pi pi-check" :loading="saving" />
        </div>
      </form>
    </Dialog>

    <!-- Delete Confirmation -->
    <Dialog v-model:visible="showDelete" modal header="Remove shareholder" :style="{ width: '420px' }">
      <p class="text-sm text-slate-600">
        Remove <strong>{{ deleting?.name }}</strong>? Remaining shareholders' percentages will recalculate automatically.
      </p>
      <div class="flex justify-end gap-2 mt-5">
        <Button label="Cancel" severity="secondary" text @click="showDelete = false" />
        <Button label="Remove" severity="danger" icon="pi pi-trash" :loading="saving" @click="doDelete" />
      </div>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Tag from 'primevue/tag'
import Textarea from 'primevue/textarea'
import ToggleSwitch from 'primevue/toggleswitch'
import { useToast } from 'primevue/usetoast'
import BsDateInput from '@/components/BsDateInput.vue'
import EmptyState from '@/components/EmptyState.vue'
import Field from '@/components/Field.vue'
import PdfExportButton from '@/components/PdfExportButton.vue'
import StatCard from '@/components/StatCard.vue'
import http from '@/api/http'
import bsCalendar from '@/data/bs-calendar.json'
import { adToBs, bsToAd, npr, today } from '@/utils/format'

const BS_MONTHS = [
  { value: 1, label: 'बैशाख (Baishakh)' },
  { value: 2, label: 'जेठ (Jestha)' },
  { value: 3, label: 'असार (Asar)' },
  { value: 4, label: 'साउन (Shrawan)' },
  { value: 5, label: 'भदौ (Bhadra)' },
  { value: 6, label: 'असोज (Ashwin)' },
  { value: 7, label: 'कात्तिक (Kartik)' },
  { value: 8, label: 'मंसिर (Mangsir)' },
  { value: 9, label: 'पुस (Poush)' },
  { value: 10, label: 'माघ (Magh)' },
  { value: 11, label: 'फागुन (Falgun)' },
  { value: 12, label: 'चैत (Chaitra)' },
]
const bsYears = Array.from({ length: 16 }, (_, i) => 2075 + i)

const toast = useToast()
const loading = ref(true)
const saving = ref(false)
const savingCapital = ref(false)
const toggling = ref(false)
const migrationPending = ref(false)
const enabled = ref(false)
const shareholders = ref([])
const filterMode = ref('month')
const bsYear = ref(2083)
const bsMonth = ref(9)
const bsDay = ref(0)
const fromDateAd = ref('')
const toDateAd = ref('')
const periodLabel = ref('')
const canFinance = ref(false)
const canAccounts = ref(false)
const canExpenses = ref(false)
const capitalInput = ref(0)

const summary = ref({
  total_shareholders: 0,
  active_shareholders: 0,
  total_capital: 0,
  has_custom_capital: false,
  capital_base: 0,
  total_investment: 0,
  remaining_capital: 0,
  remaining_share_percent: 0,
  is_over_allocated: false,
  total_share_percent: 0,
  monthly_income: null,
  monthly_expenses: null,
  cash_expenses: null,
  credit_expenses: null,
  net_profit: null,
  distributed_total: null,
  unallocated_profit: null,
})

const staffOptions = ref([])
const showForm = ref(false)
const editing = ref(null)
const investorType = ref('custom')
const errors = ref({})
const form = ref(emptyForm())

const showDelete = ref(false)
const deleting = ref(null)

function emptyForm() {
  return {
    user_id: null,
    name: '',
    phone: '',
    investment_amount: null,
    joined_date: today(),
    notes: '',
    is_active: true,
  }
}

const bsDayOptions = computed(() => {
  const days = bsCalendar[Number(bsYear.value)]?.[Number(bsMonth.value) - 1] || 30
  return [
    { value: 0, label: 'All days (पूरा महिना)' },
    ...Array.from({ length: days }, (_, i) => ({ value: i + 1, label: `${i + 1} गते` })),
  ]
})

const monthShort = computed(() => {
  if (filterMode.value === 'range') return 'Period'
  const m = BS_MONTHS.find((x) => x.value === bsMonth.value)
  const label = m ? m.label.split(' ')[0] : ''
  return bsDay.value > 0 ? `${bsDay.value} ${label}` : label
})

function initCurrentBsMonth() {
  const curBs = adToBs(today())
  if (curBs) {
    const [y, m] = curBs.split('-').map(Number)
    bsYear.value = y
    bsMonth.value = m
    bsDay.value = 0
  }
  syncRangeFromBsMonth()
}

function syncRangeFromBsMonth() {
  const y = Number(bsYear.value)
  const m = Number(bsMonth.value)
  const days = bsCalendar[y]?.[m - 1] || 30
  const padM = String(m).padStart(2, '0')
  if (bsDay.value > 0) {
    const d = Math.min(Number(bsDay.value), days)
    bsDay.value = d
    const padD = String(d).padStart(2, '0')
    const single = bsToAd(`${y}-${padM}-${padD}`)
    fromDateAd.value = single
    toDateAd.value = single
  } else {
    const padD = String(days).padStart(2, '0')
    fromDateAd.value = bsToAd(`${y}-${padM}-01`)
    toDateAd.value = bsToAd(`${y}-${padM}-${padD}`)
  }
}

function applyBsMonth() {
  syncRangeFromBsMonth()
  load()
}

function setCurrentBsMonth() {
  filterMode.value = 'month'
  initCurrentBsMonth()
  load()
}

function switchFilterMode(mode) {
  filterMode.value = mode
  if (mode === 'month') {
    syncRangeFromBsMonth()
    load()
  }
}

function applyDateRange() {
  if (!fromDateAd.value || !toDateAd.value) {
    toast.add({ severity: 'warn', summary: 'Select dates', detail: 'Please choose both From and To dates.', life: 3000 })
    return
  }
  load()
}

const previewProjectedTotal = computed(() => {
  const newAmt = Number(form.value.investment_amount || 0)
  let base = Number(summary.value.total_investment || 0)
  if (editing.value && editing.value.is_active) {
    base -= Number(editing.value.investment_amount || 0)
  }
  return Math.max(0, base) + (form.value.is_active ? newAmt : 0)
})

const previewPercent = computed(() => {
  const newAmt = Number(form.value.investment_amount || 0)
  if (newAmt <= 0 || !form.value.is_active) return 0
  if (summary.value.has_custom_capital && Number(summary.value.total_capital) > 0) {
    return (newAmt / Number(summary.value.total_capital)) * 100
  }
  const denom = previewProjectedTotal.value
  return denom > 0 ? (newAmt / denom) * 100 : 0
})

const previewOverAllocated = computed(() => {
  return summary.value.has_custom_capital
    && Number(summary.value.total_capital) > 0
    && previewProjectedTotal.value > Number(summary.value.total_capital) + 0.009
})

async function load() {
  loading.value = true
  try {
    const params = {}
    if (fromDateAd.value && toDateAd.value) {
      params.from = String(fromDateAd.value).slice(0, 10)
      params.to = String(toDateAd.value).slice(0, 10)
    }
    const res = await http.get('/shareholders', { params })
    const d = res.data
    migrationPending.value = !!d.migration_pending
    enabled.value = !!d.enabled
    shareholders.value = d.shareholders || []
    summary.value = { ...summary.value, ...(d.summary || {}) }
    capitalInput.value = Number(summary.value.total_capital || 0)
    canFinance.value = !!d.can_view_finance
    canAccounts.value = !!d.can_view_accounts
    canExpenses.value = !!d.can_view_expenses
    if (d.period?.from_bs && d.period?.to_bs) {
      periodLabel.value = `${d.period.from_bs} → ${d.period.to_bs} BS (${d.period.from} to ${d.period.to} AD)`
    } else {
      periodLabel.value = d.month_label || ''
    }
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.message || 'Failed to load shareholders.', life: 4000 })
  } finally {
    loading.value = false
  }
}

async function loadStaffOptions() {
  try {
    const res = await http.get('/staff/options')
    staffOptions.value = (res.data || []).map((s) => ({
      ...s,
      label: `${s.name}${s.designation ? ' — ' + s.designation : ''} (${s.staff_code})`,
    }))
  } catch {
    staffOptions.value = []
  }
}

async function toggleEnabled() {
  toggling.value = true
  try {
    await http.put('/shareholders/settings', { enabled: enabled.value })
    toast.add({
      severity: 'success',
      summary: enabled.value ? 'Enabled' : 'Disabled',
      detail: enabled.value ? 'Shareholder tracking is now enabled.' : 'Shareholder tracking is now turned off.',
      life: 3000,
    })
  } catch (e) {
    enabled.value = !enabled.value
    toast.add({ severity: 'error', summary: 'Error', detail: e.message || 'Could not update setting.', life: 4000 })
  } finally {
    toggling.value = false
  }
}

async function saveTotalCapital() {
  savingCapital.value = true
  try {
    const val = Math.max(0, Number(capitalInput.value || 0))
    await http.put('/shareholders/settings', { total_capital: val })
    toast.add({
      severity: 'success',
      summary: 'Capital saved',
      detail: val > 0 ? `Total capital set to ${npr(val)}.` : 'Switched to automatic sum mode.',
      life: 3000,
    })
    await load()
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.message || 'Could not save total capital.', life: 4000 })
  } finally {
    savingCapital.value = false
  }
}

async function clearTotalCapital() {
  capitalInput.value = 0
  await saveTotalCapital()
}

function setInvestorType(type) {
  investorType.value = type
  if (type === 'custom') {
    form.value.user_id = null
  }
}

function openForm(row = null) {
  errors.value = {}
  editing.value = row
  if (row) {
    investorType.value = row.user_id ? 'staff' : 'custom'
    form.value = {
      user_id: row.user_id || null,
      name: row.name || '',
      phone: row.phone || '',
      investment_amount: Number(row.investment_amount || 0),
      joined_date: row.joined_date || null,
      notes: row.notes || '',
      is_active: !!row.is_active,
    }
  } else {
    investorType.value = 'custom'
    form.value = emptyForm()
  }
  showForm.value = true
}

function onPickStaff() {
  if (!form.value.user_id) return
  const s = staffOptions.value.find((x) => x.id === form.value.user_id)
  if (!s) return
  form.value.name = s.name
}

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const payload = { ...form.value }
    if (investorType.value === 'custom') {
      payload.user_id = null
    }
    if (editing.value) {
      await http.put(`/shareholders/${editing.value.id}`, payload)
      toast.add({ severity: 'success', summary: 'Saved', detail: 'Shareholder updated.', life: 3000 })
    } else {
      await http.post('/shareholders', payload)
      toast.add({ severity: 'success', summary: 'Added', detail: 'Shareholder added.', life: 3000 })
    }
    showForm.value = false
    await load()
  } catch (e) {
    if (e.status === 422) {
      errors.value = e.errors || {}
    } else {
      toast.add({ severity: 'error', summary: 'Error', detail: e.message || 'Could not save shareholder.', life: 4000 })
    }
  } finally {
    saving.value = false
  }
}

function confirmDelete(row) {
  deleting.value = row
  showDelete.value = true
}

async function doDelete() {
  if (!deleting.value) return
  saving.value = true
  try {
    await http.delete(`/shareholders/${deleting.value.id}`)
    toast.add({ severity: 'success', summary: 'Removed', detail: 'Shareholder removed.', life: 3000 })
    showDelete.value = false
    await load()
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.message || 'Could not remove shareholder.', life: 4000 })
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  initCurrentBsMonth()
  load()
  loadStaffOptions()
})
</script>
