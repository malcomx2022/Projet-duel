import { expect, test } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Lot 6, groupe E : écrans Parcours, étapes et retour de paiement. L'API est simulée (e2e/mock.ts) :
// ces tests vérifient les écrans, pas le serveur, qui a ses propres tests.

const open = ['trails', 'purchases']
const purchases = '/trails/1/purchases'

test('l\'onglet reste « Bientôt disponible » tant que les parcours sont coupés', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/#/parcours')

  await expect(page.getByRole('heading', { name: 'Parcours' })).toBeVisible()
  await expect(page.getByText('Bientôt disponible.')).toBeVisible()
  expect(game.to('/trails')).toHaveLength(0)
})

test('achat pour soi : prix du serveur, paiement, puis le parcours est ouvert', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open, paymentPolls: 1 })
  await page.goto('/')
  await page.getByRole('link', { name: 'Parcours' }).click()

  const card = page.getByRole('article', { name: 'Parcours exemple' })
  await expect(card.getByText('Sur place · autoguidé · 2 étapes')).toBeVisible()
  await expect(card.getByText(/^2\s000 FCFA$/)).toBeVisible()
  await expect(card.getByText('Paiement en francs CFA')).toHaveCount(0)
  await card.getByRole('button', { name: 'Acheter' }).click()

  // Retour de la page de l'agrégateur : d'abord en attente, puis le serveur confirme.
  await expect(page.getByRole('heading', { name: 'Paiement en cours de vérification' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Paiement reçu' })).toBeVisible({ timeout: 10_000 })

  // Rien ne part du navigateur que la clé d'idempotence : ni prix, ni devise.
  const [call] = game.to(purchases)
  expect(call.body).toEqual({})
  expect(call.key).toMatch(/^[0-9a-f-]{36}$/)

  await page.getByRole('link', { name: 'Voir mes parcours' }).click()
  await expect(page.getByText('Étapes · 0/2')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Continuer le parcours' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Acheter' })).toHaveCount(0)
})

test('un nouvel essai après une panne rejoue la même clé d\'idempotence', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open, failPurchaseOnce: true })
  await page.goto('/#/parcours')

  await page.getByRole('button', { name: 'Acheter' }).click()
  await expect(page.getByRole('alert')).toHaveText('Le service de paiement ne répond pas.')
  await page.getByRole('button', { name: 'Acheter' }).click()
  await expect(page.getByRole('heading', { name: 'Paiement reçu' })).toBeVisible()

  const keys = game.to(purchases).map((call) => call.key)
  expect(keys).toHaveLength(2)
  expect(keys[0]).toBe(keys[1])
})

test('offrir à un proche : refus du serveur affiché, puis achat avec le bénéficiaire', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open })
  await page.goto('/#/parcours')

  await page.getByRole('button', { name: 'Offrir à un proche' }).click()
  const field = page.getByLabel('Son numéro ou son pseudo')
  await field.fill('Inconnu_000')
  await page.getByRole('button', { name: 'Offrir ce parcours' }).click()
  await expect(page.getByRole('alert')).toHaveText('Joueur introuvable.')
  await expect(field).toHaveAttribute('aria-invalid', 'true')

  await field.fill('Adjoa_B')
  await page.getByRole('button', { name: 'Offrir ce parcours' }).click()
  await expect(page.getByRole('heading', { name: 'Paiement reçu' })).toBeVisible()
  expect(game.to(purchases).at(-1)!.body).toEqual({ beneficiary: 'Adjoa_B' })
  // Une autre intention d'achat : une autre clé.
  expect(game.to(purchases)[0].key).not.toBe(game.to(purchases)[1].key)

  // Le parcours offert n'est pas chez celui qui paie.
  await page.getByRole('link', { name: 'Voir mes parcours' }).click()
  await expect(page.getByRole('button', { name: 'Acheter' })).toBeVisible()
})

test('hors zone CFA : prix en euros à titre indicatif, et ce qui sera payé est dit avant', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { features: open, city: 'Paris', country: 'FR' })
  await page.goto('/#/parcours')

  await expect(page.getByText(/^10 €$/)).toBeVisible()
  await expect(page.getByText(/^Paiement en francs CFA : 2\s000 FCFA\.$/)).toBeVisible()
})

test('achats fermés : le catalogue se lit, rien ne s\'achète', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { features: ['trails'] })
  await page.goto('/#/parcours')

  await expect(page.getByRole('heading', { name: 'Parcours exemple' })).toBeVisible()
  await expect(page.getByText('Les achats sont fermés pour le moment.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Acheter' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Offrir à un proche' })).toHaveCount(0)
})

test('paiement qui n\'aboutit pas', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { features: open, paymentStatus: 'failed' })
  await page.goto('/#/parcours')

  await page.getByRole('button', { name: 'Acheter' }).click()
  await expect(page.getByRole('heading', { name: 'Le paiement n\'a pas abouti' })).toBeVisible()
  await page.getByRole('link', { name: 'Voir mes parcours' }).click()
  await expect(page.getByRole('button', { name: 'Acheter' })).toBeVisible()
})

