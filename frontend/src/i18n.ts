import { createI18n } from 'vue-i18n'
import en from './locales/en.json'
import fr from './locales/fr.json'

export type Locale = 'fr' | 'en'

/**
 * Langues proposées au joueur, réglées à la construction par VITE_LOCALES (« fr » par défaut, « fr,en » plus tard).
 * Le serveur ne tire que des questions traduites dans la langue du joueur : proposer une langue dont la banque
 * n'a pas encore de questions ferait échouer tous ses duels. Au lancement, seul le français est livré.
 */
export const locales: Locale[] = String(import.meta.env.VITE_LOCALES ?? 'fr')
  .split(',')
  .map((value) => value.trim())
  .filter((value): value is Locale => value === 'fr' || value === 'en')

const stored = localStorage.getItem('locale')

export const i18n = createI18n({
  legacy: false,
  locale: stored === 'en' && locales.includes('en') ? 'en' : 'fr',
  fallbackLocale: 'fr',
  messages: { fr, en },
  // En français, zéro est au singulier : « 0 jour ».
  pluralRules: { fr: (count: number) => (count > 1 ? 1 : 0) },
})

export function setLocale(locale: Locale): void {
  i18n.global.locale.value = locale
  localStorage.setItem('locale', locale)
  document.documentElement.lang = locale
}

document.documentElement.lang = i18n.global.locale.value
