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

  // Comme dans la démo, « Lancer un duel » de l'accueil lance le duel : pas d'avant-duel à traverser.
  await page.getByRole('link', { name: 'Lancer un duel' }).click()
  await expect(page.getByText("Recherche d'un adversaire…")).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Prêt pour un duel ?' })).toHaveCount(0)
  await expect(page).toHaveURL(/#\/duel$/) // un rechargement ne relance pas de duel

  for (let position = 1; position <= 7; position++) {
    await expect(page.getByText(`Question ${position}/7 · Histoire`)).toBeVisible()
    await expect(page.getByRole('progressbar', { name: 'Temps restant' })).toBeVisible()
    // Le focus est sur la question : le clavier et le lecteur d'écran repartent de là.
    await expect(page.getByRole('group', { name: new RegExp(`Question ${position}/7`) })).toBeFocused()
    await page.getByRole('button', rightAnswer).click()

    // La correction n'apparaît qu'après la réponse, avec les scores des deux joueurs.
    await expect(page.getByText('Bonne réponse · +143')).toBeVisible()
    // Les réponses désactivées perdent le focus : il passe au bouton suivant.
    await expect(page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' })).toBeFocused()
    await expect(page.getByText('Explication de la réponse.')).toBeVisible()
    await expect(page.getByTestId('my-score')).toHaveText(String(position * 143))
    await expect(page.getByTestId('opponent-score')).toHaveText(String(position * 100))
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }

  // H2 : résultat et partage
  await expect(page.getByRole('heading', { name: 'Victoire' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Victoire' })).toBeFocused() // annoncé aux lecteurs d'écran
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

test('égalité : ni carte ni niveau gagné', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { opponentPoints: 143 })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  for (let position = 1; position <= 7; position++) {
    await page.getByRole('button', rightAnswer).click()
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }

  await expect(page.getByRole('heading', { name: 'Égalité' })).toBeVisible()
  await expect(page.getByText('Adjoa_B 1001')).toBeVisible()
  await expect(page.getByText('Nouvelle carte')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Revanche' })).toBeVisible()
})

test('personne à affronter : la partie est enregistrée pour le prochain joueur', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { alone: true })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  for (let position = 1; position <= 7; position++) {
    await page.getByRole('button', rightAnswer).click()
    await page.getByRole('button', { name: position < 7 ? 'Question suivante' : 'Voir le résultat' }).click()
  }

  await expect(page.getByRole('heading', { name: 'Partie enregistrée' })).toBeVisible()
  await expect(page.getByText("Pas encore d'adversaire")).toBeVisible()
  await expect(page.getByRole('button', { name: 'Lancer un duel' })).toBeVisible()
})

test('pas assez de questions (503) : l\'avant-duel affiche le refus du serveur', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { startStatus: 503 })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByRole('alert')).toHaveText('Pas assez de questions pour un duel. Réessayez plus tard.')
  await expect(page.getByRole('button', { name: 'Lancer un duel' })).toBeEnabled()
})

test('maintenance pendant la recherche : retour à l\'avant-duel avec le message, sans boucle', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { searchingPolls: 1 })
  let polls = 0
  await page.route(`**/api/v1${duelPath}`, (route) => {
    polls++
    return route.fulfill({ status: 503, json: { error: { code: 'maintenance', message: 'Le jeu est en maintenance.', details: null } } })
  })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByRole('alert')).toHaveText('Le jeu est en maintenance.')
  await expect(page.getByRole('button', { name: 'Lancer un duel' })).toBeEnabled()
  await page.waitForTimeout(2500) // un tour de boucle de plus : il n'a pas lieu
  expect(polls).toBe(1)
})

