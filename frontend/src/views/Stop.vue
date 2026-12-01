<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import Icone from '../components/Icone.vue'

// Le lien à la fin de chaque SMS de campagne ouvre cet écran : « #/stop?t={jeton} ». Sans connexion ni compte.
// Le serveur répond 204 à tout jeton, connu ou non : l'écran dit que la demande est prise en compte, pas plus.
const { t } = useI18n()
const route = useRoute()

const state = ref<'loading' | 'done' | 'missing' | 'error'>('loading')
const error = ref('')

async function send(): Promise<void> {
  const token = typeof route.query.t === 'string' ? route.query.t : ''
  if (!token) return void (state.value = 'missing')

  state.value = 'loading'
  try {
    await api('/notifications/unsubscribe', { token })
    state.value = 'done'
  } catch (e) {
    error.value = errorMessage(e)
    state.value = 'error'
  }
}

onMounted(send)
</script>

<template>
  <p v-if="state === 'loading'" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <div v-else-if="state === 'error'" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="send">{{ t('common.retry') }}</button>
  </div>

  <div v-else class="text-center pt-6" :role="state === 'done' ? 'status' : 'alert'">
    <Icone :nom="state === 'done' ? 'ok' : 'ko'" class="w-16 h-16 inline-block" :class="state === 'done' ? 'text-feuille' : 'text-rouge'" />
    <h1 class="font-titre text-2xl mt-3">{{ t(`stop.${state}`) }}</h1>
    <p class="mt-2 text-kaolin/85">{{ t(`stop.${state}Hint`) }}</p>
    <RouterLink :to="{ name: 'accueil' }" class="btn cousu inline-block mt-6 bg-mais text-nuit px-6 py-3">{{ t('stop.home') }}</RouterLink>
  </div>
</template>
