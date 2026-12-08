import { ref } from 'vue'

import { api, isApiError, type components } from '@/api'

export type OwnerRent = components['schemas']['AlquilerDeLaBarberia']
export type RentInstallment = components['schemas']['CuotaDeAlquiler']

/** How the read of the rent stands: with its data, or why it could not be. */
export type RentResult = 'ready' | 'forbidden' | 'not-found' | 'error'

/**
 * The rent of the shop as its owner sees it (RF-59): the installments, the pending months, what paying them costs
 * now and how the platform collects. The amounts are the API's: the client adds nothing up.
 */
export function useOwnerRent() {
  const rent = ref<OwnerRent | null>(null)
  // Only the last call may write: an older one that ends later is dropped.
  let call = 0

  async function load(shopId: string): Promise<RentResult> {
    const current = ++call
    try {
      const { data } = await api.GET('/barberias/{barberia}/administracion/alquiler', {
        params: { path: { barberia: shopId } },
      })
      if (current !== call) return 'ready'
      rent.value = data!.data
      return 'ready'
    } catch (caught) {
      if (current !== call) return 'ready'
      if (isApiError(caught) && caught.status === 403) return 'forbidden'
      if (isApiError(caught) && caught.status === 404) return 'not-found'
      return 'error'
    }
  }

  return { rent, load }
}