test('étapes sur place : mauvais code, bon code, code reçu par le lien du QR, carte et duel final', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open, owned: true })
  await page.goto('/#/parcours')
  await page.getByRole('link', { name: 'Continuer le parcours' }).click()

  await expect(page.getByRole('heading', { name: 'Parcours exemple' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Étape 1 : Le départ' })).toBeVisible()
  await expect(page.getByText("Récit de l'étape 1.")).toBeVisible()
  await expect(page.getByRole('listitem').filter({ hasText: "L'arrivée" })).toContainText('Verrouillée')
  // L'étape verrouillée ne montre ni récit ni énigme.
  await expect(page.getByText("Récit de l'étape 2.")).toHaveCount(0)

  const code = page.getByLabel('Code du lieu')
  await code.fill('CODE-9')
  await page.getByRole('button', { name: "Valider l'étape" }).click()
  await expect(page.getByRole('alert')).toHaveText("Ce n'est pas la bonne réponse. Réessayez.")
  await expect(code).toHaveAttribute('aria-invalid', 'true')

  await code.fill('CODE-1')
  await page.getByRole('button', { name: "Valider l'étape" }).click()
  await expect(page.getByText('Étape 1 validée')).toBeVisible()
  await expect(page.getByRole('heading', { name: "Étape 2 : L'arrivée" })).toBeVisible()
  await expect(page.getByRole('listitem').filter({ hasText: 'Le départ' })).toHaveAttribute('data-status', 'done')

  // Le code QR du lieu ouvre l'écran avec le code : le champ est déjà rempli.
  await page.goto('/#/parcours/1?code=CODE-2')
  await page.reload()
  await expect(page.getByLabel('Code du lieu')).toHaveValue('CODE-2')
  await page.getByRole('button', { name: "Valider l'étape" }).click()

  await expect(page.getByText('Parcours terminé, bravo !')).toBeVisible()
  await expect(page.getByText("Arbre de l'Oubli")).toBeVisible()
  await expect(page.getByLabel('Code du lieu')).toHaveCount(0)
  expect(game.calls.filter((call) => call.path.includes('/steps/')).map((call) => call.body)).toEqual([{ code: 'CODE-9' }, { code: 'CODE-1' }, { code: 'CODE-2' }])

  await page.getByRole('link', { name: 'Lancer le duel final' }).click()
  await expect(page.getByRole('heading', { name: 'Prêt pour un duel ?' })).toBeVisible()
})

test('étapes à distance : la réponse à l\'énigme', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open, owned: true, trailType: 'remote' })
  await page.goto('/#/parcours/1')

  await expect(page.getByText("Énigme de l'étape 1 ?")).toBeVisible()
  await page.getByLabel('Ta réponse').fill('la porte')
  await page.getByRole('button', { name: "Valider l'étape" }).click()

  await expect(page.getByText('Étape 1 validée')).toBeVisible()
  expect(game.calls.find((call) => call.path.includes('/steps/'))!.body).toEqual({ answer: 'la porte' })
})

test('l\'écran des étapes renvoie à la liste qui ne possède pas le parcours', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { features: open })
  await page.goto('/#/parcours/1')

  await expect(page.getByRole('button', { name: 'Acheter' })).toBeVisible()
  await expect(page).toHaveURL(/#\/parcours$/)
})

// --- Groupe F : l'offre sur l'écran de résultat ---

async function winDuel(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()
  for (let position = 1; position <= 7; position++) {
    await page.getByRole('button', { name: /Réponse juste/ }).click()
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }
  await expect(page.getByRole('heading', { name: 'Victoire' })).toBeVisible()
}

test('après une victoire, l\'offre envoyée par le serveur mène au parcours', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open, offer: true })
  await winDuel(page)

  const offer = page.getByRole('region', { name: 'Tu connais « Histoire » à 70 %' })
  await expect(offer.getByText('Le parcours « Parcours exemple » va plus loin, et débloque des cartes exclusives.')).toBeVisible()
  await offer.getByRole('link', { name: 'Voir le parcours' }).click()

  await expect(page.getByRole('heading', { name: 'Parcours exemple' })).toBeVisible()
  // L'ouverture de l'offre est signalée au serveur, qui la mesure.
  expect(game.to('/trails/1?source=offer')).toHaveLength(1)
})

test('sans offre du serveur, l\'écran de résultat n\'en invente pas', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { features: open })
  await winDuel(page)

  await expect(page.getByRole('link', { name: 'Voir le parcours' })).toHaveCount(0)
  expect(game.to('/trails/1?source=offer')).toHaveLength(0)
})

// --- Groupe H : corrections de la relecture ---

test('un retour de paiement ouvert sans compte est gardé pour après l\'inscription', async ({ page }) => {
  await mockGame(page, { features: open })
  await page.goto('/#/paiement/01jd0000000000000000000003')

  await expect(page.getByRole('heading', { name: 'Bienvenue' })).toBeVisible()
  expect(await page.evaluate(() => sessionStorage.getItem('pending'))).toBe('/paiement/01jd0000000000000000000003')
})
