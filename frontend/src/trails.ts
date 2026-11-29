import { api } from './api'

// Appels de l'API des parcours, au contrat de backend/openapi.yaml. Le serveur fait foi : prix, étapes ouvertes
// et validation se décident là-bas. Le code QR et la réponse d'une étape n'arrivent jamais ici.

export interface TrailPrice {
  amount: number
  currency: 'XOF' | 'EUR'
}

export interface TrailStep {
  position: number
  title: string
  status: 'done' | 'current' | 'locked'
  story: string | null
  riddle: string | null
}

export interface Trail {
  id: number
  name: string
  type: 'self_guided' | 'guided' | 'remote' | 'remote_kids' | 'group'
  summary: string | null
  icon: string
  steps_count: number
  /** Ce qui est encaissé, toujours en XOF. */
  price: TrailPrice
  /** Prix en euros à titre indicatif, hors zone CFA. */
  display_price: TrailPrice | null
  /** L'achat par lequel le joueur possède le parcours, ou nul. */
  purchase: { id: string; status: 'active' | 'completed'; steps_done: number; gift_from: string | null } | null
  steps?: TrailStep[]
}

export interface Payment {
  id: string
  status: 'pending' | 'succeeded' | 'failed' | 'refunded'
  amount: number
  currency: string
  product: string
  checkout_url: string | null
  /** Faux pour un paiement réussi qui n'a rien livré : le parcours était déjà possédé. */
  delivered: boolean
}

export interface StepResult {
  step: number
  steps_done: number
  completed: boolean
  card: { code: string; icon: string; name: string } | null
  final_duel: boolean
}

export const getTrails = () => api<Trail[]>('/trails')

/** fromOffer : le joueur arrive par l'offre de l'écran de résultat (le serveur le mesure). */
export const getTrail = (id: number | string, fromOffer = false) => api<Trail>(`/trails/${id}${fromOffer ? '?source=offer' : ''}`)

/** La même clé rejouée rend le même achat : un double appui ne débite qu'une fois. */
export const buyTrail = (id: number, idempotencyKey: string, beneficiary?: string) =>
  api<{ id: string; status: string; gift: boolean; beneficiary: string | null; payment: Payment }>(
    `/trails/${id}/purchases`,
    beneficiary ? { beneficiary } : {},
    'POST',
    { 'Idempotency-Key': idempotencyKey },
  )

export const completeStep = (purchaseId: string, position: number, body: { code: string } | { answer: string }) =>
  api<StepResult>(`/trail-purchases/${purchaseId}/steps/${position}/complete`, body)

export const getPayment = (id: string) => api<Payment>(`/payments/${id}`)

/** Sur place : l'étape se valide par le code du lieu ; à distance : par la réponse à l'énigme. */
export const isOnSite = (trail: Trail): boolean => ['self_guided', 'guided', 'group'].includes(trail.type)

export function money(price: TrailPrice, locale: string): string {
  const amount = price.amount.toLocaleString(locale === 'fr' ? 'fr-FR' : 'en-GB')

  return price.currency === 'EUR' ? `${amount} €` : `${amount} FCFA`
}

/** Fond de la carte d'un parcours, comme dans demo/jeu/index.html : une classe de jeton, jamais une teinte en dur. */
export const trailColors: Record<Trail['type'], string> = {
  self_guided: 'bg-rouge', guided: 'bg-rouge', group: 'bg-rouge', remote: 'bg-lagune', remote_kids: 'bg-feuille',
}
