import { vi } from 'vitest'

import { jsonResponse, pathOf, problem } from './http'
import { SHOP_A, SHOP_B, SHOP_C, membership } from './staff'

export { SHOP_A, SHOP_B, SHOP_C }

/** The 409 `barberia-bloqueada`; the one of the public link also carries the name and the city. */
export function blockedProblem(shop?: { nombre: string; ciudad: string }): Response {
  return problem(409, {
    type: 'http://localhost/problemas/barberia-bloqueada',
    title: 'Barbería no disponible',
    detail: 'Esta barbería no está disponible en este momento.',
    ...shop,
  })
}

/** A membership of the list `GET /mis-barberias` with what it says of the block (RF-43, PL-09). */
export function blockedMembership(
  id: string,
  nombre: string,
  rol: 'dueno' | 'colaborador' | 'cliente',
  over: { bloqueada?: boolean; tiene_actividad?: boolean | null } = {},
) {
  return { ...membership(id, nombre, rol), bloqueada: true, tiene_actividad: null, ...over }
}

export const PURA = { nombre: 'Pura Navaja', ciudad: 'Ciudad Quesada' }

/** `AlquilerDeLaBarberia` with three pending months of ₡25.000 (the amounts are the API's). */
export function rentBody(over: Record<string, unknown> = {}) {
  return {
    meses_pendientes: 3,
    monto_pendiente: 75000,
    puede_pagar: true,
    pasarela: 'paypal',
    metodos_de_pago: ['tarjeta'],
    cuotas: [
      { vence: '2029-12-10', monto: 25000, estado: 'pendiente' },
      { vence: '2029-11-10', monto: 25000, estado: 'pagada' },
      { vence: '2030-01-10', monto: 25000, estado: 'pendiente' },
      { vence: '2030-02-10', monto: 25000, estado: 'pendiente' },
    ],
    ...over,
  }
}

export const PAYMENT_ID = '0190b1f0-0000-7000-8000-0000000000f1'

/** `PagoDeAlquiler`; by default pending until 08:30 (Costa Rica). */
export function rentPayment(over: Record<string, unknown> = {}) {
  return {
    id: PAYMENT_ID,
    estado: 'pendiente',
    metodo: 'tarjeta',
    monto: 75000,
    meses: 3,
    motivo: null,
    vence_el: '2030-03-01T08:30:00-06:00',
    accion_siguiente: null,
    ...over,
  }
}

export interface RentFetchState {
  memberships: unknown[]
  rent: () => Response
  payment: () => Response
  pay: () => Response
  calls: string[]
}

/** Simulates fetch for the screens of the rent: nothing reaches a real server. */
export function mockRentFetch(state: Partial<RentFetchState> = {}) {
  const current: RentFetchState = {
    memberships: [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno')],
    rent: () => jsonResponse(200, { data: rentBody() }),
    payment: () => jsonResponse(200, { data: rentPayment() }),
    pay: () => jsonResponse(200, { data: rentPayment() }),
    calls: [],
    ...state,
  }
  const base = `/api/v1/barberias/${SHOP_A}/administracion/alquiler`
  const fetchMock = vi.fn(async (request: Request) => {
    const route = pathOf(request)
    current.calls.push(route)
    if (route === 'GET /api/v1/mis-barberias') {
      return jsonResponse(200, { data: current.memberships })
    }
    if (route === `GET ${base}`) return current.rent()
    if (route === `POST ${base}/pagos`) return current.pay()
    if (route === `GET ${base}/pagos/${PAYMENT_ID}`) return current.payment()
    return problem(404, { type: 'no-encontrado' })
  })
  vi.stubGlobal('fetch', fetchMock)
  return {
    fetchMock,
    state: current,
    count: (route: string) => current.calls.filter((c) => c === route).length,
  }
}
