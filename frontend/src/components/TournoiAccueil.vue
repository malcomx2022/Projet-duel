<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError, errorMessage } from '../api'
import { refusalOf } from '../merchants'
import { useSession } from '../stores/session'
import { getTournaments, registerToTournament, type Tournament } from '../tournaments'
import Icone from './Icone.vue'

/*
 * Bloc « Tournoi » de l'accueil (lot 8, groupe F). Il montre le premier tournoi de la liste : celui en cours,
 * sinon le prochain, sinon le dernier terminé. Le serveur fait foi : l'état, le score et le rang viennent de
 * sa réponse. Tournois coupés (503), liste vide ou appel en échec : le bloc n'apparaît pas, sans message.
 */

const TICK_MS = 60_000

const { t, locale } = useI18n()
const tournament = ref<Tournament | null>(null)
const now = ref(Date.now())
const registering = ref(false)
const error = ref('')
// L'inscription exige un numéro vérifié : le profil le dit d'avance, et le serveur tranche (403 phone_unverified).
const session = useSession()
const refused = ref(false)
const needsPhone = computed(() => refused.value || !session.me?.player.phone_verified)
// L'heure de fin est passée mais la clôture attend : le serveur refuse déjà partie et inscription (409).
const over = computed(() => tournament.value?.state === 'live' && now.value >= Date.parse(tournament.value.ends_at))

let ticker: number | undefined

async function load(): Promise<void> {
  try {
    tournament.value = (await getTournaments())[0] ?? null
  } catch (e) {
    // Coupés dans les réglages : le bloc disparaît. Autre erreur : on garde ce qu'on avait, rien au premier appel.
    if (e instanceof ApiError && e.status === 503) tournament.value = null
  }
}

/** Chaque minute : l'heure affichée avance sans appel. Le serveur n'est relu qu'une fois une heure du tournoi passée. */
function tick(): void {
  now.value = Date.now()
  const current = tournament.value
  if (!current) return
  const due = current.state === 'scheduled' ? current.starts_at : current.state === 'live' ? current.ends_at : null
  if (due && now.value >= Date.parse(due)) void load()
}

/** Au retour sur l'application : un téléphone en veille n'a pas compté les minutes. */
function onVisible(): void {
  if (document.visibilityState === 'visible') tick()
}

onMounted(() => {
  void load()
  ticker = window.setInterval(tick, TICK_MS)
  document.addEventListener('visibilitychange', onVisible)
})

onBeforeUnmount(() => {
  clearInterval(ticker)
  document.removeEventListener('visibilitychange', onVisible)
})

async function register(): Promise<void> {
  if (!tournament.value || registering.value) return
  registering.value = true
  error.value = ''
  try {
    tournament.value.me.registered = (await registerToTournament(tournament.value.id)).registered
  } catch (e) {
    if (refusalOf(e) === 'phone_unverified') refused.value = true
    else error.value = errorMessage(e)
  }
  // Dans les deux cas, le serveur dit où en est le tournoi (nombre d'inscrits, état).
  await load()
  registering.value = false
}

// Date et heure du téléphone : l'épreuve ouvre au même instant pour tous, chacun le lit à son heure.
const day = (iso: string) => new Intl.DateTimeFormat(locale.value, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(iso))
const hour = (iso: string) => new Intl.DateTimeFormat(locale.value, { hour: '2-digit', minute: '2-digit' }).format(new Date(iso))

const ordinal = (rank: number) =>
  t(`tournament.ordinal.${new Intl.PluralRules(locale.value, { type: 'ordinal' }).select(rank)}`, { n: rank })

const label = computed(() => {
  const current = tournament.value
  if (!current) return ''
  if (current.state === 'live') return t('tournament.labelLive', { time: hour(current.ends_at) })
  if (current.state === 'finished') return t('tournament.labelFinished', { date: day(current.starts_at) })

  return t('tournament.labelScheduled', { date: day(current.starts_at), time: hour(current.starts_at) })
})

/** Jours, heures, minutes avant l'ouverture ; vide quand l'heure est passée et que le serveur n'a pas encore ouvert. */
const countdown = computed(() => {
  if (!tournament.value) return ''
  const minutes = Math.ceil((Date.parse(tournament.value.starts_at) - now.value) / 60_000)
  if (minutes <= 0) return ''
  const days = Math.floor(minutes / 1440)
  const hours = Math.floor((minutes % 1440) / 60)

  return [
    days > 0 ? t('tournament.days', days) : '',
    days > 0 || hours > 0 ? t('tournament.hours', hours) : '',
    t('tournament.minutes', minutes % 60),
  ]
    .filter(Boolean)
    .join(' ')
})

const prize = computed(() => {
  const current = tournament.value
  if (!current?.prize) return ''

  return current.sponsor
    ? t('tournament.prizeBy', { sponsor: current.sponsor.name, prize: current.prize })
    : t('tournament.prize', { prize: current.prize })
})
</script>

