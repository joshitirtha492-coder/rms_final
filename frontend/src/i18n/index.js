// Whole-site English ⇄ Nepali switch without per-page code.
//
// The app is written in English. When Nepali is on, this engine watches the rendered DOM and swaps
// any text node / UI attribute whose text exactly matches the dictionary (./ne.js) or a pattern
// (./patterns.js). It remembers each node's English original, so switching back restores it exactly,
// and when Vue re-renders a node with new text that text becomes the new original (never translated twice).
//
// User data is never translated: only exact dictionary/pattern matches change, input/textarea values are
// never touched, and any element with translate="no" or data-no-translate (and its subtree) is skipped.
import { reactive } from 'vue'
import NE from './ne'
import PATTERNS from './patterns'
import PRIMEVUE_NE from './primevue-ne'

const STORAGE_KEY = 'rms.lang'
const LANGS = ['en', 'ne']

function readStored() {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    return LANGS.includes(v) ? v : 'en'
  } catch {
    return 'en'
  }
}

export const i18n = reactive({ lang: readStored() })

// ── Dictionary ──────────────────────────────────────────────────
const norm = (s) => s.replace(/\s+/g, ' ').trim()
const exact = new Map()
const folded = new Map()
for (const [k, v] of Object.entries(NE)) {
  const key = norm(k)
  exact.set(key, v)
  if (!folded.has(key.toLowerCase())) folded.set(key.toLowerCase(), v)
}

function lookup(key) {
  const hit = exact.get(key)
  if (hit !== undefined) return hit
  const f = folded.get(key.toLowerCase())
  return f === undefined ? null : f
}

function applyPatterns(key) {
  for (let i = 0; i < PATTERNS.length; i++) {
    const [re, rep] = PATTERNS[i]
    const m = re.exec(key)
    if (!m) continue
    if (typeof rep === 'function') return rep(...m)
    return rep.replace(/\$(\d)|\{(\d)\}/g, (_, raw, tr) => {
      if (raw) return m[+raw] ?? ''
      const g = m[+tr] ?? ''
      return lookup(norm(g)) ?? g
    })
  }
  return null
}

// Leading "· ", "— " and trailing " *", ":", "…", "." etc. wrapped around a known phrase.
const AFFIX = /^([·•—–\-\s]*)(.*?)([\s*:…!?.,]*)$/

const cache = new Map()
function translateKey(key) {
  if (cache.has(key)) return cache.get(key)
  let out = lookup(key)
  if (out == null) out = applyPatterns(key)
  if (out == null) {
    const m = AFFIX.exec(key)
    if (m && (m[1] || m[3]) && m[2] && /[A-Za-z]/.test(m[2])) {
      const core = lookup(m[2]) ?? applyPatterns(m[2])
      if (core != null) {
        let tail = m[3]
        if (/[।?]$/.test(core) && /^\.?$/.test(tail.trim())) tail = tail.replace('.', '')
        else tail = tail.replace(/\.$/, '।')
        out = m[1] + core + tail
      }
    }
  }
  if (cache.size > 5000) cache.clear()
  cache.set(key, out)
  return out
}

/** Nepali for an English UI string (keeps surrounding whitespace), or null when not in the dictionary. */
function translateRaw(text) {
  if (!text || !/[A-Za-z]/.test(text)) return null
  const lead = text.match(/^\s*/)[0]
  const trail = text.slice(lead.length).match(/\s*$/)[0]
  const key = norm(text)
  if (!key) return null
  const out = translateKey(key)
  return out == null ? null : lead + out + trail
}

/** For the rare JS places that need it. Returns the input unchanged in English or when unknown. */
export function t(str) {
  if (i18n.lang !== 'ne' || typeof str !== 'string') return str
  try {
    return translateRaw(str) ?? str
  } catch {
    return str
  }
}

// ── DOM translation ─────────────────────────────────────────────
const SKIP = 'script,style,code,textarea,noscript,[translate="no"],[data-no-translate],[contenteditable]:not([contenteditable="false"])'
const ATTRS = ['placeholder', 'title', 'aria-label', 'alt']
const ATTR_FILTER = [...ATTRS, 'value']

const textRec = new WeakMap() // Text node → { orig, shown }
const attrRec = new WeakMap() // Element  → { [attr]: { orig, shown } }

let observer = null
let pvConfig = null
let enLocale = null
let started = false

function isSkipped(el) {
  return !el || (el.closest && el.closest(SKIP) !== null)
}

function doText(node) {
  const cur = node.nodeValue
  let rec = textRec.get(node)
  if (rec && cur !== rec.shown) rec = null // Vue changed it: the new text is the new original
  const orig = rec ? rec.orig : cur
  const want = i18n.lang === 'ne' ? translateRaw(orig) ?? orig : orig
  if (want !== cur) node.nodeValue = want
  if (rec) rec.shown = want
  else if (want !== orig) textRec.set(node, { orig, shown: want })
}

function attrsFor(el) {
  if (el.tagName === 'INPUT' && /^(button|submit|reset)$/i.test(el.type)) return ATTR_FILTER
  return ATTRS
}

