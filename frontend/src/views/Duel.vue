<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { ApiError, errorMessage } from '../api'
import DuelResult from '../components/DuelResult.vue'
import Icone from '../components/Icone.vue'
import { getDuel, getQuestion, sendAnswer, startDuel, type AnswerResult, type DuelQuestion, type DuelStart, type DuelState } from '../game'

/*
 * Écran de duel. Le serveur fait foi : il envoie chaque question, mesure le temps et note la réponse.
 * La barre de temps d'ici est indicative. L'écran suit le duel par requêtes courtes ; il n'a donc pas
 * besoin du temps réel pour fonctionner, et une coupure de réseau se rattrape en redemandant la question.
 */
type Phase = 'lobby' | 'starting' | 'searching' | 'playing' | 'waiting' | 'result'

const POLL_MS = 2000

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const phase = ref<Phase>('lobby')
const duel = ref<DuelState | null>(null)
const question = ref<DuelQuestion | null>(null)
const result = ref<AnswerResult | null>(null)
const picked = ref<number | null>(null)
const locked = ref(false)
const log = ref<boolean[]>([])
const error = ref('')
const remaining = ref(0)
// Focus : sur l'énoncé à chaque question, sur « Question suivante » après la réponse (les réponses, désactivées, le perdent).
const promptEl = ref<HTMLElement | null>(null)
const nextButton = ref<HTMLButtonElement | null>(null)

let ticker: number | undefined
let poller: number | undefined
let deadline = 0
let alive = true

onBeforeUnmount(() => {
  alive = false
  clearInterval(ticker)
  clearTimeout(poller)
})

onMounted(() => {
  if (typeof route.params.challenge === 'string') void begin({ challenge: route.params.challenge })
  else if (route.query.mode === 'daily') void begin({ mode: 'daily' })
  // Depuis le bloc Tournoi de l'accueil. Le serveur décide si la partie peut commencer, ou donne celle à reprendre.
  else if (Number(route.query.tournament) > 0) void begin({ tournament: Number(route.query.tournament) })
  // « Lancer un duel » de l'accueil : le duel part tout de suite. La requête est retirée de l'adresse, pour qu'un
  // rechargement ou un retour ne relance pas un duel de plus.
  else if (route.query.start) {
    void router.replace({ name: 'duel' })
    void begin()
  }
})

const timeShare = computed(() => (question.value ? (remaining.value / (question.value.seconds * 1000)) * 100 : 0))
const dots = computed(() =>
  Array.from({ length: question.value?.total ?? 0 }, (_, index) =>
    index < log.value.length ? (log.value[index] ? 'bg-feuille' : 'bg-rouge') : index === log.value.length ? 'bg-mais' : 'bg-kaolin/25',
  ),
)

async function begin(body: DuelStart = {}): Promise<void> {
  error.value = ''
  phase.value = 'starting'
  try {
    enter(await startDuel(body))
  } catch (e) {
    // Un duel est déjà en cours : le serveur donne son identifiant, on le reprend.
    const current = e instanceof ApiError ? e.details?.duel_id : undefined
    if (typeof current === 'string') {
      try {
        return enter(await getDuel(current))
      } catch (again) {
        e = again
      }
    }
    error.value = errorMessage(e)
    phase.value = 'lobby'
  }
}

function enter(state: DuelState): void {
  duel.value = state
  log.value = [...state.me.answers]
  if (state.state === 'cancelled') {
    // Annulé par le serveur (aucun adversaire trouvé, par exemple) : retour à l'avant-duel.
    clearTimeout(poller)
    error.value = t('duel.cancelled')
    phase.value = 'lobby'
  } else if (state.state === 'finished') phase.value = 'result'
  else if (state.state === 'searching') search()
  else void loadQuestion()
}

/**
 * Rappelle une étape toutes les deux secondes jusqu'à ce qu'elle réponde vrai. Le réseau coupé, une réponse sans erreur
 * de l'API (proxy pendant un déploiement), une limite de débit ou une panne du serveur (500, base saturée) ne
 * l'arrêtent pas : tous les joueurs relanceraient leur duel au pire moment. Un refus expliqué par l'API (4xx,
 * maintenance, banque de questions vide, fonction fermée) l'arrête : sinon l'écran resterait sur « Recherche… ».
 */
