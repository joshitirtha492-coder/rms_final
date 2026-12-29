import { defineStore } from 'pinia'
import http from '@/api/http'

// Unread help-center count for the signed-in user, refreshed every minute while the tab is visible.
// Rehab users: tickets with a support reply they have not opened. Platform owner: tickets with news from a rehab.
const EVERY_MS = 60000

export const useSupport = defineStore('support', {
  state: () => ({ unread: 0, platform: false, timer: null, onNew: null }),
  actions: {
    start(platform, onNew) {
      this.stop()
      this.platform = platform
      this.onNew = onNew
      this.refresh(true)
      this.timer = setInterval(() => { if (document.visibilityState === 'visible') this.refresh() }, EVERY_MS)
      document.addEventListener('visibilitychange', this.onVisible)
    },
    stop() {
      if (this.timer) clearInterval(this.timer)
      this.timer = null
      document.removeEventListener('visibilitychange', this.onVisible)
    },
    onVisible() { if (document.visibilityState === 'visible') useSupport().refresh() },
    async refresh(silent = false) {
      try {
        const r = await http.get(this.platform ? '/platform/support/summary' : '/support/unread')
        const n = this.platform ? r.data.unread : r.data.count
        if (!silent && n > this.unread && this.onNew) this.onNew(n)
        this.unread = n
      } catch { /* badge only; ignore network blips */ }
    },
  },
})

/** A random key sent with each new ticket/reply, so a double click or retry never posts twice. */
export function newKey() {
  if (window.crypto?.randomUUID) return window.crypto.randomUUID()
  const a = new Uint8Array(16); window.crypto.getRandomValues(a)
  return Array.from(a, (b) => b.toString(16).padStart(2, '0')).join('')
}
