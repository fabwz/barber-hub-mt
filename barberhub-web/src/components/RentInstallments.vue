<script setup lang="ts">
import { computed } from 'vue'

import StatusLabel from '@/components/StatusLabel.vue'
import { colones, formatDayMonthYear } from '@/composables/format'
import type { RentInstallment } from '@/composables/useOwnerRent'

interface Props {
  installments: RentInstallment[]
}

const { installments } = defineProps<Props>()

/** The oldest first, as the lámina reads them. Which ones are pending months is the API's: only the order is decided here. */
const sorted = computed(() => [...installments].sort((a, b) => a.vence.localeCompare(b.vence)))
</script>

<template>
  <!-- «Cuota de alquiler» (lámina 52): due day, amount in colones and state, in the word of the state. -->
  <section
    aria-labelledby="rent-installments-title"
    class="flex flex-col gap-5 rounded-card border border-line bg-canvas p-5 md:p-6"
  >
    <h2 id="rent-installments-title" class="text-lg font-medium">Cuotas</h2>
    <table class="w-full border-collapse">
      <caption class="sr-only">
        Cuotas de alquiler
      </caption>
      <thead>
        <tr class="text-sm text-fg-muted">
          <th scope="col" class="pb-2 text-left font-normal">Vence</th>
          <th scope="col" class="pb-2 text-right font-normal">Monto</th>
          <th scope="col" class="pb-2 text-right font-normal">Estado</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in sorted" :key="item.vence" class="border-t border-line">
          <td class="py-3.5 tabular-nums">{{ formatDayMonthYear(item.vence) }}</td>
          <td class="py-3.5 text-right tabular-nums">{{ colones(item.monto) }}</td>
          <td class="py-3.5 text-right">
            <StatusLabel :status="item.estado === 'pagada' ? 'rent_paid' : 'rent_pending'" />
          </td>
        </tr>
      </tbody>
    </table>
    <p class="text-sm text-fg-muted">
      Solo las cuotas vencidas sin pagar cuentan como meses pendientes.
    </p>
  </section>
</template>
