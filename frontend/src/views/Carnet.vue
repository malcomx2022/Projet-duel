<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { errorMessage } from '../api'
import Icone from '../components/Icone.vue'
import { cardColors, getCards, type Card } from '../game'

const { t } = useI18n()
const cards = ref<Card[] | null>(null)
const error = ref('')

async function load(): Promise<void> {
  error.value = ''
  try {
    cards.value = await getCards()
  } catch (e) {
    error.value = errorMessage(e)
  }
}

onMounted(load)
</script>

<template>
  <h2 class="font-titre text-3xl">{{ t('cards.title') }}</h2>
  <p class="text-sm text-kaolin/80 mt-1">{{ t('cards.hint') }}</p>

  <div v-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!cards" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <ul v-else class="grid grid-cols-3 gap-3 mt-4">
    <li
      v-for="card in cards"
      :key="card.code"
      class="cousu rounded-xl aspect-[3/4] flex flex-col items-center justify-center text-center p-2"
      :class="card.owned ? 'bg-indigo text-kaolin' : 'bg-nuit text-kaolin/30 border-2 border-kaolin/15'"
      :data-owned="card.owned"
    >
      <Icone :nom="card.icon" class="w-12 h-12" :class="card.owned ? (cardColors[card.code] ?? 'text-kaolin') : ''" />
      <!-- Le nom d'une carte non gagnée reste caché à l'œil, mais un lecteur d'écran sait qu'il y a une carte. -->
      <span v-if="card.owned" class="text-[11px] font-bold mt-2 leading-tight">{{ card.name }}</span>
      <span v-else class="sr-only">{{ t('cards.locked') }}</span>
      <span v-if="card.exclusive && !card.owned" class="text-[10px] uppercase tracking-wider bg-rouge text-kaolin px-2 py-[2px] rounded mt-1">
        {{ t('cards.exclusive') }}
      </span>
    </li>
  </ul>

  <nav class="mt-8 flex justify-center gap-6 text-sm" :aria-label="t('legal.nav')">
    <RouterLink :to="{ name: 'reglement' }" class="underline text-kaolin/80 min-h-11 inline-flex items-center">{{ t('legal.rules') }}</RouterLink>
    <RouterLink :to="{ name: 'donnees' }" class="underline text-kaolin/80 min-h-11 inline-flex items-center">{{ t('legal.privacy') }}</RouterLink>
  </nav>
</template>
