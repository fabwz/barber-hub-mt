import type { RouteLocationRaw, Router } from 'vue-router'

import { setBarbershopBlockedHandler } from '@/api'
import { useActiveShopStore, type StaffRole } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'
import { useShopStore } from '@/stores/shop'

/** A barbershop as the failed request named it: by its identifier (`/barberias/{id}/…`) or by its link (`/enlaces/{link}`). */
interface Target {
  id: string | null
  link: string | null
}

const UUID = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'

function targetOf(requestUrl: string): Target {
  let path = ''
  try {
    path = new URL(requestUrl, 'http://barberhub.local').pathname
  } catch {
    return { id: null, link: null }
  }
  const id = new RegExp(`/barberias/(${UUID})(?:/|$)`).exec(path)?.[1] ?? null
  const link = /\/enlaces\/([^/]+)/.exec(path)?.[1] ?? null
  return { id, link: link === null ? null : decodeURIComponent(link) }
}

/** Where the person goes in a blocked shop, by role (RF-59, PL-08): the owner to «Alquiler», the collaborator to the notice. */
export function blockedHomeOf(shop: { id: string; role: StaffRole }): RouteLocationRaw {
  return shop.role === 'dueno'
    ? { name: 'staff-rent', params: { barberia: shop.id } }
    : { name: 'staff-blocked', params: { barberia: shop.id } }
}

/** Goes to a screen unless the person is already on it: the 409 of the screen that explains the block must not loop. */
function goTo(router: Router, to: RouteLocationRaw): void {
  const target = router.resolve(to)
  const current = router.currentRoute.value
  if (
    target.name === current.name &&
    JSON.stringify(target.params) === JSON.stringify(current.params)
  ) {
    return
  }
  void router.replace(to)
}

/**
 * What the 409 `barberia-bloqueada` leads to (RF-59, PL-08). The role comes from the list of shops of the person, read
 * again because the block may have happened after the list was first read: the owner goes to «Alquiler», the
 * collaborator to the notice that tells them they can reach nothing, and the customer, or whoever has no role, to
 * the screen that says the shop is not available. A customer in one of the screens the block leaves open (their own
 * reservations, lines and vouchers) stays there, in blocked mode.
 */
async function handle(router: Router, requestUrl: string): Promise<void> {
  const route = router.currentRoute.value
  const requested = targetOf(requestUrl)
  const routeId = typeof route.params.barberia === 'string' ? route.params.barberia : null
  const routeLink = typeof route.params.enlace === 'string' ? route.params.enlace : null
  const id = requested.id ?? (requested.link === null ? routeId : null)
  const link = requested.link ?? (requested.id === null ? routeLink : null)
  // The request names no shop and no screen of one is open (the live channels, say): nothing to lead anywhere.
  if (id === null && link === null) return

  // Without a session the person has no role anywhere: the public link is all there is to go by.
  const shops = useActiveShopStore()
  if (useSessionStore().isAuthenticated) await shops.loadStaffShops(true)
  const mine =
    id !== null ? shops.membershipOfId(id) : link !== null ? shops.membershipOfLink(link) : null

  if (mine !== null && mine.role !== 'cliente') {
    goTo(router, blockedHomeOf({ id: mine.id, role: mine.role }))
    return
  }
  if (mine !== null && router.currentRoute.value.meta.blockedMode === 'customer-own') {
    useShopStore().markBlocked()
    return
  }
  const where = mine?.link ?? link
  if (where === null) return
  goTo(router, { name: 'shop-blocked', params: { enlace: where } })
}

/** Registers the handler of the 409 `barberia-bloqueada` for the HTTP client (RF-59). */
export function connectBlockedShops(router: Router): void {
  setBarbershopBlockedHandler((_error, requestUrl) => {
    void handle(router, requestUrl)
  })
}
