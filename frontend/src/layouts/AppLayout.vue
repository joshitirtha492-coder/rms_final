<template>
  <div class="min-h-screen flex">
    <!-- Sidebar -->
    <aside
      :class="['fixed inset-y-0 left-0 z-40 w-[264px] bg-slate-900 text-slate-300 flex flex-col transition-transform duration-200 lg:translate-x-0', open ? 'translate-x-0' : '-translate-x-full']"
    >
      <div class="h-16 flex items-center gap-3 px-5 border-b border-white/5">
        <img v-if="auth.rehab?.logo_url" :src="auth.rehab.logo_url" class="w-9 h-9 rounded-lg object-cover bg-white" alt="" />
        <div v-else class="w-9 h-9 rounded-xl bg-gradient-to-br from-teal-400 to-emerald-600 grid place-items-center text-white shadow-lg shadow-teal-900/40">
          <i class="pi pi-heart-fill text-sm" />
        </div>
        <div class="min-w-0">
          <div class="text-white font-semibold text-[13.5px] leading-tight truncate">{{ auth.isPlatform ? 'Platform Console' : brand.name || auth.rehab?.name }}</div>
          <div class="text-[11px] text-slate-400 truncate">{{ auth.isPlatform ? 'Rehabilitation Management System' : brand.tagline || 'Rehabilitation Management' }}</div>
        </div>
      </div>

      <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-6">
        <div v-for="group in menu" :key="group.title">
          <div class="px-3 mb-2 text-[10.5px] font-semibold uppercase tracking-[.12em] text-slate-500">{{ group.title }}</div>
          <router-link
            v-for="item in group.items"
            :key="item.to"
            :to="item.to"
            @click="open = false"
            class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-[13.5px] transition-colors"
            :class="isActive(item) ? 'bg-teal-500/15 text-white' : 'hover:bg-white/5 hover:text-white'"
          >
            <i :class="['pi', item.icon, 'text-[15px]', isActive(item) ? 'text-teal-300' : 'text-slate-400 group-hover:text-slate-200']" />
            <span class="flex-1">{{ item.label }}</span>
            <span v-if="item.badge" class="min-w-[1.25rem] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-semibold grid place-items-center">{{ item.badge > 99 ? '99+' : item.badge }}</span>
            <span v-else-if="isActive(item)" class="w-1.5 h-1.5 rounded-full bg-teal-300" />
          </router-link>
        </div>
      </nav>

      <div class="p-3 border-t border-white/5">
        <div class="flex items-center gap-3 px-2 py-2">
          <div class="w-9 h-9 rounded-full bg-slate-700 grid place-items-center text-white text-xs font-semibold">{{ initials(auth.user?.name) }}</div>
          <div class="min-w-0 flex-1">
            <div class="text-white text-[13px] font-medium truncate">{{ auth.user?.name }}</div>
            <div class="text-[11px] text-slate-400 truncate">{{ roleLabel }}</div>
          </div>
        </div>
      </div>
    </aside>
    <div v-if="open" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-30 lg:hidden" @click="open = false" />

    <!-- Main -->
    <div class="flex-1 lg:pl-[264px] min-w-0 relative">
      <div v-if="brand.watermark_url" class="pointer-events-none fixed inset-0 lg:left-[264px] z-0" :style="watermarkStyle" aria-hidden="true" />
      <header class="sticky top-0 z-20 h-16 bg-white/80 backdrop-blur border-b border-slate-200/70 flex items-center gap-3 px-4 md:px-8">
        <button class="lg:hidden w-10 h-10 rounded-xl hover:bg-slate-100 grid place-items-center" @click="open = true" aria-label="Open menu">
          <i class="pi pi-bars" />
        </button>
        <div class="hidden md:flex items-center gap-2 text-sm text-slate-500">
          <i class="pi pi-calendar text-xs" />
          <span>{{ todayBs }}</span><span class="text-slate-300">•</span><span>{{ todayAd }}</span>
        </div>
        <div class="flex-1" />
        <router-link v-if="auth.can('patients.manage')" to="/patients/new" class="hidden sm:inline-flex">
          <Button label="Register patient" icon="pi pi-user-plus" size="small" />
        </router-link>
        <router-link :to="auth.isPlatform ? '/platform/support' : '/support'" class="relative w-10 h-10 rounded-xl hover:bg-slate-100 grid place-items-center text-slate-600"
          :aria-label="support.unread ? `Support: ${support.unread} new` : 'Help & support'" :title="support.unread ? `${support.unread} ticket(s) with news` : 'Help & support'">
          <i :class="['pi', support.unread ? 'pi-bell' : 'pi-question-circle']" />
          <span v-if="support.unread" class="absolute top-1 right-1 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-rose-500 text-white text-[10px] font-semibold grid place-items-center">{{ support.unread > 9 ? '9+' : support.unread }}</span>
        </router-link>
        <LanguageSwitch />
        <button class="flex items-center gap-2 pl-2 pr-3 h-10 rounded-xl hover:bg-slate-100" @click="(e) => userMenu.toggle(e)">
          <div class="w-8 h-8 rounded-full bg-gradient-to-br from-teal-500 to-emerald-600 text-white grid place-items-center text-xs font-semibold">{{ initials(auth.user?.name) }}</div>
          <i class="pi pi-angle-down text-xs text-slate-500" />
        </button>
        <Menu ref="userMenu" :model="userItems" popup />
      </header>

      <main class="relative z-10 p-4 md:p-8 max-w-[1400px] mx-auto">
        <router-view v-slot="{ Component }">
          <transition name="fade" mode="out-in"><component :is="Component" :key="route.fullPath" /></transition>
        </router-view>
      </main>
    </div>
  </div>
