<template>
  <div v-if="r" class="space-y-6">
    <router-link to="/platform/rehabs" class="text-sm text-slate-500 hover:text-slate-700"><i class="pi pi-arrow-left text-xs" /> All rehabs</router-link>
    <div class="card card-pad flex flex-wrap items-center gap-5">
      <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-teal-500 to-emerald-600 text-white grid place-items-center text-lg font-bold shadow-lg shadow-teal-600/20">{{ r.code }}</div>
      <div class="flex-1 min-w-[220px]">
        <div class="flex items-center gap-3"><h1 class="page-title">{{ r.name }}</h1><Tag v-if="r.status === 'active'" severity="success" value="Active" /><Tag v-else-if="r.suspension_type === 'payment'" severity="warn" value="On hold (unpaid)" /><Tag v-else severity="danger" value="Suspended" /></div>
        <p class="page-sub">{{ r.name_ne }} <span v-if="r.address">· {{ r.address }}</span></p>
        <p v-if="r.status === 'suspended'" class="text-sm mt-1" :class="r.suspension_type === 'payment' ? 'text-amber-700' : 'text-rose-600'">
          {{ r.suspension_type === 'payment' ? 'On hold until paid' : 'Suspended' }}<span v-if="r.suspended_at"> since {{ dateTime(r.suspended_at) }}</span>: {{ r.suspended_reason }}. Staff cannot sign in; all data is kept.</p>
      </div>
      <div class="flex gap-2">
        <Button label="Edit" icon="pi pi-pencil" severity="secondary" outlined @click="openEdit" />
        <Button v-if="r.status === 'active'" label="Hold / suspend" icon="pi pi-pause" severity="danger" outlined @click="openSuspend" />
        <Button v-else label="Resume access" icon="pi pi-play" @click="setStatus('active')" />
        <Button label="Delete" icon="pi pi-trash" severity="danger" @click="openDelete" />
      </div>
    </div>
    <div class="grid sm:grid-cols-3 gap-4">
      <button type="button" class="text-left hover:-translate-y-0.5 transition" @click="list = 'staff'; scrollToLists()"><StatCard label="Active staff" :value="r.staff_count" hint="Click to see the list" icon="pi-id-card" tone="blue" /></button>
      <button type="button" class="text-left hover:-translate-y-0.5 transition" @click="list = 'patients'; scrollToLists()"><StatCard label="Patients" :value="r.patients_total" :hint="`${r.patients_in_treatment} in treatment · click to see the list`" icon="pi-users" tone="violet" /></button>
      <StatCard label="ID prefix" :value="r.code" icon="pi-hashtag" hint="Used in staff and patient IDs" />
    </div>

    <div class="card card-pad">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="section-title"><i class="pi pi-calendar text-teal-600" /> Software subscription <SubscriptionTag :state="sub.state" class="ml-2" /></div>
        <Button :label="sub.expires_at ? 'Edit / renew' : 'Set subscription'" icon="pi pi-calendar-plus" severity="secondary" outlined size="small" @click="openSub" />
      </div>
      <div v-if="!sub.expires_at" class="text-sm text-slate-500">No subscription recorded yet for this rehab.</div>
      <div v-else class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4 text-sm">
        <div><div class="text-slate-500 text-xs">Plan</div><div class="font-medium">{{ sub.plan }}</div><div v-if="sub.fee" class="text-xs text-slate-500">{{ npr(sub.fee) }}</div></div>
        <div><div class="text-slate-500 text-xs">Started</div><div class="font-medium">{{ dateTime(sub.starts_at) }}</div></div>
        <div><div class="text-slate-500 text-xs">Payment due</div><div class="font-medium">{{ sub.due_at ? dateTime(sub.due_at) : '—' }}</div></div>
        <div><div class="text-slate-500 text-xs">Expires</div><div class="font-medium">{{ dateTime(sub.expires_at) }}</div>
          <div class="text-xs" :class="sub.days_left < 0 ? 'text-rose-600' : sub.days_left <= 15 ? 'text-amber-600' : 'text-slate-500'">{{ sub.days_left < 0 ? `Expired ${-sub.days_left} days ago` : `${sub.days_left} days left` }}</div></div>
        <div><div class="text-slate-500 text-xs">Notes</div><div>{{ sub.notes || '—' }}</div></div>
      </div>
    </div>
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card card-pad">
        <div class="section-title mb-4"><i class="pi pi-info-circle text-teal-600" /> Contact</div>
        <dl class="grid grid-cols-[130px_1fr] gap-y-2.5 text-sm">
          <dt class="text-slate-500">Email</dt><dd>{{ r.email || '—' }}</dd>
          <dt class="text-slate-500">Phone</dt><dd>{{ r.phone || '—' }}</dd>
          <dt class="text-slate-500">PAN / VAT</dt><dd>{{ r.pan_vat_number || '—' }}</dd>
          <dt class="text-slate-500">Created</dt><dd>{{ dateTime(r.created_at) }}</dd>
        </dl>
      </div>
      <div class="card">
        <div class="px-6 py-4 border-b border-slate-100 section-title"><i class="pi pi-user text-teal-600" /> Rehab administrators</div>
        <div v-for="a in r.admins" :key="a.id" class="px-6 py-3.5 flex items-center gap-3 border-b last:border-0 border-slate-100">
          <div class="flex-1"><div class="font-medium">{{ a.name }} <span class="text-xs text-slate-400">{{ a.staff_code }}</span></div>
            <div class="text-xs text-slate-500">
              <span v-if="a.username" class="font-mono text-slate-700 mr-1">@{{ a.username }}</span>
              <span v-if="a.username && a.email">· </span>{{ a.email || '' }} · last sign-in {{ a.last_login_at ? dateTime(a.last_login_at) : 'never' }}
            </div></div>
          <Tag v-if="a.two_factor_confirmed_at || a.fixed_code_set" severity="success" value="2FA" />
          <Button label="Details" icon="pi pi-info-circle" size="small" severity="info" outlined @click="openAdminDetails(a)" />
          <Button label="Edit login" icon="pi pi-pencil" size="small" severity="secondary" outlined @click="openEditAdmin(a)" />
          <Button label="Set 2FA code" size="small" severity="secondary" text @click="openOtp(a)" />
          <Button label="Reset sign-in" size="small" severity="secondary" text @click="openReset(a)" />
        </div>
      </div>
    </div>

    <div ref="listsEl" class="space-y-4 scroll-mt-24">
      <SelectButton v-model="list" :options="[{ l: 'Staff', v: 'staff' }, { l: 'Patients', v: 'patients' }]" optionLabel="l" optionValue="v" :allowEmpty="false" />
      <PlatformStaffTable v-if="list === 'staff'" :rehabId="r.id" />
      <PlatformPatientsTable v-else :rehabId="r.id" />
    </div>

    <Dialog v-model:visible="showSub" modal header="Software subscription" :style="{ width: '600px' }" :breakpoints="{ '660px': '95vw' }">
      <form class="grid sm:grid-cols-2 gap-4" @submit.prevent="saveSub">
        <Field label="Plan *" :error="errors.subscription_plan"><InputText v-model="subForm.subscription_plan" placeholder="Yearly" /></Field>
        <Field label="Fee (NPR)" :error="errors.subscription_fee"><InputNumber v-model="subForm.subscription_fee" :min="0" :maxFractionDigits="2" /></Field>
        <Field label="Start date and time *" :error="errors.subscription_starts_at"><InputText v-model="subForm.subscription_starts_at" type="datetime-local" /></Field>
        <Field label="Expiry date and time *" :error="errors.subscription_expires_at"><InputText v-model="subForm.subscription_expires_at" type="datetime-local" /></Field>
        <Field label="Next payment due" :error="errors.subscription_due_at"><InputText v-model="subForm.subscription_due_at" type="datetime-local" /></Field>
        <Field label="Notes" :error="errors.subscription_notes"><InputText v-model="subForm.subscription_notes" maxlength="255" /></Field>
        <div v-if="r.suspension_type === 'payment' && r.status === 'suspended'" class="sm:col-span-2 flex items-center gap-2 p-3 rounded-xl bg-amber-50 text-amber-800 text-sm">
          <Checkbox v-model="subForm.resume" binary inputId="sub-resume" /><label for="sub-resume">Payment received — resume access for staff now</label></div>
        <p class="sm:col-span-2 text-xs text-slate-500">Status is worked out automatically: expired after the expiry time, payment due once the due time passes, expiring soon in the last 15 days, and suspended while the rehab is suspended.</p>
        <div class="sm:col-span-2 flex justify-end gap-2"><Button label="Cancel" text severity="secondary" @click="showSub = false" /><Button type="submit" label="Save subscription" :loading="busy" /></div>
      </form>
    </Dialog>

    <Dialog v-model:visible="showEdit" modal header="Edit rehab & admin login" :style="{ width: '760px' }" :breakpoints="{ '800px': '95vw' }">
      <form class="space-y-6" autocomplete="off" @submit.prevent="save">
        <div>
          <div class="section-title mb-3"><i class="pi pi-building text-teal-600" /> Rehab details</div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Name *" :error="errors.name"><InputText v-model="edit.name" name="edit_rehab_name" autocomplete="off" /></Field>
            <Field label="Name in Nepali" :error="errors.name_ne"><InputText v-model="edit.name_ne" name="edit_rehab_name_ne" autocomplete="off" /></Field>
            <Field label="Email" :error="errors.email"><InputText v-model="edit.email" name="edit_rehab_email" autocomplete="off" /></Field>
            <Field label="Phone" :error="errors.phone"><InputText v-model="edit.phone" name="edit_rehab_phone" autocomplete="off" /></Field>
            <Field label="PAN / VAT" :error="errors.pan_vat_number"><InputText v-model="edit.pan_vat_number" name="edit_rehab_pan" autocomplete="off" /></Field>
            <Field label="Address" :error="errors.address"><InputText v-model="edit.address" name="edit_rehab_address" autocomplete="off" /></Field>
          </div>
        </div>
        <div v-if="edit.admin_id" class="pt-4 border-t border-slate-100">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div class="section-title"><i class="pi pi-user text-teal-600" /> Rehab Admin Login ({{ editAdminName }})</div>
            <Button type="button" label="Generate password & 2FA" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="generateEditSecrets" />
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <Field label="Login username" :error="errors.admin_username">
              <div class="flex gap-2">
                <InputText v-model="edit.admin_username" name="edit_admin_username" autocomplete="off" placeholder="e.g. atr_admin" class="flex-1 font-mono" />
                <Button type="button" label="Generate" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="edit.admin_username = makeUsername()" />
              </div>
            </Field>
            <Field label="Admin email (optional)" :error="errors.admin_email">
              <InputText v-model="edit.admin_email" name="edit_admin_email" autocomplete="off" type="email" placeholder="admin@rehab.com" />
            </Field>
            <Field label="New password (blank = keep current)" :error="errors.admin_password">
              <div class="flex gap-2">
                <Password v-model="edit.admin_password" class="flex-1" :inputProps="{ name: 'edit_admin_password', autocomplete: 'new-password' }" toggleMask />
                <Button type="button" label="Generate" icon="pi pi-key" size="small" severity="secondary" outlined @click="setEditPw(makePassword())" />
              </div>
            </Field>
            <Field label="Confirm new password" :error="errors.admin_password_confirmation">
              <Password v-model="edit.admin_password_confirmation" :feedback="false" :inputProps="{ name: 'edit_admin_password_confirm', autocomplete: 'new-password' }" toggleMask />
            </Field>
            <Field label="New 2FA code (6 digits, blank = keep current)" :error="errors.admin_fixed_otp">
              <div class="flex gap-2">
                <InputText v-model="edit.admin_fixed_otp" name="edit_admin_otp" autocomplete="off" maxlength="6" inputmode="numeric" placeholder="e.g. 482913" class="flex-1 font-mono tracking-widest" @input="edit.admin_fixed_otp = cleanDigits(edit.admin_fixed_otp)" />
                <Button type="button" label="Generate" icon="pi pi-shield" size="small" severity="secondary" outlined @click="edit.admin_fixed_otp = makeOtp()" />
              </div>
            </Field>
            <div class="flex items-end pb-1">
              <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                <Checkbox v-model="edit.must_change_password" binary />
                <span>Require password change on next sign-in</span>
              </label>
            </div>
          </div>
          <p class="text-xs text-slate-500 mt-2">Leave password or 2FA code empty to keep the existing value unchanged.</p>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
          <Button v-if="edit.admin_id" type="button" label="Copy credentials" icon="pi pi-copy" severity="secondary" text @click="copyCreds(edit.admin_username, edit.admin_email, edit.admin_password, edit.admin_fixed_otp)" />
          <div class="flex gap-2 ml-auto">
            <Button type="button" label="Cancel" text severity="secondary" @click="showEdit = false" />
            <Button type="submit" label="Save changes" icon="pi pi-check" :loading="busy" />
          </div>
        </div>
      </form>
    </Dialog>

    <Dialog v-model:visible="showAdminDetails" modal :header="`Admin login details — ${detailsUser?.name || ''}`" :style="{ width: '480px' }" :breakpoints="{ '540px': '95vw' }">
      <div v-if="detailsUser" class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-2.5 text-sm">
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">Name</span>
            <span class="font-semibold text-slate-900">{{ detailsUser.name }} <span class="text-xs font-normal text-slate-400">({{ detailsUser.staff_code || '—' }})</span></span>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">Username</span>
            <div class="flex items-center gap-2">
              <code class="font-mono font-semibold text-slate-900">{{ detailsUser.username || '—' }}</code>
              <Button v-if="detailsUser.username" icon="pi pi-copy" text rounded size="small" @click="copyCreds(detailsUser.username, '', '', '')" />
            </div>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">Email</span>
            <span class="font-mono text-slate-800">{{ detailsUser.email || '—' }}</span>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">Password</span>
            <span class="text-xs text-slate-600 bg-white border border-slate-200 px-2 py-0.5 rounded">Encrypted (hidden — use Edit login to reset)</span>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">2FA / 6-digit Code</span>
            <Tag v-if="detailsUser.fixed_code_set" severity="success" value="Permanent code set (hashed)" />
            <Tag v-else-if="detailsUser.two_factor_confirmed_at" severity="info" value="Authenticator app enabled" />
            <Tag v-else severity="warn" value="Not set" />
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-slate-500">Last sign-in</span>
            <span class="text-slate-700">{{ detailsUser.last_login_at ? dateTime(detailsUser.last_login_at) : 'Never' }}</span>
          </div>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
          <Button label="Set 2FA code" icon="pi pi-shield" size="small" severity="secondary" outlined @click="showAdminDetails = false; openOtp(detailsUser)" />
          <Button label="Edit login / Reset password" icon="pi pi-pencil" size="small" @click="showAdminDetails = false; openEditAdmin(detailsUser)" />
        </div>
      </div>
    </Dialog>

    <Dialog v-model:visible="showEditAdmin" modal :header="`Edit login — ${adminTarget?.name || ''}`" :style="{ width: '620px' }" :breakpoints="{ '660px': '95vw' }">
      <form class="space-y-4" autocomplete="off" @submit.prevent="saveEditAdmin">
        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Login username" :error="errors.username">
            <div class="flex gap-2">
              <InputText v-model="adminForm.username" name="single_admin_username" autocomplete="off" placeholder="e.g. atr_admin" class="flex-1 font-mono" />
              <Button type="button" label="Generate" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="adminForm.username = makeUsername()" />
            </div>
          </Field>
          <Field label="Email (optional)" :error="errors.email">
            <InputText v-model="adminForm.email" name="single_admin_email" autocomplete="off" type="email" placeholder="admin@rehab.com" />
          </Field>
          <Field label="New password (blank = keep current)" :error="errors.password">
            <div class="flex gap-2">
              <Password v-model="adminForm.password" class="flex-1" :inputProps="{ name: 'single_admin_password', autocomplete: 'new-password' }" toggleMask />
              <Button type="button" label="Generate" icon="pi pi-key" size="small" severity="secondary" outlined @click="setSinglePw(makePassword())" />
            </div>
          </Field>
          <Field label="Confirm new password" :error="errors.password_confirmation">
            <Password v-model="adminForm.password_confirmation" :feedback="false" :inputProps="{ name: 'single_admin_password_confirm', autocomplete: 'new-password' }" toggleMask />
          </Field>
          <Field label="New 2FA code (6 digits, blank = keep current)" :error="errors.fixed_otp">
            <div class="flex gap-2">
              <InputText v-model="adminForm.fixed_otp" name="single_admin_otp" autocomplete="off" maxlength="6" inputmode="numeric" placeholder="e.g. 482913" class="flex-1 font-mono tracking-widest" @input="adminForm.fixed_otp = cleanDigits(adminForm.fixed_otp)" />
              <Button type="button" label="Generate" icon="pi pi-shield" size="small" severity="secondary" outlined @click="adminForm.fixed_otp = makeOtp()" />
            </div>
          </Field>
          <div class="flex items-end pb-1">
            <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
              <Checkbox v-model="adminForm.must_change_password" binary />
              <span>Require password change on next sign-in</span>
            </label>
          </div>
        </div>
        <p class="text-xs text-slate-500">Leave password or 2FA code empty to keep the existing value unchanged.</p>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
          <Button type="button" label="Copy credentials" icon="pi pi-copy" severity="secondary" text @click="copyCreds(adminForm.username, adminForm.email, adminForm.password, adminForm.fixed_otp)" />
          <div class="flex gap-2">
            <Button type="button" label="Cancel" text severity="secondary" @click="showEditAdmin = false" />
            <Button type="submit" label="Save login" icon="pi pi-check" :loading="busy" />
          </div>
        </div>
      </form>
    </Dialog>

    <Dialog v-model:visible="showUpdatedCreds" modal header="Updated admin credentials" :style="{ width: '480px' }" :breakpoints="{ '520px': '95vw' }">
      <div v-if="updatedCreds" class="space-y-4">
        <p class="text-sm text-slate-600">Copy and share these updated credentials privately with <strong>{{ r.name }}</strong>. Password and 2FA code are stored hashed and won't be shown again.</p>
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2 text-sm">
          <div class="flex justify-between gap-3"><span class="text-slate-500">Login URL</span><span class="font-mono text-slate-800">{{ updatedCreds.loginUrl }}</span></div>
          <div v-if="updatedCreds.username" class="flex justify-between gap-3"><span class="text-slate-500">Username</span><span class="font-mono font-semibold text-slate-900">{{ updatedCreds.username }}</span></div>
          <div v-if="updatedCreds.email" class="flex justify-between gap-3"><span class="text-slate-500">Email</span><span class="font-mono text-slate-800">{{ updatedCreds.email }}</span></div>
          <div v-if="updatedCreds.password" class="flex justify-between gap-3"><span class="text-slate-500">New Password</span><span class="font-mono font-semibold text-slate-900">{{ updatedCreds.password }}</span></div>
          <div v-if="updatedCreds.otp" class="flex justify-between gap-3"><span class="text-slate-500">New 2FA Code</span><span class="font-mono font-semibold tracking-widest text-teal-700">{{ updatedCreds.otp }}</span></div>
        </div>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Copy all" icon="pi pi-copy" severity="secondary" outlined @click="copyCreds(updatedCreds.username, updatedCreds.email, updatedCreds.password, updatedCreds.otp)" />
          <Button type="button" label="Done" @click="showUpdatedCreds = false" />
        </div>
      </div>
    </Dialog>
    <Dialog v-model:visible="showSuspend" modal header="Hold or suspend rehab" :style="{ width: '520px' }" :breakpoints="{ '580px': '95vw' }">
      <p class="text-sm text-slate-600 mb-4">All staff of {{ r.name }} are signed out and cannot sign in until you resume. Nothing is deleted.</p>
      <div class="space-y-2 mb-4">
        <label v-for="o in suspendTypes" :key="o.v" class="flex gap-3 items-start p-3 rounded-xl border cursor-pointer" :class="suspendType === o.v ? 'border-teal-500 bg-teal-50/50' : 'border-slate-200'">
          <RadioButton v-model="suspendType" :value="o.v" :inputId="'st-' + o.v" class="mt-0.5" />
          <span><span class="block font-medium text-slate-800">{{ o.t }}</span><span class="block text-xs text-slate-500">{{ o.d }}</span></span>
        </label>
      </div>
      <Field :label="suspendType === 'payment' ? 'Note (optional)' : 'Reason *'" :error="errors.reason || errors.type"><Textarea v-model="reason" rows="2" autoResize :placeholder="suspendType === 'payment' ? 'Subscription payment pending' : ''" /></Field>
      <div class="flex justify-end gap-2 mt-4"><Button label="Cancel" text severity="secondary" @click="showSuspend = false" />
        <Button :label="suspendType === 'payment' ? 'Put on hold' : 'Suspend'" :icon="suspendType === 'payment' ? 'pi pi-pause' : 'pi pi-ban'" severity="danger" :loading="busy" @click="setStatus('suspended')" /></div>
    </Dialog>
    <Dialog v-model:visible="showDelete" modal header="Delete rehab" :style="{ width: '480px' }" :breakpoints="{ '540px': '95vw' }">
      <p class="text-sm text-slate-600 mb-4">This will delete <strong>{{ r.name }}</strong> and immediately sign out all of its staff. Please state the clear reason for deleting this rehab.</p>
      <Field label="Reason for deletion *" :error="errors.reason">
        <Textarea v-model="deleteReason" rows="3" autoResize placeholder="Write the clear reason why this rehab is being deleted..." />
      </Field>
      <div class="flex justify-end gap-2 mt-4">
        <Button label="Cancel" text severity="secondary" @click="showDelete = false" />
        <Button label="Confirm Delete" icon="pi pi-trash" severity="danger" :loading="busy" :disabled="deleteReason.trim().length < 5" @click="deleteRehab" />
      </div>
    </Dialog>
    <Dialog v-model:visible="showOtp" modal :header="`Permanent 2FA code for ${otpUser?.name}`" :style="{ width: '460px' }">
      <p class="text-sm text-slate-600 mb-3">This admin can sign in with this 6-digit code every time (their authenticator app also still works). Share it privately. Leave empty and save to remove it.</p>
      <Field label="6-digit code" :error="errors.code">
        <div class="flex gap-2">
          <InputText v-model="otpCode" maxlength="6" inputmode="numeric" placeholder="e.g. 482913" aria-label="6-digit code" class="flex-1 font-mono tracking-widest" @input="otpCode = String(otpCode || '').replace(/\D/g, '').slice(0, 6)" />
          <Button type="button" label="Generate" icon="pi pi-refresh" size="small" severity="secondary" outlined @click="generateOtpCode" />
        </div>
      </Field>
      <div class="flex justify-end gap-2 mt-4"><Button label="Cancel" text severity="secondary" @click="showOtp = false" /><Button label="Save code" :loading="busy" @click="saveOtp" /></div>
    </Dialog>

    <Dialog v-model:visible="showReset" modal :header="`Reset sign-in for ${resetUser?.name}`" :style="{ width: '480px' }">
      <p class="text-sm text-slate-600 mb-3">Sets a temporary password, unlocks the account and clears two-factor. They must set new ones at next sign-in.</p>
      <div class="space-y-3"><Field label="Temporary password" :error="errors.password"><Password v-model="pw.password" toggleMask /></Field>
        <Field label="Confirm"><Password v-model="pw.password_confirmation" :feedback="false" toggleMask /></Field></div>
      <div class="flex justify-end gap-2 mt-4"><Button label="Cancel" text severity="secondary" @click="showReset = false" /><Button label="Reset" :loading="busy" @click="reset" /></div>
    </Dialog>
  </div>
