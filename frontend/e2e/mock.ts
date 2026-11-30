import type { Page } from '@playwright/test'

/*
 * API du jeu simulée pour les tests de parcours, au contrat de backend/openapi.yaml.
 * Elle tient l'état d'un duel de 7 questions : la réponse d'indice 0 est toujours la bonne (143 points),
 * l'adversaire marque 100 points par question.
 */
export interface GameOptions {
  /** Nombre de lectures du duel pendant lesquelles il reste « en recherche ». */
  searchingPolls: number
  remainingMs: number
  /** La première réponse n'atteint pas le serveur : coupure de réseau. */
  failAnswerOnce: boolean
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
}

export interface Call {
  method: string
  path: string
  body: unknown
  /** En-tête Idempotency-Key, quand il est envoyé. */
  key?: string
}

const DUEL = '01jd0000000000000000000001'
const TOTAL = 7
const PURCHASE = '01jd0000000000000000000002'
const PAYMENT = '01jd0000000000000000000003'

export const homeCities = ['Ouidah', 'Cotonou', 'Abomey', 'Abomey-Calavi', 'Parakou', 'Porto-Novo']
export const diasporaCities = ['Lagos', 'Paris', 'Abidjan', 'Montréal']

export async function mockGame(page: Page, options: Partial<GameOptions> = {}): Promise<{ calls: Call[]; to: (path: string) => Call[] }> {
  const state = { searchingPolls: 0, remainingMs: 8000, failAnswerOnce: false, city: 'Ouidah', phoneVerified: false, features: [] as string[], country: 'BJ', owned: false, stepsDone: 0, trailType: 'self_guided' as const,
    paymentStatus: 'succeeded' as const, paymentPolls: 0, failPurchaseOnce: false, gift: false, offer: false, merchantClosed: false, failScanOnce: false, redeemRefusal: null as GameOptions['redeemRefusal'],
    ...options, answered: 0, score: 0, opponent: 0, usedCoupons: ['VODUN-CAFE'] }
  const calls: Call[] = []

  const me = () => ({
    player: { id: '01jd0000000000000000000000', nickname: 'Koffi_229', city: state.city, country: state.country, locale: 'fr', elo: 1200, streak_days: 3, phone_verified: state.phoneVerified },
    cards_count: 2,
    season: { name: 'Vodun', starts_on: '2026-12-28', ends_on: '2027-01-17' },
    features: state.features,
  })

  const duel = (searching = false) => {
    const finished = state.answered >= TOTAL
    return {
      duel: {
        id: DUEL, mode: 'live', side: 'a',
        state: searching ? 'searching' : finished ? 'finished' : 'playing',
        outcome: finished ? (state.score > state.opponent ? 'win' : 'lose') : null,
        questions_count: TOTAL, seconds: 8, channel: `duel.${DUEL}`,
        me: { score: state.score, elo: finished ? 1216 : 1200, elo_delta: finished ? 16 : null, city: state.city, city_points: finished ? 100 : null, answers: [] },
        opponent: searching ? null : { nickname: 'Adjoa_B', city: 'Porto-Novo', score: state.opponent },
        card: finished ? { code: 'requin', icon: 'requin', name: 'Requin de Béhanzin' } : null,
        challenge_url: finished ? `http://localhost:5173/#/defi/${DUEL}-a` : null,
        trail_offer: finished && state.offer ? { trail_id: 1, name: 'Parcours exemple', theme: 'history', mastery: 70 } : null,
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

  const cities = (kind: string) =>
    (kind === 'diaspora' ? diasporaCities : homeCities).map((city, index) => ({
      rank: index + 1, city, country: 'BJ', points: Math.max(0, 500 - index * 120), mine: city === state.city,
    }))

  const cards = () =>
    ['cauri', 'pirogue', 'porte', 'raphia', 'requin', 'tata', 'tambour', 'masque', 'bouclier', 'calebasse', 'arbre', 'ananas'].map((code, index) => ({
      code, icon: code, name: `Carte ${code}`, exclusive: index >= 10, owned: index < 2, earned_at: index < 2 ? '2026-12-28T10:00:00Z' : null,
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
      return ok(me())
    }
    if (path === '/me') return ok(me())
    if (path === '/daily-challenge') {
      return ok({ date: '2026-12-28', questions_count: 5, played: false, duel_id: null, streak_days: 3, joker_available: true, me: null, leaderboard: [] })
    }
    if (path === '/cards') return ok(cards())
    if (path === '/leaderboards/cities') return ok(cities(url.searchParams.get('kind') ?? 'home'))
    if (path === '/players') return ok({ player: me().player, token: 'jeton-de-test' }, 201)
    if (path === '/players/verify-phone') return ok({ phone: '+229 •••• ••00', expires_in: 600 }, 202)
    if (path === '/players/verify-phone/confirm') {
      state.phoneVerified = true
      return ok({ player: me().player, token: null, recovered: false })
    }
    if (path === '/duels' && method === 'POST') return ok(duel(state.searchingPolls > 0), 201)
    if (path === `/duels/${DUEL}`) return ok(duel(state.searchingPolls-- > 0))

    if (path === `/duels/${DUEL}/question`) {
      if (state.answered >= TOTAL) return conflict()

      return ok({
        position: state.answered + 1, total: TOTAL, decisive: false, question_id: 100 + state.answered, theme: 'history',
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
      state.score += correct ? 143 : 0
      state.opponent += 100

      return ok({
        position: body.position, is_correct: correct, timed_out: body.answer_index === null, correct_index: 0,
        explanation: 'Explication de la réponse.', points: correct ? 143 : 0, elapsed_ms: 1000,
        score: state.score, opponent_score: state.opponent, finished: state.answered >= TOTAL,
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

      return ok({ id: PURCHASE, status: 'pending', trail_id: 1, gift: state.gift, beneficiary: body.beneficiary ?? null, payment: payment('pending') }, 201)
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

  return { calls, to: (path: string) => calls.filter((call) => call.path === path) }
}

/** Joueur déjà inscrit : le jeton est posé avant le chargement de la page. */
export async function signedIn(page: Page): Promise<void> {
  await page.addInitScript(() => localStorage.setItem('token', 'jeton-de-test'))
}

export const duelPath = `/duels/${DUEL}`
