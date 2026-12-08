<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError, errorMessage, getToken } from '../api'
import { useSession } from '../stores/session'

// Règlement du jeu (#/reglement) et données personnelles (#/donnees) : lisibles sans compte. Le texte vient du
// serveur (Réglages de l'administration) : on l'affiche en texte, jamais en HTML.
type Block = { kind: 'title' | 'text'; text: string }

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const session = useSession()

const document = computed(() => (route.name === 'donnees' ? 'privacy' : 'rules'))
const blocks = ref<Block[] | null>(null)
const error = ref('')

/** « ## » en début de ligne : un titre. Les autres lignes se suivent en paragraphe ; une ligne vide le termine. */
function parse(body: string): Block[] {
  const out: Block[] = []
  let lines: string[] = []
  const flush = () => {
    if (lines.length) out.push({ kind: 'text', text: lines.join(' ') })
    lines = []
  }
  for (const raw of body.split('\n')) {
    const line = raw.trim()
    if (line.startsWith('## ')) {
      flush()
      out.push({ kind: 'title', text: line.slice(3) })
    } else if (line === '') flush()
    else lines.push(line)
  }
  flush()

  return out
}

async function load(): Promise<void> {
  const wanted = document.value
  blocks.value = null
  error.value = ''
  try {
    const data = await api<{ body: string }>(`/legal/${wanted}`)
    if (document.value === wanted) blocks.value = parse(data.body)
  } catch (e) {
    if (document.value !== wanted) return
    error.value = e instanceof ApiError && e.status === 404 ? t('legal.unavailable') : errorMessage(e)
  }
}

// Le texte suit le document affiché et la langue choisie.
watch([document, locale], load, { immediate: true })

// Droit à l'effacement, proposé sous le texte sur les données personnelles au joueur connecté. Deux temps : demander, confirmer.
const signedIn = getToken() !== null
const confirming = ref(false)
const deleting = ref(false)
const deleteError = ref('')

async function deleteAccount(): Promise<void> {
  deleting.value = true
  deleteError.value = ''
  try {
    await api('/me', undefined, 'DELETE')
    session.clear()
    await router.replace({ name: 'arrivee' })
  } catch (e) {
    deleteError.value = errorMessage(e)
  } finally {
    deleting.value = false
  }
}

function back(): void {
  if (window.history.state?.back) router.back()
  else router.replace({ name: getToken() ? 'accueil' : 'arrivee' })
}
</script>

<template>
  <button type="button" class="text-sm font-bold text-mais min-h-11" @click="back">{{ t('legal.back') }}</button>
  <h1 class="font-titre text-3xl mt-1">{{ t(`legal.${document}`) }}</h1>

  <div v-if="error" class="text-center pt-8" role="alert">
    <p>{{ error }}</p>
    <button type="button" class="btn bg-mais text-nuit px-6 py-3 mt-4" @click="load">{{ t('common.retry') }}</button>
  </div>

  <p v-else-if="!blocks" class="text-center pt-8 text-kaolin/70" role="status">{{ t('common.loading') }}</p>

  <article v-else class="mt-3 pb-4" data-test="legal">
    <template v-for="(block, index) in blocks" :key="index">
      <h2 v-if="block.kind === 'title'" class="font-titre text-xl text-mais mt-5">{{ block.text }}</h2>
      <p v-else class="mt-2 text-kaolin/90 leading-relaxed">{{ block.text }}</p>
    </template>
  </article>

  <section v-if="document === 'privacy' && signedIn" class="mt-6 bg-indigo rounded-2xl p-4" data-test="delete-account">
    <h2 class="font-titre text-xl">{{ t('legal.deleteTitle') }}</h2>
    <p class="mt-2 text-sm text-kaolin/85">{{ t('legal.deleteHint') }}</p>
    <p v-if="deleteError" role="alert" class="mt-3 bg-rouge text-kaolin rounded-lg px-3 py-2 text-sm font-semibold">{{ deleteError }}</p>
    <button v-if="!confirming" type="button" class="btn w-full mt-4 border-2 border-rouge text-kaolin py-3" @click="confirming = true">
      {{ t('legal.delete') }}
    </button>
    <template v-else>
      <p class="mt-4 text-sm font-semibold">{{ t('legal.deleteConfirmQuestion') }}</p>
      <button type="button" :disabled="deleting" class="btn w-full mt-3 bg-rouge text-kaolin py-3 disabled:opacity-60" @click="deleteAccount">
        {{ deleting ? t('legal.deleting') : t('legal.deleteConfirm') }}
      </button>
      <button type="button" :disabled="deleting" class="btn w-full mt-2 text-kaolin/80 py-3" @click="confirming = false">{{ t('legal.deleteCancel') }}</button>
    </template>
  </section>
</template>