</template>
<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Tag from 'primevue/tag'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Textarea from 'primevue/textarea'
import Password from 'primevue/password'
import InputNumber from 'primevue/inputnumber'
import RadioButton from 'primevue/radiobutton'
import Checkbox from 'primevue/checkbox'
import SelectButton from 'primevue/selectbutton'
import SubscriptionTag from '@/components/platform/SubscriptionTag.vue'
import PlatformStaffTable from '@/components/platform/PlatformStaffTable.vue'
import PlatformPatientsTable from '@/components/platform/PlatformPatientsTable.vue'
import { useToast } from 'primevue/usetoast'
import StatCard from '@/components/StatCard.vue'
import Field from '@/components/Field.vue'
import http from '@/api/http'
import { dateTime, label, npr } from '@/utils/format'
const route = useRoute(); const router = useRouter(); const toast = useToast()
const r = ref(null); const busy = ref(false); const errors = ref({})
const showEdit = ref(false); const edit = reactive({}); const editAdminName = ref(''); const showSuspend = ref(false); const reason = ref('')
const showDelete = ref(false); const deleteReason = ref('')
const openDelete = () => { deleteReason.value = ''; errors.value = {}; showDelete.value = true }
const deleteRehab = async () => {
  busy.value = true; errors.value = {}
  try {
    await http.delete(`/platform/rehabs/${r.value.id}`, { data: { reason: deleteReason.value.trim() } })
    toast.add({ severity: 'success', summary: 'Rehab deleted', detail: `${r.value.name} has been deleted.`, life: 3500 })
    showDelete.value = false
    router.push('/platform/rehabs')
  } catch (e) {
    errors.value = e.response?.data?.errors || { reason: e.response?.data?.message || 'Could not delete rehab.' }
  } finally {
    busy.value = false
  }
}
const showAdminDetails = ref(false); const detailsUser = ref(null)
const openAdminDetails = (a) => { detailsUser.value = a; showAdminDetails.value = true }
const showEditAdmin = ref(false); const adminTarget = ref(null)
const adminForm = reactive({ username: '', email: '', password: '', password_confirmation: '', fixed_otp: '', must_change_password: false })
const showUpdatedCreds = ref(false); const updatedCreds = ref(null)
const showReset = ref(false); const resetUser = ref(null); const pw = reactive({ password: '', password_confirmation: '' })

