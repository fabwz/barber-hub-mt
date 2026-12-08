import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import { setTemporaryPasswordHandler, setTokenProvider, setUnauthorizedHandler } from '@/api'
import { routes } from '@/router'
import { installGuards } from '@/router/guard'
import { connectSession } from '@/stores/session'
import { ACCOUNT, signIn } from '../helpers/account'
import { jsonResponse, mockFetch, pathOf } from '../helpers/http'
import { OPERATOR, platformApi, signInOperator } from '../helpers/platform'
import { CLIENT_SHOP, OWNER_SHOP, STAFF_SHOP, staffHandler } from '../helpers/staff'

function makeRouter() {
  const router = createRouter({ history: createMemoryHistory(), routes })
  installGuards(router)
  connectSession(router)
  return router
}

beforeEach(() => {
  sessionStorage.clear()
  setActivePinia(createPinia())
})
afterEach(() => {
  vi.unstubAllGlobals()
  setTokenProvider(() => null)
  setUnauthorizedHandler(() => {})
  setTemporaryPasswordHandler(() => {})
})

/** The account and the shops of the person, on the same fake API. */
function api(memberships: unknown[], account = ACCOUNT): void {
  const shops = staffHandler(memberships)
  mockFetch((request) =>
    pathOf(request) === 'GET /api/v1/cuenta'
      ? jsonResponse(200, { data: account })
      : shops(request),
  )
}

describe('«/»: no screen of its own', () => {
  it('without a session it goes to the sign-in page', async () => {
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('a customer goes to the directory', async () => {
    signIn()
    api([CLIENT_SHOP])
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.path).toBe('/barberias')
  })

  it('an owner goes to the shop selector, which enters the agenda or lists the shops', async () => {
    signIn()
    api([OWNER_SHOP])
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })

  it('a collaborator goes to the shop selector too', async () => {
    signIn()
    api([STAFF_SHOP])
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })

  it('a role of owner in one shop wins over the customer role in another (UP-07)', async () => {
    signIn()
    api([CLIENT_SHOP, OWNER_SHOP])
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })

  it('if the shops cannot be loaded it goes to the directory', async () => {
    signIn()
    mockFetch((request) =>
      pathOf(request) === 'GET /api/v1/cuenta'
        ? jsonResponse(200, { data: ACCOUNT })
        : jsonResponse(500, {}),
    )
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.path).toBe('/barberias')
  })

  it('a platform operator goes to their frame', async () => {
    signInOperator()
    platformApi()
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('platform-shops')
    expect(OPERATOR.operador_de_plataforma).toBe(true)
  })

  it('a temporary password still leads to the mandatory change', async () => {
    signIn()
    api([OWNER_SHOP], { ...ACCOUNT, contrasena_temporal: true })
    const router = makeRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('password-change')
  })
})