test('panne du serveur (500) pendant la recherche : la recherche continue, puis le duel commence', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { searchingPolls: 1 })
  let polls = 0
  await page.route(`**/api/v1${duelPath}`, (route) => {
    if (polls++ < 2) return route.fulfill({ status: 500, json: { error: { code: 'server_error', message: 'Erreur du serveur.', details: null } } })
    return route.fallback()
  })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByText('Question 1/7 · Histoire')).toBeVisible({ timeout: 15_000 })
  expect(polls).toBeGreaterThanOrEqual(3)
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('la question suivante ne se charge pas : l\'erreur est visible, et Réessayer reprend', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { failQuestionAt: 2 })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await page.getByRole('button', rightAnswer).click()
  await page.getByRole('button', { name: 'Question suivante' }).click()
  await expect(page.getByRole('alert')).toContainText('Service momentanément indisponible.')

  await page.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByText('Question 2/7')).toBeVisible()
})

test('temps écoulé : la question se ferme seule et le serveur en est informé', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page, { remainingMs: 500 })
  await page.goto('/#/duel')
  await page.getByRole('button', { name: 'Lancer un duel' }).click()

  await expect(page.getByText('Temps écoulé')).toBeVisible()
  await expect(page.getByRole('button', rightAnswer)).toBeDisabled()
  // La couleur seule ne dit rien à un lecteur d'écran : la bonne réponse est écrite pour lui (revue du 12 décembre).
  await expect(page.getByText('La bonne réponse était : Réponse juste')).toBeAttached()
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

test('un second lien de défi ouvert dans le même onglet lance l\'autre partie', async ({ page }) => {
  await signedIn(page)
  const game = await mockGame(page)
  await page.goto('/#/defi/01jd0000000000000000000009-b')
  await expect(page.getByText('Question 1/7')).toBeVisible()

  // L'onglet Duel n'interrompt pas la partie en cours.
  await page.getByRole('link', { name: 'Duel', exact: true }).click()
  await expect(page).toHaveURL(/#\/duel$/)
  await expect(page.getByText('Question 1/7')).toBeVisible()
  expect(game.to('/duels')).toHaveLength(1)

  // Même document : seule la partie après « # » change, comme pour un lien touché dans WhatsApp.
  await page.evaluate(() => { location.hash = '#/defi/01jd0000000000000000000008-a' })
  await expect.poll(() => game.to('/duels').map((call) => call.body)).toEqual([
    { challenge: '01jd0000000000000000000009-b' }, { challenge: '01jd0000000000000000000008-a' },
  ])
  await expect(page.getByText('Question 1/7')).toBeVisible()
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
  await expect(page.getByText('2/14')).toBeVisible()
  await expect(page.getByText('5 questions, les mêmes pour tous')).toBeVisible()

  await page.getByLabel('Ma ville').selectOption('Paris')
  await expect(page.getByLabel('Ma ville')).toHaveValue('Paris')
  expect(game.calls.find((call) => call.method === 'PATCH')).toMatchObject({ path: '/me', body: { city: 'Paris' } })

  // Le défi du jour : seul, ses 5 questions, et son propre écran de fin (ni niveau, ni carte, ni lien de défi).
  await page.getByTestId('daily').click()
  expect(game.to('/duels')[0].body).toEqual({ mode: 'daily' })
  await expect(page.getByText('Défi du jour', { exact: true })).toBeVisible()
  for (let position = 1; position <= 5; position++) {
    await expect(page.getByText(`Question ${position}/5`)).toBeVisible()
    await page.getByRole('button', rightAnswer).click()
    await page.getByRole('button', { name: position < 5 ? 'Question suivante' : 'Voir le résultat' }).click()
  }
  await expect(page.getByRole('heading', { name: 'Défi terminé' })).toBeVisible()
  await expect(page.getByTestId('final-score')).toHaveText('715')
  await expect(page.getByText('+72')).toBeVisible() // points de la ville : le score divisé par 10
  await expect(page.getByText('Niveau', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('link', { name: 'Défier un ami sur WhatsApp' })).toHaveCount(0)
})

test('accueil : le défi du jour ne se charge pas, l\'erreur reste à sa place avec Réessayer', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  let failures = 1
  await page.route('**/api/v1/daily-challenge', (route) =>
    failures-- > 0
      ? route.fulfill({ status: 503, json: { error: { code: 'service_unavailable', message: 'Service momentanément indisponible.', details: null } } })
      : route.fallback(),
  )
  await page.goto('/')

  const daily = page.getByTestId('daily')
  await expect(daily).toHaveAttribute('role', 'alert')
  await expect(daily).toContainText('Service momentanément indisponible.')
  await expect(page.getByLabel('Ma ville')).toBeVisible() // le reste de l'accueil est là

  await daily.getByRole('button', { name: 'Réessayer' }).click()
  await expect(page.getByText('5 questions, les mêmes pour tous')).toBeVisible()
})

test('accueil laissé ouvert la veille : le défi du jour se met à jour au retour', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  let yesterday = true
  await page.route('**/api/v1/daily-challenge', (route) =>
    yesterday
      ? route.fulfill({ json: { data: { date: '2026-12-28', questions_count: 5, played: true, duel_id: null, streak_days: 4, joker_available: true, me: { rank: 1, score: 500 }, leaderboard: [] } } })
      : route.fallback(),
  )
  await page.goto('/')
  await expect(page.getByTestId('daily')).toHaveClass(/opacity-60/)

  yesterday = false
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))

  await expect(page.getByText('5 questions, les mêmes pour tous')).toBeVisible()
  await expect(page.getByTestId('daily')).not.toHaveClass(/opacity-60/)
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
  await expect(page.getByRole('tabpanel', { name: 'Diaspora' })).toBeVisible()
  await expect(rows.first()).toContainText('Lagos')
  await expect(page.getByRole('listitem').filter({ hasText: 'Paris' })).toBeVisible()
  expect(game.calls.map((call) => call.path)).toContain('/leaderboards/cities?kind=diaspora')
})

