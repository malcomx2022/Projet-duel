import { createRouter, createWebHashHistory, type RouteLocationNormalized } from 'vue-router'
import { getToken } from './api'
import Accueil from './views/Accueil.vue'
import Arrivee from './views/Arrivee.vue'
import Carnet from './views/Carnet.vue'
import Commerce from './views/Commerce.vue'
import Duel from './views/Duel.vue'
import Legal from './views/Legal.vue'
import Ligues from './views/Ligues.vue'
import Paiement from './views/Paiement.vue'
import Parcours from './views/Parcours.vue'
import ParcoursEtapes from './views/ParcoursEtapes.vue'
import Stop from './views/Stop.vue'
import Telephone from './views/Telephone.vue'

// Les cinq entrées de la navigation basse, dans l'ordre de demo/jeu/index.html, avec leur icône.
export const navigation = [
  { name: 'accueil', icon: 'case' },
  { name: 'duel', icon: 'recade' },
  { name: 'ligues', icon: 'trone' },
  { name: 'parcours', icon: 'chemin' },
  { name: 'carnet', icon: 'carnet' },
]

/** Écrans ouverts sans compte, et sans la navigation basse (App.vue). */
export const publicRoutes = ['stop', 'reglement', 'donnees']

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
    // Parcours (lot 6). L'onglet affiche « Bientôt disponible » tant que la fonctionnalité est coupée.
    { path: '/parcours', name: 'parcours', component: Parcours },
    // Le code QR d'un lieu mène ici, avec « ?code=… ».
    { path: '/parcours/:id', name: 'parcours-etapes', component: ParcoursEtapes },
    // Retour de la page de l'agrégateur de paiement.
    { path: '/paiement/:id', name: 'paiement', component: Paiement },
    // Le QR imprimé chez un commerçant mène ici, avec « ?t=… » (lot 8). Hors navigation basse.
    { path: '/qr/:code', name: 'commerce', component: Commerce },
    // Lien de désabonnement à la fin d'un SMS, avec « ?t=… » (lot 8). Ouvert sans compte.
    { path: '/stop', name: 'stop', component: Stop },
    // Règlement du jeu et données personnelles : lus avant l'inscription, donc sans compte.
    { path: '/reglement', name: 'reglement', component: Legal },
    { path: '/donnees', name: 'donnees', component: Legal },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  // Se désabonner, lire le règlement ou les données personnelles ne demande ni compte ni inscription.
  if (publicRoutes.includes(String(to.name))) return true

  const connected = getToken() !== null
  if (to.name === 'arrivee') return connected ? { name: 'accueil' } : true
  if (connected) return true

  rememberPending(to)

  return { name: 'arrivee' }
})

/**
 * Un ami arrive par un lien de défi sans compte : on garde le lien pour après son inscription.
 * De même pour le code QR d'un lieu ou d'un commerçant, et pour le retour de la page de paiement.
 * Appelé aussi quand l'API refuse le jeton (main.ts) : le lien ouvert ne se perd pas.
 */
export function rememberPending(route: RouteLocationNormalized): void {
  if (['defi', 'parcours-etapes', 'paiement', 'commerce'].includes(String(route.name))) sessionStorage.setItem('pending', route.fullPath)
}
