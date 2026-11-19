<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { errorMessage } from '../api'
import Icone from '../components/Icone.vue'
import { useSession } from '../stores/session'

// ponytail: total écrit ici tant que GET /cards n'existe pas (lot 2).
const TOTAL_CARDS = 12

const { t, locale } = useI18n()
const session = useSession()
const error = ref('')

async function load(): Promise<void> {
  error.value = ''
  try {
    await session.loadMe()
  } catch (e) {
    error.value = errorMessage(e)
  }
}

onMounted(load)

const seasonDates = computed(() => {
  const season = session.me?.season
  if (!season) return ''
  // Dates de calendrier venues du serveur : UTC, pour ne pas glisser d'un jour selon le fuseau du joueur.
  const format = new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'short', timeZone: 'UTC' })

  return `${format.format(new Date(season.starts_on))} – ${format.format(new Date(season.ends_on))}`
})
</script>

<template>
  <div v-if="error" class="text-center pt-10">
    <p role="alert" class="text-kaolin/90">{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('home.retry') }}</button>
  </div>

  <p v-else-if="!session.me" class="text-center pt-10 text-kaolin/70" role="status">{{ t('home.loading') }}</p>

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
        <div class="font-titre text-lg num text-kaolin">{{ t('home.days', session.me.player.streak_days) }}</div>
        <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.streak') }}</div>
      </div>
      <div class="bg-indigo rounded-xl py-3">
        <div class="font-titre text-lg num text-feuille">{{ session.me.cards_count }}/{{ TOTAL_CARDS }}</div>
        <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.cards') }}</div>
      </div>
    </section>

    <RouterLink :to="{ name: 'duel' }" class="btn cousu w-full mt-4 bg-mais text-nuit py-5 px-5 flex items-center gap-4 text-left">
      <Icone nom="recade" class="w-12 h-12 flex-none" />
      <span class="text-2xl leading-none">{{ t('home.play') }}</span>
    </RouterLink>

    <div class="mt-4 bg-indigo rounded-2xl p-4">
      <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('home.city') }}</div>
      <div class="mt-1 font-semibold">{{ session.me.player.nickname }} · {{ session.me.player.city }}</div>
    </div>
  </template>
</template>
