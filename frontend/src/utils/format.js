import bs from '@/data/bs-calendar.json'

// Nepali-style grouping: 1,00,000.00
export function npr(v, withSymbol = true) {
  const n = Number(v || 0)
  const neg = n < 0
  const [i, d] = Math.abs(n).toFixed(2).split('.')
  const last3 = i.slice(-3)
  const rest = i.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',')
  const out = (rest ? rest + ',' : '') + last3 + '.' + d
  return (neg ? '-' : '') + (withSymbol ? 'Rs. ' : '') + out
}

const ANCHOR = Date.UTC(1913, 3, 14)
export function adToBs(ad) {
  if (!ad) return ''
  const [y, m, d] = String(ad).slice(0, 10).split('-').map(Number)
  let diff = Math.round((Date.UTC(y, m - 1, d) - ANCHOR) / 86400000)
  if (diff < 0) return ''
  for (const year of Object.keys(bs)) {
    const months = bs[year]
    const total = months.reduce((a, b) => a + b, 0)
    if (diff >= total) { diff -= total; continue }
    for (let i = 0; i < 12; i++) {
      if (diff < months[i]) return `${year}-${String(i + 1).padStart(2, '0')}-${String(diff + 1).padStart(2, '0')}`
      diff -= months[i]
    }
  }
  return ''
}

export function bsToAd(bsDate) {
  const clean = String(bsDate || '').trim().replace(/[/.]/g, '-')
  const m = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(clean)
  if (!m) return ''
  const [y, mo, d] = [+m[1], +m[2], +m[3]]
  if (!bs[y] || mo < 1 || mo > 12 || d < 1 || d > bs[y][mo - 1]) return ''
  let days = 0
  for (let i = 1970; i < y; i++) days += bs[i].reduce((a, b) => a + b, 0)
  for (let i = 0; i < mo - 1; i++) days += bs[y][i]
  days += d - 1
  const dt = new Date(ANCHOR + days * 86400000)
  return dt.toISOString().slice(0, 10)
}

const MONTHS_NE = ['बैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज', 'कात्तिक', 'मंसिर', 'पुस', 'माघ', 'फागुन', 'चैत']
export function bsLong(ad) {
  const b = adToBs(ad)
  if (!b) return ''
  const [y, m, d] = b.split('-')
  return `${+d} ${MONTHS_NE[+m - 1]} ${y}`
}

export function date(ad) {
  if (!ad) return '—'
  const iso = String(ad).slice(0, 10)
  const d = new Date(String(ad).length === 10 ? ad + 'T00:00:00' : ad)
  const adStr = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
  const b = adToBs(iso)
  return b ? `${b} BS (${adStr})` : adStr
}
export function dateTime(v) {
  if (!v) return '—'
  const d = new Date(v)
  const iso = new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
  const b = adToBs(iso)
  const dtStr = d.toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  return b ? `${b} BS · ${dtStr}` : dtStr
}
export function dual(ad) {
  return date(ad)
}
export const label = (s) => (s ? String(s).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : '—')
export function today() {
  const d = new Date()
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}
export function initials(name) {
  return (name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('')
}
