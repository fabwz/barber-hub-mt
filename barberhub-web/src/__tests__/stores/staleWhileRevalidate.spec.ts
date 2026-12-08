import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { useServiceAdminStore } from '@/stores/services'
import { SESSION_STORAGE_KEY, useSessionStore } from '@/stores/session'
import { useTeamStore } from '@/stores/team'
import { collaborator } from '../helpers/team'
import { service } from '../helpers/services'
import { jsonResponse, mockFetch, pathOf, problem } from '../helpers/http'
import { SHOP_A, SHOP_B } from '../helpers/staff'

interface Deferred {
  shop: string
  resolve: (response: Response) => void
}

/** Every call waits for the test to answer it, so the order of the answers is the test's to choose. */
function deferredApi(suffix: string): Deferred[] {
  const calls: Deferred[] = []
  mockFetch((request) => {
    const match = new RegExp(`^GET /api/v1/barberias/([^/]+)/administracion/${suffix}$`).exec(
      pathOf(request),
    )
    if (match === null) return jsonResponse(404, { status: 404 })
    return new Promise<Response>((resolve) => calls.push({ shop: match[1]!, resolve }))
  })
  return calls
}

beforeEach(() => {
  sessionStorage.setItem(
    SESSION_STORAGE_KEY,
    JSON.stringify({ token: 'tok', person: { email: 'marco@example.test' } }),
  )
  setActivePinia(createPinia())
})
afterEach(() => {
  vi.unstubAllGlobals()
  sessionStorage.clear()
})

const flush = () => new Promise((done) => setTimeout(done, 0))

interface Case {
  name: string
  suffix: string
  useStore: () => {
    items: Array<{ id: string; nombre: string }>
    status: string
    refreshFailed: boolean
    load: (shop: string) => Promise<void>
  }
  row: (id: string, nombre: string) => unknown
}

const CASES: Case[] = [
  {
    name: 'useTeamStore',
    suffix: 'colaboradores',
    useStore: useTeamStore,
    row: (id, nombre) => collaborator({ id, nombre }),
  },
  {
    name: 'useServiceAdminStore',
    suffix: 'servicios',
    useStore: useServiceAdminStore,
    row: (id, nombre) => service({ id, nombre }),
  },
]

describe.each(CASES)('$name: stale while revalidate', ({ suffix, useStore, row }) => {
  async function loaded(shop: string, calls: Deferred[]) {
    const store = useStore()
    const first = store.load(shop)
    await flush()
    calls.at(-1)!.resolve(jsonResponse(200, { data: [row('a', 'Uno')] }))
    await first
    return store
  }

  it('keeps the data of the same shop and the status while it refreshes', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    const second = store.load(SHOP_A)
    await flush()

    expect(store.status).toBe('ready')
    expect(store.items.map((item) => item.nombre)).toEqual(['Uno'])
    calls.at(-1)!.resolve(jsonResponse(200, { data: [row('a', 'Uno'), row('b', 'Dos')] }))
    await second
    expect(store.items.map((item) => item.nombre)).toEqual(['Uno', 'Dos'])
  })

  it('drops the data and shows the skeleton when the shop changes', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    const other = store.load(SHOP_B)
    await flush()

    expect(store.status).toBe('loading')
    expect(store.items).toEqual([])
    calls.at(-1)!.resolve(jsonResponse(200, { data: [row('z', 'De B')] }))
    await other
    expect(store.items.map((item) => item.nombre)).toEqual(['De B'])
  })

  it('drops the data when the session closes', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    useSessionStore().clear()

    expect(store.items).toEqual([])
    expect(store.status).toBe('idle')
    const again = store.load(SHOP_A)
    await flush()
    expect(store.status).toBe('loading')
    calls.at(-1)!.resolve(jsonResponse(200, { data: [] }))
    await again
  })

  it('keeps the data and the status when the refresh fails, and flags the failure', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    const second = store.load(SHOP_A)
    await flush()
    calls.at(-1)!.resolve(problem(500, { title: 'Error' }))
    await second

    expect(store.status).toBe('ready')
    expect(store.items.map((item) => item.nombre)).toEqual(['Uno'])
    expect(store.refreshFailed).toBe(true)

    const third = store.load(SHOP_A)
    await flush()
    expect(store.refreshFailed).toBe(false)
    calls.at(-1)!.resolve(jsonResponse(200, { data: [] }))
    await third
  })

  it('still shows the error when there was nothing to keep', async () => {
    const calls = deferredApi(suffix)
    const store = useStore()
    const first = store.load(SHOP_A)
    await flush()
    calls.at(-1)!.resolve(problem(500, { title: 'Error' }))
    await first

    expect(store.status).toBe('error')
    expect(store.refreshFailed).toBe(false)
  })

  it('ignores a late answer of another shop', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    const refreshA = store.load(SHOP_A)
    await flush()
    const late = calls.at(-1)!
    const loadB = store.load(SHOP_B)
    await flush()
    const current = calls.at(-1)!

    late.resolve(jsonResponse(200, { data: [row('a2', 'Tardío de A')] }))
    await refreshA
    expect(store.items).toEqual([])
    expect(store.status).toBe('loading')

    current.resolve(jsonResponse(200, { data: [row('z', 'De B')] }))
    await loadB
    expect(store.items.map((item) => item.nombre)).toEqual(['De B'])
  })

  it('ignores an answer that arrives after the session closed', async () => {
    const calls = deferredApi(suffix)
    const store = await loaded(SHOP_A, calls)

    const refresh = store.load(SHOP_A)
    await flush()
    useSessionStore().clear()
    calls.at(-1)!.resolve(jsonResponse(200, { data: [row('a2', 'Tardío')] }))
    await refresh

    expect(store.items).toEqual([])
    expect(store.status).toBe('idle')
  })
})
