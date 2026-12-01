import { expect, test, type Page } from '@playwright/test'
import { mockGame, signedIn, tournament } from './mock'

// Lot 8, groupe F : le bloc « Tournoi » de l'accueil. L'API est simulée (e2e/mock.ts) : ces tests vérifient
// l'écran, pas le serveur, qui a ses propres tests.

// Le téléphone est à l'heure de Cotonou (UTC+1) : l'épreuve de 17:00 à 17:30 UTC s'y lit de 18:00 à 18:30.
test.use({ timezoneId: 'Africa/Porto-Novo' })

const list = '/tournaments'
const entries = '/tournaments/4/entries'
const block = (page: Page) => page.getByTestId('tournament')

const top = Array.from({ length: 10 }, (_, index) => ({ rank: index + 1, nickname: `Joueur_${index + 1}`, city: index % 2 ? 'Cotonou' : 'Ouidah', score: 1001 - index * 10 }))

/** L'accueil d'avant le lot 8 : rien n'y bouge quand le bloc est absent. */
async function expectHomeUnchanged(page: Page): Promise<void> {
  await expect(page.getByText('5 questions, les mêmes pour tous')).toBeVisible()
  await expect(page.getByLabel('Ma ville')).toBeVisible()
  await expect(block(page)).toHaveCount(0)
  await expect(page.getByText('Tournoi')).toHaveCount(0)
  await expect(page.getByRole('alert')).toHaveCount(0)
  // Les sections de l'accueil, dans l'ordre : saison, compteurs. Pas une de plus.
  await expect(page.locator('main section, #app section')).toHaveCount(2)
}

test('tournois coupés (503) : le bloc est absent et l\'accueil ne change pas', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/')

  await expectHomeUnchanged(page)
  expect(game.to(list)).toHaveLength(1)
})

test('aucun tournoi dans la liste : le bloc est absent', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { tournaments: [] })
  await page.goto('/')

  await expectHomeUnchanged(page)
})

test('une autre erreur de l\'appel ne casse pas l\'accueil', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.route('**/api/v1/tournaments', (route) =>
    route.fulfill({ status: 500, json: { error: { code: 'server_error', message: 'Erreur du serveur.', details: null } } }),
  )
  await page.goto('/')

  await expectHomeUnchanged(page)
})

test('inscription ouverte : date à l\'heure du téléphone, gratuité, lot du sponsor, inscrits', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { phoneVerified: true, tournaments: [tournament()] })
  await page.goto('/')

  await expect(block(page)).toHaveAttribute('data-state', 'scheduled')
  await expect(block(page).getByText('Tournoi · samedi 9 janvier, 18:00')).toBeVisible()
  await expect(block(page).getByRole('heading', { name: 'Grand tournoi Vodun' })).toBeVisible()
  await expect(block(page).getByText('Une épreuve de 7 questions, la même pour tous. Gratuit.')).toBeVisible()
  await expect(block(page).getByText('Lot offert par Sponsor exemple : Un week-end à Ouidah')).toBeVisible()
  await expect(block(page).getByText('412 inscrits')).toBeVisible()
  await expect(block(page).getByRole('button', { name: "S'inscrire" })).toBeVisible()
  // Le bloc est sous le défi du jour, et rien ne part sans geste du joueur.
  await expect(page.locator('[data-testid="daily"] + [data-testid="tournament"]')).toHaveCount(1)
  expect(game.to(entries)).toHaveLength(0)
})

test('inscription ouverte : lot sans sponsor, puis sans lot', async ({ page }) => {
  await signedIn(page)
  const tournaments = [tournament({ sponsor: null })]
  await mockGame(page, { tournaments })
  await page.goto('/')

  await expect(block(page).getByText('Lot : Un week-end à Ouidah', { exact: true })).toBeVisible()

  tournaments[0].prize = null
  await page.reload()
  await expect(block(page).getByText('412 inscrits')).toBeVisible()
  await expect(block(page).getByText(/Lot/)).toHaveCount(0)
})

test('s\'inscrire : appel sans corps, puis l\'état « inscrit » avec le compte à rebours', async ({ page }) => {
  await page.clock.install({ time: new Date('2027-01-07T13:48:00Z') })
  await signedIn(page)
  const game = await mockGame(page, { phoneVerified: true, tournaments: [tournament()] })
  await page.goto('/')

  await block(page).getByRole('button', { name: "S'inscrire" }).click()

  await expect(block(page).getByRole('status')).toHaveText("Tu es inscrit. L'épreuve ouvre dans")
  await expect(page.getByTestId('countdown')).toHaveText('2 jours 3 heures 12 minutes')
  await expect(block(page).getByRole('button')).toHaveCount(0)

  const [call] = game.to(entries)
  expect(call.method).toBe('POST')
  expect(call.body).toBeNull()
  expect(game.to(entries)).toHaveLength(1)
  // L'état affiché est celui que le serveur rend après l'inscription.
  expect(game.to(list)).toHaveLength(2)
})

