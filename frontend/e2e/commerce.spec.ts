import { expect, test } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Lot 8, groupe D : l'écran qu'ouvre le QR d'un commerçant, et l'utilisation d'un coupon. L'API est simulée
// (e2e/mock.ts) : ces tests vérifient l'écran, pas le serveur, qui a ses propres tests.

// Le téléphone est à l'heure de Cotonou (UTC+1) : l'heure du serveur, 18:42 UTC, s'y lit 19:42.
test.use({ timezoneId: 'Africa/Porto-Novo' })

const qr = '/#/qr/OUI-001?t=jeton-du-qr'
const scan = '/qr/OUI-001/scan'
const redeem = (code: string) => `/coupons/${code}/redeem`

const coupon = (page: import('@playwright/test').Page, discount: string) => page.getByRole('listitem').filter({ hasText: discount })

test('scan : le commerce et ses trois coupons, chacun dans son état', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto(qr)

  await expect(page.getByRole('heading', { name: 'Chez Adjoa' })).toBeVisible()
  await expect(page.getByText('Ouidah')).toBeVisible()
  await expect(page.getByText('Commerce vedette')).toBeVisible()
  // Le jeton de l'adresse part dans le corps, jamais dans l'adresse de l'appel.
  expect(game.to(scan)).toHaveLength(1)
  expect(game.to(scan)[0].body).toEqual({ token: 'jeton-du-qr' })

  const toUse = coupon(page, "10 % sur l'addition")
  await expect(toUse.getByText("Jusqu'au 17 janvier 2027")).toBeVisible()
  await expect(toUse.getByRole('button', { name: 'Utiliser' })).toBeVisible()

  const used = coupon(page, 'Un café offert')
  await expect(used.getByText('Déjà utilisé')).toBeVisible()
  await expect(used.getByRole('button', { name: 'Revoir ma preuve' })).toBeVisible()
  await expect(used.getByRole('button', { name: 'Utiliser' })).toHaveCount(0)

  const exhausted = coupon(page, '5 % sur les tissus')
  await expect(exhausted.getByText('Épuisé')).toBeVisible()
  await expect(exhausted.getByRole('button')).toHaveCount(0)

  // Hors navigation basse : aucun onglet n'est allumé, et rien n'est utilisé sans geste du joueur.
  await expect(page.getByRole('navigation').getByRole('link')).toHaveCount(5)
  expect(game.calls.filter((call) => call.path.includes('/redeem'))).toHaveLength(0)
})

test('utiliser : confirmation, puis preuve avec l\'heure et le code de contrôle du serveur', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto(qr)

  await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
  await expect(page.getByRole('heading', { name: 'Utiliser ce coupon maintenant ?' })).toBeVisible()
  await expect(page.getByText("Il ne sert qu'une fois. Ne l'utilise que devant le commerçant.")).toBeVisible()
  // Rien n'est parti avant la confirmation ; annuler ne consomme rien.
  expect(game.to(redeem('VODUN-REPAS'))).toHaveLength(0)
  await page.getByRole('button', { name: 'Annuler' }).click()
  expect(game.to(redeem('VODUN-REPAS'))).toHaveLength(0)

  await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
  await page.getByRole('button', { name: 'Oui, utiliser' }).click()

  const proof = page.getByRole('region', { name: 'Coupon utilisé' })
  await expect(proof.getByText('Chez Adjoa')).toBeVisible()
  await expect(proof.getByText("10 % sur l'addition")).toBeVisible()
  await expect(proof.getByText('K7P4')).toBeVisible()
  // L'heure du serveur, à l'heure locale du téléphone.
  await expect(proof.locator('time')).toHaveAttribute('datetime', '2027-01-03T18:42:10Z')
  await expect(proof.locator('time')).toHaveText(/3 janvier 2027.*19:42/)

  // L'appel part sans corps.
  const [call] = game.to(redeem('VODUN-REPAS'))
  expect(call.method).toBe('POST')
  expect(call.body).toBeNull()

  await page.getByRole('button', { name: 'Retour aux coupons' }).click()
  await expect(coupon(page, "10 % sur l'addition").getByText('Déjà utilisé')).toBeVisible()
  await expect(coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' })).toHaveCount(0)
})

test('un coupon déjà utilisé se revoit : la même preuve, sans confirmation, et pas comme une première fois', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto(qr)

  await coupon(page, 'Un café offert').getByRole('button', { name: 'Revoir ma preuve' }).click()

  // Le titre dit la date de l'utilisation, sur fond rouge ; ni « Coupon utilisé », ni la consigne de la première fois.
  const proof = page.getByRole('region', { name: /^Déjà utilisé le 3 janvier 2027.*19:42$/ })
  await expect(proof.getByRole('heading')).toHaveClass(/bg-rouge/)
  await expect(page.getByText('Coupon utilisé')).toHaveCount(0)
  await expect(page.getByText('Montre cet écran au commerçant.')).toHaveCount(0)
  await expect(proof.getByText('Un café offert')).toBeVisible()
  await expect(proof.getByText('K7P4')).toBeVisible()
  await expect(proof.locator('time')).toHaveText(/19:42/)
  expect(game.to(redeem('VODUN-CAFE'))).toHaveLength(1)
})

