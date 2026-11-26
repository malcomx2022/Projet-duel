import { createRouter, createWebHashHistory } from 'vue-router'
import { getToken } from './api'
import Accueil from './views/Accueil.vue'
import Arrivee from './views/Arrivee.vue'
import Carnet from './views/Carnet.vue'
import Duel from './views/Duel.vue'
import Ligues from './views/Ligues.vue'
import Telephone from './views/Telephone.vue'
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
    { path: '/duel', name: 'duel', component: Duel },
    // Lien de défi partagé sur WhatsApp : même écran, avec la partie à affronter.
    { path: '/defi/:challenge', name: 'defi', component: Duel },
    { path: '/ligues', name: 'ligues', component: Ligues },
    { path: '/carnet', name: 'carnet', component: Carnet },
    // Hors navigation basse : on y entre depuis l'accueil (écart avec la démo, constat 2 du plan du lot 4).
    { path: '/telephone', name: 'telephone', component: Telephone },
    // Décision du 19 novembre 2026 : l'onglet reste visible, « Bientôt disponible », jusqu'au lot 6.
    { path: '/parcours', name: 'parcours', component: Vide },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  const connected = getToken() !== null
  if (to.name === 'arrivee') return connected ? { name: 'accueil' } : true
  if (connected) return true

  // Un ami arrive par un lien de défi sans compte : on garde le lien pour après son inscription.
  if (to.name === 'defi') sessionStorage.setItem('pending', to.fullPath)

  return { name: 'arrivee' }
})
