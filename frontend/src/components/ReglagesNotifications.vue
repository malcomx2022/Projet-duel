<script setup lang="ts">
import { onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { api, errorMessage } from '../api'
import { useSession, type Me } from '../stores/session'

// Accord du joueur pour les campagnes : SMS (gardé par le serveur) et notifications de cet appareil
// (gardées par le navigateur : l'état se relit dans pushManager, jamais dans un stockage local).
const props = defineProps<{ me: Me }>()
const { t } = useI18n()
const session = useSession()

const busy = ref(false)
const error = ref('')
// Nul tant que le service worker n'est pas actif (ou absent, comme en développement) : l'interrupteur reste masqué.
const registration = shallowRef<ServiceWorkerRegistration | null>(null)
const pushOn = ref(false)
const denied = ref(false)

onMounted(async () => {
  if (!props.me.notifications.push_key || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return

  const ready = await navigator.serviceWorker.ready
  const subscription = await ready.pushManager.getSubscription()
  // L'appareil a pu être abonné sous un autre compte (invité fusionné, nouvelle inscription) : on renvoie l'abonnement,
  // le serveur le rattache au joueur connecté (appel idempotent). S'il ne répond pas, l'interrupteur reste éteint.
  pushOn.value = subscription !== null && (await api('/push-subscriptions', subscription.toJSON()).then(() => true, () => false))
  denied.value = Notification.permission === 'denied'
  registration.value = ready
})

async function toggle(event: Event, action: (on: boolean) => Promise<void>, state: () => boolean | Promise<boolean>): Promise<void> {
  const input = event.target as HTMLInputElement
  busy.value = true
  error.value = ''
  try {
    await action(input.checked)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    // L'interrupteur montre ce qui est vrai, pas ce qui a été demandé.
    input.checked = await state()
    busy.value = false
  }
}

const toggleSms = (event: Event): Promise<void> =>
  toggle(event, (on) => session.update({ notifications_opt_in: on }), () => session.me?.notifications.opt_in === true)

const togglePush = (event: Event): Promise<void> =>
  toggle(
    event,
    async (on) => {
      const push = registration.value!.pushManager
      if (!on) {
        // L'appareil d'abord : le joueur n'est plus joint même si le serveur ne répond pas.
        // ponytail: un DELETE perdu laisse une adresse morte au serveur, qui la retire au premier refus (410) du service de push.
        const subscription = await push.getSubscription()
        await subscription?.unsubscribe()
        if (subscription) await api('/push-subscriptions', { endpoint: subscription.endpoint }, 'DELETE').catch(() => {})
        return
      }

      const permission = await Notification.requestPermission()
      denied.value = permission === 'denied'
      if (permission !== 'granted') return

      // La clé VAPID du serveur, en base64url : le navigateur l'accepte telle quelle.
      const subscription = await push.subscribe({ userVisibleOnly: true, applicationServerKey: props.me.notifications.push_key })
      try {
        await api('/push-subscriptions', subscription.toJSON())
      } catch (e) {
        // Le serveur ne connaît pas cet abonnement : on ne le garde pas, sinon l'interrupteur mentirait.
        await subscription.unsubscribe()
        throw e
      }
    },
    async () => (pushOn.value = (await registration.value!.pushManager.getSubscription()) !== null),
  )
</script>

<template>
  <div class="mt-3 bg-indigo rounded-2xl p-4" role="group" aria-labelledby="notifications-title" data-testid="notifications">
    <h2 id="notifications-title" class="text-[11px] uppercase tracking-wider text-kaolin/70">{{ t('notifications.title') }}</h2>

    <template v-if="me.player.phone_verified">
      <label class="mt-1 min-h-11 flex items-center justify-between gap-3 font-semibold">
        {{ t('notifications.sms') }}
        <input type="checkbox" role="switch" class="bascule" :checked="me.notifications.opt_in" :disabled="busy" aria-describedby="notifications-sms-hint" @change="toggleSms" />
      </label>
      <p id="notifications-sms-hint" class="text-xs text-kaolin/70">{{ t('notifications.smsHint') }}</p>
    </template>
    <p v-else class="mt-1 text-sm text-kaolin/85">
      {{ t('notifications.smsNeedsPhone') }}
      <RouterLink :to="{ name: 'telephone' }" class="inline-flex items-center min-h-11 underline font-bold">{{ t('phone.title') }}</RouterLink>
    </p>

    <template v-if="registration">
      <label class="mt-3 min-h-11 flex items-center justify-between gap-3 font-semibold">
        {{ t('notifications.push') }}
        <input type="checkbox" role="switch" class="bascule" :checked="pushOn" :disabled="busy || (denied && !pushOn)" aria-describedby="notifications-push-hint" @change="togglePush" />
      </label>
      <p id="notifications-push-hint" class="text-xs text-kaolin/70">{{ denied ? t('notifications.pushDenied') : t('notifications.pushHint') }}</p>
    </template>

    <p v-if="error" role="alert" class="text-sm font-semibold bg-rouge text-kaolin rounded-lg px-3 py-2 mt-2">{{ error }}</p>
  </div>
</template>
