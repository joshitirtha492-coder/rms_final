<template>
  <div class="space-y-6">
    <div>
      <h1 class="page-title">My profile & security</h1>
      <p class="page-sub">
        <span v-if="auth.user?.username" class="font-mono text-slate-700 mr-1">@{{ auth.user.username }}</span>
        <span v-if="auth.user?.username && auth.user?.email">· </span>{{ auth.user?.email || '' }}
        <span v-if="auth.user?.staff_code">· {{ auth.user.staff_code }}</span>
      </p>
    </div>
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card card-pad">
        <div class="section-title mb-4"><i class="pi pi-user text-teal-600" /> Profile & login username</div>
        <form class="space-y-4" autocomplete="off" @submit.prevent="save">
          <div>
            <label class="field-label">Full name</label>
            <InputText v-model="form.name" :invalid="!!errors.name" />
            <p v-if="errors.name" class="field-error">{{ errors.name[0] }}</p>
          </div>
          <div class="grid sm:grid-cols-2 gap-3">
            <div>
              <label class="field-label">Login username</label>
              <InputText v-model="form.username" placeholder="e.g. admin" class="font-mono" :invalid="!!errors.username" />
              <p v-if="errors.username" class="field-error">{{ errors.username[0] }}</p>
            </div>
            <div>
              <label class="field-label">Email</label>
              <InputText v-model="form.email" type="email" placeholder="you@gmail.com" :invalid="!!errors.email" />
              <p v-if="errors.email" class="field-error">{{ errors.email[0] }}</p>
            </div>
          </div>
          <div class="grid sm:grid-cols-2 gap-3">
            <div><label class="field-label">Phone</label><InputText v-model="form.phone" /></div>
            <div><label class="field-label">Language</label><Select v-model="form.locale" :options="[{ l: 'English', v: 'en' }, { l: 'नेपाली', v: 'ne' }]" optionLabel="l" optionValue="v" /></div>
          </div>
          <label v-if="auth.isStaff" class="flex items-center gap-2 text-sm"><Checkbox v-model="form.notify_new_patient" binary /> Email me when a new patient is registered</label>
          <Button type="submit" label="Save profile" :loading="busy" />
        </form>
      </div>
      <div class="card card-pad">
        <div class="section-title mb-4"><i class="pi pi-lock text-teal-600" /> Password</div>
        <ChangePassword />
      </div>
      <div v-if="auth.isPlatform" class="card card-pad lg:col-span-2">
        <PlatformMailSettings />
      </div>
      <div class="card card-pad lg:col-span-2">
        <div class="section-title mb-1"><i class="pi pi-mobile text-teal-600" /> Two-factor authentication</div>
        <p class="text-sm text-slate-500 mb-4">
          <template v-if="auth.user?.security.two_factor_enabled">
            On · {{ auth.user.security.recovery_codes_left }} recovery codes left
            <span v-if="auth.user?.security.fixed_code_set"> · Permanent 6-digit code enabled</span>.
          </template>
          <template v-else>Add a second step to your sign-in with an authenticator app or permanent 6-digit code below.</template>
        </p>
        <TwoFactorSetup v-if="!auth.user?.security.two_factor_enabled" />
        <Tag v-else severity="success" value="Protected" icon="pi pi-check" />
      </div>
      <div v-if="auth.user?.security.two_factor_required" class="card card-pad lg:col-span-2">
        <div class="section-title mb-1"><i class="pi pi-key text-teal-600" /> Permanent 2FA code (Gmail OTP / Manual fallback)</div>
        <FixedCodeSetup />
      </div>
    </div>
  </div>
</template>
<script setup>
import { reactive, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Checkbox from 'primevue/checkbox'
import Tag from 'primevue/tag'
import { useToast } from 'primevue/usetoast'
import ChangePassword from '@/components/ChangePassword.vue'
import TwoFactorSetup from '@/components/TwoFactorSetup.vue'
import FixedCodeSetup from '@/components/FixedCodeSetup.vue'
import PlatformMailSettings from '@/components/PlatformMailSettings.vue'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'

const auth = useAuth(); const toast = useToast()
const form = reactive({
  name: auth.user.name,
  username: auth.user.username || '',
  email: auth.user.email || '',
  phone: auth.user.phone,
  locale: auth.user.locale,
  notify_new_patient: auth.user.notify_new_patient,
})
const errors = ref({})
const busy = ref(false)
async function save() {
  busy.value = true; errors.value = {}
  try {
    const r = await http.put('/profile', form)
    auth.setUser(r.data)
    form.username = r.data.username || ''
    form.email = r.data.email || ''
    toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 3000 })
  } catch (e) {
    errors.value = e.errors || {}
    toast.add({ severity: 'error', summary: 'Not saved', detail: e.message, life: 4000 })
  } finally { busy.value = false }
}
</script>
