<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { cardColors, type DuelState } from '../game'
import Icone from './Icone.vue'

/** Écran de résultat : tout vient de GET /duels/{id}, rien n'est recalculé ici. */
const props = defineProps<{ duel: DuelState }>()
defineEmits<{ again: [] }>()

const { t } = useI18n()

// Le résultat remplace l'écran du duel : le focus va sur son titre, qu'un lecteur d'écran annonce aussitôt.
const heading = ref<HTMLElement | null>(null)
onMounted(() => heading.value?.focus())

// Sans adversaire : défi du jour, ou partie enregistrée pour le prochain joueur.
// Partie de tournoi : jouée seul, classée à la clôture ; elle ne sert à aucun autre joueur.
const title = computed(() => {
  if (props.duel.mode === 'tournament') return 'tournament'

  return props.duel.outcome ?? (props.duel.mode === 'daily' ? 'daily' : 'pending')
})
const banner = computed(
  () => ({ win: 'bg-feuille', daily: 'bg-feuille', lose: 'bg-rouge', draw: 'bg-lagune', pending: 'bg-lagune', tournament: 'bg-lagune' })[title.value],
)
const delta = computed(() => props.duel.me.elo_delta)

const shareUrl = computed(() =>
  props.duel.challenge_url
    ? `https://wa.me/?text=${encodeURIComponent(t('result.shareText', { points: props.duel.me.score, url: props.duel.challenge_url }))}`
    : null,
)
</script>

<template>
  <section class="cousu dents text-kaolin rounded-2xl px-5 pt-6 text-center pose" :class="banner">
    <h2 ref="heading" tabindex="-1" class="font-titre text-4xl outline-none">{{ title === 'tournament' ? t('tournament.result') : t(`result.${title}`) }}</h2>
    <div class="font-titre text-5xl num mt-2 text-mais" data-testid="final-score">{{ duel.me.score }}</div>
    <div class="text-sm">
      {{ t('result.points') }}<template v-if="duel.opponent"> · {{ duel.opponent.nickname }} {{ duel.opponent.score }}</template>
    </div>
  </section>

  <p v-if="title === 'pending'" class="text-sm text-kaolin/80 mt-3 text-center">{{ t('result.pendingHint') }}</p>
  <p v-if="title === 'tournament'" class="text-sm text-kaolin/80 mt-3 text-center">{{ t('tournament.resultHint') }}</p>

  <div class="grid grid-cols-2 gap-3 mt-4 text-center">
    <div v-if="delta !== null" class="bg-indigo rounded-xl py-3">
      <div class="font-titre text-lg num" :class="delta < 0 ? 'text-rouge' : 'text-mais'">{{ delta > 0 ? '+' : '' }}{{ delta }}</div>
      <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('result.elo') }}</div>
    </div>
    <div v-if="duel.me.city_points !== null" class="bg-indigo rounded-xl py-3" :class="{ 'col-span-2': delta === null }">
      <div class="font-titre text-lg num text-feuille">+{{ duel.me.city_points }}</div>
      <div class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('result.forCity', { city: duel.me.city }) }}</div>
    </div>
  </div>

  <div v-if="duel.card" class="mt-4 bg-indigo rounded-2xl p-4 flex items-center gap-4">
    <Icone :nom="duel.card.icon" class="w-14 h-14 flex-none" :class="cardColors[duel.card.code] ?? 'text-kaolin'" />
    <div>
      <div class="text-[11px] uppercase tracking-widest text-mais font-bold">{{ t('result.newCard') }}</div>
      <div class="font-titre text-lg">{{ duel.card.name }}</div>
    </div>
  </div>

  <button type="button" class="btn cousu bg-mais text-nuit w-full py-4 text-xl mt-4" @click="$emit('again')">
    {{ duel.opponent ? t('result.rematch') : t('result.playAgain') }}
  </button>
  <a
    v-if="shareUrl"
    :href="shareUrl"
    target="_blank"
    rel="noopener"
    class="block text-center w-full mt-3 border-2 border-kaolin/40 rounded-xl py-3 font-bold hover:border-mais"
  >
    {{ t('result.share') }}
  </a>
  <!-- Offre de parcours : présente seulement quand le serveur l'envoie (après une victoire, une fois par jour). -->
  <section v-if="duel.trail_offer" class="mt-4 cousu bg-kaolin text-nuit rounded-2xl p-5" aria-labelledby="trail-offer">
    <div class="flex items-center gap-3">
      <Icone nom="porte" class="w-10 h-10 text-rouge flex-none" />
      <h3 id="trail-offer" class="font-titre text-lg leading-tight">
        {{
          duel.trail_offer.mastery === null
            ? t('offer.titleNew')
            : t('offer.title', { theme: t(`themes.${duel.trail_offer.theme}`), m: duel.trail_offer.mastery })
        }}
      </h3>
    </div>
    <p class="text-sm mt-2">{{ t('offer.hint', { name: duel.trail_offer.name }) }}</p>
    <RouterLink :to="{ name: 'parcours', query: { offre: duel.trail_offer.trail_id } }" class="btn inline-flex items-center min-h-11 bg-rouge text-kaolin px-5 py-2 mt-3">
      {{ t('offer.cta') }}
    </RouterLink>
  </section>
</template>
