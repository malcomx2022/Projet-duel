import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// Teinte du jeton « nuit » de design/tokens.css : un manifeste ne peut pas lire une variable CSS.
const NUIT = '#12112B'

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    tailwindcss(),
    // Le service worker met en cache la coquille (pages, styles, scripts, polices, icônes) : l'application
    // s'ouvre hors connexion. Les appels à l'API ne sont jamais mis en cache : le serveur fait foi, et une
    // question ne quitte le serveur qu'au moment d'être jouée.
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.svg', 'icons/*.png'],
      // push-sw.js (dans public/) ajoute au service worker généré la réception des notifications.
      workbox: { importScripts: ['push-sw.js'], globPatterns: ['**/*.{js,css,html,svg,woff2,png}'], navigateFallbackDenylist: [/^\/api\//, /^\/admin/] },
      manifest: {
        name: 'Duel Bénin',
        short_name: 'Duel Bénin',
        description: 'Duels de quiz sur la culture et le tourisme du Bénin.',
        lang: 'fr',
        start_url: '/',
        display: 'standalone',
        orientation: 'portrait',
        background_color: NUIT,
        theme_color: NUIT,
        icons: [
          { src: 'icons/icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'icons/icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: 'icons/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
    }),
  ],
  server: {
    // L'API Laravel tourne sur 8001 (le port 8000 du poste est déjà pris).
    proxy: { '/api': 'http://localhost:8001' },
    // Jetons et icônes se lisent dans design/, à la racine du dépôt.
    fs: { allow: ['..'] },
  },
})
