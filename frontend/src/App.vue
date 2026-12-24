<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import Icone from './components/Icone.vue'
import { locales, setLocale, type Locale } from './i18n'
import { navigation, publicRoutes } from './router'
import { useSession } from './stores/session'

const { t, locale } = useI18n()
const route = useRoute()
const session = useSession()

// Onglet actif, y compris sur les écrans qui en dépendent (défi par lien, étapes d'un parcours).
const active = (name: string): boolean =>
  route.name === name || (name === 'duel' && route.name === 'defi') || (name === 'parcours' && route.name === 'parcours-etapes')

const otherLocale = computed<Locale>(() => (locale.value === 'fr' ? 'en' : 'fr'))

// Chaque écran s'ouvre en haut, comme dans la démo. C'est <main> qui défile, pas la fenêtre : le scrollBehavior du routeur n'y peut rien.
const main = ref<HTMLElement | null>(null)
watch(() => route.path, () => main.value?.scrollTo(0, 0))

// Un second lien de défi ouvert dans le même onglet repart d'un écran neuf ; sinon Vue garderait l'ancien, et rien ne
// se lancerait. Les autres adresses gardent la dernière valeur : l'onglet Duel n'interrompt pas un défi en cours.
const challenge = computed<string>((last) => (typeof route.params.challenge === 'string' ? route.params.challenge : (last ?? '')))

/**
 * Le serveur choisit la langue des questions, des cartes et des messages d'après celle du joueur : il l'apprend
 * avant que l'écran ne change. S'il refuse ou ne répond pas, rien ne change, et l'écran reste dans la langue du jeu.
 */
async function switchLocale(): Promise<void> {
  const next = otherLocale.value
  try {
    if (session.me) await session.update({ locale: next })
  } catch {
    return
  }
  setLocale(next)
}
</script>

<template>
  <div class="tissu h-full w-full flex items-stretch justify-center lg:p-6">
    <div
      class="w-full max-w-[430px] h-full lg:h-[min(880px,100%)] lg:self-center flex flex-col bg-nuit lg:rounded-[30px] lg:border-[3px] lg:border-kaolin/25 overflow-hidden relative"
    >
      <header class="flex items-center justify-between px-4 pt-3 pb-2">
        <RouterLink :to="{ name: 'accueil' }" class="flex items-center gap-2 text-mais">
          <Icone nom="recade" class="w-7 h-7" />
          <span class="font-titre text-kaolin text-[17px]">{{ t('app.name') }}</span>
        </RouterLink>
        <button
          v-if="locales.length > 1"
          type="button"
          class="min-w-11 min-h-11 text-xs font-bold border-2 border-kaolin/40 rounded-lg px-2 py-1 hover:border-mais"
          :aria-label="t('shell.language', { code: otherLocale.toUpperCase() })"
          @click="switchLocale"
        >
          {{ otherLocale.toUpperCase() }}
        </button>
      </header>
      <div class="bande-a"></div>

      <main ref="main" class="flex-1 overflow-y-auto px-4 py-4">
        <RouterView :key="challenge" />
      </main>

      <template v-if="route.name !== 'arrivee' && !publicRoutes.includes(String(route.name))">
        <div class="bande-b"></div>
        <nav class="grid grid-cols-5 bg-indigo" :aria-label="t('shell.nav')">
          <RouterLink
            v-for="item in navigation"
            :key="item.name"
            :to="{ name: item.name }"
            class="flex flex-col items-center gap-1 py-2"
            :class="active(item.name) ? 'text-mais' : 'text-kaolin/65'"
            :aria-current="active(item.name) ? 'page' : undefined"
          >
            <Icone :nom="item.icon" class="w-6 h-6" />
            <span class="text-[11px] font-bold">{{ t(`nav.${item.name}`) }}</span>
          </RouterLink>
        </nav>
      </template>
    </div>
  </div>
</template>
