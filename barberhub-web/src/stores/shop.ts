import { defineStore } from 'pinia'
import { ref } from 'vue'

import { api, isApiError, isBarbershopBlockedError, type ApiError, type components } from '@/api'
import { useActiveShopStore } from '@/stores/activeShop'

export type PublicShop = components['schemas']['BarberiaPublica']
export type PublicService = components['schemas']['ServicioPublico']

/**
 * `blocked`: the platform blocked the shop for unpaid rent (RF-59) and the person has nothing there to look after,
 * so its screens lead to the lock screen. A customer who does have something there reads it as `ready` with
 * `blocked` in `true` (see `load`).
 */
export type ShopStatus = 'idle' | 'loading' | 'ready' | 'not-found' | 'error' | 'blocked'

/** The shop reached through its public link, with its catalog of active services. */
export interface LoadedShop {
  /** Identifier used in `/barberias/{barberia}/...` routes. */
  id: string
  /** Public link (the `:enlace` of the route). */
  link: string
  profile: PublicShop
  services: PublicService[]
}

export const useShopStore = defineStore('shop', () => {
  const shop = ref<LoadedShop | null>(null)
  const status = ref<ShopStatus>('idle')
  /** The shop is blocked and what is in `shop` comes from the list of the person, not from the public link (PL-09). */
  const blocked = ref(false)

  // The link being fetched and its promise, so two calls for the same link share one request.
  let pendingLink: string | null = null
  let pending: Promise<void> | null = null

  /**
   * A blocked shop answers its public link with 409 and gives no identifier (PL-08). A customer with reservations,
   * vouchers or lines there still has screens (PL-09) and knows the shop from their list of shops, so this is where
   * the identifier comes from. The name and the city are the ones the 409 brings; the catalog is closed.
   */
  async function enterBlocked(link: string, error: ApiError): Promise<void> {
    const shops = useActiveShopStore()
    await shops.loadStaffShops(true)
    if (pendingLink !== link) return
    const mine = shops.membershipOfLink(link)
    if (mine === null || mine.role !== 'cliente') {
      status.value = 'blocked'
      return
    }
    shop.value = {
      id: mine.id,
      link,
      profile: {
        id: mine.id,
        nombre: error.shop?.name ?? mine.name,
        ciudad: error.shop?.city ?? '',
        telefono: '',
        lista_espera_activa: false,
      },
      services: [],
    }
    blocked.value = true
    status.value = 'ready'
  }

  async function fetchShop(link: string): Promise<void> {
    try {
      const { data: found } = await api.GET('/enlaces/{enlace}', {
        params: { path: { enlace: link } },
      })
      const profile = found!.data
      const { data: catalog } = await api.GET('/barberias/{barberia}/servicios', {
        params: { path: { barberia: profile.id } },
      })
      // The view moved to another link while this one was loading: drop this result.
      if (pendingLink !== link) return
      shop.value = { id: profile.id, link, profile, services: catalog!.data }
      status.value = 'ready'
    } catch (error) {
      if (pendingLink !== link) return
      if (isBarbershopBlockedError(error)) {
        await enterBlocked(link, error)
        return
      }
      status.value = isApiError(error) && error.status === 404 ? 'not-found' : 'error'
    }
  }

  /** Loads the shop for a link. Does not ask again for what it already has for that link. */
  function load(link: string): Promise<void> {
    if (status.value === 'ready' && shop.value?.link === link) return Promise.resolve()
    if (status.value === 'loading' && pendingLink === link && pending) return pending
    shop.value = null
    blocked.value = false
    status.value = 'loading'
    pendingLink = link
    const request = fetchShop(link).finally(() => {
      if (pending === request) {
        pending = null
        pendingLink = null
      }
    })
    pending = request
    return request
  }

  /**
   * The API said, in some other request, that the shop is blocked: the screen goes on in blocked mode (PL-08), with
   * what the store already knows of the shop. The next `load` reads it again.
   */
  function markBlocked(): void {
    if (shop.value !== null) blocked.value = true
  }

  return { shop, status, blocked, load, markBlocked }
})
