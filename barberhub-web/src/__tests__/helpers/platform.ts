import type { components } from '@/api'
import { ACCOUNT, signIn } from './account'
import { jsonResponse, mockFetch, pathOf, problem } from './http'

export type PlatformShopItem = components['schemas']['BarberiaDePlataforma']

export const OPERATOR = {
  ...ACCOUNT,
  nombre: 'Sofía Vega',
  correo: 'sofia.vega@correo.cr',
  operador_de_plataforma: true,
}

/** The session of the operator: the router reads the account, which says it is one. */
export function signInOperator(): void {
  signIn(OPERATOR.correo)
}

export function platformShop(over: Partial<PlatformShopItem> = {}): PlatformShopItem {
  return {
    id: '0190b1f0-0000-7000-8000-0000000000a1',
    nombre: 'Pura Navaja',
    ciudad: 'Ciudad Quesada',
    enlace: 'pura-navaja',
    estado: 'activa',
    dueno: { nombre: 'Mauricio Solís', correo: 'mauricio.solis@correo.cr', telefono: '88123456' },
    meses_pendientes: 0,
    ...over,
  }
}

export const DON_CANO = platformShop({
  id: '0190b1f0-0000-7000-8000-0000000000a3',
  nombre: 'Barbería Don Cano',
  ciudad: 'San Ramón',
  enlace: 'don-cano',
  estado: 'bloqueada',
  dueno: { nombre: 'Carlos Cano', correo: 'carlos.cano@correo.cr', telefono: '86307712' },
  meses_pendientes: 3,
})

export const FADE_LAB = platformShop({
  id: '0190b1f0-0000-7000-8000-0000000000a2',
  nombre: 'Fade Lab',
  ciudad: 'Alajuela',
  enlace: 'fade-lab',
  dueno: { nombre: 'Andrea Campos', correo: 'andrea.campos@correo.cr', telefono: '87451290' },
})

export const DEFAULT_SHOPS = [platformShop(), FADE_LAB, DON_CANO]

export const INSTALLMENTS = [
  { vence: '2026-11-10', monto: 25000, estado: 'pendiente' },
  { vence: '2026-10-10', monto: 25000, estado: 'pendiente' },
  { vence: '2026-09-10', monto: 25000, estado: 'pendiente' },
  { vence: '2026-08-10', monto: 25000, estado: 'pendiente' },
  { vence: '2026-07-10', monto: 25000, estado: 'pagada' },
]

/** The same text, without capitals or accents, as the API compares the name. */
function plain(text: string): string {
  return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
}

export interface PlatformApiOptions {
  /** Whether `GET /cuenta` says the account is an operator (it is, by default). */
  operator?: boolean
  shops?: PlatformShopItem[]
  /** `data` of `GET /plataforma/barberias/{inquilino}`; by default the barbershop of the list plus the installments. */
  installments?: unknown[]
  /** Answers the routes of the platform first; return nothing to let the default answer. */
  override?: (request: Request) => Response | Promise<Response | undefined> | undefined
}

/**
 * The platform API of the operator, in memory. The list filters by `estado` and `buscar` as the API does; the
 * detail is one of the shops with its installments; registering answers with a temporary password (or without one
 * when `existingAccount` is set). `calls` lists «METHOD path?query» and `bodies` the JSON of every write.
 */
export function platformApi({
  operator = true,
  shops = DEFAULT_SHOPS,
  installments = INSTALLMENTS,
  override = () => undefined,
}: PlatformApiOptions = {}) {
  const calls: string[] = []
  const bodies: unknown[] = []
  let existingAccount = false

  const fetchMock = mockFetch(async (request) => {
    const url = new URL(request.url)
    const route = pathOf(request)
    calls.push(`${request.method} ${url.pathname}${url.search}`)
    const forced = await override(request)
    if (forced !== undefined) return forced

    if (route === 'GET /api/v1/cuenta') {
      return jsonResponse(200, { data: { ...OPERATOR, operador_de_plataforma: operator } })
    }
    if (route === 'GET /api/v1/plataforma/barberias') {
      if (!operator) return problem(403, { type: 'prohibido' })
      const state = url.searchParams.get('estado')
      const term = plain(url.searchParams.get('buscar') ?? '')
      const found = shops.filter(
        (shop) => (state === null || shop.estado === state) && plain(shop.nombre).includes(term),
      )
      return jsonResponse(200, { data: found })
    }
    if (route.startsWith('GET /api/v1/plataforma/barberias/')) {
      if (!operator) return problem(403, { type: 'prohibido' })
      const id = route.split('/').pop()
      const shop = shops.find((item) => item.id === id)
      if (shop === undefined) return problem(404, { type: 'no-encontrado' })
      return jsonResponse(200, { data: { ...shop, cuotas: installments } })
    }
    if (route === 'POST /api/v1/plataforma/barberias') {
      const body = (await request.json()) as {
        nombre: string
        ciudad: string
        telefono: string
        dueno: { nombre: string; correo: string; telefono: string }
      }
      bodies.push(body)
      return jsonResponse(201, {
        data: {
          id: '0190b1f0-0000-7000-8000-0000000000b1',
          nombre: body.nombre,
          ciudad: body.ciudad,
          telefono: body.telefono,
          enlace: 'tijera-norte',
          dueno: {
            correo: body.dueno.correo,
            cuenta_creada: !existingAccount,
            contrasena_temporal: existingAccount ? null : 'Tj7#kQ9m2Xv',
          },
        },
      })
    }
    return problem(404, { type: 'no-encontrado' })
  })

  return {
    fetchMock,
    calls,
    bodies,
    /** The next registration finds an account for the owner's email. */
    withExistingAccount(): void {
      existingAccount = true
    },
  }
}
