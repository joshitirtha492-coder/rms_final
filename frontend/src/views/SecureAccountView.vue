<template>
  <div class="relative min-h-screen bg-slate-50 flex items-center justify-center p-6">
    <div class="absolute top-4 right-4 sm:top-6 sm:right-6"><LanguageSwitch /></div>
    <div class="w-full max-w-2xl">
      <div class="flex items-center gap-3 mb-6">
        <div class="w-11 h-11 rounded-2xl bg-teal-600 text-white grid place-items-center"><i class="pi pi-shield" /></div>
        <div><h1 class="page-title">Secure your account</h1><p class="page-sub">Two quick steps before you start, {{ auth.user?.name }}.</p></div>
      </div>
      <div class="space-y-4">
        <div class="card card-pad">
          <div class="flex items-center gap-3 mb-4">
            <span :class="['w-7 h-7 rounded-full grid place-items-center text-xs font-semibold', s.must_change_password ? 'bg-teal-600 text-white' : 'bg-emerald-100 text-emerald-700']">
              <i v-if="!s.must_change_password" class="pi pi-check text-xs" /><template v-else>1</template></span>
            <div class="section-title">Replace your temporary password</div>
          </div>
          <ChangePassword v-if="s.must_change_password" />
          <p v-else class="text-sm text-emerald-700">Done.</p>
        </div>
        <div v-if="s.two_factor_required" class="card card-pad" :class="s.must_change_password && 'opacity-50 pointer-events-none'">
          <div class="flex items-center gap-3 mb-4">
            <span :class="['w-7 h-7 rounded-full grid place-items-center text-xs font-semibold', !s.two_factor_enabled ? 'bg-teal-600 text-white' : 'bg-emerald-100 text-emerald-700']">
              <i v-if="s.two_factor_enabled" class="pi pi-check text-xs" /><template v-else>2</template></span>
            <div class="section-title">Turn on two-factor authentication (required for administrators)</div>
          </div>
          <TwoFactorSetup @done="finish" />
          <details class="mt-5 rounded-xl border border-slate-200 p-4">
            <summary class="cursor-pointer text-sm font-medium text-slate-700">No authenticator app? Set a permanent 6-digit code instead</summary>
            <div class="mt-3"><FixedCodeSetup @done="finish" /></div>
          </details>
        </div>
        <div class="flex justify-between items-center">
          <button class="text-sm text-slate-500 hover:text-slate-700" @click="signOut"><i class="pi pi-sign-out text-xs" /> Sign out</button>
          <Button v-if="!auth.needsSecurity" label="Continue" icon="pi pi-arrow-right" iconPos="right" @click="finish" />
        </div>
      </div>
    </div>
  </div>
</template>
<script setup>
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import ChangePassword from '@/components/ChangePassword.vue'
import TwoFactorSetup from '@/components/TwoFactorSetup.vue'
import FixedCodeSetup from '@/components/FixedCodeSetup.vue'
import { useAuth } from '@/stores/auth'
const auth = useAuth(); const router = useRouter()
const s = computed(() => auth.user?.security || {})
function finish() { if (!auth.needsSecurity) router.push(auth.isPlatform ? '/platform' : '/') }
async function signOut() { await auth.logout(); router.push('/login') }
</script>