const cleanDigits = (v) => String(v || '').replace(/\D/g, '').slice(0, 6)
function randInt(max) {
  if (window.crypto?.getRandomValues) {
    const arr = new Uint32Array(1)
    window.crypto.getRandomValues(arr)
    return arr[0] % max
  }
  return Math.floor(Math.random() * max)
}
const makeUsername = () => `${((r.value?.code || 'rehab').toLowerCase().replace(/[^a-z0-9]/g, '') || 'rehab')}_admin_${String(randInt(90) + 10)}`
function makePassword() {
  const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ', lower = 'abcdefghijkmnpqrstuvwxyz', nums = '23456789', syms = '@#$%&*!', all = upper + lower + nums + syms
  const chars = [upper[randInt(upper.length)], lower[randInt(lower.length)], nums[randInt(nums.length)], syms[randInt(syms.length)]]
  for (let i = 0; i < 8; i++) chars.push(all[randInt(all.length)])
  for (let i = chars.length - 1; i > 0; i--) { const j = randInt(i + 1); [chars[i], chars[j]] = [chars[j], chars[i]] }
  return chars.join('')
}
const makeOtp = () => String(randInt(1000000)).padStart(6, '0')
const setEditPw = (val) => { edit.admin_password = val; edit.admin_password_confirmation = val }
const setSinglePw = (val) => { adminForm.password = val; adminForm.password_confirmation = val }
const generateEditSecrets = () => { setEditPw(makePassword()); edit.admin_fixed_otp = makeOtp() }

