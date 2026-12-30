import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '@/stores/auth'

const rehab = (path, name, component, perm) => ({ path, name, component, meta: { area: 'rehab', perm } })

const routes = [
  { path: '/login', name: 'login', component: () => import('@/views/LoginView.vue'), meta: { guest: true } },
  { path: '/forgot-password', name: 'forgot', component: () => import('@/views/ForgotPasswordView.vue'), meta: { guest: true } },
  { path: '/reset-password', name: 'reset', component: () => import('@/views/ResetPasswordView.vue'), meta: { guest: true } },
  { path: '/secure-account', name: 'secure-account', component: () => import('@/views/SecureAccountView.vue'), meta: { auth: true } },
  {
    path: '/platform',
    component: () => import('@/layouts/AppLayout.vue'),
    meta: { auth: true, area: 'platform' },
    children: [
      { path: '', name: 'platform-dashboard', component: () => import('@/views/platform/PlatformDashboard.vue') },
      { path: 'rehabs', name: 'platform-rehabs', component: () => import('@/views/platform/RehabsView.vue') },
      { path: 'rehabs/:id', name: 'platform-rehab', component: () => import('@/views/platform/RehabDetailView.vue') },
      { path: 'staff', name: 'platform-staff', component: () => import('@/views/platform/PlatformStaffView.vue') },
      { path: 'patients', name: 'platform-patients', component: () => import('@/views/platform/PlatformPatientsView.vue') },
      { path: 'support', name: 'platform-support', component: () => import('@/views/support/SupportListView.vue') },
      { path: 'support/:id(\\d+)', name: 'platform-support-ticket', component: () => import('@/views/support/SupportTicketView.vue') },
      { path: 'audit', name: 'platform-audit', component: () => import('@/views/platform/PlatformAuditView.vue') },
      { path: 'profile', name: 'platform-profile', component: () => import('@/views/ProfileView.vue') },
    ],
  },
  {
    path: '/',
    component: () => import('@/layouts/AppLayout.vue'),
    meta: { auth: true, area: 'rehab' },
    children: [
      { path: '', name: 'home', component: () => import('@/views/rehab/HomeRedirect.vue') },
      rehab('support', 'support', () => import('@/views/support/SupportListView.vue')),
      rehab('support/:id(\\d+)', 'support-ticket', () => import('@/views/support/SupportTicketView.vue')),
      rehab('dashboard', 'dashboard', () => import('@/views/rehab/DashboardView.vue')),
      { path: 'attendance', component: () => import('@/views/rehab/AttendanceView.vue') },
      { path: 'clean-dates', component: () => import('@/views/rehab/CleanDateChartView.vue') },
      { path: 'expenses/credit', component: () => import('@/views/finance/CreditExpensesView.vue') },
      rehab('patients', 'patients', () => import('@/views/rehab/PatientsView.vue'), ['patients.view']),
      rehab('patients/new', 'patient-new', () => import('@/views/rehab/PatientFormView.vue'), ['patients.manage']),
      rehab('patients/returning', 'patient-returning', () => import('@/views/rehab/ReturningPatientView.vue'), ['patients.view', 'patients.manage']),
      rehab('patients/:id', 'patient', () => import('@/views/rehab/PatientProfileView.vue'), ['patients.view', 'patients.manage']),
      rehab('patients/:id/edit', 'patient-edit', () => import('@/views/rehab/PatientFormView.vue'), ['patients.manage']),
      rehab('patients/:id/print', 'patient-print', () => import('@/views/rehab/PatientPrintView.vue'), ['patients.view', 'patients.manage']),
      rehab('patients/:id/discharge/:admissionId', 'patient-discharge', () => import('@/views/rehab/DischargePrintView.vue'), ['patients.view', 'patients.manage']),
      rehab('admissions', 'admissions', () => import('@/views/rehab/AdmissionHistoryView.vue'), ['patients.view']),
      rehab('accounts', 'accounts', () => import('@/views/finance/AccountsView.vue'), ['accounts.view', 'accounts.manage']),
      rehab('accounts/:id', 'account', () => import('@/views/finance/AccountsView.vue'), ['accounts.view', 'accounts.manage']),
      rehab('expenses', 'expenses', () => import('@/views/finance/ExpensesView.vue'), ['expenses.view', 'expenses.manage']),
      rehab('staff', 'staff', () => import('@/views/rehab/StaffView.vue'), ['staff.manage']),
      rehab('shareholders', 'shareholders', () => import('@/views/rehab/ShareholdersView.vue'), ['staff.manage']),
      rehab('roles', 'roles', () => import('@/views/rehab/RolesView.vue'), ['roles.manage']),
      rehab('settings', 'settings', () => import('@/views/rehab/SettingsView.vue'), ['settings.manage']),
      rehab('audit', 'audit', () => import('@/views/rehab/AuditView.vue'), ['audit.view']),
      rehab('profile', 'profile', () => import('@/views/ProfileView.vue')),
      rehab('no-access', 'no-access', () => import('@/views/rehab/NoAccessView.vue')),
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes, scrollBehavior: () => ({ top: 0 }) })

router.beforeEach(async (to) => {
  const auth = useAuth()
  if (!auth.loaded) await auth.fetch()
  const u = auth.user
  if (to.meta.guest) return u ? (u.type === 'platform' ? '/platform' : '/') : true
  if (!to.matched.some((r) => r.meta.auth)) return true
  if (!u) return { name: 'login', query: to.fullPath !== '/' ? { next: to.fullPath } : {} }
  if (auth.needsSecurity && to.name !== 'secure-account') return { name: 'secure-account' }
  const area = to.matched.find((r) => r.meta.area)?.meta.area
  if (area === 'platform' && u.type !== 'platform') return '/'
  if (area === 'rehab' && u.type === 'platform') return '/platform'
  if (to.meta.perm && !auth.can(...to.meta.perm)) return { name: 'no-access' }
  return true
})

export default router
