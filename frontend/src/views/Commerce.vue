<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { ApiError, errorMessage } from '../api'
import Icone from '../components/Icone.vue'
import { redeemCoupon, refusalOf, scanMerchant, type CouponRedemption, type MerchantCoupon, type MerchantScan } from '../merchants'

// Le QR imprimé chez un commerçant ouvre cet écran : « #/qr/{code}?t={jeton} ». Le serveur note le passage et
// décide de tout : coupons en cours, droit de les utiliser, heure et code de contrôle de la preuve.
const { t, te, locale } = useI18n()
const route = useRoute()

const scan = ref<MerchantScan | null>(null)
// Écran entier : QR non reconnu (404), ou fonction pas encore ouverte par l'équipe (503).
const failure = ref<'' | 'unknown' | 'closed'>('')
const error = ref('')
const confirming = ref<MerchantCoupon | null>(null)
const busy = ref(false)
const refusal = ref<{ reason: string | null; message: string } | null>(null)
const proof = ref<CouponRedemption | null>(null)
// La preuve est relue depuis un coupon déjà marqué utilisé : ce n'est plus la première présentation au commerçant.
const reviewed = ref(false)
const panel = ref<HTMLElement | null>(null)

const day = (date: string): string => new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(date))
// L'heure vient du serveur ; seul son affichage suit le fuseau du téléphone.
const moment = (iso: string): string => new Intl.DateTimeFormat(locale.value, { dateStyle: 'long', timeStyle: 'short' }).format(new Date(iso))

async function focusPanel(): Promise<void> {
  await nextTick()
  panel.value?.focus()
}

async function load(): Promise<void> {
  error.value = ''
  try {
    scan.value = await scanMerchant(String(route.params.code), typeof route.query.t === 'string' ? route.query.t : '')
  } catch (e) {
    // 422 : adresse sans jeton ou code mal formé. Pour le joueur, c'est le même cas qu'un QR inconnu.
    if (e instanceof ApiError && (e.status === 404 || e.status === 422)) failure.value = 'unknown'
    else if (e instanceof ApiError && e.status === 503) failure.value = 'closed'
    else error.value = errorMessage(e)
  }
}

function ask(coupon: MerchantCoupon): void {
  refusal.value = null
  confirming.value = coupon
  void focusPanel()
}