function isRefusal(e: unknown): boolean {
  if (!(e instanceof ApiError) || e.code === 'http_error') return false
  return (e.status >= 400 && e.status < 500 && e.status !== 429) || e.status === 503
}

function poll(step: () => Promise<boolean>): void {
  clearTimeout(poller)
  poller = window.setTimeout(async () => {
    let done = false
    try {
      done = await step()
    } catch (e) {
      if (isRefusal(e)) {
        if (alive) {
          error.value = errorMessage(e)
          phase.value = 'lobby'
        }
        return
      }
    }
    if (alive && !done) poll(step)
  }, POLL_MS)
}

function search(): void {
  phase.value = 'searching'
  poll(async () => {
    const state = await getDuel(duel.value!.id)
    if (state.state === 'searching') return false
    enter(state)
    return true
  })
}

async function loadQuestion(): Promise<void> {
  error.value = ''
  try {
    const next = await getQuestion(duel.value!.id)
    // Écran quitté pendant la requête : pas de minuterie qui répondrait en arrière-plan.
    if (!alive) return
    question.value = next
    result.value = null
    picked.value = null
    locked.value = false
    phase.value = 'playing'
    startTimer(next.remaining_ms)
    await nextTick()
    promptEl.value?.focus()
  } catch (e) {
    if (!alive) return
    // 409 : plus de question pour moi. Le duel est fini, ou mon adversaire joue encore.
    if (e instanceof ApiError && e.status === 409) return waitForEnd()
    error.value = errorMessage(e)
    // Sans ce passage, l'écran resterait sur « Recherche… », « En attente… » ou le bouton désactivé, sans l'erreur.
    phase.value = 'playing'
  }
}

/** Repart de l'état du serveur : question en cours, pastilles (me.answers) et score. */
async function resync(): Promise<void> {
  error.value = ''
  try {
    enter(await getDuel(duel.value!.id))
  } catch (e) {
    error.value = errorMessage(e)
  }
}

async function waitForEnd(): Promise<void> {
  const check = async (): Promise<boolean> => {
    const state = await getDuel(duel.value!.id)
    duel.value = state
    // Fini, ou annulé par le serveur.
    if (state.state !== 'playing') {
      enter(state)
      return true
    }
    // Une question de plus que mes réponses : la question décisive (aussi après une reprise, sans question en mémoire).
    if (state.questions_count > state.me.answers.length) {
      await loadQuestion()
      return true
    }
    return false
  }

  try {
    if (await check()) return
  } catch (e) {
    error.value = errorMessage(e)
  }
  phase.value = 'waiting'
  poll(check)
}

function startTimer(ms: number): void {
  if (!alive) return
  clearInterval(ticker)
  deadline = performance.now() + ms
  remaining.value = ms
  ticker = window.setInterval(() => {
    remaining.value = Math.max(0, deadline - performance.now())
    if (remaining.value === 0) void submit(null)
  }, 100)
}

/** index nul : le temps affiché est écoulé. Le premier appui verrouille les réponses. */
async function submit(index: number | null): Promise<void> {
  if (locked.value || !question.value || !duel.value) return
  locked.value = true
  clearInterval(ticker)
  picked.value = index
  error.value = ''
  try {
    const answer = await sendAnswer(duel.value.id, question.value.position, index)
    result.value = answer
    log.value.push(answer.is_correct)
    duel.value.me.score = answer.score
    if (duel.value.opponent && answer.opponent_score !== null) duel.value.opponent.score = answer.opponent_score
    await nextTick()
    nextButton.value?.focus()
  } catch (e) {
    // 409 : le serveur a déjà clos cette question (réponse déjà reçue, ou temps dépassé). On se recale sur lui.
    if (e instanceof ApiError && e.status === 409) return resync()
    error.value = t('duel.lost')
  }
}