async function copyCreds(username, email, password, otp) {
  const lines = [
    `Rehab: ${r.value?.name || ''}`,
    `Login URL: ${window.location.origin}/login`,
    username ? `Username: ${username}` : null,
    email ? `Email: ${email}` : null,
    password ? `Password: ${password}` : null,
    otp ? `2FA Code: ${otp}` : null,
  ].filter(Boolean).join('\n')
  try {
    await navigator.clipboard.writeText(lines)
    toast.add({ severity: 'success', summary: 'Copied', detail: 'Credentials copied to clipboard.', life: 2500 })
  } catch {
    toast.add({ severity: 'warn', summary: 'Copy manually', detail: 'Clipboard permission denied.', life: 3000 })
  }
}

const load = async () => { r.value = (await http.get(`/platform/rehabs/${route.params.id}`)).data }
function openEdit() {
  const primaryAdmin = r.value.admins?.[0] || null
  editAdminName.value = primaryAdmin?.name || ''
  Object.assign(edit, {
    name: r.value.name, name_ne: r.value.name_ne, email: r.value.email, phone: r.value.phone, pan_vat_number: r.value.pan_vat_number, address: r.value.address,
    admin_id: primaryAdmin?.id || null,
    admin_username: primaryAdmin?.username || '',
    admin_email: primaryAdmin?.email || '',
    admin_password: '',
    admin_password_confirmation: '',
    admin_fixed_otp: '',
    must_change_password: !!primaryAdmin?.must_change_password,
  })
  errors.value = {}; showEdit.value = true
}
async function run(fn, after) { busy.value = true; errors.value = {}; try { const res = await fn(); toast.add({ severity: 'success', summary: 'Done', detail: res.message, life: 4000 }); after?.(res); await load() } catch (e) { errors.value = e.errors } finally { busy.value = false } }
const save = () => run(() => http.put(`/platform/rehabs/${r.value.id}`, edit), () => {
  showEdit.value = false
  if (edit.admin_password || edit.admin_fixed_otp) {
    updatedCreds.value = { loginUrl: `${window.location.origin}/login`, username: edit.admin_username, email: edit.admin_email, password: edit.admin_password, otp: edit.admin_fixed_otp }
    showUpdatedCreds.value = true
  }
})
function openEditAdmin(a) {
  adminTarget.value = a
  Object.assign(adminForm, {
    username: a.username || '', email: a.email || '',
    password: '', password_confirmation: '', fixed_otp: '',
    must_change_password: !!a.must_change_password,
  })
  errors.value = {}; showEditAdmin.value = true
}
const saveEditAdmin = () => run(() => http.put(`/platform/rehabs/${r.value.id}/admins/${adminTarget.value.id}`, adminForm), () => {
  showEditAdmin.value = false
  if (adminForm.password || adminForm.fixed_otp) {
    updatedCreds.value = { loginUrl: `${window.location.origin}/login`, username: adminForm.username, email: adminForm.email, password: adminForm.password, otp: adminForm.fixed_otp }
    showUpdatedCreds.value = true
  }
})
const suspendType = ref('payment')
const suspendTypes = [
  { v: 'payment', t: 'Hold until the subscription is paid', d: 'Temporary. Resume with one click, or tick "payment received" when you renew the subscription.' },
  { v: 'other', t: 'Suspend for another reason', d: 'For any other problem. A reason is required.' },
]
function openSuspend() { suspendType.value = 'payment'; reason.value = ''; errors.value = {}; showSuspend.value = true }
const setStatus = (status) => run(() => http.put(`/platform/rehabs/${r.value.id}/status`, status === 'active' ? { status } : { status, type: suspendType.value, reason: reason.value }), () => { showSuspend.value = false; reason.value = '' })
const showOtp = ref(false); const otpUser = ref(null); const otpCode = ref('')
function generateOtpCode() {
  const n = window.crypto?.getRandomValues ? window.crypto.getRandomValues(new Uint32Array(1))[0] % 1000000 : Math.floor(Math.random() * 1000000)
  otpCode.value = String(n).padStart(6, '0')
}
function openOtp(a) { otpUser.value = a; otpCode.value = ''; errors.value = {}; showOtp.value = true }
const saveOtp = () => run(() => http.put(`/platform/rehabs/${r.value.id}/admins/${otpUser.value.id}/fixed-otp`, { code: otpCode.value.trim() || null }), () => (showOtp.value = false))
function openReset(a) { resetUser.value = a; pw.password = ''; pw.password_confirmation = ''; errors.value = {}; showReset.value = true }
const reset = () => run(() => http.put(`/platform/rehabs/${r.value.id}/admins/${resetUser.value.id}/reset`, pw), () => (showReset.value = false))
const sub = computed(() => r.value?.subscription || {})
const list = ref('staff'); const listsEl = ref(null)
const scrollToLists = () => nextTick(() => listsEl.value?.scrollIntoView({ behavior: 'smooth' }))
const showSub = ref(false)
const subForm = reactive({ resume: true, subscription_plan: '', subscription_fee: null, subscription_starts_at: '', subscription_expires_at: '', subscription_due_at: '', subscription_notes: '' })
// Server sends ISO time with the Nepal offset; the first 16 characters are the wall-clock time the input needs.
const toInput = (iso) => (iso ? String(iso).slice(0, 16) : '')
const toServer = (v) => (v ? v.replace('T', ' ') : null)
function openSub() {
  Object.assign(subForm, {
    resume: true,
    subscription_plan: sub.value.plan || '', subscription_fee: sub.value.fee !== null && sub.value.fee !== undefined ? Number(sub.value.fee) : null,
    subscription_starts_at: toInput(sub.value.starts_at), subscription_expires_at: toInput(sub.value.expires_at),
    subscription_due_at: toInput(sub.value.due_at), subscription_notes: sub.value.notes || '',
  })
  errors.value = {}; showSub.value = true
}
const saveSub = () => run(() => http.put(`/platform/rehabs/${r.value.id}/subscription`, {
  ...subForm,
  subscription_starts_at: toServer(subForm.subscription_starts_at), subscription_expires_at: toServer(subForm.subscription_expires_at), subscription_due_at: toServer(subForm.subscription_due_at),
}), () => (showSub.value = false))
onMounted(load)
</script>
