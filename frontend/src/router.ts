import { createRouter, createWebHashHistory } from 'vue-router'
import { getToken } from './api'
import Accueil from './views/Accueil.vue'
import Arrivee from './views/Arrivee.vue'
import Vide from './views/Vide.vue'

// Les cinq entrées de la navigation basse, dans l'ordre de demo/jeu/index.html, avec leur icône.
export const navigation = [
  { name: 'accueil', icon: 'case' },
  { name: 'duel', icon: 'recade' },
  { name: 'ligues', icon: 'trone' },
  { name: 'parcours', icon: 'chemin' },
  { name: 'carnet', icon: 'carnet' },
]

export const router = createRouter({
  // Adresses en #, comme la démo : aucune règle de réécriture à prévoir côté serveur.
  history: createWebHashHistory(),
  routes: [
    { path: '/bienvenue', name: 'arrivee', component: Arrivee },
    { path: '/', name: 'accueil', component: Accueil },
    // Routes vides au lot 1 : leurs écrans arrivent avec le lot 2 (parcours : lot 6).
    ...['duel', 'ligues', 'parcours', 'carnet'].map((name) => ({ path: `/${name}`, name, component: Vide })),
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  const connected = getToken() !== null
  if (to.name === 'arrivee') return connected ? { name: 'accueil' } : true

  return connected ? true : { name: 'arrivee' }
})
