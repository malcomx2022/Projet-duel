import { api } from './api'

// Appels de l'API des tournois, au contrat de backend/openapi.yaml. Le serveur fait foi : l'état du tournoi,
// l'inscription, le score et le rang se décident là-bas. L'inscription est gratuite, sans lien avec un achat.

export interface TournamentRank {
  rank: number
  nickname: string
  city: string
  score: number
}

export interface Tournament {
  id: number
  name: string
  starts_at: string
  ends_at: string
  state: 'scheduled' | 'live' | 'finished'
  sponsor: { name: string; logo_url: string | null } | null
  /** Nom du lot offert au premier du classement, ou nul. */
  prize: string | null
  entries_count: number
  /** Nombre de questions de l'épreuve, d'après le serveur. */
  questions_count: number
  me: {
    registered: boolean
    /** La partie du joueur est commencée ou finie. */
    played: boolean
    /** Score de sa partie finie, nul tant qu'elle ne l'est pas. */
    score: number | null
    /** Rang figé à la clôture. */
    rank: number | null
  }
  /** Les dix premiers d'un tournoi terminé ; vide sinon. */
  top: TournamentRank[]
}

/** Programmés et en cours d'abord, dans l'ordre de leur début, puis le dernier terminé. 503 tant que les tournois sont coupés. */
export const getTournaments = () => api<Tournament[]>('/tournaments')

/** Sans corps. 201, ou 200 si le joueur était déjà inscrit ; 409 si le tournoi est terminé. */
export const registerToTournament = (id: number) =>
  api<{ tournament_id: number; registered: boolean; registered_at: string }>(`/tournaments/${id}/entries`, undefined, 'POST')