/** Première utilisation (après confirmation), ou relecture de la preuve d'un coupon déjà utilisé. */
async function redeem(coupon: MerchantCoupon): Promise<void> {
  if (busy.value) return

  busy.value = true
  refusal.value = null
  try {
    proof.value = await redeemCoupon(coupon.code)
    // L'état d'avant l'appel, pas le code de la réponse : une confirmation rejouée après une coupure (200) reste une première fois.
    reviewed.value = coupon.used
    coupon.used = true
    confirming.value = null
    await focusPanel()
  } catch (e) {
    confirming.value = null
    if (e instanceof ApiError && e.status === 503) return void (failure.value = 'closed')

    const reason = refusalOf(e)
    if (reason === 'exhausted') coupon.available = false
    refusal.value = { reason, message: reason && te(`merchant.refusals.${reason}`) ? t(`merchant.refusals.${reason}`) : errorMessage(e) }
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div v-if="failure" class="text-center pt-6">
    <Icone nom="ko" class="w-16 h-16 text-rouge inline-block" />
    <h1 class="font-titre text-2xl mt-3">{{ t(`merchant.${failure}`) }}</h1>
    <p class="mt-2 text-kaolin/85">{{ t(`merchant.${failure}Hint`) }}</p>
    <RouterLink :to="{ name: 'accueil' }" class="btn cousu inline-block mt-6 bg-mais text-nuit px-6 py-3">{{ t('merchant.home') }}</RouterLink>
  </div>

  <div v-else-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!scan" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <!-- La preuve à montrer au commerçant : tout vient de la réponse du serveur. -->
  <section v-else-if="proof" ref="panel" tabindex="-1" class="text-center pt-4 outline-none" aria-labelledby="proof-title">
    <template v-if="reviewed">
      <Icone nom="ticket" class="w-16 h-16 text-kaolin/70 inline-block" />
      <h1 id="proof-title" class="font-titre text-2xl mt-3 bg-rouge text-kaolin rounded-lg px-3 py-2">{{ t('merchant.reviewTitle', { date: moment(proof.redeemed_at) }) }}</h1>
    </template>
    <template v-else>
      <Icone nom="ok" class="w-16 h-16 text-feuille inline-block" />
      <h1 id="proof-title" class="font-titre text-2xl mt-3">{{ t('merchant.proofTitle') }}</h1>
      <p class="mt-1 text-kaolin/85">{{ t('merchant.proofHint') }}</p>
    </template>

    <div class="mt-5 bg-indigo rounded-2xl p-4">
      <p class="font-titre text-xl">{{ proof.merchant }}</p>
      <p class="mt-1 font-semibold">{{ proof.discount ?? proof.code }}</p>
      <dl class="mt-4">
        <dt class="text-[11px] uppercase tracking-widest text-kaolin/70">{{ t('merchant.redeemedAt') }}</dt>
        <dd class="text-lg font-semibold"><time :datetime="proof.redeemed_at">{{ moment(proof.redeemed_at) }}</time></dd>
        <dt class="mt-4 text-[11px] uppercase tracking-widest text-mais font-bold">{{ t('merchant.control') }}</dt>
        <dd class="font-titre text-6xl tracking-widest text-mais">{{ proof.control }}</dd>
      </dl>
    </div>

    <button type="button" class="btn bg-indigo text-kaolin px-6 py-3 mt-6" @click="proof = null">{{ t('merchant.backToCoupons') }}</button>
  </section>

  <section v-else-if="confirming" ref="panel" tabindex="-1" class="pt-4 outline-none" aria-labelledby="confirm-title">
    <h1 id="confirm-title" class="font-titre text-2xl leading-tight">{{ t('merchant.confirmTitle') }}</h1>
    <div class="mt-4 bg-indigo rounded-2xl p-4">
      <p class="font-titre text-lg">{{ confirming.discount ?? confirming.code }}</p>
      <p class="text-sm text-kaolin/85">{{ scan.merchant.name }}</p>
    </div>
    <p class="mt-4 font-semibold">{{ t('merchant.confirmHint') }}</p>
    <button type="button" :disabled="busy" class="btn cousu w-full mt-5 bg-mais text-nuit py-4 text-lg disabled:opacity-60" @click="redeem(confirming)">
      {{ busy ? t('merchant.redeeming') : t('merchant.confirm') }}
    </button>
    <button type="button" :disabled="busy" class="btn w-full mt-3 bg-indigo text-kaolin py-3 disabled:opacity-60" @click="confirming = null">{{ t('merchant.cancel') }}</button>
  </section>

  <template v-else>
    <h1 class="font-titre text-2xl leading-tight">{{ scan.merchant.name }}</h1>
    <p class="text-sm text-kaolin/85 mt-1">
      {{ scan.merchant.city }}
      <span v-if="scan.merchant.featured" class="ml-2 text-[11px] uppercase tracking-widest text-mais font-bold">{{ t('merchant.featured') }}</span>
    </p>

    <div v-if="refusal" role="alert" class="mt-4 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">
      <p>{{ refusal.message }}</p>
      <RouterLink v-if="refusal.reason === 'phone_unverified'" :to="{ name: 'telephone' }" class="inline-flex items-center min-h-11 underline">{{ t('merchant.verifyPhone') }}</RouterLink>
    </div>

    <h2 class="text-[11px] uppercase tracking-widest text-mais font-bold mt-5">{{ t('merchant.coupons') }}</h2>
    <p v-if="scan.coupons.length === 0" class="mt-2 text-kaolin/85">{{ t('merchant.none') }}</p>
    <ul v-else class="mt-2 space-y-3">
      <li v-for="coupon in scan.coupons" :key="coupon.code" class="bg-indigo rounded-2xl p-4" :class="!coupon.used && !coupon.available ? 'opacity-60' : ''">
        <div class="flex items-start gap-3">
          <Icone nom="ticket" class="w-7 h-7 flex-none text-mais" />
          <div>
            <p class="font-titre text-lg leading-tight">{{ coupon.discount ?? coupon.code }}</p>
            <p class="text-xs text-kaolin/70 mt-1">{{ t('merchant.expires', { date: day(coupon.expires_on) }) }}</p>
          </div>
        </div>

        <!-- Déjà utilisé passe avant épuisé : la preuve se revoit même quand le plafond est atteint. -->
        <template v-if="coupon.used">
          <p class="mt-3 flex items-center gap-2 text-sm font-bold text-feuille">
            <Icone nom="ok" class="w-4 h-4 flex-none" />
            {{ t('merchant.used') }}
          </p>
          <button type="button" :disabled="busy" class="btn w-full mt-2 bg-nuit text-kaolin py-3 disabled:opacity-60" @click="redeem(coupon)">{{ t('merchant.showProof') }}</button>
        </template>
        <p v-else-if="!coupon.available" class="mt-3 text-sm font-bold">{{ t('merchant.exhausted') }}</p>
        <button v-else type="button" class="btn cousu w-full mt-3 bg-mais text-nuit py-3 text-lg" @click="ask(coupon)">{{ t('merchant.use') }}</button>
      </li>
    </ul>
  </template>
</template>
