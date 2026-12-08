import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { api, type components } from '@/api'

/** Only the id of the chosen shop is kept here (sessionStorage, like the session). Never the token. */
export const ACTIVE_SHOP_STORAGE_KEY = 'barberhub.shop'

type ShopEntry = components['schemas']['MiBarberia']

/** Roles of the contract that belong to the staff; `cliente` is left out (UP-01). */
export type StaffRole = Exclude<ShopEntry['rol'], 'cliente'>

export interface StaffShop {
  /** UUID used as `{barberia}` in the routes. */
  id: string
  name: string
  link: string
  role: StaffRole
  /** Id of the person's own collaborator profile in this shop (the live agenda channel), or `null` without one. */
  collaborator: string | null
  /** The platform blocked the shop for unpaid rent (RF-59): the owner only sees «Alquiler», the collaborator nothing. */
  blocked: boolean
}

/** A shop where the person has any role, the customer's included, with what the list tells of its block (RF-43, PL-09). */
export interface Membership {
  id: string
  name: string
  link: string
  role: ShopEntry['rol']
  blocked: boolean
  /** Only for the customer of a blocked shop: reservations, vouchers or lines there. `null` when it does not apply. */
  hasActivity: boolean | null
}

export type StaffShopsStatus = 'idle' | 'loading' | 'ready' | 'error'

function readStoredId(): string | null {
  try {
    const raw = globalThis.sessionStorage.getItem(ACTIVE_SHOP_STORAGE_KEY)
    if (raw === null) return null
    const data: unknown = JSON.parse(raw)
    const id = typeof data === 'object' && data !== null ? (data as { id?: unknown }).id : null
    return typeof id === 'string' && id !== '' ? id : null
  } catch {
    // No storage (blocked, private window): the choice lives only in memory.
    return null
  }
}

function writeStoredId(id: string | null): void {
  try {
    if (id === null) globalThis.sessionStorage.removeItem(ACTIVE_SHOP_STORAGE_KEY)
    else globalThis.sessionStorage.setItem(ACTIVE_SHOP_STORAGE_KEY, JSON.stringify({ id }))
  } catch {
    // Same as above: ignore.
  }
}

function isStaff(item: ShopEntry): item is ShopEntry & { rol: StaffRole } {
  return item.rol === 'dueno' || item.rol === 'colaborador'
}

export const useActiveShopStore = defineStore('activeShop', () => {
  const shops = ref<StaffShop[]>([])
  /** Every shop of the person, whatever the role: the lock screens need the customer's too. */
  const memberships = ref<Membership[]>([])
  const status = ref<StaffShopsStatus>('idle')
  // Restored from sessionStorage, but only trusted once the current list confirms it.
  const activeId = ref<string | null>(readStoredId())

  const active = computed<StaffShop | null>(
    () => shops.value.find((shop) => shop.id === activeId.value) ?? null,
  )

  // `clear()` bumps the generation so an answer that arrives after it (a 401, a logout) is dropped.
  let generation = 0
  let pending: Promise<void> | null = null

  async function fetchStaffShops(current: number, keep: boolean): Promise<void> {
    try {
      const { data } = await api.GET('/mis-barberias')
      if (current !== generation) return
      memberships.value = data!.data.map((item) => ({
        id: item.id,
        name: item.nombre,
        link: item.enlace,
        role: item.rol,
        blocked: item.bloqueada,
        hasActivity: item.tiene_actividad,
      }))
      shops.value = data!.data.filter(isStaff).map((item) => ({
        id: item.id,
        name: item.nombre,
        link: item.enlace,
        role: item.rol,
        collaborator: item.colaborador,
        blocked: item.bloqueada,
      }))
      // A stored choice that is no longer in the list is discarded.
      if (activeId.value !== null && active.value === null) {
        activeId.value = null
        writeStoredId(null)
      }
      status.value = 'ready'
    } catch {
      if (current !== generation) return
      if (!keep) status.value = 'error'
    }
  }

  /**
   * Loads the shops of the person (the staff ones go to `shops`, all of them to `memberships`). Never throws: the
   * outcome is `status`. `silent` reads again without leaving `ready`, to know whether a shop was blocked or
   * unblocked since the list was first read; if that read fails the previous list stays.
   */
  function loadStaffShops(silent = false): Promise<void> {
    if (pending !== null) return pending
    const keep = silent && status.value === 'ready'
    if (!keep) status.value = 'loading'
    const request = fetchStaffShops(generation, keep).finally(() => {
      if (pending === request) pending = null
    })
    pending = request
    return request
  }

  /** The shop of the person with this public link (any role), if the list has it. */
  function membershipOfLink(link: string): Membership | null {
    return memberships.value.find((item) => item.link === link) ?? null
  }

  /** The shop of the person with this identifier (any role), if the list has it. */
  function membershipOfId(id: string): Membership | null {
    return memberships.value.find((item) => item.id === id) ?? null
  }

  /** Makes a shop of the loaded list the active one. An id outside the list is ignored. */
  function select(id: string): void {
    if (!shops.value.some((shop) => shop.id === id)) return
    activeId.value = id
    writeStoredId(id)
  }

  /** Shows the new name of a shop after the owner renamed it (the link never changes, MT-07). */
  function rename(id: string, name: string): void {
    shops.value = shops.value.map((shop) => (shop.id === id ? { ...shop, name } : shop))
  }

  /** Forgets everything; called when the session closes or the API answers 401. */
  function clear(): void {
    generation += 1
    pending = null
    shops.value = []
    memberships.value = []
    activeId.value = null
    status.value = 'idle'
    writeStoredId(null)
  }

  return {
    shops,
    memberships,
    status,
    active,
    activeId,
    loadStaffShops,
    membershipOfLink,
    membershipOfId,
    select,
    rename,
    clear,
  }
})
