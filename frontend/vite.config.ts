import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    tailwindcss(),
    // Manifeste et icônes complétés au lot 2 (prompt 5.5) ; ici le greffon est seulement branché.
    VitePWA({
      registerType: 'autoUpdate',
      manifest: { name: 'Duel Bénin', short_name: 'Duel Bénin', lang: 'fr', display: 'standalone' },
    }),
  ],
  server: {
    // L'API Laravel tourne sur 8001 (le port 8000 du poste est déjà pris).
    proxy: { '/api': 'http://localhost:8001' },
    // Jetons et icônes se lisent dans design/, à la racine du dépôt.
    fs: { allow: ['..'] },
  },
})
