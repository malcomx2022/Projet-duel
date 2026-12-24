<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { errorMessage } from '../api'
import { cities } from '../cities'
import Icone from '../components/Icone.vue'
import ReglagesNotifications from '../components/ReglagesNotifications.vue'
import SponsorSaison from '../components/SponsorSaison.vue'
import TournoiAccueil from '../components/TournoiAccueil.vue'
import { getDaily, type DailyState } from '../game'
import { useSession } from '../stores/session'

// ponytail: total écrit ici (les 14 cartes semées par backend/database/seeders/DatabaseSeeder.php, exclusives comprises) ;
// GET /cards le donnerait, au prix d'une requête de plus sur l'accueil. À changer avec le catalogue des cartes.
const TOTAL_CARDS = 14

const { t, locale } = useI18n()
const session = useSession()
const daily = ref<DailyState | null>(null)
const error = ref('')
// Échec du seul défi du jour : signalé à sa place, avec son propre « Réessayer », sans masquer le reste de l'accueil.
const dailyError = ref('')

async function loadDaily(): Promise<void> {
  dailyError.value = ''
  try {
    daily.value = await getDaily()
  } catch (e) {
    dailyError.value = errorMessage(e)
  }
}

async function load(): Promise<void> {
  error.value = ''
  await Promise.all([
    session.loadMe().catch((e) => {
      error.value = errorMessage(e)
    }),
    loadDaily(),
  ])
}

/**
 * Au retour sur l'application : l'accueil laissé ouvert la veille montrerait encore le défi d'hier, « terminé ».
 * En silence : sans réseau, l'écran garde ce qu'il affichait.
 */
function onVisible(): void {
  if (document.visibilityState !== 'visible') return
  void loadDaily()
  session.loadMe().catch(() => {})
}

onMounted(() => {
  void load()
  document.addEventListener('visibilitychange', onVisible)
})

onBeforeUnmount(() => document.removeEventListener('visibilitychange', onVisible))

async function changeCity(event: Event): Promise<void> {
  error.value = ''
  try {
    await session.update({ city: (event.target as HTMLSelectElement).value })
  } catch (e) {
    error.value = errorMessage(e)
  }
}

const seasonDates = computed(() => {
  const season = session.me?.season
  if (!season) return ''
  // Dates de calendrier venues du serveur : UTC, pour ne pas glisser d'un jour selon le fuseau du joueur.
  const format = new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'short', timeZone: 'UTC' })

  return `${format.format(new Date(season.starts_on))} – ${format.format(new Date(season.ends_on))}`
})

// Défi joué et fini : plus rien à faire aujourd'hui. Commencé sans être fini : on y retourne.
const dailyDone = computed(() => daily.value?.played === true && daily.value.me !== null)
const dailyText = computed(() => {
  if (!daily.value) return ''
  if (dailyDone.value) return t('home.dailyDone')

  return daily.value.played ? t('home.dailyResume') : t('home.dailyHint', daily.value.questions_count)
})
</script>

