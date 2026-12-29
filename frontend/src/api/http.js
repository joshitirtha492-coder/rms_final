import axios from 'axios'

// Same-origin requests (Vite proxies /api and /sanctum in dev; Laravel serves the app in production).
const http = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

let csrfReady = false
export async function ensureCsrf() {
  if (!csrfReady) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
    csrfReady = true
  }
}

const listeners = []
export function onApiEvent(fn) { listeners.push(fn) }

http.interceptors.request.use(async (config) => {
  if (config.method !== 'get') await ensureCsrf()
  return config
})

http.interceptors.response.use(
  (r) => r.data,
  async (error) => {
    const status = error.response?.status
    const body = error.response?.data || {}
    if (status === 419 && !error.config.__retried) {
      csrfReady = false
      await ensureCsrf()
      error.config.__retried = true
      return http.request(error.config)
    }
    const err = {
      status,
      code: body.code,
      message: body.message || (status ? 'Request failed.' : 'Cannot reach the server. Check your connection.'),
      errors: body.errors || {},
    }
    listeners.forEach((fn) => fn(err))
    return Promise.reject(err)
  },
)

export default http
