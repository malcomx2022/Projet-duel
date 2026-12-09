<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { ApiError, errorMessage, fieldErrorsOf } from '../api'
import Icone from '../components/Icone.vue'
import { cardColors } from '../game'
import { completeStep, getTrail, isOnSite, type StepResult, type Trail } from '../trails'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const trail = ref<Trail | null>(null)
const error = ref('')
// Le code QR d'un lieu ouvre cet écran avec « ?code=… » : le champ est alors déjà rempli.
const entry = ref(typeof route.query.code === 'string' ? route.query.code : '')
const busy = ref(false)
const wrong = ref('')
const result = ref<StepResult | null>(null)
const resultPanel = ref<HTMLElement | null>(null)

const current = computed(() => trail.value?.steps?.find((step) => step.status === 'current') ?? null)
const finished = computed(() => trail.value?.purchase?.status === 'completed')

async function load(): Promise<void> {
  error.value = ''
  try {
    const loaded = await getTrail(String(route.params.id))
    // Cet écran est celui de qui possède le parcours ; les autres l'achètent depuis la liste.
    if (!loaded.purchase) return void router.replace({ name: 'parcours' })
    trail.value = loaded
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return void router.replace({ name: 'parcours' })
    error.value = errorMessage(e)
  }
}

async function validate(): Promise<void> {
  if (busy.value || !trail.value?.purchase || !current.value || !entry.value.trim()) return

  busy.value = true
  wrong.value = ''
  try {
    const value = entry.value.trim()
    result.value = await completeStep(trail.value.purchase.id, current.value.position, isOnSite(trail.value) ? { code: value } : { answer: value })
    entry.value = ''
    await load()
    await nextTick()
    resultPanel.value?.focus()
  } catch (e) {
    const fields = fieldErrorsOf(e)
    wrong.value = fields.code ?? fields.answer ?? errorMessage(e)
    // 409 : l'étape a déjà été validée ailleurs, ou le parcours a été retiré. L'écran se remet à jour.
    if (e instanceof ApiError && e.status === 409) await load()
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!trail" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <template v-else>
    <RouterLink :to="{ name: 'parcours' }" class="inline-flex items-center min-h-11 text-sm underline text-kaolin/75">{{ t('trails.back') }}</RouterLink>
    <h2 class="font-titre text-2xl leading-tight mt-2">{{ trail.name }}</h2>

    <!-- Ce que la dernière validation a donné. -->
    <section v-if="result" ref="resultPanel" tabindex="-1" role="status" class="mt-4 bg-indigo rounded-2xl p-4 outline-none">
      <p class="flex items-center gap-2 font-bold text-feuille">
        <Icone nom="ok" class="w-5 h-5 flex-none" />
        {{ result.completed ? t('trails.completed') : t('trails.stepDone', { n: result.step }) }}
      </p>
      <div v-if="result.card" class="mt-3 flex items-center gap-4">
        <Icone :nom="result.card.icon" class="w-14 h-14 flex-none" :class="cardColors[result.card.code] ?? 'text-kaolin'" />
        <div>
          <div class="text-[11px] uppercase tracking-widest text-mais font-bold">{{ t('result.newCard') }}</div>
          <div class="font-titre text-lg">{{ result.card.name }}</div>
        </div>
      </div>
    </section>

    <section v-if="finished" class="mt-4 text-center">
      <p class="text-kaolin/85">{{ t('trails.finalHint') }}</p>
      <RouterLink :to="{ name: 'duel' }" class="btn cousu block bg-mais text-nuit w-full py-4 text-lg mt-3">{{ t('trails.finalDuel') }}</RouterLink>
    </section>

    <h3 class="text-[11px] uppercase tracking-widest text-mais font-bold mt-5">{{ t('trails.steps') }}</h3>
    <ol class="mt-2 space-y-1 text-sm">
      <li v-for="step in trail.steps" :key="step.position" class="flex items-center gap-3" :class="step.status === 'locked' ? 'opacity-45' : ''" :data-status="step.status">
        <Icone :nom="step.status === 'done' ? 'ok' : 'cauri'" class="w-4 h-4 flex-none" :class="step.status === 'done' ? 'text-feuille' : 'text-kaolin'" />
        <span>{{ step.title }}</span>
        <span v-if="step.status === 'locked'" class="ml-auto text-[11px]">{{ t('trails.locked') }}</span>
        <span v-else-if="step.status === 'done'" class="sr-only">{{ t('trails.done') }}</span>
      </li>
    </ol>

    <section v-if="current" class="mt-5 bg-indigo rounded-2xl p-4" aria-labelledby="step-title">
      <h3 id="step-title" class="font-titre text-lg">{{ t('trails.stepHeading', { n: current.position, title: current.title }) }}</h3>
      <p v-if="current.story" class="text-sm text-kaolin/90 mt-2 whitespace-pre-line">{{ current.story }}</p>
      <p v-if="current.riddle" class="text-sm font-semibold mt-3">{{ current.riddle }}</p>

      <form class="mt-4" @submit.prevent="validate">
        <label for="step-entry" class="text-[11px] uppercase tracking-wider text-kaolin/70">
          {{ isOnSite(trail) ? t('trails.code') : t('trails.answer') }}
        </label>
        <input
          id="step-entry"
          v-model="entry"
          type="text"
          required
          :maxlength="isOnSite(trail) ? 100 : 200"
          autocomplete="off"
          autocapitalize="off"
          aria-describedby="step-hint"
          :aria-invalid="wrong ? 'true' : undefined"
          class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold"
        />
        <p v-if="wrong" id="step-hint" role="alert" class="text-xs font-semibold bg-rouge text-kaolin rounded px-2 py-1 mt-1">{{ wrong }}</p>
        <p v-else id="step-hint" class="text-xs text-kaolin/60 mt-1">{{ isOnSite(trail) ? t('trails.codeHint') : t('trails.answerHint') }}</p>

        <button type="submit" :disabled="busy" class="btn cousu w-full mt-4 bg-mais text-nuit py-3 text-lg disabled:opacity-60">
          {{ busy ? t('trails.validating') : t('trails.validate') }}
        </button>
      </form>
    </section>
  </template>
</template>
