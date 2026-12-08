import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { defineComponent, h } from 'vue'

import { installGuards, safeRedirect } from '@/router/guard'
import { connectSession } from '@/stores/session'
import { useActiveShopStore } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'
import { accountHandler, ACCOUNT } from '../helpers/account'
import { jsonResponse, mockFetch, pathOf, problem } from '../helpers/http'
import { CLIENT_SHOP, OWNER_SHOP, SHOP_A, SHOP_B, STAFF_SHOP, staffHandler } from '../helpers/staff'

const page = defineComponent({ render: () => h('p') })
const guestMeta = { public: true, guestOnly: true }

function makeRouter() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: page },
      { path: '/privado/:id', component: page, meta: { requiresAuth: true } },
      { path: '/ingresar', name: 'login', component: page, meta: guestMeta },
      { path: '/registro', component: page, meta: guestMeta },
      { path: '/terminos', component: page, meta: { public: true } },
    ],
  })
  installGuards(router)
  return router
}

beforeEach(() => {
  sessionStorage.clear()
  setActivePinia(createPinia())
  // With a session the router reads the account once (temporary password); no test reaches a real API.
  accountHandler()
})
afterEach(() => vi.unstubAllGlobals())

describe('router guard', () => {
  it('sends a protected route without session to /ingresar with the destination', async () => {
    const router = makeRouter()

    await router.push('/privado/7?tab=a')

    expect(router.currentRoute.value.path).toBe('/ingresar')
    expect(router.currentRoute.value.query.redirect).toBe('/privado/7?tab=a')
  })

  it('lets a protected route through with a session', async () => {
    useSessionStore().token = 'tok'
    const router = makeRouter()

    await router.push('/privado/7')

    expect(router.currentRoute.value.path).toBe('/privado/7')
  })

  it.each(['/ingresar', '/registro'])('with a session %s redirects to «/»', async (path) => {
    useSessionStore().token = 'tok'
    const router = makeRouter()

    await router.push(path)

    expect(router.currentRoute.value.path).toBe('/')
  })

  it('public pages are reachable with and without a session', async () => {
    const router = makeRouter()
    await router.push('/terminos')
    expect(router.currentRoute.value.path).toBe('/terminos')

    useSessionStore().token = 'tok'
    await router.push('/')
    await router.push('/terminos')
    expect(router.currentRoute.value.path).toBe('/terminos')
  })
})

describe('router guard: requiresStaffShop', () => {
  afterEach(() => vi.unstubAllGlobals())

  // Stand-in for the agenda (#78), the first route to use the meta.
  function makeStaffRouter() {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: page },
        { path: '/negocios', component: page, meta: { requiresAuth: true } },
        { path: '/ingresar', name: 'login', component: page, meta: guestMeta },
        {
          path: '/panel-de-prueba',
          component: page,
          meta: { requiresAuth: true, requiresStaffShop: true },
        },
        {
          path: '/barberias/:barberia/agenda',
          component: page,
          meta: { requiresAuth: true, requiresStaffShop: true },
        },
      ],
    })
    installGuards(router)
    return router
  }

  it('opens the route of a shop of the person and makes it the active one', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, STAFF_SHOP]))
    const router = makeStaffRouter()

    await router.push(`/barberias/${SHOP_B}/agenda`)

    expect(router.currentRoute.value.path).toBe(`/barberias/${SHOP_B}/agenda`)
    expect(useActiveShopStore().active?.id).toBe(SHOP_B)
  })

  it.each([
    ['a shop of another person', '0190b1f0-0000-7000-8000-0000000000ff'],
    ['a shop where the person is only a customer', '0190b1f0-0000-7000-8000-0000000000d3'],
  ])('sends the route of %s to /negocios', async (_name, id) => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, CLIENT_SHOP]))
    const router = makeStaffRouter()

    await router.push(`/barberias/${id}/agenda`)

    expect(router.currentRoute.value.path).toBe('/negocios')
    expect(useActiveShopStore().active).toBeNull()
  })

  it('without an active shop sends the route to /negocios', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, STAFF_SHOP]))
    const router = makeStaffRouter()

    await router.push('/panel-de-prueba')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })

  it('with an active shop lets the route through', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, STAFF_SHOP]))
    const shops = useActiveShopStore()
    await shops.loadStaffShops()
    shops.select(SHOP_A)
    const router = makeStaffRouter()

    await router.push('/panel-de-prueba')

    expect(router.currentRoute.value.path).toBe('/panel-de-prueba')
  })

  it('after a reload confirms the stored shop against the list before deciding', async () => {
    sessionStorage.setItem('barberhub.shop', JSON.stringify({ id: SHOP_A }))
    setActivePinia(createPinia()) // a new store reads the stored id
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP]))
    const router = makeStaffRouter()

    await router.push('/panel-de-prueba')

    expect(router.currentRoute.value.path).toBe('/panel-de-prueba')
  })

  it('a stored shop that is gone from the list sends the route to /negocios', async () => {
    sessionStorage.setItem('barberhub.shop', JSON.stringify({ id: SHOP_A }))
    setActivePinia(createPinia())
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([STAFF_SHOP]))
    const router = makeStaffRouter()

    await router.push('/panel-de-prueba')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })

  it('without a session the login comes first', async () => {
    const router = makeStaffRouter()

    await router.push('/panel-de-prueba')

    expect(router.currentRoute.value.path).toBe('/ingresar')
  })
})

