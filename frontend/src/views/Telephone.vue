<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { errorMessage, fieldErrorsOf } from '../api'
import Icone from '../components/Icone.vue'
import { useSession } from '../stores/session'

// Vérification du téléphone en deux temps : le numéro, puis le code reçu par SMS.
// Condition pour recevoir un lot, jamais pour jouer.
const { t } = useI18n()
const session = useSession()

const phone = ref('')
const code = ref('')
const sent = ref<{ phone: string; minutes: number } | null>(null)
const done = ref(false)
const recovered = ref(false)
const busy = ref(false)
const error = ref('')
const fieldErrors = ref<Record<string, string>>({})
const codeInput = ref<HTMLInputElement | null>(null)
const result = ref<HTMLElement | null>(null)

const verified = computed(() => done.value || session.me?.player.phone_verified === true)

// Arrivée directe sur l'écran : le profil dit si le numéro est déjà vérifié. Sans lui, le formulaire reste utilisable.
onMounted(() => {
  if (!session.me) session.loadMe().catch(() => {})
})

async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) return
  busy.value = true
  error.value = ''
  fieldErrors.value = {}
  try {
    await action()
  } catch (e) {
    // Le serveur détaille l'erreur par champ (numéro ou code), dans la langue du joueur.
    fieldErrors.value = fieldErrorsOf(e)
    if (Object.keys(fieldErrors.value).length === 0) error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

const requestCode = (): Promise<void> =>
  run(async () => {
    const data = await session.requestPhoneCode(phone.value.trim())
    sent.value = { phone: data.phone, minutes: Math.round(data.expires_in / 60) }
    code.value = ''
    // Le lecteur d'écran et le clavier arrivent sur le champ à remplir.
    await nextTick()
    codeInput.value?.focus()
  })

const confirmCode = (): Promise<void> =>
  run(async () => {
    recovered.value = await session.confirmPhoneCode(code.value.trim())
    done.value = true
    await nextTick()
    result.value?.focus()
  })

function changeNumber(): void {
  sent.value = null
  error.value = ''
  fieldErrors.value = {}
}
</script>

<template>
  <section v-if="verified" ref="result" tabindex="-1" role="status" class="text-center pt-6 outline-none">
    <Icone nom="ok" class="w-16 h-16 text-feuille inline-block" />
    <h1 class="font-titre text-2xl mt-3">{{ t('phone.verified') }}</h1>
    <p class="mt-2 text-kaolin/85">{{ recovered ? t('phone.recovered') : t('phone.verifiedHint') }}</p>
    <RouterLink :to="{ name: 'accueil' }" class="btn cousu inline-block mt-6 bg-mais text-nuit px-6 py-3">{{ t('phone.back') }}</RouterLink>
  </section>

  <template v-else>
    <div class="text-center pt-2">
      <Icone nom="cle" class="w-14 h-14 text-mais inline-block" />
      <h1 class="font-titre text-2xl mt-3">{{ t('phone.title') }}</h1>
      <p class="mt-2 text-kaolin/85">{{ t('phone.intro') }}</p>
    </div>

    <form v-if="!sent" class="mt-6 bg-indigo rounded-2xl p-4" @submit.prevent="requestCode">
      <label for="phone" class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('phone.number') }}</label>
      <input
        id="phone"
        v-model="phone"
        type="tel"
        required
        maxlength="30"
        autocomplete="tel"
        inputmode="tel"
        aria-describedby="phone-hint"
        :aria-invalid="fieldErrors.phone ? 'true' : undefined"
        class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold num"
      />
      <p v-if="fieldErrors.phone" id="phone-hint" role="alert" class="text-xs font-semibold bg-rouge text-kaolin rounded px-2 py-1 mt-1">{{ fieldErrors.phone }}</p>
      <p v-else id="phone-hint" class="text-xs text-kaolin/60 mt-1">{{ t('phone.numberHint') }}</p>

      <p class="text-xs text-kaolin/70 mt-3">{{ t('phone.recoverHint') }}</p>

      <p v-if="error" role="alert" class="mt-4 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ error }}</p>

      <button type="submit" :disabled="busy" class="btn cousu w-full mt-5 bg-mais text-nuit py-4 text-lg disabled:opacity-60">
        {{ busy ? t('phone.sending') : t('phone.send') }}
      </button>
    </form>

    <form v-else class="mt-6 bg-indigo rounded-2xl p-4" @submit.prevent="confirmCode">
      <p role="status" class="text-sm text-kaolin/90">{{ t('phone.sent', { phone: sent.phone }, sent.minutes) }}</p>

      <label for="code" class="block mt-4 text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('phone.code') }}</label>
      <input
        id="code"
        ref="codeInput"
        v-model="code"
        type="text"
        required
        inputmode="numeric"
        pattern="[0-9]{6}"
        maxlength="6"
        autocomplete="one-time-code"
        :aria-invalid="fieldErrors.code ? 'true' : undefined"
        :aria-describedby="fieldErrors.code ? 'code-error' : undefined"
        class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-titre text-2xl tracking-[0.4em] text-center num"
      />
      <p v-if="fieldErrors.code" id="code-error" role="alert" class="text-xs font-semibold bg-rouge text-kaolin rounded px-2 py-1 mt-1">{{ fieldErrors.code }}</p>

      <p v-if="error" role="alert" class="mt-4 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ error }}</p>

      <button type="submit" :disabled="busy" class="btn cousu w-full mt-5 bg-mais text-nuit py-4 text-lg disabled:opacity-60">
        {{ busy ? t('phone.confirming') : t('phone.confirm') }}
      </button>

      <div class="grid grid-cols-2 gap-3 mt-3">
        <button type="button" :disabled="busy" class="min-h-11 border-2 border-kaolin/40 rounded-lg px-2 text-sm font-bold disabled:opacity-60" @click="requestCode">
          {{ t('phone.resend') }}
        </button>
        <button type="button" :disabled="busy" class="min-h-11 border-2 border-kaolin/40 rounded-lg px-2 text-sm font-bold disabled:opacity-60" @click="changeNumber">
          {{ t('phone.change') }}
        </button>
      </div>
    </form>
  </template>
</template>