</template>

<script setup>
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { useAuth } from '@/stores/auth'
import { useSupport } from '@/stores/support'
import { useToast } from 'primevue/usetoast'
import { bsLong, date, today, initials } from '@/utils/format'

const auth = useAuth()
const support = useSupport()
const toast = useToast()
// Unread help-center badge; a toast pops up when something new arrives while the app is open.
onMounted(() => support.start(auth.isPlatform, () => toast.add({
  severity: 'info', summary: auth.isPlatform ? 'New support activity' : 'Support replied to your ticket',
  detail: 'Open Help & support to read it.', life: 6000,
})))
onBeforeUnmount(() => support.stop())
const route = useRoute()
const router = useRouter()
const open = ref(false)
const userMenu = ref()
const todayAd = date(today())
const todayBs = bsLong(today())

const brand = computed(() => auth.rehab?.branding || {})
const watermarkStyle = computed(() => {
  const b = brand.value
  const pos = { center: 'center', 'top-left': 'left 24px top 88px', 'top-right': 'right 24px top 88px', 'bottom-left': 'left 24px bottom 24px', 'bottom-right': 'right 24px bottom 24px' }[b.watermark_position] || 'center'
  return { backgroundImage: `url(${b.watermark_url})`, backgroundRepeat: 'no-repeat', backgroundPosition: pos, backgroundSize: `${b.watermark_size || 320}px auto`, opacity: b.watermark_opacity || 0.06 }
})

const roleLabel =computed(() => (auth.isPlatform ? 'Platform administrator' : auth.user?.roles?.join(', ') || 'Staff'))

const menu = computed(() => {
  if (auth.isPlatform) {
    return [
      { title: 'Platform', items: [
        { to: '/platform', label: 'Overview', icon: 'pi-chart-bar', exact: true },
        { to: '/platform/rehabs', label: 'Rehabs', icon: 'pi-building' },
        { to: '/platform/staff', label: 'Staff', icon: 'pi-id-card' },
        { to: '/platform/patients', label: 'Patients', icon: 'pi-users' },
        { to: '/platform/support', label: 'Support inbox', icon: 'pi-inbox', badge: support.unread },
        { to: '/platform/audit', label: 'Activity log', icon: 'pi-history' },
      ] },
    ]
  }
  const groups = [
    { title: 'Overview', items: [{ to: '/dashboard', label: 'Dashboard', icon: 'pi-th-large' }, { to: '/attendance', label: 'Attendance Report', icon: 'pi-calendar-plus' }, { to: '/clean-dates', label: 'Clean Date Chart', icon: 'pi-heart' }] },
    { title: 'Patient registration', items: [
      { to: '/patients/new', label: 'Register patient', icon: 'pi-user-plus', perm: ['patients.manage'] },
      { to: '/patients/returning', label: 'Returning patient', icon: 'pi-replay', perm: ['patients.view', 'patients.manage'] },
      { to: '/patients', label: 'Patient records', icon: 'pi-folder', perm: ['patients.view'], exclude: ['/patients/new', '/patients/returning'] },
      { to: '/admissions', label: 'Admission history', icon: 'pi-history', perm: ['patients.view'] },
    ] },
    { title: 'Finance', items: [
      { to: '/accounts', label: 'Patient accounts', icon: 'pi-wallet', perm: ['accounts.view', 'accounts.manage'] },
      { to: '/expenses', label: 'Cash Expenses', icon: 'pi-receipt', perm: ['expenses.view', 'expenses.manage'] },
      { to: '/expenses/credit', label: 'Credit Expenses', icon: 'pi-shopping-bag', perm: ['expenses.view', 'expenses.manage'] },
    ] },
    { title: 'Administration', items: [
      { to: '/staff', label: 'Staff', icon: 'pi-id-card', perm: ['staff.manage'] },
      { to: '/shareholders', label: 'Shareholders', icon: 'pi-chart-pie', perm: ['staff.manage'] },
      { to: '/roles', label: 'Roles & permissions', icon: 'pi-shield', perm: ['roles.manage'] },
      { to: '/settings', label: 'Settings', icon: 'pi-cog', perm: ['settings.manage'] },
      { to: '/audit', label: 'Audit log', icon: 'pi-list', perm: ['audit.view'] },
    ] },
    { title: 'Help', items: [{ to: '/support', label: 'Help & support', icon: 'pi-question-circle', badge: support.unread }] },
  ]
  return groups
    .map((g) => ({ ...g, items: g.items.filter((i) => !i.perm || auth.can(...i.perm)) }))
    .filter((g) => g.items.length)
})

function isActive(item) {
  if (item.exclude?.some((m) => route.path === m || route.path.startsWith(m + '/'))) return false
  return item.exact ? route.path === item.to : route.path === item.to || route.path.startsWith(item.to + '/')
}

const userItems = [
  { label: 'My account & password', icon: 'pi pi-user', command: () => router.push(auth.isPlatform ? '/platform/profile' : '/profile') },
  { separator: true },
  { label: 'Sign out', icon: 'pi pi-sign-out', command: async () => { await auth.logout(); router.push('/login') } },
]
</script>
