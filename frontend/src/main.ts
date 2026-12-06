import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { setUnauthenticatedHandler } from './api'
import { i18n } from './i18n'
import { rememberPending, router } from './router'
import { useSession } from './stores/session'
import './style.css'

const app = createApp(App).use(createPinia()).use(i18n).use(router)

// Jeton refusé par l'API (expiré, joueur supprimé) : retour à l'écran d'arrivée.
const session = useSession()
setUnauthenticatedHandler(() => {
  session.clear()
  rememberPending(router.currentRoute.value)
  void router.replace({ name: 'arrivee' })
})

app.mount('#app')
