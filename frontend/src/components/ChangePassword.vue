<template>
  <form class="space-y-4 max-w-md" @submit.prevent="submit">
    <div><label class="field-label">Current password</label><Password v-model="form.current_password" :feedback="false" toggleMask :invalid="!!errors.current_password" />
      <p v-if="errors.current_password" class="field-error">{{ errors.current_password[0] }}</p></div>
    <div><label class="field-label">New password</label><Password v-model="form.password" toggleMask :invalid="!!errors.password" />
      <p v-if="errors.password" class="field-error">{{ errors.password[0] }}</p>
      <p v-else class="text-xs text-slate-500 mt-1">9+ characters with upper & lower case, a number and a symbol.</p></div>
    <div><label class="field-label">Confirm new password</label><Password v-model="form.password_confirmation" :feedback="false" toggleMask /></div>
    <Button type="submit" label="Change password" :loading="busy" />
  </form>
</template>
<script setup>
import { reactive, ref } from 'vue'
import Button from 'primevue/button'
import Password from 'primevue/password'
import { useToast } from 'primevue/usetoast'
import http from '@/api/http'
import { useAuth } from '@/stores/auth'
const emit = defineEmits(['done'])
const auth = useAuth(); const toast = useToast()
const form = reactive({ current_password: '', password: '', password_confirmation: '' })
const errors = ref({}); const busy = ref(false)
async function submit() {
  busy.value = true; errors.value = {}
  try {
    const r = await http.put('/profile/password', form)
    auth.setUser(r.data); toast.add({ severity: 'success', summary: 'Password changed', detail: r.message, life: 3500 })
    Object.assign(form, { current_password: '', password: '', password_confirmation: '' }); emit('done')
  } catch (e) { errors.value = e.errors } finally { busy.value = false }
}
</script>
