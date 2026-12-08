import { onScopeDispose, ref, watch } from 'vue'

import { api, isApiError } from '@/api'
import type { PlatformShop, ShopStatusFilter } from '@/composables/platformShops'
import { SEARCH_DELAY_MS } from '@/composables/useDirectory'

export type PlatformShopsStatus = 'loading' | 'ready' | 'error' | 'forbidden'

/**
 * The list of barbershops of the operator (RF-56). The filter by status and the search by name are the API's: a
 * change asks again, the search after a short wait, and an answer that arrives after a newer request started is
 * dropped. There is no pagination. A filter with no results is an empty list, never an error.
 */
export function usePlatformShops() {
  const filter = ref<ShopStatusFilter>('todas')
  const query = ref('')
  const shops = ref<PlatformShop[]>([])
  const status = ref<PlatformShopsStatus>('loading')
  /** The criteria the shown list was asked with (the term is trimmed). */
  const searched = ref('')
  const appliedFilter = ref<ShopStatusFilter>('todas')
  /** False until the first answer or failure: only then the search field is disabled. */
  const loadedOnce = ref(false)

  let latest = 0
  let timer: ReturnType<typeof setTimeout> | undefined

  async function load(): Promise<void> {
    const id = ++latest
    const term = query.value.trim()
    const wanted = filter.value
    searched.value = term
    appliedFilter.value = wanted
    status.value = 'loading'
    try {
      const { data } = await api.GET('/plataforma/barberias', {
        params: {
          query: {
            estado: wanted === 'todas' ? undefined : wanted,
            buscar: term === '' ? undefined : term,
          },
        },
      })
      if (id !== latest) return
      shops.value = data!.data
      status.value = 'ready'
    } catch (error) {
      if (id !== latest) return
      status.value = isApiError(error) && error.status === 403 ? 'forbidden' : 'error'
    } finally {
      if (id === latest) loadedOnce.value = true
    }
  }

  function cancelTimer(): void {
    if (timer !== undefined) clearTimeout(timer)
    timer = undefined
  }

  /** Asks again only when the criteria are not the ones the shown list was asked with. */
  function refresh(): void {
    if (query.value.trim() === searched.value && filter.value === appliedFilter.value) return
    void load()
  }

  // The search waits for a pause in the typing; the filter is a choice, so it asks at once.
  watch(query, () => {
    cancelTimer()
    timer = setTimeout(refresh, SEARCH_DELAY_MS)
  })

  watch(filter, () => {
    cancelTimer()
    refresh()
  })

  /** «Quitar filtros»: every barbershop again, without waiting. */
  function clearFilters(): void {
    cancelTimer()
    query.value = ''
    filter.value = 'todas'
    refresh()
  }

  /** The button of the field: an empty search shows the list again at once. */
  function clearSearch(): void {
    cancelTimer()
    query.value = ''
    refresh()
  }

  function retry(): Promise<void> {
    cancelTimer()
    return load()
  }

  onScopeDispose(cancelTimer)

  void load()

  return {
    filter,
    query,
    shops,
    status,
    searched,
    appliedFilter,
    loadedOnce,
    clearFilters,
    clearSearch,
    retry,
  }
}
