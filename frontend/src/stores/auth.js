import { defineStore } from 'pinia'
import http from '@/api/http'

export const useAuth = defineStore('auth', {
  state: () => ({ user: null, loaded: false }),
  getters: {
    isPlatform: (s) => s.user?.type === 'platform',
    isStaff: (s) => s.user?.type === 'staff',
    needsSecurity: (s) => !!s.user && (s.user.security.must_change_password || (s.user.security.two_factor_required && !s.user.security.two_factor_enabled)),
    rehab: (s) => s.user?.rehab,
  },
  actions: {
    can(...perms) {
      const p = this.user?.permissions || []
      return perms.some((x) => p.includes(x))
    },
    async fetch() {
      try {
        const r = await http.get('/auth/me')
        this.user = r.data
      } catch {
        this.user = null
      } finally {
        this.loaded = true
      }
    },
    setUser(u) { this.user = u; this.loaded = true },
    async logout() {
      try { await http.post('/auth/logout') } catch { /* already signed out */ }
      this.user = null
    },
  },
})
