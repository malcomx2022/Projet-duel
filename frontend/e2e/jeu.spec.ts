import { expect, test } from '@playwright/test'
import { duelPath, mockGame, signedIn } from './mock'

// Lot 2, groupe H : écrans du jeu. L'API est simulée (e2e/mock.ts) : ces tests vérifient les écrans,
// pas le serveur, qui a ses propres tests.

const rightAnswer = { name: /Réponse juste/ }

// --- H1 : écran de duel ---

test('duel complet : recherche, sept questions, résultat, partage', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { searchingPolls: 1 })
  await page.goto('/')

  await page.getByRole('link', { name: 'Lancer un duel' }).click()
  await expect(page.getByRole('heading', { name: 'Prêt pour un duel ?' })).toBeVisible()
  await page.getByRole('button', { name: 'Lancer un duel' }).click()
  await expect(page.getByText("Recherche d'un adversaire…")).toBeVisible()

  for (let position = 1; position <= 7; position++) {
    await expect(page.getByText(`Question ${position}/7 · Histoire`)).toBeVisible()
    await expect(page.getByRole('progressbar', { name: 'Temps restant' })).toBeVisible()
    await page.getByRole('button', rightAnswer).click()

    // La correction n'apparaît qu'après la réponse, avec les scores des deux joueurs.
    await expect(page.getByText('Bonne réponse · +143')).toBeVisible()
    await expect(page.getByText('Explication de la réponse.')).toBeVisible()
    await expect(page.getByTestId('my-score')).toHaveText(String(position * 143))
    await expect(page.getByTestId('opponent-score')).toHaveText(String(position * 100))
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }

  // H2 : résultat et partage
  await expect(page.getByRole('heading', { name: 'Victoire' })).toBeVisible()
  await expect(page.getByTestId('final-score')).toHaveText('1001')
  await expect(page.getByText('Adjoa_B 700')).toBeVisible()
  await expect(page.getByText('+16')).toBeVisible()
  await expect(page.getByText('pour Ouidah')).toBeVisible()
  await expect(page.getByText('Requin de Béhanzin')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Revanche' })).toBeVisible()

  const share = await page.getByRole('link', { name: 'Défier un ami sur WhatsApp' }).getAttribute('href')
  expect(share).toContain('https://wa.me/?text=')
  expect(decodeURIComponent(share!)).toContain('1001 points')
  expect(decodeURIComponent(share!)).toContain('http://localhost:5173/#/defi/01jd0000000000000000000001-a')

  expect(game.to(`${duelPath}/answers`)).toHaveLength(7)
})

test('temps écoulé : la question se ferme seule et le serveur en est informé', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { remainingMs: 500 })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByText('Temps écoulé')).toBeVisible()
  await expect(page.getByRole('button', rightAnswer)).toBeDisabled()
  expect(game.to(`${duelPath}/answers`)[0].body).toEqual({ position: 1, answer_index: null })
})

test('double appui : une seule réponse part', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await page.getByRole('button', rightAnswer).dblclick()
  await page.getByRole('button', { name: /Réponse B/ }).click({ force: true }) // et une autre réponse, pendant qu'on y est

  await expect(page.getByText('Bonne réponse · +143')).toBeVisible()
  expect(game.to(`${duelPath}/answers`)).toHaveLength(1)
})

test('coupure de réseau en plein duel : la partie reprend', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { failAnswerOnce: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await page.getByRole('button', rightAnswer).click()
  await expect(page.getByRole('alert')).toContainText('Connexion perdue')

  await page.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByText('Question 1/7')).toBeVisible() // le serveur n'avait pas reçu la réponse
  await page.getByRole('button', rightAnswer).click()

  await expect(page.getByText('Bonne réponse · +143')).toBeVisible()
  expect(game.to(`${duelPath}/question`)).toHaveLength(2)
})

