import { ref, watch, type MaybeRefOrGetter, toValue } from 'vue'

import { api, isApiError } from '@/api'
import {
  readInstallments,
  type PlatformShopDetail,
  type RentInstallment,
} from '@/composables/platformShops'

export type PlatformShopStatus = 'loading' | 'ready' | 'error' | 'not-found' | 'forbidden'

/**
 * One barbershop for the operator (RF-56): its data, its owner, the months pending and the installments of its
 * rent. `id` is the identifier of the barbershop (`{inquilino}`); when it changes, the next one is read.
 */
export function usePlatformShop(id: MaybeRefOrGetter<string>) {
  const shop = ref<PlatformShopDetail | null>(null)
  const installments = ref<RentInstallment[]>([])
  const status = ref<PlatformShopStatus>('loading')

  let latest = 0

  async function load(): Promise<void> {
    const request = ++latest
    status.value = 'loading'
    try {
      const { data } = await api.GET('/plataforma/barberias/{inquilino}', {
        params: { path: { inquilino: toValue(id) } },
      })
      if (request !== latest) return
      shop.value = data!.data
      installments.value = readInstallments(data!.data.cuotas)
      status.value = 'ready'
    } catch (error) {
      if (request !== latest) return
      shop.value = null
      installments.value = []
      if (isApiError(error) && error.status === 404) status.value = 'not-found'
      else if (isApiError(error) && error.status === 403) status.value = 'forbidden'
      else status.value = 'error'
    }
  }

  watch(
    () => toValue(id),
    () => void load(),
  )

  void load()

  return { shop, installments, status, retry: load }
}
