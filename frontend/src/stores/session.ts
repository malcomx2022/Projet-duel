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

export interface Me {
  player: Player
  cards_count: number
  season: { name: string; starts_on: string; ends_on: string } | null
}

export const useSession = defineStore('session', () => {
  const me = ref<Me | null>(null)

  async function register(nickname: string, city: string): Promise<void> {
    const data = await api<{ player: Player; token: string }>('/players', {
      nickname,
      city,
      locale: i18n.global.locale.value,
    })
    setToken(data.token)
  }

  async function loadMe(): Promise<void> {
    me.value = await api<Me>('/me')
  }

  function clear(): void {
    setToken(null)
    me.value = null
  }

  return { me, register, loadMe, clear }
})
