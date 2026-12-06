import { expect, test } from '@playwright/test'
import { duelPath, mockGame, signedIn } from './mock'

// Corrections de la revue du lot 4 (branche lot-4/revue-corrections) : un test par défaut relevé.

const rightAnswer = { name: /Réponse juste/ }

test('question refusée sans 409 avant la première : erreur et Réessayer, puis la question', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { failQuestionOnce: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByRole('alert')).toContainText('Service momentanément indisponible.')
  await page.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByText('Question 1/7')).toBeVisible()
})

test('reprise en attente de l\'adversaire : la question décisive ajoutée ensuite est jouée', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { opponentPlaying: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()
  for (let position = 1; position <= 7; position++) {
    await expect(page.getByText(`Question ${position}/7`)).toBeVisible()
    await page.getByRole('button', rightAnswer).click()
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }
  await expect(page.getByText('En attente de ton adversaire…')).toBeVisible()

  // Rechargement : l'écran ne garde aucune question, il reprend le duel en cours par le 409 de POST /duels.
  await page.route('**/api/v1/duels', (route) =>
    route.fulfill({ status: 409, json: { error: { code: 'conflict', message: 'Conflit.', details: { duel_id: '01jd0000000000000000000001' } } } }),
  )
  await page.reload()
  await page.getByRole('button', { name: 'Lancer un duel' }).click()
  await expect(page.getByText('En attente de ton adversaire…')).toBeVisible()

  game.addDecisive()
  await expect(page.getByText('Question décisive')).toBeVisible()
  await page.getByRole('button', rightAnswer).click()
  await page.getByRole('button', { name: 'Voir le résultat' }).click()
  await expect(page.getByRole('heading', { name: 'Victoire' })).toBeVisible()
  expect(game.to(`${duelPath}/answers`).map((call) => (call.body as { position: number }).position)).toEqual([1, 2, 3, 4, 5, 6, 7, 8])
})

test('réponse enregistrée mais réponse HTTP perdue : Réessayer se recale sur le serveur', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { loseAnswerOnce: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await page.getByRole('button', rightAnswer).click()
  await expect(page.getByRole('alert')).toContainText('Connexion perdue')
  await page.getByRole('button', { name: 'Réessayer' }).click()

  // Le serveur avait la réponse : question suivante, et score repris de lui.
  await expect(page.getByText('Question 2/7')).toBeVisible()
  await expect(page.getByTestId('my-score')).toHaveText('143')
})

test('jeton révoqué sur un lien de défi : le défi reprend après l\'inscription', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  let revoked = true
  await page.route('**/api/v1/duels', (route) => {
    if (!revoked) return route.fallback()
    revoked = false
    return route.fulfill({ status: 401, json: { error: { code: 'unauthenticated', message: 'Non authentifié.', details: null } } })
  })
  await page.goto('/#/defi/01jd0000000000000000000009-b')

  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  await page.getByLabel('Pseudo').fill('Ami_Paris')
  await page.getByRole('button', { name: 'Commencer' }).click()

  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(revoked).toBe(false) // le premier lancement a bien reçu le 401
  expect(game.to('/duels')[0].body).toEqual({ challenge: '01jd0000000000000000000009-b' })
})

test('duel annulé par le serveur : retour à l\'avant-duel avec un message, plus de lecture', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { searchingPolls: 1, cancelled: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByRole('alert')).toHaveText('Ce duel a été annulé. Relance une partie.')
  await expect(page.getByRole('button', { name: 'Lancer un duel' })).toBeEnabled()
  const reads = game.to(duelPath).length
  await page.waitForTimeout(2500)
  expect(game.to(duelPath)).toHaveLength(reads)
})

test('écran quitté pendant la demande de question : aucune réponse ne part en arrière-plan', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { remainingMs: 300 })
  let release: () => void = () => undefined
  let asked = false
  const held = new Promise<void>((resolve) => (release = resolve))
  await page.route('**/api/v1/duels/*/question', async (route) => {
    asked = true
    await held
    await route.fallback()
  })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()
  await expect.poll(() => asked).toBe(true)

  await page.getByRole('link', { name: 'Ligues' }).click()
  await expect(page.getByRole('heading', { name: 'Ligues' })).toBeVisible()
  release()
  await page.waitForTimeout(1500)
  expect(game.to(`${duelPath}/answers`)).toHaveLength(0)
})

test('ligues : la réponse lente de l\'onglet quitté n\'écrase pas l\'autre', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  let release: () => void = () => undefined
  const held = new Promise<void>((resolve) => (release = resolve))
  await page.route('**/api/v1/leaderboards/cities?kind=home', async (route) => {
    await held
    await route.fallback()
  })
  await page.goto('/#/ligues')

  await page.getByRole('tab', { name: 'Diaspora' }).click()
  await expect(page.getByText('Lagos')).toBeVisible()
  release()
  await page.waitForTimeout(500)
  await expect(page.getByText('Lagos')).toBeVisible()
  await expect(page.getByText('Cotonou')).toHaveCount(0)
})
