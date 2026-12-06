<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { errorMessage } from '../api'
import { cities } from '../cities'
import SponsorSaison from '../components/SponsorSaison.vue'
import { getCities, type CityRank } from '../game'
import { useSession, type SeasonSponsor } from '../stores/session'

type Kind = 'home' | 'diaspora'

const { t } = useI18n()
const session = useSession()
const kind = ref<Kind>('home')
const rows = ref<CityRank[] | null>(null)
const error = ref('')
// Le sponsor de la saison vient avec le classement (meta.sponsor) : aucun appel de plus.
const sponsor = ref<SeasonSponsor | null>(null)

async function show(next: Kind): Promise<void> {
  kind.value = next
  error.value = ''
  rows.value = null
  try {
    const page = await getCities(next)
    // Onglet changé pendant la requête : la réponse la plus lente n'écrase pas l'autre.
    if (kind.value !== next) return
    sponsor.value = page.meta?.sponsor ?? null
    rows.value = page.data
  } catch (e) {
    if (kind.value === next) error.value = errorMessage(e)
  }
}

// On ouvre la ligue du joueur : celle de sa ville.
onMounted(async () => {
  if (!session.me) await session.loadMe().catch(() => undefined)
  const mine = cities.find((city) => city.name === session.me?.player.city)
  await show(mine?.diaspora ? 'diaspora' : 'home')
})

const format = (points: number): string => new Intl.NumberFormat().format(points)
const medal = (index: number): string =>
  ['bg-mais text-nuit', 'bg-kaolin text-nuit', 'bg-rouge text-kaolin'][index] ?? 'bg-nuit text-kaolin'
</script>

<template>
  <h2 class="font-titre text-3xl">{{ t('nav.ligues') }}</h2>

  <div class="grid grid-cols-2 gap-2 mt-3" role="tablist">
    <button
      v-for="tab in ['home', 'diaspora'] as const"
      :key="tab"
      type="button"
      role="tab"
      :aria-selected="kind === tab"
      class="min-h-11 py-2 rounded-lg font-bold"
      :class="kind === tab ? 'bg-mais text-nuit' : 'bg-indigo text-kaolin'"
      @click="show(tab)"
    >
      {{ t(`leagues.${tab}`) }}
    </button>
  </div>

  <div v-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="show(kind)">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!rows" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <ol v-else class="mt-4 space-y-2">
    <li
      v-for="(row, index) in rows"
      :key="row.city"
      class="rounded-xl p-3"
      :class="row.mine ? 'bg-kaolin text-nuit' : 'bg-indigo'"
      :aria-current="row.mine ? 'true' : undefined"
    >
      <div class="flex items-center gap-3">
        <span class="losange" :class="medal(index)"><span>{{ row.rank }}</span></span>
        <span class="font-bold flex-1">{{ row.city }}</span>
        <span class="font-titre num">{{ format(row.points) }}</span>
      </div>
      <div class="mt-2 h-2 rounded-full overflow-hidden" :class="row.mine ? 'bg-nuit/15' : 'bg-nuit'">
        <div
          class="h-full"
          :class="index === 0 ? 'bg-mais' : 'bg-feuille'"
          :style="{ width: `${rows[0].points ? Math.round((row.points / rows[0].points) * 100) : 0}%` }"
        ></div>
      </div>
    </li>
  </ol>

  <p class="text-xs text-kaolin/60 mt-4">{{ t('leagues.hint') }}</p>

  <SponsorSaison v-if="rows" :sponsor="sponsor" compact />
</template>