test('inscrit, en attente : le compte à rebours avance chaque minute sans rappeler le serveur', async ({ page }) => {
  await page.clock.install({ time: new Date('2027-01-07T13:48:00Z') })
  await signedIn(page)
  const game = await mockGame(page, { tournaments: [tournament({ me: { registered: true } })] })
  await page.goto('/')

  await expect(page.getByTestId('countdown')).toHaveText('2 jours 3 heures 12 minutes')
  await expect(block(page).getByText('Une seule partie, à jouer entre 18:00 et 18:30.')).toBeVisible()
  await expect(block(page).getByRole('button')).toHaveCount(0)
  await expect(block(page).getByRole('link')).toHaveCount(0)

  await page.clock.fastForward(60_000)
  await expect(page.getByTestId('countdown')).toHaveText('2 jours 3 heures 11 minutes')
  await page.clock.fastForward(60_000)
  await expect(page.getByTestId('countdown')).toHaveText('2 jours 3 heures 10 minutes')
  expect(game.to(list)).toHaveLength(1)
})

test('à l\'heure de l\'ouverture, le serveur est relu et dit si l\'épreuve est en cours', async ({ page }) => {
  await page.clock.install({ time: new Date('2027-01-09T16:59:30Z') })
  await signedIn(page)
  const tournaments = [tournament({ me: { registered: true } })]
  const game = await mockGame(page, { tournaments })
  await page.goto('/')

  await expect(page.getByTestId('countdown')).toHaveText('1 minute')

  // L'heure passe, mais le serveur n'a pas encore ouvert : le téléphone ne décide pas à sa place.
  await page.clock.fastForward(60_000)
  await expect(block(page).getByRole('status')).toHaveText("Tu es inscrit. L'épreuve ouvre d'un instant à l'autre.")
  await expect(block(page).getByRole('link')).toHaveCount(0)
  expect(game.to(list)).toHaveLength(2)

  tournaments[0].state = 'live'
  await page.clock.fastForward(60_000)
  await expect(block(page).getByRole('link', { name: 'Jouer ma partie' })).toBeVisible()
})

// « En cours » se lit pendant la fenêtre de l'épreuve : passé l'heure de fin, le bloc ne propose plus rien.
const during = { time: new Date('2027-01-09T17:10:00Z') }

test('en cours : bloc rouge, « Jouer ma partie » lance la partie du tournoi sur l\'écran de duel', async ({ page }) => {
  await page.clock.install(during)
  await signedIn(page)
  const game = await mockGame(page, { tournaments: [tournament({ state: 'live', me: { registered: true } })] })
  await page.goto('/')

  await expect(block(page)).toHaveAttribute('data-state', 'live')
  await expect(block(page)).toHaveClass(/bg-rouge/)
  await expect(block(page).getByText("En cours · jusqu'à 18:30")).toBeVisible()
  await expect(block(page).getByText('Une seule partie. Une fois lancée, elle va jusqu\'au bout.')).toBeVisible()
  expect(game.to('/duels')).toHaveLength(0)

  await block(page).getByRole('link', { name: 'Jouer ma partie' }).click()

  await expect(page).toHaveURL(/#\/duel\?tournament=4$/)
  await expect(page.getByText('Question 1/7')).toBeVisible()
  await expect(page.getByText('Tournoi', { exact: true })).toBeVisible()
  expect(game.to('/duels')).toHaveLength(1)
  expect(game.to('/duels')[0].body).toEqual({ tournament: 4 })

  // Jusqu'au bout : le résultat ne parle ni d'adversaire ni de revanche, et renvoie au classement de la clôture.
  for (let position = 1; position <= 7; position++) {
    await page.getByRole('button', { name: /Réponse juste/ }).click()
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }
  await expect(page.getByRole('heading', { name: 'Partie jouée' })).toBeVisible()
  await expect(page.getByTestId('final-score')).toHaveText('1001')
  await expect(page.getByText('Le classement sera connu à la clôture du tournoi.')).toBeVisible()
})

test('en cours, pas encore inscrit : s\'inscrire d\'abord, puis jouer', async ({ page }) => {
  await page.clock.install(during)
  await signedIn(page)
  const game = await mockGame(page, { phoneVerified: true, tournaments: [tournament({ state: 'live' })] })
  await page.goto('/')

  await expect(block(page).getByText("En cours · jusqu'à 18:30")).toBeVisible()
  await expect(block(page).getByRole('link', { name: 'Jouer ma partie' })).toHaveCount(0)
  await block(page).getByRole('button', { name: "S'inscrire" }).click()

  await expect(block(page).getByRole('link', { name: 'Jouer ma partie' })).toBeVisible()
  expect(game.to(entries)[0].body).toBeNull()
})

test('en cours, heure de fin passée : plus de bouton, le classement arrive', async ({ page }) => {
  await page.clock.install({ time: new Date('2027-01-09T17:29:30Z') })
  await signedIn(page)
  // Le serveur n'a pas encore clos : le tournoi reste « live », mais il refuserait la partie (409).
  const game = await mockGame(page, { tournaments: [tournament({ state: 'live', me: { registered: true } })] })
  await page.goto('/')

  await expect(block(page).getByRole('link', { name: 'Jouer ma partie' })).toBeVisible()

  await page.clock.fastForward(60_000)
  await expect(block(page).getByRole('status')).toHaveText("L'épreuve est finie. Le classement arrive.")
  await expect(block(page).getByRole('link')).toHaveCount(0)
  await expect(block(page).getByRole('button')).toHaveCount(0)
  expect(game.to('/duels')).toHaveLength(0)
})

test('numéro non vérifié : une phrase et le lien vers le téléphone à la place du bouton', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { tournaments: [tournament()] })
  await page.goto('/')

  await expect(block(page).getByText("Il faut un numéro vérifié pour s'inscrire au tournoi.")).toBeVisible()
  await expect(block(page).getByRole('button')).toHaveCount(0)
  await block(page).getByRole('link', { name: 'Vérifier mon numéro' }).click()

  await expect(page).toHaveURL(/#\/telephone$/)
  expect(game.to(entries)).toHaveLength(0)
})