<template>
  <div v-if="error && !session.me" class="text-center pt-10">
    <p role="alert" class="text-kaolin/90">{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!session.me" class="text-center pt-10 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <template v-else>
    <section v-if="session.me.season" class="cousu dents bg-rouge text-kaolin rounded-2xl px-5 pt-5 flex items-center gap-4 pose">
      <Icone nom="raphia" class="w-14 h-14 text-mais flex-none" />
      <div>
        <h2 class="font-titre text-2xl leading-tight">{{ t('home.season', { name: session.me.season.name }) }}</h2>
        <p class="text-sm mt-1 text-kaolin/90">{{ seasonDates }}</p>
      </div>
    </section>

    <section class="grid grid-cols-3 gap-3 mt-4 text-center">
      <div class="bg-indigo rounded-xl py-3">
        <div class="font-titre text-lg num text-mais">{{ session.me.player.elo }}</div>
        <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.elo') }}</div>
      </div>
      <div class="bg-indigo rounded-xl py-3">
        <div class="font-titre text-lg num text-kaolin">{{ t('home.days', daily?.streak_days ?? session.me.player.streak_days) }}</div>
        <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.streak') }}</div>
      </div>
      <div class="bg-indigo rounded-xl py-3">
        <div class="font-titre text-lg num text-feuille">{{ session.me.cards_count }}/{{ TOTAL_CARDS }}</div>
        <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.cards') }}</div>
      </div>
    </section>

    <!-- Comme dans la démo, l'appui lance le duel : l'avant-duel reste l'écran de l'onglet Duel. -->
    <RouterLink :to="{ name: 'duel', query: { start: '1' } }" class="btn cousu w-full mt-4 bg-mais text-nuit py-5 px-5 flex items-center gap-4 text-left">
      <Icone nom="recade" class="w-12 h-12 flex-none" />
      <span class="text-2xl leading-none">{{ t('home.play') }}</span>
    </RouterLink>

    <component
      :is="dailyDone ? 'div' : 'RouterLink'"
      v-if="daily"
      :to="dailyDone ? undefined : { name: 'duel', query: { mode: 'daily' } }"
      class="w-full mt-3 bg-lagune text-kaolin rounded-2xl py-4 px-5 flex items-center gap-4 text-left"
      :class="{ 'opacity-60': dailyDone }"
      data-testid="daily"
    >
      <Icone nom="soleil" class="w-9 h-9 flex-none text-mais" />
      <span>
        <span class="block font-titre text-lg leading-none">{{ t('home.daily') }}</span>
        <span class="block text-sm mt-1">{{ dailyText }}</span>
      </span>
    </component>
    <div v-else-if="dailyError" class="mt-3 bg-lagune text-kaolin rounded-2xl py-4 px-5" role="alert" data-testid="daily">
      <p class="font-titre text-lg leading-none">{{ t('home.daily') }}</p>
      <p class="text-sm mt-1">{{ dailyError }}</p>
      <button type="button" class="btn bg-mais text-nuit min-h-11 px-5 mt-3" @click="loadDaily">{{ t('common.retry') }}</button>
    </div>

    <TournoiAccueil />

    <div class="mt-4 bg-indigo rounded-2xl p-4">
      <label for="city" class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.city') }}</label>
      <select
        id="city"
        :value="session.me.player.city"
        class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold"
        @change="changeCity"
      >
        <option v-for="c in cities" :key="c.name" :value="c.name">
          {{ c.name }}{{ c.diaspora ? ` · ${t('arrival.diaspora')}` : '' }}
        </option>
      </select>
      <p v-if="error" role="alert" class="text-sm font-semibold bg-rouge text-kaolin rounded-lg px-3 py-2 mt-2">{{ error }}</p>
    </div>

    <!-- Vérifier son numéro : condition pour recevoir un lot, jamais pour jouer. -->
    <RouterLink
      v-if="!session.me.player.phone_verified"
      :to="{ name: 'telephone' }"
      class="mt-3 bg-indigo rounded-2xl py-4 px-5 flex items-center gap-4 text-left"
      data-testid="phone"
    >
      <Icone nom="cle" class="w-9 h-9 flex-none text-mais" />
      <span>
        <span class="block font-titre text-lg leading-none">{{ t('phone.homeCta') }}</span>
        <span class="block text-sm mt-1 text-kaolin/80">{{ t('phone.homeHint') }}</span>
      </span>
    </RouterLink>
    <p v-else class="mt-3 flex items-center gap-2 text-sm text-kaolin/80" data-testid="phone">
      <Icone nom="ok" class="w-5 h-5 flex-none text-feuille" />
      {{ t('phone.homeVerified') }}
    </p>

    <ReglagesNotifications :me="session.me" />

    <SponsorSaison :sponsor="session.me.season?.sponsor" />
  </template>
</template>
