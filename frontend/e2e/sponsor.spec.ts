import { expect, test, type Page } from '@playwright/test'
import { mockGame, signedIn } from './mock'

// Lot 8, groupe G : l'emplacement du sponsor de la saison, sur l'accueil et sur le classement des villes.
// L'API est simulée (e2e/mock.ts). Le serveur compte l'affichage quand il sert le logo : l'écran n'appelle rien de plus.

const LOGO = 'http://localhost:5173/storage/sponsors/exemple.png'
const withLogo = { name: 'Sponsor exemple', logo_url: LOGO }
const block = (page: Page) => page.getByTestId('sponsor')
const paths = (calls: { path: string }[]) => calls.map((call) => call.path).sort()

// Un PNG d'un pixel : le logo que sert le serveur.
const PIXEL = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64')

/** Sert le logo et compte les demandes d'image. */
async function serveLogo(page: Page): Promise<{ count: number }> {
  const served = { count: 0 }
  await page.route('**/storage/sponsors/**', (route) => {
    served.count += 1

    return route.fulfill({ contentType: 'image/png', body: PIXEL })
  })

  return served
}

test('accueil : le sponsor de la saison, avec son logo, en bas de page', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { sponsor: withLogo })
  const served = await serveLogo(page)
  await page.goto('/')

  await expect(block(page)).toContainText('Saison offerte par')
  await expect(block(page)).toContainText('Sponsor exemple')
  const logo = block(page).getByRole('img', { name: 'Sponsor exemple' })
  await logo.scrollIntoViewIfNeeded()
  await expect(logo).toBeVisible()
  await expect(logo).toHaveAttribute('src', LOGO)
  await expect(logo).toHaveAttribute('loading', 'lazy')
  // Dimensions fixées : la page ne saute pas quand l'image arrive.
  await expect(logo).toHaveAttribute('width', '120')
  await expect(logo).toHaveAttribute('height', '40')
  await expect.poll(() => served.count).toBe(1)

  // En bas de l'accueil : après « Ma ville » et le rappel du téléphone.
  const below = async (testId: string) => (await page.getByTestId(testId).boundingBox())!.y
  expect(await below('sponsor')).toBeGreaterThan(await below('phone'))
})

test('accueil : un sponsor sans logo montre son nom seul', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { sponsor: { name: 'Sponsor exemple', logo_url: null } })
  const served = await serveLogo(page)
  await page.goto('/')

  await expect(block(page)).toContainText('Saison offerte par')
  await expect(block(page)).toContainText('Sponsor exemple')
  await expect(block(page).getByRole('img')).toHaveCount(0)
  expect(served.count).toBe(0)
})

test('accueil : un logo qui ne charge pas laisse le nom lisible', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { sponsor: withLogo })
  await page.route('**/storage/sponsors/**', (route) => route.abort('failed'))
  await page.goto('/')

  await block(page).scrollIntoViewIfNeeded()
  await expect(block(page).getByRole('img')).toHaveCount(0)
  await expect(block(page)).toContainText('Sponsor exemple')
})

test('sans sponsor : aucun bloc, ni sur l\'accueil ni sur le classement', async ({ page }) => {
  await signedIn(page)
  await mockGame(page)
  await page.goto('/')

  await expect(page.getByLabel('Ma ville')).toBeVisible()
  await expect(block(page)).toHaveCount(0)
  await expect(page.getByText('Saison offerte par')).toHaveCount(0)
  await expect(page.getByRole('img')).toHaveCount(0)

  await page.goto('/#/ligues')
  await expect(page.getByRole('listitem')).toHaveCount(6)
  await expect(block(page)).toHaveCount(0)
})

test('classement des villes : la mention du sponsor sous le classement', async ({ page }) => {
  await signedIn(page)
  await mockGame(page, { sponsor: withLogo })
  await serveLogo(page)
  await page.goto('/#/ligues')

  const rows = page.getByRole('listitem')
  await expect(rows).toHaveCount(6)
  await expect(block(page)).toContainText('Saison offerte par')
  await expect(block(page)).toContainText('Sponsor exemple')
  const logo = block(page).getByRole('img', { name: 'Sponsor exemple' })
  await logo.scrollIntoViewIfNeeded()
  await expect(logo).toBeVisible()
  expect((await block(page).boundingBox())!.y).toBeGreaterThan((await rows.last().boundingBox())!.y)
  // La mention ne se glisse pas dans le classement.
  await expect(page.getByRole('list').getByTestId('sponsor')).toHaveCount(0)
})

test('aucun appel de plus à l\'API, avec ou sans sponsor', async ({ page }) => {
  const visit = async (sponsor: typeof withLogo | null): Promise<string[]> => {
    await page.unrouteAll()
    await signedIn(page)
    const game = await mockGame(page, { sponsor })
    await serveLogo(page)
    await page.goto('/')
    await expect(page.getByLabel('Ma ville')).toBeVisible()
    await expect(block(page)).toHaveCount(sponsor ? 1 : 0)
    await page.goto('/#/ligues')
    await expect(page.getByRole('listitem')).toHaveCount(6)
    await expect(block(page)).toHaveCount(sponsor ? 1 : 0)
    if (sponsor) await expect(block(page).getByRole('img')).toBeVisible()

    return paths(game.calls)
  }

  const without = await visit(null)
  await page.goto('about:blank')
  const withSponsor = await visit(withLogo)

  expect(withSponsor).toEqual(without)
  // Les appels d'aujourd'hui, pas un de plus : profil, défi du jour, tournois, classement.
  expect(without).toEqual(['/daily-challenge', '/leaderboards/cities?kind=home', '/me', '/tournaments'])
})
