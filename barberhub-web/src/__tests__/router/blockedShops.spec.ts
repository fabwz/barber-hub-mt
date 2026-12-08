import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { api, isBarbershopBlockedError } from '@/api'
import { routes } from '@/router'
import { installGuards } from '@/router/guard'
import { useAccountStore } from '@/stores/account'
import { useActiveShopStore } from '@/stores/activeShop'
import { connectSession, useSessionStore } from '@/stores/session'
import { useShopStore } from '@/stores/shop'
import { signIn } from '../helpers/account'
import { PURA, SHOP_A, SHOP_B, SHOP_C, blockedMembership, blockedProblem } from '../helpers/blocked'
import { jsonResponse, mockFetch, pathOf } from '../helpers/http'

const stub = defineComponent({ render: () => h('p', 'stub') })

/** The real routes and guards, with the screens replaced: this is about where each role is sent. */
async function open(path: string, memberships: unknown[]) {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAccountStore().$patch({ status: 'ready', temporaryPassword: false, platformOperator: false })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: routes.map((route) => ({ ...route, component: stub, children: undefined })),
  })
  installGuards(router)
  connectSession(router)
  mockFetch((request) => {
    const route = pathOf(request)
    if (route === 'GET /api/v1/mis-barberias') return jsonResponse(200, { data: memberships })
    return blockedProblem()
  })
  await router.push(path)
  await router.isReady()
  return router
}

/** Any request of a screen of the shop the API answers with the block. */
async function hit(path: '/enlaces/{enlace}' | '/barberias/{barberia}/servicios', id: string) {
  try {
    await api.GET(path, { params: { path: { enlace: 'pura-navaja', barberia: id } } as never })
  } catch (error) {
    return error
  }
  return null
}

beforeEach(() => {
  sessionStorage.clear()
  signIn()
})
afterEach(() => vi.unstubAllGlobals())

describe('the 409 barberia-bloqueada', () => {
  it('is a typed error that carries the name and the city of the link, and nothing else', async () => {
    setActivePinia(createPinia())
    mockFetch(() => blockedProblem({ nombre: 'Pura Navaja', ciudad: 'Ciudad Quesada' }))

    const error = await hit('/enlaces/{enlace}', SHOP_A)

    expect(isBarbershopBlockedError(error)).toBe(true)
    expect(error).toMatchObject({
      status: 409,
      shop: { name: 'Pura Navaja', city: 'Ciudad Quesada' },
    })
  })

  it('has no shop when the API names none, and a 409 of another kind is not it', async () => {
    setActivePinia(createPinia())
    mockFetch(() => blockedProblem())
    expect(await hit('/enlaces/{enlace}', SHOP_A)).toMatchObject({ shop: null })

    mockFetch(() => jsonResponse(409, { type: 'http://localhost/problemas/conflicto' }))
    expect(isBarbershopBlockedError(await hit('/enlaces/{enlace}', SHOP_A))).toBe(false)
  })

  it('takes the owner to «Alquiler», from any screen of the shop', async () => {
    const router = await open('/', [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno')])

    await hit('/barberias/{barberia}/servicios', SHOP_A)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('staff-rent'))
    expect(router.currentRoute.value.params.barberia).toBe(SHOP_A)
  })

  it('takes the collaborator to the notice that they reach nothing', async () => {
    const router = await open('/', [blockedMembership(SHOP_B, 'Fade Lab', 'colaborador')])

    await hit('/barberias/{barberia}/servicios', SHOP_B)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('staff-blocked'))
  })

  it('takes the customer to the screen that says the shop is not available', async () => {
    const router = await open('/b/pura-navaja', [
      blockedMembership(SHOP_C, 'Pura Navaja', 'cliente', { tiene_actividad: true }),
    ])

    await hit('/enlaces/{enlace}', SHOP_C)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('shop-blocked'))
    expect(router.currentRoute.value.params.enlace).toBe('pura-navaja')
  })

  it('takes a person with no role there too, by the link they opened', async () => {
    const router = await open('/b/pura-navaja', [])

    await hit('/enlaces/{enlace}', SHOP_C)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('shop-blocked'))
  })

  it('does not loop when the screen that explains the block asks the API and gets the 409', async () => {
    const router = await open('/b/pura-navaja/no-disponible', [])
    const replace = vi.spyOn(router, 'replace')

    await hit('/enlaces/{enlace}', SHOP_C)
    await flushPromises()

    expect(replace).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('shop-blocked')
  })

  it('leaves the customer in the screens the block keeps open, in blocked mode', async () => {
    const router = await open('/b/pura-navaja/mis-reservas', [
      blockedMembership(SHOP_C, 'Pura Navaja', 'cliente', { tiene_actividad: true }),
    ])
    useShopStore().$patch({
      shop: {
        id: SHOP_C,
        link: 'pura-navaja',
        profile: {
          id: SHOP_C,
          nombre: PURA.nombre,
          ciudad: '',
          telefono: '',
          lista_espera_activa: false,
        },
        services: [],
      },
      status: 'ready',
    })

    await hit('/enlaces/{enlace}', SHOP_C)

    await vi.waitFor(() => expect(useShopStore().blocked).toBe(true))
    expect(router.currentRoute.value.name).toBe('my-bookings')
  })
})

describe('the guard of a blocked shop', () => {
  async function enter(path: string, membership: ReturnType<typeof blockedMembership>) {
    useSessionStore().token = 'tok'
    const router = await open('/', [membership])
    await useActiveShopStore().loadStaffShops()
    await router.push(path)
    return router
  }

  it.each(['agenda', 'servicios', 'equipo', 'bonos', 'ingresos', 'configuracion'])(
    'sends the owner from /%s to «Alquiler»',
    async (screen) => {
      const router = await enter(
        `/barberias/${SHOP_A}/${screen}`,
        blockedMembership(SHOP_A, 'Pura Navaja', 'dueno'),
      )

      expect(router.currentRoute.value.name).toBe('staff-rent')
    },
  )

  it('sends the collaborator from any screen of the shop to the notice, and from «Alquiler» too', async () => {
    const member = blockedMembership(SHOP_B, 'Fade Lab', 'colaborador')

    expect((await enter(`/barberias/${SHOP_B}/agenda`, member)).currentRoute.value.name).toBe(
      'staff-blocked',
    )
    expect((await enter(`/barberias/${SHOP_B}/alquiler`, member)).currentRoute.value.name).toBe(
      'staff-blocked',
    )
  })

  it('opens «Alquiler» for the owner of a shop that works, and sends the notice back to the agenda', async () => {
    const works = blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })

    expect((await enter(`/barberias/${SHOP_A}/alquiler`, works)).currentRoute.value.name).toBe(
      'staff-rent',
    )
    expect((await enter(`/barberias/${SHOP_A}/bloqueada`, works)).currentRoute.value.name).toBe(
      'staff-agenda',
    )
  })

  it('keeps the blocked shop in the list of the person, with its state', async () => {
    useSessionStore().token = 'tok'
    await open('/', [
      blockedMembership(SHOP_A, 'Pura Navaja', 'dueno'),
      blockedMembership(SHOP_C, 'Don Chepe', 'cliente', { tiene_actividad: false }),
    ])

    await useActiveShopStore().loadStaffShops()

    expect(useActiveShopStore().shops).toMatchObject([{ id: SHOP_A, blocked: true }])
    expect(useActiveShopStore().memberships).toMatchObject([
      { id: SHOP_A, blocked: true },
      { id: SHOP_C, role: 'cliente', blocked: true, hasActivity: false },
    ])
  })
})
