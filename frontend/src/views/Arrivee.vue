<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ApiError, errorMessage } from '../api'
import { cities } from '../cities'
import Icone from '../components/Icone.vue'
import { useSession } from '../stores/session'

const { t } = useI18n()
const router = useRouter()
const session = useSession()

const nickname = ref('')
const city = ref(cities[0].name)
const sending = ref(false)
const error = ref('')
const fieldErrors = ref<Record<string, string>>({})

async function submit(): Promise<void> {
  if (sending.value) return
  sending.value = true
  error.value = ''
  fieldErrors.value = {}
  try {
    await session.register(nickname.value.trim(), city.value)
    // Arrivé par un lien de défi : on y retourne maintenant qu'il a un compte.
    const pending = sessionStorage.getItem('pending')
    sessionStorage.removeItem('pending')
    await router.replace(pending ?? { name: 'accueil' })
  } catch (e) {
    // Le serveur détaille l'erreur par champ, dans la langue du joueur.
    if (e instanceof ApiError && e.code === 'validation_failed' && e.details) {
      for (const [field, messages] of Object.entries(e.details)) {
        if (Array.isArray(messages) && typeof messages[0] === 'string') fieldErrors.value[field] = messages[0]
      }
    }
    if (Object.keys(fieldErrors.value).length === 0) error.value = errorMessage(e)
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="text-center pt-4">
    <Icone nom="recade" class="w-20 h-20 text-mais inline-block" />
    <h1 class="font-titre text-3xl mt-3">{{ t('arrival.title') }}</h1>
    <p class="mt-2 text-kaolin/85">{{ t('arrival.intro') }}</p>
  </div>

  <form class="mt-6 bg-indigo rounded-2xl p-4" @submit.prevent="submit">
    <label for="nickname" class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('arrival.nickname') }}</label>
    <input
      id="nickname"
      v-model="nickname"
      type="text"
      required
      minlength="3"
      maxlength="20"
      pattern="[\p{L}\p{N} _.\-]+"
      autocomplete="nickname"
      aria-describedby="nickname-hint"
      :aria-invalid="fieldErrors.nickname ? 'true' : undefined"
      class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold"
    />
    <p v-if="fieldErrors.nickname" id="nickname-hint" role="alert" class="text-xs font-semibold bg-rouge text-kaolin rounded px-2 py-1 mt-1">{{ fieldErrors.nickname }}</p>
    <p v-else id="nickname-hint" class="text-xs text-kaolin/60 mt-1">{{ t('arrival.nicknameHint') }}</p>

    <label for="city" class="block mt-4 text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('arrival.city') }}</label>
    <select id="city" v-model="city" class="mt-1 w-full bg-nuit border-2 border-kaolin/30 rounded-lg px-3 py-2 font-semibold">
      <option v-for="c in cities" :key="c.name" :value="c.name">
        {{ c.name }}{{ c.diaspora ? ` · ${t('arrival.diaspora')}` : '' }}
      </option>
    </select>
    <p v-if="fieldErrors.city" role="alert" class="text-xs font-semibold bg-rouge text-kaolin rounded px-2 py-1 mt-1">{{ fieldErrors.city }}</p>

    <p v-if="error" role="alert" class="mt-4 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ error }}</p>

    <button type="submit" :disabled="sending" class="btn cousu w-full mt-5 bg-mais text-nuit py-4 text-xl disabled:opacity-60">
      {{ sending ? t('arrival.submitting') : t('arrival.submit') }}
    </button>
  </form>

  <i18n-t keypath="legal.notice" tag="p" class="mt-4 text-center text-xs text-kaolin/70" scope="global">
    <template #rules><RouterLink :to="{ name: 'reglement' }" class="underline text-kaolin">{{ t('legal.rulesLink') }}</RouterLink></template>
    <template #privacy><RouterLink :to="{ name: 'donnees' }" class="underline text-kaolin">{{ t('legal.privacyLink') }}</RouterLink></template>
  </i18n-t>
</template>
