<template>
  <div class="otp-boxes flex justify-center" :class="{ 'otp-invalid': invalid }">
    <InputOtp
      :modelValue="modelValue"
      :length="6"
      integerOnly
      :invalid="invalid"
      :disabled="disabled"
      aria-label="6-digit code"
      @update:modelValue="update"
    />
  </div>
</template>

<script setup>
// Six separate boxes for an authenticator code. Typing, backspace, arrows and pasting a whole code all work.
// Emits `complete` once all six digits are filled, so forms can submit without an extra click.
import { nextTick, onMounted } from 'vue'
import InputOtp from 'primevue/inputotp'

const props = defineProps({ modelValue: { type: String, default: '' }, invalid: Boolean, disabled: Boolean, autofocus: Boolean })
const emit = defineEmits(['update:modelValue', 'complete'])

function update(v) {
  const digits = String(v ?? '').replace(/\D/g, '').slice(0, 6)
  emit('update:modelValue', digits)
  if (digits.length === 6) emit('complete', digits)
}
onMounted(async () => {
  if (!props.autofocus) return
  await nextTick()
  document.querySelector('.otp-boxes input')?.focus()
})
</script>

<style>
.otp-boxes .p-inputotp { gap: .55rem; }
.otp-boxes .p-inputotp-input {
  width: 3rem; height: 3.5rem; font-size: 1.45rem; font-weight: 600; text-align: center;
  border-radius: .85rem; color: #0f172a;
}
@media (max-width: 380px) { .otp-boxes .p-inputotp-input { width: 2.5rem; height: 3rem; font-size: 1.2rem; } }
</style>
