import { ref } from 'vue'

import { api, isApiError, type ApiError, type components } from '@/api'
import { networkError } from '@/api/errors'
import {
  buildPaymentBody,
  PaymentSetupError,
  redirectTo,
  setupApiError,
  writeStoredPayment,
  writeStoredVoucherPayment,
  type SubmitInput,
} from '@/composables/usePayment'

export type RentPayment = components['schemas']['PagoDeAlquiler']

/** The pending payment of the rent lives in sessionStorage under this key. Never card data. */
export const RENT_PAYMENT_STORAGE_KEY = 'barberhub.rent-payment'

/** The only things kept to resume the payment of the rent after the page of the gateway or a reload. */
export interface StoredRentPayment {
  barberia: string
  pago: string
}

function text(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null
}

export function readStoredRentPayment(): StoredRentPayment | null {
  try {
    const raw = globalThis.sessionStorage.getItem(RENT_PAYMENT_STORAGE_KEY)
    if (raw === null) return null
    const data: unknown = JSON.parse(raw)
    if (typeof data !== 'object' || data === null) return null
    const record = data as Record<string, unknown>
    const barberia = text(record.barberia)
    const pago = text(record.pago)
    return barberia && pago ? { barberia, pago } : null
  } catch {
    return null
  }
}

export function writeStoredRentPayment(value: StoredRentPayment | null): void {
  try {
    if (value === null) globalThis.sessionStorage.removeItem(RENT_PAYMENT_STORAGE_KEY)
    else globalThis.sessionStorage.setItem(RENT_PAYMENT_STORAGE_KEY, JSON.stringify(value))
  } catch {
    // No storage (blocked, private window): the payment is resumed only from memory.
  }
}

/** The states of the payment of the rent. The contract declares the field as plain text: only the known ones reach the screen. */
const STATES = ['pendiente', 'aprobado', 'rechazado', 'fallido', 'vencido'] as const
export type RentPaymentState = (typeof STATES)[number]

export function rentPaymentStateOf(payment: RentPayment | null): RentPaymentState | null {
  return STATES.find((known) => known === payment?.estado) ?? null
}

export type RentSubmitInput = Pick<
  SubmitInput,
  'method' | 'gateway' | 'card' | 'sinpe' | 'billingEmail' | 'onCardUsed'
> & {
  /** Identifier of the barbershop for the `/barberias/{barberia}/...` routes. */
  shopId: string
}

/**
 * Pays the pending months of the rent (RF-59): creates the payment, keeps what is needed to resume it and reads its
 * status. The amount is never sent: the server adds up the overdue installments. Only the verified notice of the
 * gateway pays them and unblocks the shop, so nothing here ever takes a payment for paid: `refresh` reads what the API says.
 */
export function useRentPayment() {
  const payment = ref<RentPayment | null>(null)
  /** Id of the payment in progress, from the creation or restored from the storage. */
  const paymentId = ref<string | null>(null)
  const submitting = ref(false)
  const redirecting = ref(false)
  const error = ref<ApiError | null>(null)

  /**
   * Creates the payment, or takes up the one the API already has open (it answers 200 with it and charges nothing). A
   * double press does not create two: while a request is in flight the call is ignored.
   */
  async function submit(input: RentSubmitInput): Promise<RentPayment | null> {
    if (submitting.value || redirecting.value) return null
    submitting.value = true
    error.value = null
    try {
      const body = await buildPaymentBody(input)
      const { data } = await api.POST('/barberias/{barberia}/administracion/alquiler/pagos', {
        params: { path: { barberia: input.shopId } },
        body,
      })
      const created = data!.data
      payment.value = created
      paymentId.value = created.id
      // Only one payment is resumed after a redirect: the latest one.
      writeStoredPayment(null)
      writeStoredVoucherPayment(null)
      writeStoredRentPayment({ barberia: input.shopId, pago: created.id })
      const next = created.accion_siguiente
      if (created.estado === 'pendiente' && next?.tipo === 'redireccion') {
        redirecting.value = true
        if (!redirectTo(next.url)) redirecting.value = false
      }
      return created
    } catch (caught) {
      if (caught instanceof PaymentSetupError) error.value = setupApiError(caught)
      else error.value = isApiError(caught) ? caught : networkError(caught)
      return null
    } finally {
      submitting.value = false
    }
  }

  /** Takes up the payment saved for this shop, if there is one. */
  function restore(shopId: string): StoredRentPayment | null {
    const stored = readStoredRentPayment()
    if (stored === null || stored.barberia !== shopId) return null
    paymentId.value = stored.pago
    return stored
  }

  /** Reads the payment from the API (what is stored, no question to the gateway). Throws an ApiError. */
  async function refresh(shopId: string): Promise<RentPayment | null> {
    if (paymentId.value === null) return null
    const { data } = await api.GET(
      '/barberias/{barberia}/administracion/alquiler/pagos/{pago_alquiler}',
      {
        params: { path: { barberia: shopId, pago_alquiler: paymentId.value } },
      },
    )
    payment.value = data!.data
    // A payment that ended is not resumed: the owner pays again.
    if (rentPaymentStateOf(payment.value) !== 'pendiente') writeStoredRentPayment(null)
    return payment.value
  }

  /** Forgets the payment (after a refusal, an expiry or a new try) so another can be made. */
  function reset(): void {
    payment.value = null
    paymentId.value = null
    redirecting.value = false
    error.value = null
    writeStoredRentPayment(null)
  }

  return { payment, paymentId, submitting, redirecting, error, submit, restore, refresh, reset }
}
