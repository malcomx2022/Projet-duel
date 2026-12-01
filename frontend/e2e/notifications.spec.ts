import { expect, test } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Lot 8, groupe J : le lien de désabonnement des SMS et l'accord du joueur. L'API est simulée (e2e/mock.ts).
// L'abonnement réel aux notifications du navigateur n'est pas testé ici : il demande un service worker actif
// (bloqué par playwright.config.ts) et un service de push.

const unsubscribe = '/notifications/unsubscribe'

test('#/stop sans compte : le jeton part dans le corps, la demande est confirmée, aucun compte n\'est créé', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto('/#/stop?t=42.signature')

  await expect(page.getByRole('heading', { name: 'Demande prise en compte' })).toBeVisible()
  await expect(page.getByText("Si ce lien vient d'un SMS de Duel Bénin, ce numéro ne recevra plus les SMS d'actualités du jeu.")).toBeVisible()
  await expect(page.getByRole('link', { name: "Aller à l'accueil" })).toBeVisible()

  // Un seul appel, celui du désabonnement : ni inscription, ni lecture du profil, ni redirection.
  expect(game.calls.map((call) => `${call.method} ${call.path}`)).toEqual([`POST ${unsubscribe}`])
  expect(game.to(unsubscribe)[0].body).toEqual({ token: '42.signature' })
  expect(page.url()).toContain('#/stop')
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
  await expect(page.getByRole('navigation')).toHaveCount(0)
})

test('#/stop sans jeton : lien incomplet, aucun appel', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto('/#/stop')

  await expect(page.getByRole('heading', { name: 'Lien incomplet' })).toBeVisible()
  await expect(page.getByRole('link', { name: "Aller à l'accueil" })).toBeVisible()
  expect(game.calls).toHaveLength(0)
})

test('#/stop, réseau coupé : message, puis « Réessayer » aboutit', async ({ page }) => {
  const game = await mockGame(page)
  let cut = true
  await page.route(`**/api/v1${unsubscribe}`, (route) => (cut ? route.abort('connectionfailed') : route.fallback()))
  await page.goto('/#/stop?t=42.signature')

  await expect(page.getByRole('alert')).toContainText('Connexion impossible. Vérifie ton réseau et réessaie.')
  await expect(page.getByRole('heading', { name: 'Demande prise en compte' })).toHaveCount(0)

  cut = false
  await page.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByRole('heading', { name: 'Demande prise en compte' })).toBeVisible()
  expect(game.to(unsubscribe).at(-1)?.body).toEqual({ token: '42.signature' })
})

test('accord SMS : l\'interrupteur envoie PATCH /me, et son état se relit au rechargement', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { phoneVerified: true })
  await page.goto('/')

  const sms = page.getByRole('switch', { name: 'Recevoir les SMS de Duel Bénin' })
  await expect(sms).not.toBeChecked()
  await expect(page.getByText('Au plus un message par jour, pour les actualités du jeu.')).toBeVisible()

  const patches = () => game.calls.filter((call) => call.method === 'PATCH' && call.path === '/me').map((call) => call.body)

  await sms.check()
  await expect.poll(patches).toEqual([{ notifications_opt_in: true }])
  await expect(sms).toBeEnabled()

  await page.reload()
  await expect(sms).toBeChecked()

  await sms.uncheck()
  await expect.poll(patches).toEqual([{ notifications_opt_in: true }, { notifications_opt_in: false }])
  await expect(sms).toBeEnabled()
  await page.reload()
  await expect(sms).not.toBeChecked()
})

test('accord SMS refusé par le réseau : l\'interrupteur revient à l\'état du serveur', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { phoneVerified: true })
  await page.route('**/api/v1/me', (route) => (route.request().method() === 'PATCH' ? route.abort('connectionfailed') : route.fallback()))
  await page.goto('/')

  const sms = page.getByRole('switch', { name: 'Recevoir les SMS de Duel Bénin' })
  await sms.click()
  await expect(page.getByTestId('notifications').getByRole('alert')).toHaveText('Connexion impossible. Vérifie ton réseau et réessaie.')
  await expect(sms).not.toBeChecked()
})

test('numéro non vérifié : pas d\'interrupteur SMS, un renvoi vers l\'écran du téléphone', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/')

  const block = page.getByTestId('notifications')
  await expect(block.getByText('Il faut un numéro vérifié pour recevoir les SMS de Duel Bénin.')).toBeVisible()
  await expect(block.getByRole('switch')).toHaveCount(0)

  await block.getByRole('link', { name: 'Vérifier mon numéro' }).click()
  await expect(page.getByRole('heading', { name: 'Vérifier mon numéro' })).toBeVisible()
})

test('clé de push nulle : l\'interrupteur de l\'appareil n\'est pas proposé', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { phoneVerified: true, pushKey: null })
  await page.goto('/')

  await expect(page.getByRole('switch', { name: 'Recevoir les SMS de Duel Bénin' })).toBeVisible()
  await expect(page.getByRole('switch', { name: 'Notifications sur cet appareil' })).toHaveCount(0)
})
