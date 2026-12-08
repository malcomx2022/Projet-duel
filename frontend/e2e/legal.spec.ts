import { expect, test } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Règlement du jeu et données personnelles : lus sans compte, texte venu de l'API (e2e/mock.ts).

test('#/reglement sans compte : titres et paragraphes, sans navigation basse ni inscription', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto('/#/reglement')

  await expect(page.getByRole('heading', { level: 1, name: 'Règlement du jeu' })).toBeVisible()
  await expect(page.getByRole('heading', { level: 2, name: 'Le jeu' })).toBeVisible()
  await expect(page.getByText('Duel Bénin est gratuit. Aucune mise.')).toBeVisible()
  await expect(page.getByRole('heading', { level: 2, name: 'Lots' })).toBeVisible()
  expect(game.calls.map((call) => `${call.method} ${call.path}`)).toEqual(['GET /legal/rules'])
  await expect(page.getByRole('navigation')).toHaveCount(0)
  expect(page.url()).toContain('#/reglement')
})

test('#/donnees sans texte publié : message clair', async ({ page }) => {
  await mockGame(page)
  await page.goto('/#/donnees')

  await expect(page.getByRole('heading', { level: 1, name: 'Données personnelles' })).toBeVisible()
  await expect(page.getByRole('alert')).toContainText("Ce texte n'est pas encore disponible.")
})

test("l'arrivée mène au règlement, et « Retour » y ramène", async ({ page }) => {
  await mockGame(page)
  await page.goto('/#/bienvenue')

  await page.getByRole('link', { name: 'règlement du jeu' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Règlement du jeu' })).toBeVisible()
  await page.getByRole('button', { name: 'Retour' }).click()
  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
})

test('#/donnees, connecté : supprimer son compte en deux temps, puis retour à l\'arrivée sans jeton', async ({ page }) => {
  const game = await mockGame(page)
  await signedIn(page)
  await page.goto('/#/donnees')

  await page.getByRole('button', { name: 'Supprimer mon compte' }).click()
  await expect(page.getByText('Supprimer ton compte pour de bon ?')).toBeVisible()
  expect(game.to('/me').filter((call) => call.method === 'DELETE')).toHaveLength(0)

  await page.getByRole('button', { name: 'Oui, supprimer' }).click()
  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  expect(game.to('/me').filter((call) => call.method === 'DELETE')).toHaveLength(1)
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

test('#/donnees sans compte : rien à supprimer', async ({ page }) => {
  await mockGame(page)
  await page.goto('/#/donnees')

  await expect(page.getByRole('heading', { level: 1, name: 'Données personnelles' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Supprimer mon compte' })).toHaveCount(0)
})
