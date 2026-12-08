import { defineConfig, devices } from '@playwright/test'

// Les tests simulent l'API d'après backend/openapi.yaml : ils tournent sans backend ni base.
export default defineConfig({
  testDir: 'e2e',
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: 'list',
  use: { baseURL: 'http://localhost:5173', serviceWorkers: 'block', trace: 'on-first-retry' },
  projects: [{ name: 'mobile', use: { ...devices['Pixel 7'] } }],
  webServer: {
    command: 'npm run dev -- --port 5173 --strictPort',
    url: 'http://localhost:5173',
    reuseExistingServer: !process.env.CI,
    // Les parcours en anglais sont testés : les tests proposent les deux langues, la construction de lancement le français seul.
    env: { VITE_LOCALES: 'fr,en' },
  },
})