test('confirmation rejouée après une coupure (200) : c\'est encore la première présentation', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  // Le serveur avait enregistré l'utilisation, la réponse s'était perdue : il rend la même, en 200.
  await page.route(`**/api/v1${redeem('VODUN-REPAS')}`, (route) =>
    route.fulfill({ status: 200, json: { data: { code: 'VODUN-REPAS', merchant: 'Chez Adjoa', discount: "10 % sur l'addition", redeemed_at: '2027-01-03T18:42:10Z', control: 'K7P4' } } }),
  )
  await page.goto(qr)

  await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
  await page.getByRole('button', { name: 'Oui, utiliser' }).click()

  await expect(page.getByRole('region', { name: 'Coupon utilisé' })).toBeVisible()
  await expect(page.getByText('Montre cet écran au commerçant.')).toBeVisible()
})

test('refus : numéro non vérifié, avec le lien vers la vérification', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { redeemRefusal: 'phone_unverified' })
  await page.goto(qr)

  await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
  await page.getByRole('button', { name: 'Oui, utiliser' }).click()

  await expect(page.getByRole('alert')).toContainText('Il faut un numéro vérifié pour utiliser un coupon.')
  // Le coupon n'est pas consommé.
  await expect(coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' })).toBeVisible()

  await page.getByRole('alert').getByRole('link', { name: 'Vérifier mon numéro' }).click()
  await expect(page).toHaveURL(/#\/telephone$/)
  await expect(page.getByRole('heading', { name: 'Vérifier mon numéro' })).toBeVisible()
})

test('refus : passage trop ancien, il faut rescanner le QR', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { redeemRefusal: 'scan_required' })
  await page.goto(qr)

  await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
  await page.getByRole('button', { name: 'Oui, utiliser' }).click()

  await expect(page.getByRole('alert')).toHaveText('Ton passage date de plus de quinze minutes. Rescanne le QR du commerce, puis réessaie.')
  await expect(page.getByRole('link', { name: 'Vérifier mon numéro' })).toHaveCount(0)
})

for (const [reason, message] of [
  ['exhausted', 'Ce coupon est épuisé.'],
  ['expired', 'Ce coupon a expiré.'],
  ['suspended', 'Ce coupon est suspendu pour le moment.'],
  ['already_used', 'Ce numéro a déjà utilisé ce coupon avec un autre compte.'],
] as const) {
  test(`refus : ${reason}`, async ({ page }) => {
    await signedIn(page)
    await mockGame(page, { redeemRefusal: reason })
    await page.goto(qr)

    await coupon(page, "10 % sur l'addition").getByRole('button', { name: 'Utiliser' }).click()
    await page.getByRole('button', { name: 'Oui, utiliser' }).click()

    await expect(page.getByRole('alert')).toHaveText(message)
    await expect(page.getByRole('region', { name: 'Coupon utilisé' })).toHaveCount(0)
  })
}

test('QR non reconnu : jeton faux ou commerce inconnu, sans distinction', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/#/qr/OUI-001?t=mauvais-jeton')

  await expect(page.getByRole('heading', { name: 'QR non reconnu' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Utiliser' })).toHaveCount(0)
  await page.getByRole('link', { name: "Retour à l'accueil" }).click()
  await expect(page).toHaveURL(/#\/$/)
})

test('fonction pas encore ouverte par l\'équipe (503)', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { merchantClosed: true })
  await page.goto(qr)

  await expect(page.getByRole('heading', { name: 'Pas encore disponible' })).toBeVisible()
  await expect(page.getByText('Les coupons des commerçants ouvriront bientôt.')).toBeVisible()
})

test('coupure de réseau au scan : message, puis nouvel essai', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { failScanOnce: true })
  await page.goto(qr)

  await expect(page.getByRole('alert')).toContainText('Connexion impossible. Vérifie ton réseau et réessaie.')
  await page.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByRole('heading', { name: 'Chez Adjoa' })).toBeVisible()
  expect(game.to(scan)).toHaveLength(2)
})

test('un visiteur sans compte passe par l\'arrivée, puis revient sur le commerce', async ({ page }) => {
  const game = await mockGame(page)
  await page.goto(qr)

  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  expect(await page.evaluate(() => sessionStorage.getItem('pending'))).toBe('/qr/OUI-001?t=jeton-du-qr')
  expect(game.to(scan)).toHaveLength(0)

  await page.getByLabel('Pseudo').fill('Koffi_229')
  await page.getByRole('button', { name: 'Commencer' }).click()

  await expect(page.getByRole('heading', { name: 'Chez Adjoa' })).toBeVisible()
  await expect(page).toHaveURL(/#\/qr\/OUI-001\?t=jeton-du-qr$/)
  expect(game.to(scan)[0].body).toEqual({ token: 'jeton-du-qr' })
})
