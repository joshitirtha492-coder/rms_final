import { createApp } from 'vue'
import { createPinia } from 'pinia'
import PrimeVue from 'primevue/config'
import Aura from '@primevue/themes/aura'
import { definePreset } from '@primevue/themes'
import ToastService from 'primevue/toastservice'
import ConfirmationService from 'primevue/confirmationservice'
import Tooltip from 'primevue/tooltip'
import 'primeicons/primeicons.css'
import './style.css'
import App from './App.vue'
import router from './router'
import { startI18n } from './i18n'

const Teal = definePreset(Aura, {
  semantic: {
    primary: { 50: '{teal.50}', 100: '{teal.100}', 200: '{teal.200}', 300: '{teal.300}', 400: '{teal.400}', 500: '{teal.500}', 600: '{teal.600}', 700: '{teal.700}', 800: '{teal.800}', 900: '{teal.900}', 950: '{teal.950}' },
  },
})

const app = createApp(App)
app
  .use(createPinia())
  .use(router)
  .use(PrimeVue, { theme: { preset: Teal, options: { darkModeSelector: '.app-dark', cssLayer: false } } })
  .use(ToastService)
  .use(ConfirmationService)
  .directive('tooltip', Tooltip)
  .mount('#app')

// Whole-site English ⇄ Nepali: translates rendered UI text from src/i18n/ne.js (no per-page code).
startI18n(app)
