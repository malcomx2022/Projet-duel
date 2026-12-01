import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api, setToken } from '../api'
import { i18n } from '../i18n'

export interface Player {
  id: string
  nickname: string
  city: string
  country: string
  locale: string
  elo: number
  streak_days: number
  phone_verified: boolean
}

/** Sponsor principal de la saison (schéma « SeasonSponsor ») ; logo_url est nul quand il n'a pas de logo. */
export interface SeasonSponsor {
  name: string
  logo_url: string | null
}

export interface Me {
  player: Player
  cards_count: number
  season: { name: string; starts_on: string; ends_on: string; sponsor: SeasonSponsor | null } | null
  /** Fonctionnalités actives (trails, purchases, tournaments, whatsapp_bot). L'écran Parcours lit trails et purchases. */
  features: string[]
  /** Accord pour les SMS de campagne, et clé publique VAPID (base64url) ; clé nulle : pas de notification du navigateur. */
  notifications: { opt_in: boolean; push_key: string | null }
}

/** Identifiant aléatoire de cet appareil, gardé dans le navigateur. Il sert aux limites anti-abus du serveur. */
function deviceHash(): string {
  let hash = localStorage.getItem('device')
  if (!hash) {
    hash = crypto.randomUUID()
    localStorage.setItem('device', hash)
  }

  return hash
}

export const useSession = defineStore('session', () => {
  const me = ref<Me | null>(null)

  async function register(nickname: string, city: string): Promise<void> {
    const data = await api<{ player: Player; token: string }>('/players', {
      nickname,
      city,
      locale: i18n.global.locale.value,
      device_hash: deviceHash(),
    })
    setToken(data.token)
  }

  async function loadMe(): Promise<void> {
    me.value = await api<Me>('/me')
  }

  /** Le joueur ne change que sa ville, sa langue et son accord pour les SMS. */
  async function update(changes: { city?: string; locale?: string; notifications_opt_in?: boolean }): Promise<void> {
    me.value = await api<Me>('/me', changes, 'PATCH')
  }

  /** Demande un code par SMS. Le numéro revient masqué, avec la durée de vie du code en secondes. */
  function requestPhoneCode(phone: string): Promise<{ phone: string; expires_in: number }> {
    return api('/players/verify-phone', { phone })
  }

  /** Saisit le code. Renvoie vrai quand le numéro était celui d'un autre compte : le joueur le retrouve. */
  async function confirmPhoneCode(code: string): Promise<boolean> {
    const data = await api<{ player: Player; token: string | null; recovered: boolean }>('/players/verify-phone/confirm', { code })
    // Compte retrouvé : son jeton remplace celui du compte invité, et le profil (cartes, saison) est à relire.
    if (data.token) setToken(data.token)
    me.value = me.value && !data.recovered ? { ...me.value, player: data.player } : null

    return data.recovered
  }

  function clear(): void {
    setToken(null)
    me.value = null
  }

  return { me, register, loadMe, update, requestPhoneCode, confirmPhoneCode, clear }
})
