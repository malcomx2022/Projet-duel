import { api, ApiError } from './api'

// Appels de l'API des commerçants et des coupons, au contrat de backend/openapi.yaml. Le serveur fait foi :
// le passage, le droit d'utiliser un coupon, l'heure et le code de contrôle se décident là-bas.

export interface MerchantCoupon {
  code: string
  /** Texte de la remise, dans la langue du joueur. */
  discount: string | null
  expires_on: string
  /** Faux quand le plafond du coupon est atteint. */
  available: boolean
  /** Vrai quand ce joueur l'a déjà utilisé. */
  used: boolean
}

export interface MerchantScan {
  merchant: { name: string; city: string; featured: boolean }
  coupons: MerchantCoupon[]
}

export interface CouponRedemption {
  code: string
  merchant: string
  discount: string | null
  redeemed_at: string
  /** Quatre caractères, à montrer au commerçant. */
  control: string
}

/** Le jeton est celui que porte le QR imprimé (« ?t=… »). */
export const scanMerchant = (code: string, token: string) => api<MerchantScan>(`/qr/${encodeURIComponent(code)}/scan`, { token })

/** Sans corps. Rejouée par le même joueur, la demande rend la même utilisation. */
export const redeemCoupon = (code: string) => api<CouponRedemption>(`/coupons/${encodeURIComponent(code)}/redeem`, undefined, 'POST')

/** Raison d'un refus (403 ou 409) : phone_unverified, scan_required, exhausted, expired, suspended, already_used. */
export const refusalOf = (error: unknown): string | null =>
  error instanceof ApiError && typeof error.details?.reason === 'string' ? error.details.reason : null
