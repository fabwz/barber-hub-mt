import type { RouteLocationNormalized, RouteLocationRaw, Router } from 'vue-router'

import { useAccountStore } from '@/stores/account'
import { useActiveShopStore } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'
import { blockedHomeOf } from './blocked'

declare module 'vue-router' {
  interface RouteMeta {
    /** Needs a session; without one the router sends the person to /ingresar. */
    requiresAuth?: boolean
    /** Reachable without a session. */
    public?: boolean
    /** Only for people without a session (login, register). */
    guestOnly?: boolean
    /**
     * Needs an active owner/collaborator shop; without one the router sends the person to /negocios.
     * With a `:barberia` parameter the shop of the route must be one of theirs, and it becomes the active one.
     */
    requiresStaffShop?: boolean
    /**
     * Only the owner of the shop of the route (it implies `requiresStaffShop`). A collaborator goes to the agenda of
     * that shop. The API still answers 403 to anything the owner alone may do: this only spares the trip.
     */
    requiresOwner?: boolean
    /**
     * A screen of the platform operator (RF-55). Anyone with a session may open the address: a person who is not an
     * operator finds the frame answering «acceso denegado» (the API answers 403 `prohibido`), never the operator's links.
     */
    platform?: boolean
    /**
     * A screen a blocked shop leaves open to its staff (RF-59, PL-08): the owner's «Alquiler» and the collaborator's notice.
     * Any other screen of a blocked shop leads to one of them.
     */
    blockedOk?: boolean
    /**
     * A screen of the customer that a blocked shop leaves open (PL-08, PL-09): their own reservations, lines and vouchers.
     * It goes on, in blocked mode, instead of leading to the screen that says the shop is not available.
     */
    blockedMode?: 'customer-own'
  }
}

/**
 * What a platform operator may open besides their own screens (`meta.platform`): «Mi cuenta», the mandatory change
 * of a temporary password and the pages that need no session. Any other route is a screen of a barbershop (the API
 * answers 404 to the operator there), so the router takes them to their frame.
 */
const OPERATOR_OPEN = new Set([
  'password-change',
  'terms',
  'privacy',
  'preferences',
  'login',
  'register',
  'forgot-password',
  'reset-password',
  'accept-invitation',
])

/** The first screen of the operator: the list of barbershops. */
export const OPERATOR_HOME = { name: 'platform-shops' } as const
export const OPERATOR_HOME_PATH = '/plataforma/barberias'

function operatorMayOpen(to: RouteLocationNormalized): boolean {
  if (to.meta.platform === true) return true
  const name = typeof to.name === 'string' ? to.name : ''
  return OPERATOR_OPEN.has(name) || name.startsWith('account-')
}

/**
 * Accepts only an internal path that starts with a single «/». Rejects «//host»,
 * «/\host», schemes and domains, so the redirect can never leave the site.
 */
export function safeRedirect(value: unknown): string {
  const candidate = Array.isArray(value) ? value[0] : value
  if (typeof candidate !== 'string') return '/'
  if (!/^\/(?![/\\])/.test(candidate) || /[\u0000-\u001f]/.test(candidate)) return '/'
  return candidate
}

/** Where the router is going while a guard is still running; a 401 in that window returns there. */
let navigatingTo: { fullPath: string; isPublic: boolean } | null = null

export function pendingNavigation(): { fullPath: string; isPublic: boolean } | null {
  return navigatingTo
}

export function installGuards(router: Router): void {
  router.beforeEach(async (to) => {
    navigatingTo = { fullPath: to.fullPath, isPublic: to.meta.public === true }
    try {
      return await check(to)
    } finally {
      navigatingTo = null
    }
  })
}

async function check(to: RouteLocationNormalized): Promise<RouteLocationRaw | true> {
  const session = useSessionStore()
  if (to.meta.requiresAuth && !session.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.meta.guestOnly && session.isAuthenticated) return { path: '/' }
  const needsStaffShop = to.meta.requiresStaffShop === true || to.meta.requiresOwner === true
  // The list of shops does not depend on the account (neither its data nor its role), so both reads go out together.
  // `loadStaffShops` never throws, and a 401 on the account clears the store, which drops this answer.
  let shopsRead: Promise<void> | null = null
  if (session.isAuthenticated) {
    // A temporary password (UP-04) leaves one screen: the mandatory change. The account is read once
    // per session, on the first navigation (a public page that finds the session expired just closes it).
    const account = useAccountStore()
    if (needsStaffShop) {
      const shops = useActiveShopStore()
      if (shops.status !== 'ready') shopsRead = shops.loadStaffShops()
    }
    await account.ensureLoaded()
    // The read may have ended in a 401, which closes the session.
    if (to.meta.requiresAuth && !session.isAuthenticated) {
      return { name: 'login', query: { redirect: to.fullPath } }
    }
    if (account.temporaryPassword === true && to.name !== 'password-change') {
      return {
        name: 'password-change',
        query: to.fullPath === '/' ? {} : { redirect: to.fullPath },
      }
    }
    if (account.temporaryPassword === false && to.name === 'password-change') return { path: '/' }
    // The operator has no shop and no role in any: whatever is not theirs leads to their own frame.
    if (account.platformOperator === true && !operatorMayOpen(to)) return OPERATOR_HOME
  }
  if (needsStaffShop) {
    const shops = useActiveShopStore()
    // After a reload only the stored id is known: the list confirms it.
    if (shopsRead !== null) await shopsRead
    else if (shops.status !== 'ready') await shops.loadStaffShops()
    // A route of one shop (`/barberias/:barberia/...`) opens only for a shop where the person is
    // owner or collaborator; any other id is the same as having none, and the selector decides.
    const requested = to.params.barberia
    if (typeof requested === 'string') {
      if (!shops.shops.some((shop) => shop.id === requested)) return { path: '/negocios' }
      shops.select(requested)
    }
    if (shops.active === null) return { path: '/negocios' }
    // A blocked shop (RF-59, PL-08): the owner reaches only «Alquiler», the collaborator only the notice, and every
    // other screen of the shop leads to theirs. The notice is not for the owner, and it is not for a shop that works.
    const active = shops.active
    if (
      active.blocked &&
      (to.meta.blockedOk !== true || (to.name === 'staff-blocked' && active.role === 'dueno'))
    ) {
      return blockedHomeOf(active)
    }
    if (!active.blocked && to.name === 'staff-blocked') {
      return { name: 'staff-agenda', params: { barberia: active.id } }
    }
    if (to.meta.requiresOwner && shops.active.role !== 'dueno') {
      return { name: 'staff-agenda', params: { barberia: shops.active.id } }
    }
  }
  return true
}
