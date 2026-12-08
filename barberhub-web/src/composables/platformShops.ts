import type { components } from '@/api'

/** A barbershop in the operator's list (RF-56): the contract's `BarberiaDePlataforma`. */
export type PlatformShop = components['schemas']['BarberiaDePlataforma']
/** The detail of one barbershop for the operator, with the installments of its rent. */
export type PlatformShopDetail = components['schemas']['BarberiaDePlataformaConCuotas']

/** The filter of the list: `todas` sends no `estado`; the other two are the values of the contract. */
export type ShopStatusFilter = 'todas' | 'activa' | 'bloqueada'

export const SHOP_STATUS_OPTIONS: Array<{ value: ShopStatusFilter; label: string }> = [
  { value: 'todas', label: 'Todas' },
  { value: 'activa', label: 'Activas' },
  { value: 'bloqueada', label: 'Bloqueadas' },
]

/** One installment of the rent: `vence` is a day «AAAA-MM-DD» and `monto` is in colones. */
export interface RentInstallment {
  dueOn: string
  amount: number
  status: 'pendiente' | 'pagada'
}

const DAY = /^\d{4}-\d{2}-\d{2}$/

function isInstallment(value: unknown): value is { vence: string; monto: number; estado: string } {
  if (typeof value !== 'object' || value === null) return false
  const { vence, monto, estado } = value as Record<string, unknown>
  return (
    typeof vence === 'string' &&
    DAY.test(vence) &&
    typeof monto === 'number' &&
    Number.isFinite(monto) &&
    (estado === 'pendiente' || estado === 'pagada')
  )
}

/**
 * The contract declares `cuotas` as a list of anything (`unknown[]`): its items are only described in prose
 * (`vence`, `monto`, `estado`). Each one is checked here before it is shown, and what does not fit is dropped,
 * so the screen never prints a value of an unexpected shape. The API sends them with the most recent due date first.
 */
export function readInstallments(items: unknown[]): RentInstallment[] {
  const installments: RentInstallment[] = []
  for (const item of items) {
    if (!isInstallment(item)) continue
    installments.push({
      dueOn: item.vence,
      amount: item.monto,
      status: item.estado === 'pagada' ? 'pagada' : 'pendiente',
    })
  }
  return installments
}

/** The key of the shared status label (`StatusLabel`) for the `estado` of a barbershop. */
export function shopStatusKey(estado: string): 'shop_active' | 'shop_blocked' {
  return estado === 'bloqueada' ? 'shop_blocked' : 'shop_active'
}

/** The key of the shared status label for the state of an installment of the rent. */
export function rentStatusKey(status: RentInstallment['status']): 'rent_paid' | 'rent_pending' {
  return status === 'pagada' ? 'rent_paid' : 'rent_pending'
}
