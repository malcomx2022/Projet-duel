// Test de charge : des joueurs s'inscrivent et jouent un duel complet, comme le fait la PWA.
// À lancer en recette ou sur le poste, JAMAIS en production : il crée des milliers de joueurs.
// Procédure et lecture des résultats : infra/README.md, « Test de charge ».
//
// Un joueur virtuel = un joueur : inscription, demande de duel, attente de l'adversaire (une lecture
// toutes les 2 s, comme la PWA), les questions une à une avec un temps de réflexion, puis le résultat.
// Deux joueurs font un duel : 1 000 joueurs virtuels = 500 duels simultanés.
import http from 'k6/http'
import { check, sleep } from 'k6'
import { Counter, Rate, Trend } from 'k6/metrics'

const BASE = __ENV.BASE_URL || 'https://localhost'
const PLAYERS = parseInt(__ENV.PLAYERS || '1000', 10)
const RAMP = __ENV.RAMP || '1m'
const HOLD = __ENV.HOLD || '3m'
const POLL_S = 2
const CITIES = ['Cotonou', 'Ouidah', 'Porto-Novo', 'Abomey-Calavi', 'Abomey', 'Parakou']

const duelsFinished = new Counter('duels_finis')
const duelsBroken = new Counter('duels_interrompus')
const duelSeconds = new Trend('duree_du_duel_s')
const serverErrors = new Rate('erreurs_serveur')

export const options = {
  insecureSkipTLSVerify: true, // certificat par défaut de Traefik sur le poste
  scenarios: {
    duels: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: RAMP, target: Math.ceil(PLAYERS / 4) },
        { duration: RAMP, target: Math.ceil(PLAYERS / 2) },
        { duration: RAMP, target: PLAYERS },
        { duration: HOLD, target: PLAYERS },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '60s',
    },
  },
  // Les seuils du plan : le test sort en erreur s'ils ne sont pas tenus.
  thresholds: {
    http_req_duration: ['p(95)<500'],
    erreurs_serveur: ['rate<0.01'],
    // Sans exigence : seulement pour lire dans le résumé combien de requêtes ont été refusées, et comment.
    'http_reqs{status:0}': ['count>=0'],
    'http_reqs{status:404}': ['count>=0'],
    'http_reqs{status:409}': ['count>=0'],
    'http_reqs{status:429}': ['count>=0'],
    'http_reqs{status:502}': ['count>=0'],
    'http_reqs{status:503}': ['count>=0'],
    // Et la part de chaque appel dans le trafic : c'est elle qui dit si le temps réel soulagerait le serveur.
    'http_reqs{name:POST /players}': ['count>=0'],
    'http_reqs{name:POST /duels}': ['count>=0'],
    'http_reqs{name:GET /duels/:duel}': ['count>=0'],
    'http_reqs{name:GET /duels/:duel/question}': ['count>=0'],
    'http_reqs{name:POST /duels/:duel/answers}': ['count>=0'],
  },
}

function call(method, path, token, body) {
  const headers = { Accept: 'application/json', 'Content-Type': 'application/json' }
  if (__ENV.HOST_HEADER) headers.Host = __ENV.HOST_HEADER
  if (token) headers.Authorization = `Bearer ${token}`

  const response = http.request(method, `${BASE}/api/v1${path}`, body ? JSON.stringify(body) : null, {
    headers,
    tags: { name: `${method} ${path.replace(/[0-9A-HJKMNP-TV-Z]{26}/i, ':duel')}` },
  })
  // Un 409 (plus de question, duel déjà en cours) fait partie du jeu ; un 5xx ou une coupure, non.
  serverErrors.add(response.status === 0 || response.status >= 500)

  return response
}

const duelOf = (response) => (response.status < 300 ? response.json('data.duel') : null)

export default function () {
  const signup = call('POST', '/players', null, {
    nickname: `Charge ${__VU}-${__ITER}`.slice(0, 20),
    city: CITIES[(__VU + __ITER) % CITIES.length],
    device_hash: `charge-${__VU}-${__ITER}-${Date.now()}`,
  })
  if (!check(signup, { 'inscription 201': (r) => r.status === 201 })) {
    sleep(5)
    return
  }
  const token = signup.json('data.token')
  const started = Date.now()

  let duel = duelOf(call('POST', '/duels', token, {}))
  if (!duel) {
    duelsBroken.add(1)
    sleep(5)
    return
  }

  // Recherche d'un adversaire : au bout de 10 s, le serveur bascule sur une partie enregistrée.
  for (let i = 0; duel.state === 'searching' && i < 20; i++) {
    sleep(POLL_S)
    duel = duelOf(call('GET', `/duels/${duel.id}`, token)) || duel
  }

  // Les questions, puis l'attente de la fin : 409 veut dire « plus de question pour moi ».
  for (let turn = 0; duel.state === 'playing' && turn < 60; turn++) {
    const question = call('GET', `/duels/${duel.id}/question`, token)

    if (question.status === 200) {
      sleep(2 + Math.random() * 3) // le temps de lire et de répondre
      call('POST', `/duels/${duel.id}/answers`, token, {
        position: question.json('data.position'),
        answer_index: Math.floor(Math.random() * 4),
      })
    } else {
      sleep(POLL_S)
      duel = duelOf(call('GET', `/duels/${duel.id}`, token)) || duel
    }
  }

  if (duel.state === 'finished') {
    duelsFinished.add(1)
    duelSeconds.add((Date.now() - started) / 1000)
  } else {
    duelsBroken.add(1)
  }

  sleep(3) // l'écran de résultat, avant le joueur suivant
}
