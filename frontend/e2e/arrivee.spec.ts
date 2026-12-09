import { expect, test, type Page } from '@playwright/test'

// Réponses au format de backend/openapi.yaml.
const player = {
  id: '01JD0000000000000000000000',
  nickname: 'Koffi_229',
  city: 'Ouidah',
  country: 'BJ',
  locale: 'fr',
  elo: 1200,
  streak_days: 0,
  phone_verified: false,
}
const season = { name: 'Vodun', starts_on: '2026-12-28', ends_on: '2027-01-17', sponsor: null }
// Champs exigés par le schéma de GET /me : sans eux, l'accueil lirait des valeurs absentes.
const notifications = { opt_in: false, push_key: null }
const unauthenticated = { error: { code: 'unauthenticated', message: 'Connexion requise.', details: null } }
const daily = { date: '2026-12-28', questions_count: 5, played: false, duel_id: null, streak_days: 0, joker_available: true, me: null, leaderboard: [] }

async function mockApi(page: Page): Promise<{ created: Record<string, unknown>[] }> {
  const calls = { created: [] as Record<string, unknown>[] }

  await page.route('**/api/v1/players', async (route) => {
    calls.created.push(route.request().postDataJSON())
    await route.fulfill({ status: 201, json: { data: { player, token: 'jeton-de-test' } } })
  })
  await page.route('**/api/v1/daily-challenge', (route) => route.fulfill({ status: 200, json: { data: daily } }))
  // Tournois coupés dans les réglages : l'état de lancement. Sans cette route, la requête partirait vers le proxy de Vite.
  await page.route('**/api/v1/tournaments', (route) =>
    route.fulfill({ status: 503, json: { error: { code: 'endpoint_disabled', message: "Ce point d'accès est désactivé.", details: null } } }),
  )
  await page.route('**/api/v1/me', async (route) => {
    const authorized = route.request().headers().authorization === 'Bearer jeton-de-test'
    await route.fulfill(
      authorized
        ? { status: 200, json: { data: { player, cards_count: 0, season, features: [], notifications } } }
        : { status: 401, json: unauthenticated },
    )
  })

  return calls
}

test('arrivée, création du joueur, accueil au niveau 1200, changement de langue', async ({ page }) => {
  const calls = await mockApi(page)
  await page.goto('/')

  // Sans jeton : écran d'arrivée, sans navigation.
  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  await expect(page.getByRole('navigation')).toHaveCount(0)

  await page.getByLabel('Pseudo').fill('Koffi_229')
  await page.getByLabel('Ma ville').selectOption('Ouidah')
  await page.getByRole('button', { name: 'Commencer' }).click()

  // Accueil alimenté par GET /me.
  await expect(page.getByText('1200')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Saison Vodun' })).toBeVisible()
  await expect(page.getByText('28 déc. – 17 janv.')).toBeVisible()
  await expect(page.getByText('0 jour', { exact: true })).toBeVisible()
  await expect(page.getByText('0/14')).toBeVisible()

  // L'identifiant d'appareil est aléatoire, créé par le navigateur, et part avec l'inscription.
  expect(calls.created).toHaveLength(1)
  expect(calls.created[0]).toMatchObject({ nickname: 'Koffi_229', city: 'Ouidah', locale: 'fr' })
  expect(calls.created[0].device_hash).toMatch(/^[0-9a-f-]{36}$/)
  expect(await page.evaluate(() => localStorage.getItem('device'))).toBe(calls.created[0].device_hash)

  // Navigation basse à cinq entrées.
  const nav = page.getByRole('navigation')
  await expect(nav.getByRole('link')).toHaveText(['Accueil', 'Duel', 'Ligues', 'Parcours', 'Carnet'])

  // Le changement de langue traduit toute la coquille, et tient après rechargement.
  await page.getByRole('button', { name: 'Changer de langue' }).click()
  await expect(nav.getByRole('link')).toHaveText(['Home', 'Duel', 'Leagues', 'Trails', 'Cards'])
  await expect(page.getByRole('heading', { name: 'Vodun Season' })).toBeVisible()
  await expect(page.getByText('Rating')).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')

  await page.reload()
  await expect(page.getByText('Rating')).toBeVisible()

  // L'onglet Parcours reste une route vide jusqu'au lot 6.
  await nav.getByRole('link', { name: 'Trails' }).click()
  await expect(page.getByRole('heading', { name: 'Trails' })).toBeVisible()
  await expect(page.getByText('Coming soon.')).toBeVisible()
})

test('une erreur 401 ramène à l\'écran d\'arrivée', async ({ page }) => {
  await mockApi(page)
  await page.addInitScript(() => {
    if (!sessionStorage.getItem('seeded')) {
      localStorage.setItem('token', 'jeton-expire')
      sessionStorage.setItem('seeded', '1')
    }
  })
  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

test('l\'erreur du serveur s\'affiche sur l\'écran d\'arrivée', async ({ page }) => {
  await page.route('**/api/v1/players', (route) =>
    route.fulfill({
      status: 429,
      json: { error: { code: 'rate_limited', message: 'Trop de demandes. Réessayez dans un moment.', details: null } },
    }),
  )
  await page.goto('/')

  await page.getByLabel('Pseudo').fill('Koffi_229')
  await page.getByRole('button', { name: 'Commencer' }).click()

  await expect(page.getByRole('alert')).toHaveText('Trop de demandes. Réessayez dans un moment.')
})

test('une erreur de validation s\'affiche sous le champ concerné', async ({ page }) => {
  await page.route('**/api/v1/players', (route) =>
    route.fulfill({
      status: 422,
      json: {
        error: {
          code: 'validation_failed',
          message: 'Les données envoyées sont invalides.',
          details: { nickname: ['Le format du champ pseudo est invalide.'] },
        },
      },
    }),
  )
  await page.goto('/')

  await page.getByLabel('Pseudo').fill('Koffi_229')
  await page.getByRole('button', { name: 'Commencer' }).click()

  await expect(page.getByRole('alert')).toHaveText('Le format du champ pseudo est invalide.')
  await expect(page.getByLabel('Pseudo')).toHaveAttribute('aria-invalid', 'true')
})