test('le serveur refuse quand même (403 phone_unverified) : le même message, pas une erreur brute', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { phoneVerified: true, tournaments: [tournament()] })
  await page.route(`**/api/v1${entries}`, (route) =>
    route.fulfill({ status: 403, json: { error: { code: 'forbidden', message: 'Refusé.', details: { reason: 'phone_unverified' } } } }),
  )
  await page.goto('/')

  await block(page).getByRole('button', { name: "S'inscrire" }).click()

  await expect(block(page).getByText("Il faut un numéro vérifié pour s'inscrire au tournoi.")).toBeVisible()
  await expect(block(page).getByRole('link', { name: 'Vérifier mon numéro' })).toBeVisible()
  await expect(block(page).getByRole('button')).toHaveCount(0)
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('en cours, partie commencée : elle se reprend par l\'écran de duel', async ({ page }) => {
  await page.clock.install(during)
  await signedIn(page)
  const game = await mockGame(page, { tournaments: [tournament({ state: 'live', me: { registered: true, played: true } })] })
  // Le serveur refuse d'en lancer une seconde et donne l'identifiant de la partie commencée.
  await page.route('**/api/v1/duels', (route) =>
    route.fulfill({ status: 409, json: { error: { code: 'conflict', message: 'Conflit.', details: { duel_id: '01jd0000000000000000000001' } } } }),
  )
  await page.goto('/')

  await block(page).getByRole('link', { name: 'Reprendre ma partie' }).click()

  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to('/duels/01jd0000000000000000000001')).toHaveLength(1)
})

test('en cours, partie jouée : le score du serveur, sans bouton', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { tournaments: [tournament({ state: 'live', me: { registered: true, played: true, score: 870 } })] })
  await page.goto('/')

  await expect(block(page).getByText('Partie jouée : 870 points. Classement à la clôture.')).toBeVisible()
  await expect(block(page).getByRole('button')).toHaveCount(0)
  await expect(block(page).getByRole('link')).toHaveCount(0)
})

test('terminé : le rang et le score du joueur, puis les trois premiers', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, {
    tournaments: [tournament({ state: 'finished', top, me: { registered: true, played: true, score: 870, rank: 18 } })],
  })
  await page.goto('/')

  await expect(block(page)).toHaveAttribute('data-state', 'finished')
  await expect(block(page).getByText('Terminé · samedi 9 janvier')).toBeVisible()
  await expect(block(page).getByText('Ton rang : 18e · 870 points')).toBeVisible()

  const rows = block(page).getByRole('list', { name: 'Les trois premiers' }).getByRole('listitem')
  await expect(rows).toHaveCount(3)
  await expect(rows.nth(0)).toHaveText(/1\s*Joueur_1\s*Ouidah\s*1001/)
  await expect(rows.nth(1)).toHaveText(/2\s*Joueur_2\s*Cotonou\s*991/)
  await expect(rows.nth(2)).toHaveText(/3\s*Joueur_3\s*Ouidah\s*981/)

  await expect(block(page).getByRole('button')).toHaveCount(0)
  await expect(block(page).getByRole('link')).toHaveCount(0)
  expect(game.to(entries)).toHaveLength(0)
})

test('terminé, sans avoir joué : pas de rang, les trois premiers seulement', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { tournaments: [tournament({ state: 'finished', top })] })
  await page.goto('/')

  await expect(block(page).getByRole('listitem')).toHaveCount(3)
  await expect(block(page).getByText(/Ton rang/)).toHaveCount(0)
  await expect(block(page).getByRole('button', { name: "S'inscrire" })).toHaveCount(0)
})

test('en anglais : mêmes états, textes traduits', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('locale', 'en'))
  await signedIn(page)
  await mockGame(page, { tournaments: [tournament({ state: 'finished', top, me: { registered: true, played: true, score: 870, rank: 2 } })] })
  await page.goto('/')

  await expect(block(page).getByText('Finished · Saturday, January 9')).toBeVisible()
  await expect(block(page).getByText('Your rank: 2nd · 870 points')).toBeVisible()
})
