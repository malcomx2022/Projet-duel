import { api, apiWithMeta } from './api'
import type { SeasonSponsor } from './stores/session'

// Appels de l'API du jeu, au contrat de backend/openapi.yaml. Le serveur fait foi : rien n'est calculé ici.

export interface DuelState {
  id: string
  // challenge : défi relevé par lien, sans niveau, carte ni points de ville en jeu
  // tournament : partie d'un tournoi, seul, sans niveau, carte ni points de ville en jeu
  mode: 'live' | 'async' | 'daily' | 'challenge' | 'tournament'
  state: 'searching' | 'playing' | 'finished' | 'cancelled'
  side: 'a' | 'b'
  outcome: 'win' | 'lose' | 'draw' | null
  questions_count: number
  seconds: number
  me: { score: number; elo: number; elo_delta: number | null; city: string; city_points: number | null; answers: boolean[] }
  opponent: { nickname: string; city: string; score: number } | null
  card: { code: string; icon: string; name: string } | null
  challenge_url: string | null
  /** Parcours proposé après une victoire : le serveur décide, l'écran affiche. */
  trail_offer: { trail_id: number; name: string; theme: string; mastery: number | null } | null
}

export interface DuelQuestion {
  position: number
  total: number
  decisive: boolean
  question_id: number
  theme: string
  prompt: string
  answers: string[]
  seconds: number
  remaining_ms: number
}

export interface AnswerResult {
  position: number
  is_correct: boolean
  timed_out: boolean
  correct_index: number
  explanation: string | null
  points: number
  score: number
  opponent_score: number | null
  finished: boolean
}

export interface DailyState {
  date: string
  questions_count: number
  played: boolean
  duel_id: string | null
  streak_days: number
  joker_available: boolean
  me: { rank: number | null; score: number } | null
}

export interface CityRank {
  rank: number
  city: string
  points: number
  mine: boolean
}

export interface Card {
  code: string
  icon: string
  name: string
  exclusive: boolean
  owned: boolean
}

export interface DuelStart {
  mode?: 'daily'
  challenge?: string
  tournament?: number
}

/** Sans corps : cherche un adversaire. { mode: 'daily' } : défi du jour. { challenge } : défi par lien. { tournament } : partie du tournoi. */
export const startDuel = (body: DuelStart = {}) =>
  api<{ duel: DuelState }>('/duels', body).then((data) => data.duel)

export const getDuel = (id: string) => api<{ duel: DuelState }>(`/duels/${id}`).then((data) => data.duel)

export const getQuestion = (id: string) => api<DuelQuestion>(`/duels/${id}/question`)

/** answerIndex nul : le temps affiché est écoulé. C'est le serveur qui décide si la réponse compte. */
export const sendAnswer = (id: string, position: number, answerIndex: number | null) =>
  api<AnswerResult>(`/duels/${id}/answers`, { position, answer_index: answerIndex })

export const getDaily = () => api<DailyState>('/daily-challenge')

/** Le classement et sa meta : le sponsor de la saison y figure (meta.sponsor), ou nul. */
export const getCities = (kind: 'home' | 'diaspora') =>
  apiWithMeta<CityRank[], { season?: { name: string } | null; sponsor?: SeasonSponsor | null }>(`/leaderboards/cities?kind=${kind}`)

export const getCards = () => api<Card[]>('/cards')

/** Couleur de chaque carte, comme dans demo/jeu/index.html : une classe de jeton, jamais une teinte en dur. */
export const cardColors: Record<string, string> = {
  cauri: 'text-kaolin', pirogue: 'text-lagune', porte: 'text-mais', raphia: 'text-mais',
  requin: 'text-lagune', tata: 'text-rouge', tambour: 'text-rouge', masque: 'text-feuille',
  bouclier: 'text-kaolin', calebasse: 'text-feuille', arbre: 'text-feuille', ananas: 'text-mais',
  arbre_retour: 'text-lagune', recade: 'text-mais',
}
