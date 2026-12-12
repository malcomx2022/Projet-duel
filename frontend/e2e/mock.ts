import type { Page } from '@playwright/test'

/*
 * API du jeu simulée pour les tests de parcours, au contrat de backend/openapi.yaml.
 * Elle tient l'état d'un duel de 7 questions (5 pour le défi du jour, joué seul) : la réponse d'indice 0 est
 * toujours la bonne (143 points), l'adversaire marque 100 points par question (opponentPoints).
 */
export interface GameOptions {
  /** Nombre de lectures du duel pendant lesquelles il reste « en recherche ». */
  searchingPolls: number
  remainingMs: number
  /** La première réponse n'atteint pas le serveur : coupure de réseau. */
  failAnswerOnce: boolean
  /** La première réponse est enregistrée par le serveur, mais sa réponse HTTP se perd. */
  loseAnswerOnce: boolean
  /** La première demande de question échoue (503), sans 409. */
  failQuestionOnce: boolean
  /** La demande de la question à cette position échoue une fois (503), sans 409. */
  failQuestionAt: number | null
  /** Statut d'échec de POST /duels pour un duel ordinaire : 503 (banque de questions insuffisante), 429, 403 (suspendu). */
  startStatus: number | null
  /** Points de l'adversaire par question : 143 donne une égalité quand le joueur répond juste partout. */
  opponentPoints: number
  /** Personne à affronter : partie différée (async), enregistrée pour le prochain joueur, sans adversaire. */
  alone: boolean
  /** Le serveur annule le duel à la fin de la recherche. */
  cancelled: boolean
  /** Mes questions finies, l'adversaire joue encore : le duel reste en cours jusqu'à addDecisive(). */
  opponentPlaying: boolean
  city: string
  phoneVerified: boolean
  /** Fonctionnalités actives rendues par /me (trails, purchases). */
  features: string[]
  country: string
  /** Parcours : le joueur le possède déjà, avec ce nombre d'étapes faites. */
  owned: boolean
  stepsDone: number
  trailType: 'self_guided' | 'remote'
  /** Statut final du paiement, après « paymentPolls » lectures en attente. */
  paymentStatus: 'succeeded' | 'failed'
  paymentPolls: number
  /** Le premier achat échoue : l'agrégateur ne répond pas. */
  failPurchaseOnce: boolean
  /** Le duel gagné porte une offre de parcours. */
  offer: boolean
  /** Commerçants (lot 8) : les deux routes sont encore fermées par l'équipe (503). */
  merchantClosed: boolean
  /** Le premier scan n'atteint pas le serveur. */
  failScanOnce: boolean
  /** Refus d'une première utilisation : details.reason, en 403 ou en 409 selon la raison. */
  redeemRefusal: 'phone_unverified' | 'scan_required' | 'exhausted' | 'expired' | 'suspended' | 'already_used' | null
  /** Tournois (lot 8). Nul : coupés dans les réglages (503), l'état normal. Sinon la liste que rend GET /tournaments. */
  tournaments: MockTournament[] | null
  /** Sponsor de la saison (lot 8) : rendu par /me (season.sponsor) et par le classement des villes (meta.sponsor). Nul par défaut. */
  sponsor: { name: string; logo_url: string | null } | null
  /** Notifications (lot 8, groupe J) : accord pour les SMS, et clé publique VAPID. Clé nulle par défaut : serveur non configuré. */
  optIn: boolean
  pushKey: string | null
  /** Aucune saison active : le classement des villes rend meta.season nul (revue fonctionnelle du 12 décembre). */
  noSeason: boolean
}

export interface MockTournament {
  id: number
  name: string
  starts_at: string
  ends_at: string
  state: 'scheduled' | 'live' | 'finished'
  sponsor: { name: string; logo_url: string | null } | null
  prize: string | null
  entries_count: number
  questions_count: number
  me: { registered: boolean; played: boolean; score: number | null; rank: number | null }
  top: { rank: number; nickname: string; city: string; score: number }[]
}

