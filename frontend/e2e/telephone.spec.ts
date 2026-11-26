import { expect, test, type Page, type Route } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Réponses au format de backend/openapi.yaml. Une route posée ici passe avant celles de mock.ts.
const REQUEST = '**/api/v1/players/verify-phone'
const CONFIRM = '**/api/v1/players/verify-phone/confirm'

const refused = (status: number, code: string, message: string, details: Record<string, string[]> | null = null) =>
  (route: Route) => route.fulfill({ status, json: { error: { code, message, details } } })

const invalid = (field: string, message: string) =>
  refused(422, 'validation_failed', 'Les données envoyées sont invalides.', { [field]: [message] })

/** Ouvre l'écran, saisit un numéro et attend le champ du code. */
async function askCode(page: Page): Promise<void> {
  await page.goto('/#/telephone')
  await page.getByLabel('Numéro de téléphone').fill('01 97 00 00 00')
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()
  await expect(page.getByLabel('Code à 6 chiffres')).toBeVisible()
}

test.beforeEach(async ({ page }) => {
  await signedIn(page)
})

test('depuis l\'accueil : numéro, code, numéro vérifié, et jouer reste possible sans', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto('/')

  // L'entrée est présentée comme la condition pour recevoir un lot ; le duel reste offert sans vérification.
  const entry = page.getByTestId('phone')
  await expect(entry).toContainText('Vérifie ton numéro')
  await expect(entry).toContainText('Nécessaire pour recevoir un lot. Jouer reste possible sans.')
  await expect(page.getByRole('link', { name: 'Lancer un duel' })).toBeVisible()

  await entry.click()
  await expect(page.getByRole('heading', { name: 'Vérifier mon numéro' })).toBeVisible()
  // L'écran n'est pas un onglet : la navigation basse garde ses cinq entrées.
  await expect(page.getByRole('navigation').getByRole('link')).toHaveCount(5)

  // Au clavier : Entrée envoie le numéro, puis le curseur arrive dans le champ du code.
  await page.getByLabel('Numéro de téléphone').fill('  01 97 00 00 00 ')
  await page.keyboard.press('Enter')
  await expect(page.getByRole('status')).toHaveText('Code envoyé au +229 •••• ••00. Il est valable 10 minutes.')
  await expect(page.getByLabel('Code à 6 chiffres')).toBeFocused()

  await page.keyboard.type('123456')
  await page.keyboard.press('Enter')
  await expect(page.getByRole('heading', { name: 'Numéro vérifié' })).toBeVisible()
  await expect(page.getByText('Tu pourras recevoir un lot si tu en gagnes un.')).toBeVisible()

  expect(game.to('/players/verify-phone')[0].body).toEqual({ phone: '01 97 00 00 00' })
  expect(game.to('/players/verify-phone/confirm')[0].body).toEqual({ code: '123456' })

  await page.getByRole('link', { name: 'Retour à l\'accueil' }).click()
  await expect(page.getByTestId('phone')).toHaveText('Numéro vérifié')
  await expect(page.getByRole('link', { name: 'Vérifie ton numéro' })).toHaveCount(0)
})

test('un joueur déjà vérifié ne revoit pas le formulaire', async ({ page }) => {
  await mockGame(page, { phoneVerified: true })
  await page.goto('/#/telephone')

  await expect(page.getByRole('heading', { name: 'Numéro vérifié' })).toBeVisible()
  await expect(page.getByLabel('Numéro de téléphone')).toHaveCount(0)
})

test('numéro invalide : le message du serveur s\'affiche sous le champ', async ({ page }) => {
  await mockGame(page)
  await page.route(REQUEST, invalid('phone', "Ce numéro de téléphone n'est pas valide."))
  await page.goto('/#/telephone')

  await page.getByLabel('Numéro de téléphone').fill('12')
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()

  await expect(page.getByRole('alert')).toHaveText("Ce numéro de téléphone n'est pas valide.")
  await expect(page.getByLabel('Numéro de téléphone')).toHaveAttribute('aria-invalid', 'true')
  await expect(page.getByLabel('Code à 6 chiffres')).toHaveCount(0)
})

test('code faux : erreur sous le champ, puis le bon code passe', async ({ page }) => {
  await mockGame(page)
  let tries = 0
  await page.route(CONFIRM, (route) => (++tries === 1 ? invalid('code', "Ce code n'est pas le bon.")(route) : route.fallback()))
  await askCode(page)

  await page.getByLabel('Code à 6 chiffres').fill('000000')
  await page.getByRole('button', { name: 'Vérifier le code' }).click()
  await expect(page.getByRole('alert')).toHaveText("Ce code n'est pas le bon.")
  await expect(page.getByLabel('Code à 6 chiffres')).toHaveAttribute('aria-invalid', 'true')

  await page.getByLabel('Code à 6 chiffres').fill('123456')
  await page.getByRole('button', { name: 'Vérifier le code' }).click()
  await expect(page.getByRole('heading', { name: 'Numéro vérifié' })).toBeVisible()
})

