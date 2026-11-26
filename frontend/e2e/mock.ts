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
}

export interface Call {
  method: string
  path: string
  body: unknown
}

const DUEL = '01jd0000000000000000000001'
const TOTAL = 7

export const homeCities = ['Ouidah', 'Cotonou', 'Abomey', 'Abomey-Calavi', 'Parakou', 'Porto-Novo']
export const diasporaCities = ['Lagos', 'Paris', 'Abidjan', 'Montréal']

export async function mockGame(page: Page, options: Partial<GameOptions> = {}): Promise<{ calls: Call[]; to: (path: string) => Call[] }> {
  const state = { searchingPolls: 0, remainingMs: 8000, failAnswerOnce: false, city: 'Ouidah', phoneVerified: false, ...options, answered: 0, score: 0, opponent: 0 }
  const calls: Call[] = []

  const me = () => ({
    player: { id: '01jd0000000000000000000000', nickname: 'Koffi_229', city: state.city, country: 'BJ', locale: 'fr', elo: 1200, streak_days: 3, phone_verified: state.phoneVerified },
    cards_count: 2,
    season: { name: 'Vodun', starts_on: '2026-12-28', ends_on: '2027-01-17' },
    features: [],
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
      },
    }
  }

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
    calls.push({ method, path: path + url.search, body })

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

    return route.fulfill({ status: 404, json: { error: { code: 'not_found', message: 'Introuvable.', details: null } } })
  })

  return { calls, to: (path: string) => calls.filter((call) => call.path === path) }
}

/** Joueur déjà inscrit : le jeton est posé avant le chargement de la page. */
export async function signedIn(page: Page): Promise<void> {
  await page.addInitScript(() => localStorage.setItem('token', 'jeton-de-test'))
}

export const duelPath = `/duels/${DUEL}`
