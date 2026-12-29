<template>
  <div class="min-h-screen bg-white lg:grid lg:grid-cols-[65fr_35fr]">
    <!-- Left 65%: the whole photo stretched to fill this side exactly (nothing cropped). On phones it keeps
         its natural shape above the form. -->
    <div class="relative overflow-hidden lg:min-h-screen">
      <img :src="bg" alt="Recover, Rehabilitate and Regenerate — Together for a Healthier, Drug-Free and Hopeful Life"
           class="block w-full h-auto lg:absolute lg:inset-0 lg:h-full lg:object-fill" />
    </div>

    <!-- Right side: space for the login box -->
    <div class="relative flex items-center justify-center px-6 py-10 sm:px-10 lg:min-h-screen bg-white">
      <div class="absolute top-4 right-4 sm:top-6 sm:right-6 z-20"><slot name="corner"><LanguageSwitch /></slot></div>
      <div class="w-full max-w-[400px]">
        <div class="text-center mb-7">
          <div class="mx-auto w-14 h-14 rounded-2xl bg-gradient-to-br from-teal-500 to-emerald-600 text-white grid place-items-center shadow-lg shadow-teal-900/30">
            <i class="pi pi-heart-fill text-xl" />
          </div>
          <h1 class="mt-4 text-[22px] font-semibold tracking-tight text-slate-900">Rehabilitation Management System</h1>
          <p v-if="i18n.lang !== 'ne'" class="text-sm text-slate-500" translate="no">पुनर्स्थापना व्यवस्थापन प्रणाली</p>
          <p class="mt-3 text-[13.5px] italic font-medium text-teal-700">Together for a Healthier, Drug-Free and Hopeful Life</p>
        </div>
        <slot />
        <p class="mt-8 text-center text-[11.5px] text-slate-400">
          <i class="pi pi-shield text-[10px] mr-1" />Protected with role-based access, two-factor sign-in and a full audit trail.
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import bg from '@/assets/login-bg.jpg'
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { i18n } from '@/i18n'
</script>