<template>
  <section
    v-if="tournament"
    class="mt-3 rounded-2xl p-5 text-kaolin"
    :class="tournament.state === 'live' ? 'cousu bg-rouge' : 'bg-indigo'"
    aria-labelledby="tournament-name"
    data-testid="tournament"
    :data-state="tournament.state"
  >
    <div class="flex items-center gap-4">
      <Icone nom="couronne" class="w-9 h-9 flex-none text-mais" />
      <div class="min-w-0">
        <!-- Maïs sur rouge est illisible en petit (2,6:1) : kaolin pendant l'épreuve. -->
        <p class="text-[11px] uppercase tracking-widest font-bold" :class="tournament.state === 'live' ? 'text-kaolin' : 'text-mais'">{{ label }}</p>
        <h2 id="tournament-name" class="font-titre text-lg leading-tight mt-1">{{ tournament.name }}</h2>
      </div>
    </div>

    <!-- 4. Terminé : le rang figé du joueur, puis les trois premiers. -->
    <template v-if="tournament.state === 'finished'">
      <p v-if="tournament.me.rank !== null && tournament.me.score !== null" class="mt-3 font-semibold">
        {{ t('tournament.myRank', { rank: ordinal(tournament.me.rank) }, tournament.me.score) }}
      </p>
      <ol v-if="tournament.top.length" class="mt-3 space-y-2" :aria-label="t('tournament.top')">
        <li v-for="row in tournament.top.slice(0, 3)" :key="row.rank" class="flex items-center gap-3 bg-nuit rounded-xl px-3 py-2">
          <span class="losange bg-mais text-nuit"><span>{{ row.rank }}</span></span>
          <span class="min-w-0 flex-1">
            <span class="block font-semibold truncate">{{ row.nickname }}</span>
            <span class="block text-xs text-kaolin/70 truncate">{{ row.city }}</span>
          </span>
          <span class="font-titre num text-mais">{{ row.score }}</span>
        </li>
      </ol>
    </template>

    <!-- Partie finie : le score vient du serveur, le classement attend la clôture. -->
    <p v-else-if="tournament.me.played && tournament.me.score !== null" class="mt-3 text-sm">
      {{ t('tournament.played', tournament.me.score) }}
    </p>

    <!-- Heure de fin passée, clôture en attente : plus rien à lancer, inscrit ou non. -->
    <p v-else-if="over" class="mt-3 text-sm" role="status">{{ t('tournament.over') }}</p>

    <!-- 1. Pas inscrit : l'inscription reste ouverte jusqu'à l'heure de fin, tournoi en cours compris. -->
    <template v-else-if="!tournament.me.registered">
      <p class="mt-3 text-sm">{{ t('tournament.pitch', tournament.questions_count) }}</p>
      <p v-if="prize" class="mt-1 text-sm font-semibold">{{ prize }}</p>
      <p class="mt-1 text-sm text-kaolin/80">{{ t('tournament.entries', tournament.entries_count) }}</p>
      <p v-if="needsPhone" class="mt-3 text-sm">
        {{ t('tournament.needsPhone') }}
        <RouterLink :to="{ name: 'telephone' }" class="inline-flex items-center min-h-11 underline font-bold">{{ t('phone.title') }}</RouterLink>
      </p>
      <button v-else type="button" class="btn bg-mais text-nuit w-full py-3 mt-3 disabled:opacity-60" :disabled="registering" @click="register">
        {{ registering ? t('tournament.registering') : t('tournament.register') }}
      </button>
    </template>

    <!-- 3. En cours, inscrit : la partie se joue sur l'écran de duel, qui reprend aussi une partie commencée. -->
    <template v-else-if="tournament.state === 'live'">
      <p class="mt-3 text-sm">{{ t('tournament.once') }}</p>
      <RouterLink :to="{ name: 'duel', query: { tournament: tournament.id } }" class="btn block text-center bg-mais text-nuit w-full py-3 mt-3">
        {{ tournament.me.played ? t('tournament.resume') : t('tournament.play') }}
      </RouterLink>
    </template>

    <!-- 2. Inscrit, en attente de l'ouverture. Le compte à rebours reste hors de role="status" : il ne s'annonce pas chaque minute. -->
    <template v-else>
      <p class="mt-3 text-sm" role="status">{{ countdown ? t('tournament.registered') : t('tournament.opening') }}</p>
      <p v-if="countdown" class="font-titre text-2xl num text-mais mt-1" data-testid="countdown">{{ countdown }}</p>
      <p class="mt-2 text-sm text-kaolin/80">{{ t('tournament.window', { from: hour(tournament.starts_at), to: hour(tournament.ends_at) }) }}</p>
    </template>

    <p v-if="error" role="alert" class="text-sm font-semibold bg-nuit text-kaolin rounded-lg px-3 py-2 mt-3">{{ error }}</p>
  </section>
</template>
