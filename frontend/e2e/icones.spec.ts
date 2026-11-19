import { readFileSync } from 'node:fs'
import { expect, test } from '@playwright/test'

// F2 : chaque icône de design/icones.svg se dessine à travers la même adresse que le composant Icone.
test('les icônes de la planche s\'affichent toutes', async ({ page }) => {
  const sheet = readFileSync(new URL('../../design/icones.svg', import.meta.url), 'utf8')
  const ids = [...sheet.matchAll(/<symbol id="(i-[a-z0-9-]+)"/g)].map((match) => match[1])
  expect(ids).toHaveLength(31)

  await page.goto('/')
  await expect(page.locator('header svg use')).toHaveCount(1)

  const empty = await page.evaluate(async (ids) => {
    const sprite = document.querySelector('header svg use')!.getAttribute('href')!.split('#')[0]
    const svgs = ids.map((id) => {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg')
      const use = document.createElementNS('http://www.w3.org/2000/svg', 'use')
      use.setAttribute('href', `${sprite}#${id}`)
      svg.setAttribute('width', '48')
      svg.setAttribute('height', '48')
      svg.append(use)
      document.body.append(svg)
      return { id, use }
    })
    // Laisse au navigateur le temps de charger la planche et de résoudre les <use>.
    await new Promise((resolve) => setTimeout(resolve, 500))

    return svgs.filter(({ use }) => use.getBBox().width === 0).map(({ id }) => id)
  }, ids)

  expect(empty).toEqual([])
})