test('changer d\'écran repart du haut, comme la démo', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/')
  await expect(page.getByRole('link', { name: 'Lancer un duel' })).toBeVisible()

  const main = page.locator('main')
  await main.evaluate((element) => element.scrollTo(0, element.scrollHeight))
  expect(await main.evaluate((element) => element.scrollTop)).toBeGreaterThan(0)

  await page.getByRole('navigation').getByRole('link', { name: 'Ligues' }).click()
  await expect(page.getByRole('tab', { name: 'Villes' })).toBeVisible()
  expect(await main.evaluate((element) => element.scrollTop)).toBe(0)
})

test('ligues hors saison : le joueur sait pourquoi les villes sont à zéro', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { noSeason: true })
  await page.goto('/#/ligues')

  await expect(page.getByText("Aucune saison en cours : les duels ne rapportent pas de points aux villes pour l'instant.")).toBeVisible()
})

test('ligues : un joueur de la diaspora arrive sur sa ligue', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { city: 'Paris' })
  await page.goto('/#/ligues')

  await expect(page.getByRole('tab', { name: 'Diaspora' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('listitem').filter({ hasText: 'Paris' })).toHaveAttribute('aria-current', 'true')
})

test('ligues : les flèches du clavier passent d\'un onglet à l\'autre', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/#/ligues')

  const villes = page.getByRole('tab', { name: 'Villes' })
  await expect(villes).toHaveAttribute('tabindex', '0')
  await expect(page.getByRole('tab', { name: 'Diaspora' })).toHaveAttribute('tabindex', '-1')
  await villes.focus()
  await page.keyboard.press('ArrowRight')

  await expect(page.getByRole('tab', { name: 'Diaspora' })).toBeFocused()
  await expect(page.getByRole('tab', { name: 'Diaspora' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('listitem').first()).toContainText('Lagos')
})

test('carnet : quatorze cartes, les gagnées nommées, les exclusives marquées « Parcours »', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/#/carnet')

  const cards = page.getByRole('listitem')
  await expect(cards).toHaveCount(14)
  await expect(page.locator('[data-owned="true"]')).toHaveCount(2)
  await expect(page.getByText('Carte cauri')).toBeVisible()
  await expect(page.getByText('Carte requin')).toHaveCount(0) // pas encore gagnée : son nom reste caché
  await expect(page.getByText('Parcours', { exact: true })).toHaveCount(5) // l'onglet et les quatre cartes exclusives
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