function next(): void {
  void (result.value?.finished ? waitForEnd() : loadQuestion())
}

function answerClass(index: number): string {
  if (!result.value) return 'bg-indigo text-kaolin'
  if (index === result.value.correct_index) return 'bg-feuille text-kaolin'
  if (index === picked.value) return 'bg-rouge text-kaolin'

  return 'bg-indigo text-kaolin opacity-45'
}
</script>

<template>
  <!-- Avant le duel -->
  <div v-if="phase === 'lobby' || phase === 'starting'" class="text-center pt-6">
    <Icone nom="recade" class="w-24 h-24 text-mais inline-block" />
    <h2 class="font-titre text-3xl mt-4">{{ t('duel.lobby') }}</h2>
    <ul class="mt-5 space-y-2 text-left max-w-[300px] mx-auto">
      <li v-for="rule in ['points', 'speed', 'city']" :key="rule" class="flex gap-3 items-center">
        <Icone nom="cauri" class="w-5 h-5 text-mais flex-none" />
        <span>{{ t(`duel.rules.${rule}`) }}</span>
      </li>
    </ul>
    <p v-if="error" role="alert" class="mt-5 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ error }}</p>
    <button type="button" class="btn cousu bg-mais text-nuit text-xl py-4 px-8 mt-7 disabled:opacity-60" :disabled="phase === 'starting'" @click="begin()">
      {{ t('home.play') }}
    </button>
  </div>

  <!-- Recherche d'un adversaire, ou attente de la fin de sa partie -->
  <div v-else-if="phase === 'searching' || phase === 'waiting'" class="text-center pt-16" role="status">
    <svg viewBox="0 0 120 120" class="w-36 h-36 mx-auto tourne" aria-hidden="true" fill="none">
      <circle cx="60" cy="60" r="44" class="text-feuille" stroke="currentColor" stroke-width="16" />
      <circle cx="60" cy="60" r="44" class="text-kaolin" stroke="currentColor" stroke-width="3" stroke-dasharray="3 9" />
      <path d="M92 22l14 2-8 11z" class="text-rouge" fill="currentColor" />
    </svg>
    <p class="font-titre text-xl mt-8">{{ t(phase === 'searching' ? 'duel.searching' : 'duel.waiting') }}</p>
  </div>

  <DuelResult v-else-if="phase === 'result' && duel" :duel="duel" @again="begin()" />

  <!-- Le duel -->
  <template v-else-if="duel && question">
    <div v-if="duel.opponent" class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
      <div class="flex items-center gap-2">
        <span class="w-10 h-10 rounded-full bg-mais text-nuit grid place-items-center flex-none"><Icone nom="masque" class="w-6 h-6" /></span>
        <div class="min-w-0">
          <div class="text-xs text-kaolin/70 truncate">{{ t('duel.you') }} · {{ duel.me.city }}</div>
          <div class="font-titre text-xl num leading-none" data-testid="my-score">{{ duel.me.score }}</div>
        </div>
      </div>
      <Icone nom="recade" class="w-7 h-7 text-rouge" />
      <div class="flex items-center gap-2 justify-end text-right">
        <div class="min-w-0">
          <div class="text-xs text-kaolin/70 truncate">{{ duel.opponent.nickname }} · {{ duel.opponent.city }}</div>
          <div class="font-titre text-xl num leading-none" data-testid="opponent-score">{{ duel.opponent.score }}</div>
        </div>
        <span class="w-10 h-10 rounded-full bg-lagune text-kaolin grid place-items-center flex-none"><Icone nom="masque" class="w-6 h-6" /></span>
      </div>
    </div>
    <div v-else class="flex justify-between items-center gap-3">
      <!-- Titre maïs comme dans la démo ; la phrase de la partie jouée seul reste en petit texte. -->
      <span :class="duel.mode === 'daily' || duel.mode === 'tournament' ? 'font-titre text-mais' : 'text-xs text-kaolin/70'">{{ duel.mode === 'daily' ? t('home.daily') : duel.mode === 'tournament' ? t('tournament.title') : t('duel.solo') }}</span>
      <span class="font-titre text-xl num" data-testid="my-score">{{ duel.me.score }}</span>
    </div>

    <div class="flex items-center justify-center gap-2 mt-3" aria-hidden="true">
      <span v-for="(dot, index) in dots" :key="index" class="w-3 h-3 rotate-45 rounded-[3px]" :class="dot"></span>
    </div>
    <div
      class="mt-3 h-3 bg-indigo rounded-full overflow-hidden"
      role="progressbar"
      :aria-label="t('duel.time')"
      aria-valuemin="0"
      :aria-valuemax="question.seconds"
      :aria-valuenow="Math.ceil(remaining / 1000)"
    >
      <div class="h-full rayures rounded-full" :style="{ width: `${timeShare}%` }"></div>
    </div>

    <!-- Focus sur la carte à chaque question : un lecteur d'écran la lit (numéro, thème, énoncé), y compris la première,
         qu'une zone aria-live n'annonçait pas, et le clavier repart de là au lieu du haut de la page. -->
    <div
      ref="promptEl"
      tabindex="-1"
      role="group"
      aria-labelledby="question-label question-prompt"
      class="cousu bg-kaolin text-nuit rounded-2xl px-5 py-6 mt-4 pose outline-none"
    >
      <div id="question-label" class="text-[11px] uppercase tracking-widest font-bold text-rouge">
        {{ question.decisive ? t('duel.decisive') : t('duel.question', { position: question.position, total: question.total }) }}
        · {{ t(`themes.${question.theme}`) }}
      </div>
      <h2 id="question-prompt" class="text-xl font-bold mt-1 leading-snug">{{ question.prompt }}</h2>
    </div>

    <div class="mt-4 space-y-2">
      <button
        v-for="(answer, index) in question.answers"
        :key="index"
        type="button"
        class="w-full rounded-xl px-4 py-3 flex items-center gap-4 text-left font-semibold"
        :class="answerClass(index)"
        :disabled="locked"
        @click="submit(index)"
      >
        <span class="losange" :class="result ? 'bg-kaolin text-nuit' : 'bg-mais text-nuit'"><span>{{ 'ABCD'[index] }}</span></span>
        <span>{{ answer }}</span>
      </button>
    </div>

    <div v-if="result" class="mt-4 bg-indigo rounded-2xl p-4 pose" role="status">
      <div class="flex items-center gap-2 font-titre" :class="result.is_correct ? 'text-feuille' : 'text-rouge'">
        <Icone :nom="result.is_correct ? 'ok' : 'ko'" class="w-6 h-6" />
        <span>{{ result.timed_out ? t('duel.timeUp') : result.is_correct ? t('duel.good', { points: result.points }) : t('duel.bad') }}</span>
      </div>
      <!-- La bonne réponse n'est marquée que par la couleur : on la dit aux lecteurs d'écran. -->
      <p v-if="!result.is_correct" class="sr-only">{{ t('duel.correctWas', { answer: question.answers[result.correct_index] }) }}</p>
      <p v-if="result.explanation" class="text-sm mt-2 text-kaolin/90">{{ result.explanation }}</p>
      <button ref="nextButton" type="button" class="btn bg-mais text-nuit w-full py-3 mt-3" @click="next">
        {{ result.finished || question.position >= question.total ? t('duel.seeResult') : t('duel.next') }}
      </button>
    </div>

    <!-- Pas « v-else » : la question suivante peut échouer à charger alors que la correction précédente est encore affichée. -->
    <div v-if="error" class="mt-4 bg-indigo rounded-2xl p-4" role="alert">
      <p class="text-sm">{{ error }}</p>
      <button type="button" class="btn bg-mais text-nuit w-full py-3 mt-3" @click="resync">{{ t('common.retry') }}</button>
    </div>
  </template>

  <!-- Erreur avant la première question -->
  <div v-else-if="error" class="text-center pt-10" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="resync">{{ t('common.retry') }}</button>
  </div>
</template>
