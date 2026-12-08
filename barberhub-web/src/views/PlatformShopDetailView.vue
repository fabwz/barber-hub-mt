<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import BackLink from '@/components/BackLink.vue'
import EmptyState from '@/components/EmptyState.vue'
import ErrorState from '@/components/ErrorState.vue'
import PlatformDenied from '@/components/PlatformDenied.vue'
import StatusLabel from '@/components/StatusLabel.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import { colones, formatDayMonthYear } from '@/composables/format'
import { rentStatusKey, shopStatusKey } from '@/composables/platformShops'
import { usePlatformShop } from '@/composables/usePlatformShop'

// The detail of a barbershop for the operator (RF-56, lámina 48): the data of the barbershop and of its owner, the
// months of rent pending and the installments (due date, amount in colones, pending or paid). The phone of the
// barbershop and everything of its operation are not here (PL-03). The id of the route is the one of the barbershop.
const route = useRoute()
const detail = usePlatformShop(() => String(route.params.inquilino))
const { shop, installments, status } = detail

const isLoading = computed(() => status.value === 'loading')

const sectionClasses = 'border-t border-line pt-5'
const rowClasses = 'flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4'
</script>

<template>
  <div :aria-busy="isLoading ? 'true' : undefined">
    <BackLink :to="{ name: 'platform-shops' }" class="-ml-2.5">Volver a Barberías</BackLink>

    <div v-if="isLoading" class="mt-4 max-w-3xl" data-testid="shop-skeleton">
      <SkeletonBlock shape="text" label="Cargando la barbería" />
      <SkeletonBlock shape="block" :count="3" class="mt-6" label="Cargando la barbería" />
    </div>

    <PlatformDenied v-else-if="status === 'forbidden'" class="mt-6 max-w-160" />

    <div v-else-if="status === 'not-found'" class="mt-6 max-w-160 border-y border-line">
      <EmptyState
        title="No encontramos esta barbería"
        description="Revise el enlace o vuelva a la lista de barberías."
      >
        <template #action>
          <RouterLink
            :to="{ name: 'platform-shops' }"
            class="inline-flex min-h-11 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
          >
            Volver a Barberías
          </RouterLink>
        </template>
      </EmptyState>
    </div>

    <ErrorState
      v-else-if="status === 'error'"
      class="mt-6 max-w-160"
      message="No pudimos cargar la barbería"
      description="Revise su conexión e inténtelo de nuevo."
      @retry="detail.retry()"
    />

    <template v-else-if="shop">
      <div class="mt-2 flex flex-col items-start gap-1">
        <h1 class="text-2xl break-words">{{ shop.nombre }}</h1>
        <StatusLabel :status="shopStatusKey(shop.estado)" />
      </div>

      <div
        class="mt-6 flex flex-col gap-8 md:grid md:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)] md:gap-12"
      >
        <div class="flex flex-col gap-8">
          <section :class="sectionClasses" aria-labelledby="shop-data">
            <h2 id="shop-data" class="text-lg font-medium">Barbería</h2>
            <dl class="mt-2 divide-y divide-line text-sm">
              <div :class="rowClasses">
                <dt class="text-fg-muted">Nombre</dt>
                <dd class="break-words sm:text-right">{{ shop.nombre }}</dd>
              </div>
              <div :class="rowClasses">
                <dt class="text-fg-muted">Ciudad</dt>
                <dd class="break-words sm:text-right">{{ shop.ciudad }}</dd>
              </div>
              <div :class="rowClasses">
                <dt class="text-fg-muted">Enlace público</dt>
                <dd class="break-all sm:text-right">/b/{{ shop.enlace }}</dd>
              </div>
              <div :class="rowClasses">
                <dt class="text-fg-muted">Estado</dt>
                <dd class="sm:text-right"><StatusLabel :status="shopStatusKey(shop.estado)" /></dd>
              </div>
            </dl>
          </section>

          <section :class="sectionClasses" aria-labelledby="owner-data">
            <h2 id="owner-data" class="text-lg font-medium">Dueño</h2>
            <dl v-if="shop.dueno" class="mt-2 divide-y divide-line text-sm">
              <div :class="rowClasses">
                <dt class="text-fg-muted">Nombre</dt>
                <dd class="break-words sm:text-right">{{ shop.dueno.nombre }}</dd>
              </div>
              <div :class="rowClasses">
                <dt class="text-fg-muted">Correo</dt>
                <dd class="break-all sm:text-right">{{ shop.dueno.correo }}</dd>
              </div>
              <div v-if="shop.dueno.telefono" :class="rowClasses">
                <dt class="text-fg-muted">Teléfono</dt>
                <dd class="tabular-nums sm:text-right">{{ shop.dueno.telefono }}</dd>
              </div>
            </dl>
            <p v-else class="mt-2 text-sm text-fg-muted">Esta barbería no tiene dueño.</p>
          </section>
        </div>

        <!-- On a phone the rent comes first (lámina 48b); on a desktop it is the second column. -->
        <section
          :class="[sectionClasses, 'max-md:order-first']"
          aria-labelledby="rent-data"
          data-testid="rent"
        >
          <h2 id="rent-data" class="text-lg font-medium">Alquiler</h2>
          <p class="mt-2 text-sm text-fg-muted">Meses pendientes</p>
          <p class="text-2xl tabular-nums" data-testid="pending-months">
            {{ shop.meses_pendientes }}
          </p>

          <table
            v-if="installments.length > 0"
            class="mt-4 w-full border-collapse text-left text-sm"
          >
            <caption class="sr-only">
              Cuotas de alquiler
            </caption>
            <thead>
              <tr class="border-b border-line text-fg-muted">
                <th scope="col" class="py-2 pr-3 font-medium">Vence</th>
                <th scope="col" class="px-3 py-2 text-right font-medium">Monto</th>
                <th scope="col" class="py-2 pl-3 font-medium">Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in installments" :key="item.dueOn" class="border-b border-line">
                <td class="py-3 pr-3 tabular-nums">{{ formatDayMonthYear(item.dueOn) }}</td>
                <td class="px-3 py-3 text-right tabular-nums">{{ colones(item.amount) }}</td>
                <td class="py-3 pl-3"><StatusLabel :status="rentStatusKey(item.status)" /></td>
              </tr>
            </tbody>
          </table>
          <p v-else class="mt-4 text-sm text-fg-muted">
            Esta barbería aún no tiene cuotas de alquiler.
          </p>
          <p class="mt-3 text-sm text-fg-muted">
            Solo las cuotas vencidas sin pagar cuentan como meses pendientes.
          </p>
        </section>
      </div>

      <p class="mt-8 border-t border-line pt-4 text-sm text-fg-muted">
        Solo se muestran los datos de la barbería, de su dueño y de su alquiler. Servicios,
        reservas, pagos de clientes, bonos, clientes y colaboradores no son visibles para el
        operador.
      </p>
    </template>
  </div>
</template>
