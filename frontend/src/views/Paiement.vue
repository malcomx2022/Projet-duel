<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { errorMessage } from '../api'
import Icone from '../components/Icone.vue'
import { getPayment, type Payment } from '../trails'

// Retour de la page de l'agrégateur. Rien n'est cru de l'adresse de retour : seul compte ce que répond le serveur,
// qui relit lui-même l'agrégateur (au plus toutes les dix secondes).
const POLL_MS = 3000
const MAX_POLLS = 40 // deux minutes ; au-delà, le joueur relance lui-même

const { t } = useI18n()
const route = useRoute()

const payment = ref<Payment | null>(null)
const error = ref('')
const waiting = ref(true)
let polls = 0
let timer: ReturnType<typeof setTimeout> | undefined

async function check(): Promise<void> {
  error.value = ''
  try {
    payment.value = await getPayment(String(route.params.id))
  } catch (e) {
    error.value = errorMessage(e)
    waiting.value = false

    return
  }

  waiting.value = payment.value.status === 'pending' && ++polls < MAX_POLLS
  if (waiting.value) timer = setTimeout(check, POLL_MS)
}

function retry(): void {
  polls = 0
  waiting.value = true
  void check()
}

onMounted(check)
onUnmounted(() => clearTimeout(timer))
</script>

<template>
  <div class="text-center pt-6" aria-live="polite">
    <template v-if="error">
      <p role="alert">{{ error }}</p>
      <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="retry">{{ t('common.retry') }}</button>
    </template>

    <p v-else-if="!payment" class="text-kaolin/70" role="status">{{ t('common.loading') }}</p>

    <template v-else-if="payment.status === 'succeeded'">
      <Icone nom="ok" class="w-16 h-16 text-feuille inline-block" />
      <h1 class="font-titre text-2xl mt-3">{{ t('payment.succeeded') }}</h1>
      <p class="mt-2 text-kaolin/85">{{ payment.delivered ? t('payment.succeededHint') : t('payment.undeliveredHint') }}</p>
      <RouterLink :to="{ name: 'parcours' }" class="btn cousu inline-block mt-6 bg-mais text-nuit px-6 py-3">{{ t('payment.toTrails') }}</RouterLink>
    </template>

    <template v-else-if="payment.status === 'pending'">
      <Icone nom="pouls" class="w-16 h-16 text-mais inline-block" />
      <h1 class="font-titre text-2xl mt-3">{{ t('payment.pending') }}</h1>
      <p class="mt-2 text-kaolin/85">{{ waiting ? t('payment.pendingHint') : t('payment.slowHint') }}</p>
      <button v-if="!waiting" type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="retry">{{ t('payment.checkAgain') }}</button>
    </template>

    <template v-else>
      <Icone nom="ko" class="w-16 h-16 text-rouge inline-block" />
      <h1 class="font-titre text-2xl mt-3">{{ t(`payment.${payment.status}`) }}</h1>
      <p class="mt-2 text-kaolin/85">{{ t(`payment.${payment.status}Hint`) }}</p>
      <RouterLink :to="{ name: 'parcours' }" class="btn cousu inline-block mt-6 bg-mais text-nuit px-6 py-3">{{ t('payment.toTrails') }}</RouterLink>
    </template>
  </div>
</template>