test('reprise d\'un duel déjà en cours', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  // Le serveur refuse d'en lancer un second et donne l'identifiant du duel en cours.
  await page.route('**/api/v1/duels', (route) =>
    route.fulfill({ status: 409, json: { error: { code: 'conflict', message: 'Conflit.', details: { duel_id: '01jd0000000000000000000001' } } } }),
  )
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to(duelPath)).toHaveLength(1)
})

// --- H2 : lien de défi ---

test('le lien de défi lance le duel contre la partie désignée', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)

  await page.goto('/#/defi/01jd0000000000000000000009-b')

  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to('/duels')[0].body).toEqual({ challenge: '01jd0000000000000000000009-b' })
})

test('un ami sans compte relève le défi après s\'être inscrit', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto('/#/defi/01jd0000000000000000000009-b')

  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  await page.getByLabel('Pseudo').fill('Ami_Paris')
  await page.getByRole('button', { name: 'Commencer' }).click()

  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to('/duels')[0].body).toEqual({ challenge: '01jd0000000000000000000009-b' })
})

// --- H3 : accueil ---

test('accueil : série, défi du jour, changement de ville', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/')

  await expect(page.getByText('3 jours')).toBeVisible()
  await expect(page.getByText('2/12')).toBeVisible()
  await expect(page.getByText('5 questions, les mêmes pour tous')).toBeVisible()

  await page.getByLabel('Ma ville').selectOption('Paris')
  await expect(page.getByLabel('Ma ville')).toHaveValue('Paris')
  expect(game.calls.find((call) => call.method === 'PATCH')).toMatchObject({ path: '/me', body: { city: 'Paris' } })

  await page.getByTestId('daily').click()
  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to('/duels')[0].body).toEqual({ mode: 'daily' })
})

// --- H4 : ligues et carnet ---

test('ligues : la ville du joueur est mise en avant, et on bascule vers la diaspora', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/#/ligues')

  const rows = page.getByRole('listitem')
  await expect(rows).toHaveCount(6)
  await expect(rows.first()).toContainText('Ouidah')
  await expect(rows.first()).toHaveAttribute('aria-current', 'true')
  await expect(page.getByRole('tab', { name: 'Villes' })).toHaveAttribute('aria-selected', 'true')

  await page.getByRole('tab', { name: 'Diaspora' }).click()
  await expect(rows).toHaveCount(4)
  await expect(rows.first()).toContainText('Lagos')
  await expect(page.getByRole('listitem').filter({ hasText: 'Paris' })).toBeVisible()
  expect(game.calls.map((call) => call.path)).toContain('/leaderboards/cities?kind=diaspora')
})

test('ligues : un joueur de la diaspora arrive sur sa ligue', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { city: 'Paris' })
  await page.goto('/#/ligues')

  await expect(page.getByRole('tab', { name: 'Diaspora' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('listitem').filter({ hasText: 'Paris' })).toHaveAttribute('aria-current', 'true')
})

test('carnet : douze cartes, les gagnées nommées, les exclusives marquées « Parcours »', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/#/carnet')

  const cards = page.getByRole('listitem')
  await expect(cards).toHaveCount(12)
  await expect(page.locator('[data-owned="true"]')).toHaveCount(2)
  await expect(page.getByText('Carte cauri')).toBeVisible()
  await expect(page.getByText('Carte requin')).toHaveCount(0) // pas encore gagnée : son nom reste caché
  await expect(page.getByText('Parcours', { exact: true })).toHaveCount(3) // l'onglet et les deux cartes exclusives
})

// --- H5 : erreurs ---

test('hors connexion : chaque écran propose de réessayer', async ({ page }) => {
  await signedIn(page)
  await page.route('**/api/v1/**', (route) => route.abort('connectionfailed'))

  for (const path of ['/', '/#/ligues', '/#/carnet']) {
    await page.goto(path)
    await expect(page.getByRole('alert')).toContainText('Connexion impossible')
    await expect(page.getByRole('button', { name: 'Réessayer' })).toBeVisible()
  }
})