describe('router guard: parallel reads of the account and the shops', () => {
  function deferred() {
    let resolve!: (response: Response) => void
    const promise = new Promise<Response>((done) => {
      resolve = done
    })
    return { promise, resolve }
  }

  function makeStaffRouter() {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: page },
        { path: '/negocios', component: page, meta: { requiresAuth: true } },
        { path: '/ingresar', name: 'login', component: page, meta: guestMeta },
        {
          path: '/panel-de-prueba',
          component: page,
          meta: { requiresAuth: true, requiresStaffShop: true },
        },
      ],
    })
    installGuards(router)
    return router
  }

  function setup() {
    const account = deferred()
    const shops = deferred()
    const seen: string[] = []
    mockFetch((request) => {
      const route = pathOf(request)
      seen.push(route)
      if (route === 'GET /api/v1/cuenta') return account.promise
      if (route === 'GET /api/v1/mis-barberias') return shops.promise
      return jsonResponse(404, { status: 404 })
    })
    return { account, shops, seen }
  }

  const flush = () => new Promise((done) => setTimeout(done, 0))

  it('starts both requests before either of them answers', async () => {
    useSessionStore().token = 'tok'
    const { account, shops, seen } = setup()
    const router = makeStaffRouter()

    const navigation = router.push('/panel-de-prueba')
    await flush()

    expect([...seen].sort()).toEqual(['GET /api/v1/cuenta', 'GET /api/v1/mis-barberias'])
    account.resolve(jsonResponse(200, { data: ACCOUNT }))
    shops.resolve(jsonResponse(200, { data: [OWNER_SHOP] }))
    await navigation

    // The route is not one of a specific shop and there is no active one yet: the selector decides.
    expect(router.currentRoute.value.path).toBe('/negocios')
    expect(seen.filter((route) => route === 'GET /api/v1/mis-barberias')).toHaveLength(1)
  })

  it('redirects to login once when the account answers 401 and ignores the shops', async () => {
    useSessionStore().token = 'tok'
    const { account, shops } = setup()
    const router = makeStaffRouter()
    connectSession(router)
    let logins = 0
    router.afterEach((to, _from, failure) => {
      if (to.name === 'login' && !failure) logins += 1
    })

    const navigation = router.push('/panel-de-prueba')
    await flush()
    account.resolve(problem(401, { title: 'No autenticado' }))
    shops.resolve(jsonResponse(200, { data: [OWNER_SHOP] }))
    await navigation
    await flush()

    expect(router.currentRoute.value.path).toBe('/ingresar')
    expect(logins).toBe(1)
    expect(useSessionStore().isAuthenticated).toBe(false)
    expect(useActiveShopStore().shops).toEqual([])
  })
})

describe('router guard: requiresOwner', () => {
  function makeOwnerRouter() {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: page },
        { path: '/negocios', component: page, meta: { requiresAuth: true } },
        { path: '/ingresar', name: 'login', component: page, meta: guestMeta },
        {
          path: '/barberias/:barberia/agenda',
          name: 'staff-agenda',
          component: page,
          meta: { requiresAuth: true, requiresStaffShop: true },
        },
        {
          path: '/barberias/:barberia/servicios',
          component: page,
          meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
        },
      ],
    })
    installGuards(router)
    return router
  }

  it('opens the route for the owner of the shop', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, STAFF_SHOP]))
    const router = makeOwnerRouter()

    await router.push(`/barberias/${SHOP_A}/servicios`)

    expect(router.currentRoute.value.path).toBe(`/barberias/${SHOP_A}/servicios`)
  })

  it('sends a collaborator of that shop to its agenda, even if they are owner of another shop', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP, STAFF_SHOP]))
    const router = makeOwnerRouter()

    await router.push(`/barberias/${SHOP_B}/servicios`)

    expect(router.currentRoute.value.path).toBe(`/barberias/${SHOP_B}/agenda`)
  })

  it('a shop that is not theirs still goes to /negocios', async () => {
    useSessionStore().token = 'tok'
    mockFetch(staffHandler([OWNER_SHOP]))
    const router = makeOwnerRouter()

    await router.push('/barberias/0190b1f0-0000-7000-8000-0000000000ff/servicios')

    expect(router.currentRoute.value.path).toBe('/negocios')
  })
})

describe('safeRedirect', () => {
  it.each(['/agenda', '/privado/7?tab=a', '/'])('accepts the internal path %s', (value) => {
    expect(safeRedirect(value)).toBe(value)
  })

  it.each([
    '//evil.com',
    'https://evil.com',
    'http://evil.com/x',
    '/\\evil.com',
    'javascript:alert(1)',
    'evil.com',
    '',
    '/\nhttps://evil.com',
    null,
    undefined,
    42,
  ])('rejects %s and falls back to «/»', (value) => {
    expect(safeRedirect(value)).toBe('/')
  })

  it('reads the first value of a repeated query parameter', () => {
    expect(safeRedirect(['/agenda', '//evil.com'])).toBe('/agenda')
    expect(safeRedirect(['//evil.com', '/agenda'])).toBe('/')
  })
})
