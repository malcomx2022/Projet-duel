import { createI18n } from 'vue-i18n'
import en from './locales/en.json'
import fr from './locales/fr.json'

export type Locale = 'fr' | 'en'

const stored = localStorage.getItem('locale')

export const i18n = createI18n({
  legacy: false,
  locale: stored === 'en' ? 'en' : 'fr',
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
