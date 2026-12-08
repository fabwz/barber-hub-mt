<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { Plus } from 'lucide-vue-next'

import BaseButton from '@/components/BaseButton.vue'
import EmptyState from '@/components/EmptyState.vue'
import ErrorState from '@/components/ErrorState.vue'
import PlatformDenied from '@/components/PlatformDenied.vue'
import PlatformShopList from '@/components/PlatformShopList.vue'
import SearchField from '@/components/SearchField.vue'
import SegmentedControl from '@/components/SegmentedControl.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import { SHOP_STATUS_OPTIONS } from '@/composables/platformShops'
import { usePlatformShops } from '@/composables/usePlatformShops'

// «Barberías» of the platform operator (RF-56, lámina 47): all the barbershops with their status, owner and months of
// rent pending, filtered by status and searched by name. There is no pagination. A filter with no results is an
// empty state, not an error.
const list = usePlatformShops()
const { filter, query, shops, status, searched, appliedFilter, loadedOnce } = list

const isLoading = computed(() => status.value === 'loading')
const isReady = computed(() => status.value === 'ready')
const hasCriteria = computed(() => appliedFilter.value !== 'todas' || searched.value !== '')
const noneRegistered = computed(
  () => isReady.value && shops.value.length === 0 && !hasCriteria.value,
)
const noMatches = computed(() => isReady.value && shops.value.length === 0 && hasCriteria.value)
// Nothing to filter in an empty platform; the field is disabled only while the very first answer is awaited.
const showControls = computed(() => !noneRegistered.value && status.value !== 'forbidden')
const fieldDisabled = computed(() => isLoading.value && !loadedOnce.value)

const STATE_NAMES = { activa: 'activas', bloqueada: 'bloqueadas' } as const

/** What the empty state says, from the criteria the list was asked with. */
const noMatchesText = computed(() => {
  const state = appliedFilter.value === 'todas' ? '' : STATE_NAMES[appliedFilter.value]
  const term = searched.value
  if (state !== '' && term !== '') {
    return `No hay barberías ${state} que coincidan con «${term}». Pruebe con otro nombre o quite el filtro de estado.`
  }
  if (term !== '') return `No hay barberías que coincidan con «${term}». Pruebe con otro nombre.`
  return `No hay barberías ${state}. Quite el filtro de estado para ver todas.`
})

const announcement = computed(() => {
  if (!isReady.value) return ''
  if (shops.value.length === 0) return hasCriteria.value ? 'Ninguna barbería coincide.' : ''
  return shops.value.length === 1 ? '1 barbería.' : `${shops.value.length} barberías.`
})
</script>

<template>
  <div :aria-busy="isLoading ? 'true' : undefined">
    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
      <div>
        <h1 class="text-2xl">Barberías</h1>
        <p class="mt-1 text-fg-muted">
          Estado, dueño y meses de alquiler pendientes de cada barbería.
        </p>
      </div>
      <RouterLink
        :to="{ name: 'platform-shop-new' }"
        class="inline-flex min-h-11 flex-none items-center justify-center gap-2 self-start rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
      >
        <Plus :size="16" :stroke-width="1.5" aria-hidden="true" />
        Registrar barbería
      </RouterLink>
    </div>

    <PlatformDenied v-if="status === 'forbidden'" class="mt-6 max-w-160" />

    <template v-else>
      <div
        v-if="showControls"
        class="mt-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between md:gap-6"
      >
        <SearchField
          v-model="query"
          label="Buscar barbería por nombre"
          :disabled="fieldDisabled"
          class="md:min-w-0 md:flex-1"
          @clear="list.clearSearch()"
        />
        <SegmentedControl
          v-model="filter"
          label="Estado de la barbería"
          :options="SHOP_STATUS_OPTIONS"
          class="w-full md:w-96 md:flex-none"
        />
      </div>

      <!-- The region exists before its text, so the screen reader announces the count when it appears. -->
      <p role="status" class="sr-only">{{ announcement }}</p>

      <div v-if="isLoading" class="mt-6" data-testid="shops-skeleton">
        <SkeletonBlock shape="row" :count="6" label="Cargando las barberías" />
      </div>

      <ErrorState
        v-else-if="status === 'error'"
        class="mt-6 max-w-160"
        message="No pudimos cargar las barberías"
        description="Revise su conexión e inténtelo de nuevo."
        @retry="list.retry()"
      />

      <div v-else-if="noneRegistered" class="mt-6 border-y border-line">
        <EmptyState
          title="Aún no hay barberías registradas"
          description="Cuando registre la primera, aparecerá aquí con su dueño y su alquiler."
        >
          <template #action>
            <RouterLink
              :to="{ name: 'platform-shop-new' }"
              class="inline-flex min-h-11 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
            >
              Registrar barbería
            </RouterLink>
          </template>
        </EmptyState>
      </div>

      <div v-else-if="noMatches" class="mt-6 border-y border-line" data-testid="shops-no-matches">
        <EmptyState title="Ninguna barbería coincide" :description="noMatchesText">
          <template #action>
            <BaseButton variant="secondary" @click="list.clearFilters()">Quitar filtros</BaseButton>
          </template>
        </EmptyState>
      </div>

      <PlatformShopList v-else-if="isReady" class="mt-6" :shops="shops" />
    </template>
  </div>
</template>
