<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { ApiError, errorMessage, fieldErrorsOf } from '../api'
import Icone from '../components/Icone.vue'
import { useSession } from '../stores/session'
import { buyTrail, getTrail, getTrails, money, trailColors, type Trail } from '../trails'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const session = useSession()

const trails = ref<Trail[] | null>(null)
const error = ref('')
// Achat en cours, fenêtre « offrir » ouverte et messages : un seul parcours à la fois.
const busy = ref<number | null>(null)
const giftFor = ref<number | null>(null)
const beneficiary = ref('')
const buyError = ref<{ trail: number; message: string; field: boolean } | null>(null)
// Une clé par intention d'achat : un double appui, ou un nouvel essai après une coupure, ne débite qu'une fois.
const keys: Record<string, string> = {}

const enabled = computed(() => session.me?.features.includes('trails') ?? false)
const canBuy = computed(() => session.me?.features.includes('purchases') ?? false)

async function load(): Promise<void> {
  error.value = ''
  try {
    if (!session.me) await session.loadMe()
    if (enabled.value) trails.value = await getTrails()
  } catch (e) {
    error.value = errorMessage(e)
  }
}

async function buy(trail: Trail, gift = false): Promise<void> {
  const to = gift ? beneficiary.value.trim() : ''
  if (busy.value !== null || (gift && !to)) return

  const slot = `${trail.id}:${to}`
  keys[slot] ??= crypto.randomUUID()
  busy.value = trail.id
  buyError.value = null
  try {
    const purchase = await buyTrail(trail.id, keys[slot], to || undefined)
    // La page de paiement est celle de l'agrégateur ; elle renvoie ensuite vers l'écran « paiement ».
    if (purchase.payment.checkout_url) window.location.assign(purchase.payment.checkout_url)
    else await router.push({ name: 'paiement', params: { id: purchase.payment.id } })
  } catch (e) {
    const field = fieldErrorsOf(e).beneficiary
    const message = field ?? (e instanceof ApiError && e.status === 409 ? t('trails.owned') : errorMessage(e))
    buyError.value = { trail: trail.id, message, field: field !== undefined }
  } finally {
    busy.value = null
  }
}

function toggleGift(trail: Trail): void {
  giftFor.value = giftFor.value === trail.id ? null : trail.id
  beneficiary.value = ''
  buyError.value = null
}

onMounted(() => {
  // Arrivée par l'offre de l'écran de résultat : le serveur le note. Un échec ici ne gêne personne.
  if (typeof route.query.offre === 'string') void getTrail(route.query.offre, true).catch(() => undefined)

  return load()
})
</script>

<template>
  <h2 class="font-titre text-3xl">{{ t('trails.title') }}</h2>

  <div v-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!session.me" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <!-- Les parcours se coupent depuis l'administration : l'onglet reste, comme avant le lot 6. -->
  <p v-else-if="!enabled" class="text-sm text-kaolin/80 mt-1">{{ t('soon') }}</p>

  <template v-else>
    <p class="text-sm text-kaolin/80 mt-1">{{ t('trails.hint') }}</p>

    <p v-if="!trails" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="!trails.length" class="text-center pt-8 text-kaolin/70">{{ t('trails.none') }}</p>

    <div v-else class="space-y-4 mt-4">
      <article v-for="trail in trails" :key="trail.id" class="rounded-2xl overflow-hidden bg-indigo" :aria-labelledby="`trail-${trail.id}`">
        <div class="cousu text-kaolin px-5 py-5 flex items-center gap-4" :class="trailColors[trail.type]">
          <Icone :nom="trail.icon" class="w-12 h-12 text-nuit flex-none" />
          <div>
            <h3 :id="`trail-${trail.id}`" class="font-titre text-lg leading-tight">{{ trail.name }}</h3>
            <p class="text-sm mt-1">{{ t(`trails.types.${trail.type}`) }} · {{ t('trails.stepsCount', trail.steps_count) }}</p>
          </div>
        </div>

        <div class="p-4">
          <p v-if="trail.summary" class="text-sm text-kaolin/85 mb-3">{{ trail.summary }}</p>

          <!-- Possédé : la suite se joue sur l'écran des étapes. -->
          <template v-if="trail.purchase">
            <p class="text-[11px] uppercase tracking-widest text-mais font-bold">
              {{ trail.purchase.status === 'completed' ? t('trails.finished') : t('trails.progress', { done: trail.purchase.steps_done, total: trail.steps_count }) }}
            </p>
            <p v-if="trail.purchase.gift_from" class="text-sm text-kaolin/85 mt-1">{{ t('trails.giftFrom', { name: trail.purchase.gift_from }) }}</p>
            <RouterLink :to="{ name: 'parcours-etapes', params: { id: trail.id } }" class="btn block text-center bg-mais text-nuit w-full py-3 mt-3">
              {{ trail.purchase.status === 'completed' ? t('trails.review') : t('trails.continue') }}
            </RouterLink>
          </template>

          <template v-else>
            <div class="flex items-center justify-between gap-3">
              <span class="font-titre text-2xl num text-mais">{{ money(trail.display_price ?? trail.price, locale) }}</span>
              <button v-if="canBuy" type="button" :disabled="busy !== null" class="btn bg-kaolin text-nuit min-h-11 px-6 py-2 disabled:opacity-60" @click="buy(trail)">
                {{ busy === trail.id && giftFor !== trail.id ? t('trails.buying') : t('trails.buy') }}
              </button>
            </div>
            <!-- Le prix en euros n'est qu'indicatif : le joueur sait avant de payer ce qui part réellement. -->
            <p v-if="trail.display_price" class="text-xs text-kaolin/75 mt-2">{{ t('trails.paidInXof', { price: money(trail.price, locale) }) }}</p>

            <p v-if="!canBuy" class="text-sm text-kaolin/75 mt-3">{{ t('trails.closed') }}</p>
            <template v-else>
              <button type="button" class="text-sm underline text-kaolin/75 mt-3 min-h-11" :aria-expanded="giftFor === trail.id" @click="toggleGift(trail)">
                {{ t('trails.gift') }}
              </button>

              <form v-if="giftFor === trail.id" class="mt-2" @submit.prevent="buy(trail, true)">
                <label :for="`gift-${trail.id}`" class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('trails.giftTo') }}</label>
                <input
                  :id="`gift-${trail.id}`"
                  v-model="beneficiary"
                  type="text"
                  required
                  maxlength="30"
                  :aria-describedby="`gift-hint-${trail.id}`"
                  :aria-invalid="buyError?.trail === trail.id && buyError.field ? 'true' : undefined"
                  class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold"
                />
                <p :id="`gift-hint-${trail.id}`" class="text-xs text-kaolin/60 mt-1">{{ t('trails.giftHint') }}</p>
                <button type="submit" :disabled="busy !== null" class="btn bg-mais text-nuit w-full py-3 mt-3 disabled:opacity-60">
                  {{ busy === trail.id ? t('trails.buying') : t('trails.giftSubmit') }}
                </button>
              </form>
            </template>

            <p v-if="buyError?.trail === trail.id" role="alert" class="mt-3 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ buyError.message }}</p>
          </template>
        </div>
      </article>
    </div>
  </template>
</template>
