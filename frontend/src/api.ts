import { i18n } from './i18n'

/** Erreur de l'API au format du projet : { error: { code, message, details } }. */
export class ApiError extends Error {
  status: number
  code: string
  // Messages par champ pour validation_failed ; { duel_id } quand un duel est déjà en cours.
  details: Record<string, unknown> | null

  constructor(status: number, code: string, message: string, details: Record<string, unknown> | null = null) {
    super(message)
    this.status = status
    this.code = code
    this.details = details
  }
}

export const getToken = (): string | null => localStorage.getItem('token')

export function setToken(token: string | null): void {
  if (token) localStorage.setItem('token', token)
  else localStorage.removeItem('token')
}

let onUnauthenticated = (): void => {}

/** Branché dans main.ts : un 401 ramène à l'écran d'arrivée. */
export function setUnauthenticatedHandler(handler: () => void): void {
  onUnauthenticated = handler
}

type Method = 'GET' | 'POST' | 'PATCH' | 'DELETE'

/** GET sans corps, POST avec corps, sauf méthode précisée. « extra » : en-têtes en plus (Idempotency-Key). Renvoie le contenu de « data ». */
export async function api<T>(path: string, body?: unknown, method?: Method, extra: Record<string, string> = {}): Promise<T> {
  // Une réponse 204 n'a pas de corps.
  return (await request(path, body, method, extra))?.data as T
}

/** Lecture d'une liste avec sa « meta » (classements). */
export async function apiWithMeta<T, M>(path: string): Promise<{ data: T; meta: M | null }> {
  const json = (await request(path))!

  return { data: json.data as T, meta: (json.meta ?? null) as M | null }
}

async function request(path: string, body?: unknown, method?: Method, extra: Record<string, string> = {}): Promise<{ data: unknown; meta?: unknown } | null> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Accept-Language': i18n.global.locale.value,
    ...extra,
  }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  if (body !== undefined) headers['Content-Type'] = 'application/json'

  let response: Response
  try {
    response = await fetch(`/api/v1${path}`, {
      method: method ?? (body === undefined ? 'GET' : 'POST'),
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new ApiError(0, 'network', '')
  }

  const json = await response.json().catch(() => null)

  if (!response.ok) {
    if (response.status === 401) onUnauthenticated()
    const error = json?.error
    throw new ApiError(response.status, error?.code ?? 'http_error', error?.message ?? '', error?.details ?? null)
  }

  return json
}

/** Premier message de chaque champ refusé par le serveur (validation_failed), déjà dans la langue du joueur. */
export function fieldErrorsOf(error: unknown): Record<string, string> {
  const fields: Record<string, string> = {}
  if (error instanceof ApiError && error.code === 'validation_failed' && error.details) {
    for (const [field, messages] of Object.entries(error.details)) {
      if (Array.isArray(messages) && typeof messages[0] === 'string') fields[field] = messages[0]
    }
  }

  return fields
}

/** Message à montrer au joueur : celui du serveur (déjà traduit), sinon un texte de l'interface. */
export function errorMessage(error: unknown): string {
  const { t } = i18n.global
  if (error instanceof ApiError && error.code === 'network') return t('errors.network')
  if (error instanceof ApiError && error.message) return error.message

  return t('errors.generic')
}
