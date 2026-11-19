<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { cardColors, type DuelState } from '../game'
import Icone from './Icone.vue'

/** Écran de résultat : tout vient de GET /duels/{id}, rien n'est recalculé ici. */
const props = defineProps<{ duel: DuelState }>()
defineEmits<{ again: [] }>()

const { t } = useI18n()

// Sans adversaire : défi du jour, ou partie enregistrée pour le prochain joueur.
const title = computed(() => props.duel.outcome ?? (props.duel.mode === 'daily' ? 'daily' : 'pending'))
const banner = computed(() => ({ win: 'bg-feuille', daily: 'bg-feuille', lose: 'bg-rouge', draw: 'bg-lagune', pending: 'bg-lagune' })[title.value])
const delta = computed(() => props.duel.me.elo_delta)

const shareUrl = computed(() =>
  props.duel.challenge_url
    ? `https://wa.me/?text=${encodeURIComponent(t('result.shareText', { points: props.duel.me.score, url: props.duel.challenge_url }))}`
    : null,
)
</script>

<template>
  <section class="cousu dents text-kaolin rounded-2xl px-5 pt-6 text-center pose" :class="banner">
    <h2 class="font-titre text-4xl">{{ t(`result.${title}`) }}</h2>
    <div class="font-titre text-5xl num mt-2 text-mais" data-testid="final-score">{{ duel.me.score }}</div>
    <div class="text-sm">
      {{ t('result.points') }}<template v-if="duel.opponent"> · {{ duel.opponent.nickname }} {{ duel.opponent.score }}</template>
    </div>
  </section>

  <p v-if="title === 'pending'" class="text-sm text-kaolin/80 mt-3 text-center">{{ t('result.pendingHint') }}</p>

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
</template>