/** Un tournoi au schéma « Tournament » du contrat : samedi 9 janvier 2027, de 17:00 à 17:30 UTC (18:00 à 18:30 à Cotonou). */
export const tournament = (overrides: Partial<Omit<MockTournament, 'me'>> & { me?: Partial<MockTournament['me']> } = {}): MockTournament => ({
  id: 4, name: 'Grand tournoi Vodun', starts_at: '2027-01-09T17:00:00Z', ends_at: '2027-01-09T17:30:00Z', state: 'scheduled',
  sponsor: { name: 'Sponsor exemple', logo_url: null }, prize: 'Un week-end à Ouidah', entries_count: 412, questions_count: 7, top: [],
  ...overrides,
  me: { registered: false, played: false, score: null, rank: null, ...overrides.me },
})

export interface Call {
  method: string
  path: string
  body: unknown
  /** En-tête Idempotency-Key, quand il est envoyé. */
  key?: string
}

const DUEL = '01jd0000000000000000000001'
const TOTAL = 7
const DAILY_TOTAL = 5
const PURCHASE = '01jd0000000000000000000002'
const PAYMENT = '01jd0000000000000000000003'

export const homeCities = ['Ouidah', 'Cotonou', 'Abomey', 'Abomey-Calavi', 'Parakou', 'Porto-Novo']
export const diasporaCities = ['Lagos', 'Paris', 'Abidjan', 'Montréal']