function doAttr(el, name) {
  if (name === 'value' && !(el.tagName === 'INPUT' && /^(button|submit|reset)$/i.test(el.type))) return
  const cur = el.getAttribute(name)
  let map = attrRec.get(el)
  let rec = map && map[name]
  if (cur == null) { if (rec) delete map[name]; return }
  if (rec && cur !== rec.shown) rec = null
  const orig = rec ? rec.orig : cur
  const want = i18n.lang === 'ne' ? translateRaw(orig) ?? orig : orig
  if (want !== cur) el.setAttribute(name, want)
  if (rec) rec.shown = want
  else if (want !== orig) {
    if (!map) attrRec.set(el, (map = {}))
    map[name] = { orig, shown: want }
  }
}

function doElementAttrs(el) {
  const list = attrsFor(el)
  for (let i = 0; i < list.length; i++) if (el.hasAttribute(list[i]) || attrRec.get(el)?.[list[i]]) doAttr(el, list[i])
}

const walkerFilter = {
  acceptNode(n) {
    if (n.nodeType === 1) return n.matches(SKIP) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT
    return NodeFilter.FILTER_ACCEPT
  },
}

function translateTree(root) {
  if (!root) return
  if (root.nodeType === 3) {
    if (!isSkipped(root.parentElement)) doText(root)
    return
  }
  if (root.nodeType !== 1 && root.nodeType !== 11) return
  if (root.nodeType === 1) {
    if (isSkipped(root)) return
    doElementAttrs(root)
  }
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, walkerFilter)
  let n = walker.nextNode()
  while (n) {
    if (n.nodeType === 3) doText(n)
    else doElementAttrs(n)
    n = walker.nextNode()
  }
}

function translateTitle() {
  const el = document.querySelector('head > title')
  if (el && el.firstChild && el.firstChild.nodeType === 3) doText(el.firstChild)
}

function observe() {
  if (!observer || i18n.lang !== 'ne') return
  observer.observe(document.documentElement, {
    childList: true,
    subtree: true,
    characterData: true,
    attributes: true,
    attributeFilter: ATTR_FILTER,
  })
}

function withObserverPaused(fn) {
  const pending = observer ? observer.takeRecords() : []
  if (observer) observer.disconnect()
  try {
    if (pending.length) handleRecords(pending)
    fn()
  } catch (e) {
    if (import.meta.env.DEV) console.warn('[i18n]', e)
  } finally {
    observe()
  }
}

function handleRecords(records) {
  for (let i = 0; i < records.length; i++) {
    const r = records[i]
    if (r.type === 'characterData') {
      if (r.target.isConnected) translateTree(r.target)
    } else if (r.type === 'attributes') {
      const el = r.target
      if (el.isConnected && !isSkipped(el)) doAttr(el, r.attributeName)
    } else {
      const added = r.addedNodes
      for (let j = 0; j < added.length; j++) if (added[j].isConnected) translateTree(added[j])
    }
  }
}

// MutationObserver callbacks run as a microtask after Vue's patch and before the browser paints,
// so translated text appears without an English flash. All records of one render arrive in one batch.
function onMutations(records) {
  if (i18n.lang !== 'ne') return
  withObserverPaused(() => handleRecords(records))
}

let rafId = 0
function retranslateAll() {
  if (typeof window === 'undefined') return
  cancelAnimationFrame(rafId)
  const run = () => withObserverPaused(() => {
    translateTree(document.body)
    translateTitle()
  })
  run() // immediately, then once more next frame to catch anything rendered in the same tick
  rafId = requestAnimationFrame(run)
}

// ── PrimeVue locale ─────────────────────────────────────────────
function deepMerge(base, over) {
  const out = Array.isArray(base) ? base.slice() : { ...base }
  for (const k of Object.keys(over)) {
    const v = over[k]
    out[k] = v && typeof v === 'object' && !Array.isArray(v) && base && typeof base[k] === 'object' ? deepMerge(base[k], v) : v
  }
  return out
}

function applyPrimeVueLocale() {
  if (!pvConfig) return
  try {
    if (!enLocale) enLocale = JSON.parse(JSON.stringify(pvConfig.locale || {}))
    pvConfig.locale = i18n.lang === 'ne' ? deepMerge(enLocale, PRIMEVUE_NE) : JSON.parse(JSON.stringify(enLocale))
  } catch (e) {
    if (import.meta.env.DEV) console.warn('[i18n] PrimeVue locale', e)
  }
}

// ── Public API ──────────────────────────────────────────────────
/** Switch the whole site. Stores the choice, sets <html lang>, re-translates the page and PrimeVue. */
export function setLang(lang) {
  if (!LANGS.includes(lang)) return
  i18n.lang = lang
  try { localStorage.setItem(STORAGE_KEY, lang) } catch { /* private mode */ }
  try { document.documentElement.setAttribute('lang', lang) } catch { /* no DOM */ }
  applyPrimeVueLocale()
  if (!started) return
  retranslateAll()
  if (lang === 'ne') observe()
  else if (observer) observer.disconnect()
}

/** Adopt the signed-in user's saved language (call after sign-in / when the user is loaded). */
export function syncFromUser(user) {
  const l = user && user.locale
  if (LANGS.includes(l) && l !== i18n.lang) setLang(l)
}

/** Start the engine once, after app.mount(). Pass the Vue app so PrimeVue's locale can follow. */
export function startI18n(app) {
  if (started || typeof document === 'undefined') return
  started = true
  pvConfig = app?.config?.globalProperties?.$primevue?.config || null
  observer = typeof MutationObserver !== 'undefined' ? new MutationObserver(onMutations) : null
  setLang(i18n.lang)
}
