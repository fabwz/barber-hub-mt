import createClient, { type Middleware } from 'openapi-fetch'
import {
  isBarbershopBlockedError,
  isTemporaryPasswordError,
  networkError,
  readApiError,
  type ApiError,
} from './errors'
import type { paths } from './schema'

/**
 * Las rutas del contrato (`/barberias`, …) son relativas a `servers.url` =
 * `/api/v1`, así que ese es el prefijo. La dirección es relativa al origen del
 * cliente: en desarrollo el proxy de Vite la reenvía a VITE_API_URL.
 */
export const API_BASE_URL = '/api/v1'

type TokenProvider = () => string | null | undefined

let tokenProvider: TokenProvider = () => null
let unauthorizedHandler: () => void = () => {}
let temporaryPasswordHandler: () => void = () => {}
let barbershopBlockedHandler: BarbershopBlockedHandler = () => {}

/** What a 409 `barberia-bloqueada` leaves to whoever listens: the error and the address that was asked. */
export type BarbershopBlockedHandler = (error: ApiError, requestUrl: string) => void

/** La tienda de sesión registra aquí cómo obtener el token vigente. */
export function setTokenProvider(provider: TokenProvider): void {
  tokenProvider = provider
}

/** La tienda de sesión registra aquí qué hacer ante un 401 (cerrar la sesión local). */
export function setUnauthorizedHandler(handler: () => void): void {
  unauthorizedHandler = handler
}

/** La tienda de cuenta registra aquí qué hacer ante un 403 `contrasena-temporal` (ir al cambio obligatorio). */
export function setTemporaryPasswordHandler(handler: () => void): void {
  temporaryPasswordHandler = handler
}

/**
 * El router registra aquí qué hacer ante un 409 `barberia-bloqueada` (RF-59): llevar a la persona a la pantalla de
 * su rol. Ninguna pantalla lo trata como un error genérico.
 */
export function setBarbershopBlockedHandler(handler: BarbershopBlockedHandler): void {
  barbershopBlockedHandler = handler
}

const middleware: Middleware = {
  onRequest({ request }) {
    const token = tokenProvider()
    if (token) request.headers.set('Authorization', `Bearer ${token}`)
    return request
  },

  async onResponse({ request, response }) {
    if (response.ok) return undefined
    const error = await readApiError(response)
    if (response.status === 401) unauthorizedHandler()
    if (isTemporaryPasswordError(error)) temporaryPasswordHandler()
    if (isBarbershopBlockedError(error)) barbershopBlockedHandler(error, request.url)
    throw error
  },

  onError({ error }) {
    // Una cancelación hecha por quien llama no es un fallo de red.
    if (error instanceof Error && error.name === 'AbortError') return error
    return networkError(error)
  },
}

/**
 * Crea un cliente tipado con el middleware común. Existe para poder apuntar a
 * otra dirección base en las pruebas; el resto del código usa `api`.
 */
export function createApiClient(baseUrl: string = API_BASE_URL) {
  const client = createClient<paths>({
    baseUrl,
    headers: { Accept: 'application/json' },
    // Se resuelve en cada llamada para que las pruebas puedan simular fetch.
    fetch: (...args) => globalThis.fetch(...args),
  })
  client.use(middleware)
  return client
}

/** Cliente HTTP único. Ante cualquier error lanza un ApiError. */
export const api = createApiClient()