test('code expiré : le joueur en redemande un pour le même numéro', async ({ page }) => {
  const game = await mockGame(page)
  await page.route(CONFIRM, invalid('code', "Ce code n'est plus valable. Demandez-en un nouveau."))
  await askCode(page)

  await page.getByLabel('Code à 6 chiffres').fill('123456')
  await page.getByRole('button', { name: 'Vérifier le code' }).click()
  await expect(page.getByRole('alert')).toHaveText("Ce code n'est plus valable. Demandez-en un nouveau.")

  await page.getByRole('button', { name: 'Renvoyer un code' }).click()
  await expect(page.getByRole('alert')).toHaveCount(0)
  await expect(page.getByLabel('Code à 6 chiffres')).toHaveValue('')
  expect(game.to('/players/verify-phone').map((call) => call.body)).toEqual([{ phone: '01 97 00 00 00' }, { phone: '01 97 00 00 00' }])
})

test('trop de demandes : le message du serveur s\'affiche, sans passer au code', async ({ page }) => {
  await mockGame(page)
  await page.route(REQUEST, refused(429, 'rate_limited', 'Trop de demandes. Réessayez dans un moment.'))
  await page.goto('/#/telephone')

  await page.getByLabel('Numéro de téléphone').fill('01 97 00 00 00')
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()

  await expect(page.getByRole('alert')).toHaveText('Trop de demandes. Réessayez dans un moment.')
  await expect(page.getByLabel('Code à 6 chiffres')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Recevoir un code par SMS' })).toBeEnabled()
})

test('réseau coupé : message de l\'interface, puis un nouvel essai réussit', async ({ page }) => {
  await mockGame(page)
  let cut = true
  await page.route(REQUEST, (route) => (cut ? route.abort('connectionfailed') : route.fallback()))
  await page.goto('/#/telephone')

  await page.getByLabel('Numéro de téléphone').fill('01 97 00 00 00')
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()
  await expect(page.getByRole('alert')).toHaveText('Connexion impossible. Vérifie ton réseau et réessaie.')

  cut = false
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()
  await expect(page.getByLabel('Code à 6 chiffres')).toBeVisible()
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('changer de numéro revient au premier temps en gardant la saisie', async ({ page }) => {
  await mockGame(page)
  await askCode(page)

  await page.getByRole('button', { name: 'Changer de numéro' }).click()
  await expect(page.getByLabel('Numéro de téléphone')).toHaveValue('01 97 00 00 00')
})

test('numéro déjà relié à un compte : le joueur est prévenu, puis retrouve ce compte et son jeton', async ({ page }) => {
  await mockGame(page)
  await page.route(CONFIRM, (route) =>
    route.fulfill({
      status: 200,
      json: {
        data: {
          player: { id: '01jd0000000000000000000009', nickname: 'Ancien_compte', city: 'Cotonou', country: 'BJ', locale: 'fr', elo: 1340, streak_days: 0, phone_verified: true },
          token: 'jeton-retrouve',
          recovered: true,
        },
      },
    }),
  )
  await page.goto('/#/telephone')
  await expect(page.getByText('tu retrouveras ce compte et ce que tu as joué sur cet appareil sera abandonné')).toBeVisible()

  await page.getByLabel('Numéro de téléphone').fill('01 97 00 00 00')
  await page.getByRole('button', { name: 'Recevoir un code par SMS' }).click()
  await page.getByLabel('Code à 6 chiffres').fill('123456')
  await page.getByRole('button', { name: 'Vérifier le code' }).click()

  await expect(page.getByText('Tu as retrouvé ton compte.')).toBeVisible()
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBe('jeton-retrouve')
})

test('l\'écran se lit en anglais', async ({ page }) => {
  await mockGame(page)
  await page.goto('/#/telephone')
  await page.getByRole('button', { name: 'Changer de langue' }).click()

  await expect(page.getByRole('heading', { name: 'Verify my number' })).toBeVisible()
  await page.getByLabel('Phone number').fill('01 97 00 00 00')
  await page.getByRole('button', { name: 'Get a code by SMS' }).click()
  await expect(page.getByRole('status')).toHaveText('Code sent to +229 •••• ••00. It is valid for 10 minutes.')
})
