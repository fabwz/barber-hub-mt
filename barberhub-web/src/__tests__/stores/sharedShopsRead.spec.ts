import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { useActiveShopStore } from '@/stores/activeShop'
import { useOffersStore } from '@/stores/offers'
import { useSessionStore } from '@/stores/session'
import { jsonResponse, mockFetch, pathOf, problem } from '../helpers/http'
import { membership, signInAs } from '../helpers/offers'

const SHOPS = 'GET /api/v1/mis-barberias'

/** Every read of the list waits for the test to answer it. */
function deferredShops() {
  const calls: Array<(response: Response) => void> = []
  const fetchMock = mockFetch((request) => {
    if (pathOf(request) !== SHOPS) return jsonResponse(404, { status: 404 })
    return new Promise<Response>((resolve) => calls.push(resolve))
  })
  const requests = () =>
    fetchMock.mock.calls.filter(([request]) => pathOf(request) === SHOPS).length
  return { calls, requests }
}

const flush = () => new Promise((done) => setTimeout(done, 0))
const list = (...items: Array<ReturnType<typeof membership>>) => jsonResponse(200, { data: items })

beforeEach(() => {
  signInAs()
  setActivePinia(createPinia())
})
afterEach(() => {
  vi.unstubAllGlobals()
  sessionStorage.clear()
})

describe('/mis-barberias shared by the active shop and the offers', () => {
  it.each(['activeShop first', 'offers first'])(
    'is asked once when both read at the same time (%s)',
    async (order) => {
      const { calls, requests } = deferredShops()
      const active = useActiveShopStore()
      const offers = useOffersStore()

      const reads =
        order === 'activeShop first'
          ? [active.loadStaffShops(), offers.loadShops()]
          : [offers.loadShops(), active.loadStaffShops()]
      await flush()

      expect(requests()).toBe(1)
      calls[0]!(list(membership()))
      await Promise.all(reads)
      expect(active.memberships).toHaveLength(1)
      expect(offers.shops.map((shop) => shop.name)).toEqual(['Pura Navaja'])
    },
  )

  it('reads again on every resync, even with the shops already loaded', async () => {
    const { calls, requests } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()
    const first = active.loadStaffShops()
    await flush()
    calls[0]!(list(membership()))
    await first

    const resync = offers.resync()
    await flush()
    expect(requests()).toBe(2)
    calls[1]!(list(membership()))
    await resync

    const again = offers.resync()
    await flush()
    expect(requests()).toBe(3)
    calls[2]!(list(membership()))
    await again
  })

  it('does not pass a ready active shop through loading when the offers read', async () => {
    const { calls } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()
    const first = active.loadStaffShops()
    await flush()
    calls[0]!(list(membership()))
    await first

    const read = offers.loadShops()
    await flush()

    expect(active.status).toBe('ready')
    expect(active.memberships).toHaveLength(1)
    calls[1]!(list(membership(), membership({ id: 'x', nombre: 'Otra', enlace: 'otra' })))
    await read
    expect(active.status).toBe('ready')
    expect(offers.shops).toHaveLength(2)
  })

  it('keeps the data of a ready active shop when the read of the offers fails', async () => {
    const { calls } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()
    const first = active.loadStaffShops()
    await flush()
    calls[0]!(list(membership()))
    await first
    const read = offers.loadShops()
    await flush()
    calls[1]!(problem(500, { title: 'Error' }))
    await read

    expect(active.status).toBe('ready')
    expect(active.memberships).toHaveLength(1)
    expect(offers.shops).toHaveLength(1)
  })

  it('a failure with nothing loaded is quiet for the offers and an error for the active shop', async () => {
    const { calls } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()

    const read = offers.loadShops()
    await flush()
    calls[0]!(problem(500, { title: 'Error' }))
    await read

    expect(offers.shops).toEqual([])
    expect(active.status).toBe('error')
  })

  it('leaves nothing shared after the session closes', async () => {
    const { calls } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()
    const first = offers.loadShops()
    await flush()
    calls[0]!(list(membership()))
    await first
    expect(offers.shops).toHaveLength(1)

    useSessionStore().clear()
    offers.reset()

    expect(active.memberships).toEqual([])
    expect(active.status).toBe('idle')
    expect(offers.shops).toEqual([])
  })

  it('drops the answer that arrives after the session closed', async () => {
    const { calls } = deferredShops()
    const active = useActiveShopStore()
    const offers = useOffersStore()
    const read = offers.loadShops()
    await flush()

    useSessionStore().clear()
    offers.reset()
    calls[0]!(list(membership()))
    await read

    expect(active.memberships).toEqual([])
    expect(offers.shops).toEqual([])
  })
})