export async function mockGame(page: Page, options: Partial<GameOptions> = {}): Promise<{ calls: Call[]; to: (path: string) => Call[]; addDecisive: () => void }> {
  const state = { searchingPolls: 0, remainingMs: 8000, failAnswerOnce: false, city: 'Ouidah', phoneVerified: false, features: [] as string[], country: 'BJ', owned: false, stepsDone: 0, trailType: 'self_guided' as const,
    loseAnswerOnce: false, failQuestionOnce: false, failQuestionAt: null as number | null, startStatus: null as number | null, opponentPoints: 100, alone: false,
    cancelled: false, opponentPlaying: false,
    paymentStatus: 'succeeded' as const, paymentPolls: 0, failPurchaseOnce: false, gift: false, offer: false, merchantClosed: false, failScanOnce: false, redeemRefusal: null as GameOptions['redeemRefusal'],
    tournaments: null as GameOptions['tournaments'], sponsor: null as GameOptions['sponsor'], optIn: false, pushKey: null as string | null, noSeason: false,
    ...options, answered: 0, score: 0, opponent: 0, usedCoupons: ['VODUN-CAFE'], inTournament: false, inDaily: false,
    /** Réponses closes du joueur (me.answers), et question décisive ajoutée par le serveur. */
    log: [] as boolean[], decisive: false }
  const calls: Call[] = []
  // Le défi du jour a ses 5 questions (questions_count de /daily-challenge), jamais de question décisive.
  const total = () => (state.inDaily ? DAILY_TOTAL : TOTAL + (state.decisive ? 1 : 0))

  const me = () => ({
    player: { id: '01jd0000000000000000000000', nickname: 'Koffi_229', city: state.city, country: state.country, locale: 'fr', elo: 1200, streak_days: 3, phone_verified: state.phoneVerified },
    cards_count: 2,
    season: { name: 'Vodun', starts_on: '2026-12-28', ends_on: '2027-01-17', sponsor: state.sponsor },
    features: state.features,
    notifications: { opt_in: state.optIn, push_key: state.pushKey },
  })

  const duel = (searching = false) => {
    const finished = state.answered >= total() && !state.opponentPlaying
    // Partie de tournoi : seul, sans niveau, carte, points de ville ni lien de défi.
    if (state.inTournament) {
      return {
        duel: {
          id: DUEL, mode: 'tournament', side: 'a', state: finished ? 'finished' : 'playing', outcome: null,
          questions_count: total(), seconds: 8, channel: `duel.${DUEL}`,
          me: { score: state.score, elo: 1200, elo_delta: null, city: state.city, city_points: null, answers: [...state.log] },
          opponent: null, card: null, challenge_url: null, trail_offer: null,
        },
      }
    }
    // Défi du jour : seul, sans niveau, carte, lien de défi ni offre ; ses points vont à la ville (DuelEngine::finalize).
    // Partie différée sans adversaire : enregistrée pour le prochain joueur, sans issue ni niveau.
    if (state.inDaily || state.alone) {
      return {
        duel: {
          id: DUEL, mode: state.inDaily ? 'daily' : 'async', side: 'a', state: finished ? 'finished' : 'playing', outcome: null,
          questions_count: total(), seconds: 8, channel: `duel.${DUEL}`,
          me: { score: state.score, elo: 1200, elo_delta: null, city: state.city, city_points: finished ? Math.round(state.score / 10) : null, answers: [...state.log] },
          opponent: null, card: null,
          challenge_url: finished && state.alone ? `http://localhost:5173/#/defi/${DUEL}-a` : null, trail_offer: null,
        },
      }
    }
    const outcome = state.score > state.opponent ? 'win' : state.score < state.opponent ? 'lose' : 'draw'
    return {
      duel: {
        id: DUEL, mode: 'live', side: 'a',
        state: searching ? 'searching' : state.cancelled ? 'cancelled' : finished ? 'finished' : 'playing',
        outcome: finished ? outcome : null,
        questions_count: total(), seconds: 8, channel: `duel.${DUEL}`,
        me: { score: state.score, elo: finished ? 1216 : 1200, elo_delta: finished ? { win: 16, draw: 0, lose: -16 }[outcome] : null, city: state.city, city_points: finished ? 100 : null, answers: [...state.log] },
        opponent: searching ? null : { nickname: 'Adjoa_B', city: 'Porto-Novo', score: state.opponent },
        // Seule une victoire donne une carte, et l'offre de parcours ne suit qu'une victoire.
        card: finished && outcome === 'win' ? { code: 'requin', icon: 'requin', name: 'Requin de Béhanzin' } : null,
        challenge_url: finished ? `http://localhost:5173/#/defi/${DUEL}-a` : null,
        trail_offer: finished && outcome === 'win' && state.offer ? { trail_id: 1, name: 'Parcours exemple', theme: 'history', mastery: 70 } : null,
      },
    }
  }

  // Un parcours à deux étapes. Le code d'une étape (« CODE-n ») n'apparaît dans aucune réponse, comme sur le serveur.
  const trail = (withSteps = false) => {
    const status = (position: number) => (!state.owned || position > state.stepsDone + 1 ? 'locked' : position <= state.stepsDone ? 'done' : 'current')

    return {
      id: 1, name: 'Parcours exemple', type: state.trailType, summary: 'Deux étapes à pied.', icon: 'porte', steps_count: 2,
      price: { amount: 2000, currency: 'XOF' },
      display_price: state.country === 'FR' ? { amount: 10, currency: 'EUR' } : null,
      purchase: state.owned ? { id: PURCHASE, status: state.stepsDone >= 2 ? 'completed' : 'active', steps_done: state.stepsDone, gift_from: null } : null,
      ...(withSteps && {
        steps: [1, 2].map((position) => ({
          position, title: position === 1 ? 'Le départ' : "L'arrivée", status: status(position),
          story: status(position) === 'locked' ? null : `Récit de l'étape ${position}.`,
          riddle: status(position) === 'locked' ? null : `Énigme de l'étape ${position} ?`,
        })),
      }),
    }
  }

  const payment = (status: string) => ({
    id: PAYMENT, status, amount: 2000, currency: 'XOF', product: 'trail:1', delivered: status === 'succeeded', created_at: '2026-12-28T10:00:00Z',
    // La vraie page est celle de l'agrégateur ; ici le retour est immédiat.
    checkout_url: status === 'pending' ? `http://localhost:5173/#/paiement/${PAYMENT}` : null,
  })

  const countries: Record<string, string> = { Lagos: 'NG', Paris: 'FR', Abidjan: 'CI', Montréal: 'CA' }
  const cities = (kind: string) =>
    (kind === 'diaspora' ? diasporaCities : homeCities).map((city, index) => ({
      rank: index + 1, city, country: countries[city] ?? 'BJ', points: Math.max(0, 500 - index * 120), mine: city === state.city,
    }))

  // Les 14 cartes de backend/database/seeders/DatabaseSeeder.php : 10 à gagner en duel, puis 4 exclusives de parcours.
  const cards = () =>
    ['cauri', 'pirogue', 'porte', 'raphia', 'requin', 'tata', 'tambour', 'masque', 'bouclier', 'calebasse', 'arbre', 'ananas', 'arbre_retour', 'recade'].map((code, index) => ({
      code, icon: code === 'arbre_retour' ? 'arbre' : code, name: `Carte ${code}`, exclusive: index >= 10, owned: index < 2, earned_at: index < 2 ? '2026-12-28T10:00:00Z' : null,
    }))

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const path = url.pathname.replace('/api/v1', '')
    const method = request.method()
    const body = request.postDataJSON()
    calls.push({ method, path: path + url.search, body, key: request.headers()['idempotency-key'] })

    const ok = (data: unknown, status = 200) => route.fulfill({ status, json: { data } })
    const conflict = () => route.fulfill({ status: 409, json: { error: { code: 'conflict', message: 'Conflit.', details: null } } })

    if (path === '/me' && method === 'PATCH') {
      state.city = body.city ?? state.city
      state.optIn = body.notifications_opt_in ?? state.optIn
      return ok(me())
    }
    if (path === '/me' && method === 'DELETE') return route.fulfill({ status: 204 })
    if (path === '/me') return ok(me())
    // Notifications (lot 8, groupe J). Le désabonnement par lien répond 204 à tout jeton, 422 s'il manque.
    if (path === '/notifications/unsubscribe' && method === 'POST') {
      if (body?.token) return route.fulfill({ status: 204 })
      return route.fulfill({ status: 422, json: { error: { code: 'validation_failed', message: 'Données invalides.', details: { token: ['Le jeton est obligatoire.'] } } } })
    }
    // Règlement et données personnelles : lisibles sans compte. Un titre « ## », puis deux lignes d'un même paragraphe.
    if (path === '/legal/rules') return ok({ document: 'rules', locale: 'fr', body: '## Le jeu\nDuel Bénin est gratuit.\nAucune mise.\n\n## Lots\nLes lots sont offerts par les sponsors.' })
    if (path === '/legal/privacy') return route.fulfill({ status: 404, json: { error: { code: 'not_found', message: 'Introuvable.', details: null } } })
    if (path === '/push-subscriptions' && (method === 'POST' || method === 'DELETE')) return route.fulfill({ status: 204 })
    if (path === '/daily-challenge') {
      return ok({ date: '2026-12-28', questions_count: 5, played: false, duel_id: null, streak_days: 3, joker_available: true, me: null, leaderboard: [] })
    }
    if (path === '/cards') return ok(cards())
    if (path === '/leaderboards/cities') {
      return route.fulfill({ json: { data: cities(url.searchParams.get('kind') ?? 'home'), meta: { season: state.noSeason ? null : { name: 'Vodun' }, sponsor: state.sponsor, next_cursor: null } } })
    }
    if (path === '/players') return ok({ player: me().player, token: 'jeton-de-test' }, 201)
    if (path === '/players/verify-phone') return ok({ phone: '+229 •••• ••00', expires_in: 600 }, 202)
    if (path === '/players/verify-phone/confirm') {
      state.phoneVerified = true
      return ok({ player: me().player, token: null, recovered: false })
    }
    // Tournois (lot 8). Coupés : 503 sur les trois routes, comme sur le serveur.
    const closed = () => route.fulfill({ status: 503, json: { error: { code: 'endpoint_disabled', message: "Ce point d'accès est désactivé.", details: null } } })
    if (path === '/tournaments') return state.tournaments ? ok(state.tournaments) : closed()
    const entry = path.match(/^\/tournaments\/(\d+)\/entries$/)
    if (entry && method === 'POST') {
      if (!state.tournaments) return closed()
      const found = state.tournaments.find((item) => item.id === Number(entry[1]))
      if (!found) return route.fulfill({ status: 404, json: { error: { code: 'not_found', message: 'Introuvable.', details: null } } })
      // Décision de la relecture du lot 8 : l'inscription exige un numéro vérifié.
      if (!state.phoneVerified) {
        return route.fulfill({ status: 403, json: { error: { code: 'forbidden', message: 'Refusé.', details: { reason: 'phone_unverified' } } } })
      }
      if (found.state === 'finished') return conflict()
      const already = found.me.registered
      if (!already) {
        found.me.registered = true
        found.entries_count += 1
      }

      return ok({ tournament_id: found.id, registered: true, registered_at: '2027-01-07T13:48:00Z' }, already ? 200 : 201)
    }
    if (path === '/duels' && method === 'POST' && body?.tournament !== undefined) {
      if (!state.tournaments) return closed()
      const found = state.tournaments.find((item) => item.id === body.tournament)
      // Pas en cours, pas inscrit, ou déjà joué : refus, sans identifiant de duel à reprendre.
      if (!found || found.state !== 'live' || !found.me.registered || (found.me.played && found.me.score !== null)) return conflict()
      // Partie commencée, pas finie (pas encore de score) : refus avec l'identifiant de la partie à reprendre, comme le serveur.
      if (found.me.played) {
        state.inTournament = true
        return route.fulfill({ status: 409, json: { error: { code: 'conflict', message: 'Conflit.', details: { duel_id: DUEL } } } })
      }
      found.me.played = true
      state.inTournament = true

      return ok(duel(), 201)
    }
    if (path === '/duels' && method === 'POST' && body?.mode === 'daily') {
      state.inDaily = true
      return ok(duel(), 201)
    }
    if (path === '/duels' && method === 'POST' && state.startStatus) {
      return route.fulfill({ status: state.startStatus, json: { error: { code: 'service_unavailable', message: 'Pas assez de questions pour un duel. Réessayez plus tard.', details: null } } })
    }
    if (path === '/duels' && method === 'POST') return ok(duel(state.searchingPolls > 0 && !state.alone), 201)
    if (path === `/duels/${DUEL}`) return ok(duel(state.searchingPolls-- > 0))

    if (path === `/duels/${DUEL}/question`) {
      if (state.failQuestionOnce || state.failQuestionAt === state.answered + 1) {
        state.failQuestionOnce = false
        state.failQuestionAt = null
        return route.fulfill({ status: 503, json: { error: { code: 'service_unavailable', message: 'Service momentanément indisponible.', details: null } } })
      }
      if (state.cancelled || state.answered >= total()) return conflict()

      return ok({
        position: state.answered + 1, total: total(), decisive: state.answered >= TOTAL, question_id: 100 + state.answered, theme: 'history',
        prompt: `Énoncé de la question ${state.answered + 1} ?`,
        answers: ['Réponse juste', 'Réponse B', 'Réponse C', 'Réponse D'],
        seconds: 8, remaining_ms: state.remainingMs,
      })
    }

    if (path === `/duels/${DUEL}/answers`) {
      if (state.failAnswerOnce) {
        state.failAnswerOnce = false
        return route.abort('connectionfailed')
      }
      if (body.position !== state.answered + 1) return conflict()

      const correct = body.answer_index === 0
      state.answered += 1
      state.log.push(correct)
      state.score += correct ? 143 : 0
      if (!state.inDaily && !state.alone) state.opponent += state.opponentPoints
      if (state.loseAnswerOnce) {
        state.loseAnswerOnce = false
        return route.abort('connectionfailed')
      }

      return ok({
        position: body.position, is_correct: correct, timed_out: body.answer_index === null, correct_index: 0,
        explanation: 'Explication de la réponse.', points: correct ? 143 : 0, elapsed_ms: 1000,
        score: state.score, opponent_score: state.inDaily || state.alone ? null : state.opponent, finished: state.answered >= total(),
      })
    }

    if (path === '/trails') return ok([trail()])
    if (path === '/trails/1') return ok(trail(true)) // « ?source=offer » compris : la mesure est l'affaire du serveur
    if (path === '/trails/1/purchases') {
      if (state.failPurchaseOnce) {
        state.failPurchaseOnce = false
        return route.fulfill({ status: 502, json: { error: { code: 'payment_provider_unavailable', message: 'Le service de paiement ne répond pas.', details: null } } })
      }
      if (body.beneficiary === 'Inconnu_000') {
        return route.fulfill({ status: 422, json: { error: { code: 'validation_failed', message: 'Données invalides.', details: { beneficiary: ['Joueur introuvable.'] } } } })
      }
      state.gift = Boolean(body.beneficiary)

      // Le pseudo du proche n'est rendu qu'une fois le paiement réussi : nul à la création de l'achat.
      return ok({ id: PURCHASE, status: 'pending', trail_id: 1, gift: state.gift, beneficiary: null, payment: payment('pending') }, 201)
    }
    if (path === `/payments/${PAYMENT}`) {
      if (state.paymentPolls-- > 0) return ok(payment('pending'))
      // Un parcours offert s'ouvre chez le proche, pas chez celui qui paie.
      if (state.paymentStatus === 'succeeded' && !state.gift) state.owned = true

      return ok(payment(state.paymentStatus))
    }
    if (path.startsWith(`/trail-purchases/${PURCHASE}/steps/`)) {
      const position = state.stepsDone + 1
      if (path !== `/trail-purchases/${PURCHASE}/steps/${position}/complete`) return conflict()
      const field = state.trailType === 'remote' ? 'answer' : 'code'
      if (body[field] !== (field === 'code' ? `CODE-${position}` : 'la porte')) {
        return route.fulfill({ status: 422, json: { error: { code: 'validation_failed', message: 'Données invalides.', details: { [field]: ["Ce n'est pas la bonne réponse. Réessayez."] } } } })
      }
      state.stepsDone = position
      const last = position === 2

      return ok({ step: position, steps_done: position, completed: last, card: last ? { code: 'arbre', icon: 'arbre', name: "Arbre de l'Oubli" } : null, final_duel: last })
    }

    // Commerçants et coupons (lot 8). Un commerce « OUI-001 » et trois coupons : à utiliser, déjà utilisé, épuisé.
    // L'heure et le code de contrôle d'une utilisation sont fixes : l'écran doit montrer ceux-là, pas les siens.
    if (path.startsWith('/qr/') || path.startsWith('/coupons/')) {
      if (state.merchantClosed) {
        return route.fulfill({ status: 503, json: { error: { code: 'endpoint_disabled', message: "Ce point d'accès est désactivé.", details: null } } })
      }
      const discounts: Record<string, string> = { 'VODUN-REPAS': "10 % sur l'addition", 'VODUN-CAFE': 'Un café offert', 'VODUN-TISSU': '5 % sur les tissus' }

      if (path === '/qr/OUI-001/scan' && body?.token === 'jeton-du-qr') {
        if (state.failScanOnce) {
          state.failScanOnce = false
          return route.abort('connectionfailed')
        }

        return ok({
          merchant: { name: 'Chez Adjoa', city: 'Ouidah', featured: true },
          coupons: Object.entries(discounts).map(([code, discount]) => ({
            code, discount, expires_on: '2027-01-17', available: code !== 'VODUN-TISSU', used: state.usedCoupons.includes(code),
          })),
        })
      }

      const code = path.match(/^\/coupons\/(.+)\/redeem$/)?.[1]
      if (code && discounts[code]) {
        const redemption = { code, merchant: 'Chez Adjoa', discount: discounts[code], redeemed_at: '2027-01-03T18:42:10Z', control: 'K7P4' }
        // Comme sur le serveur : l'utilisation déjà faite est rendue avant tout autre contrôle.
        if (state.usedCoupons.includes(code)) return ok(redemption)
        if (state.redeemRefusal) {
          const forbidden = ['phone_unverified', 'scan_required'].includes(state.redeemRefusal)
          return route.fulfill({
            status: forbidden ? 403 : 409,
            json: { error: { code: forbidden ? 'forbidden' : 'conflict', message: 'Refusé.', details: { reason: state.redeemRefusal } } },
          })
        }
        state.usedCoupons.push(code)

        return ok(redemption, 201)
      }
    }

    return route.fulfill({ status: 404, json: { error: { code: 'not_found', message: 'Introuvable.', details: null } } })
  })

  return {
    calls,
    to: (path: string) => calls.filter((call) => call.path === path),
    /** Égalité : le serveur ajoute la question décisive, le duel reste en cours. */
    addDecisive: () => {
      state.decisive = true
      state.opponentPlaying = false
    },
  }
}

/** Joueur déjà inscrit : le jeton est posé avant le chargement de la page. */
export async function signedIn(page: Page): Promise<void> {
  await page.addInitScript(() => localStorage.setItem('token', 'jeton-de-test'))
}

export const duelPath = `/duels/${DUEL}`
