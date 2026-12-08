<script setup lang="ts">
import { RouterLink } from 'vue-router'

import StatusLabel from '@/components/StatusLabel.vue'
import { shopStatusKey, type PlatformShop } from '@/composables/platformShops'

interface Props {
  shops: PlatformShop[]
}

// The barbershops of the operator (lámina 47): a table on a desktop, one card per barbershop on a phone. Each one says
// its name and city, its public link, its status, its owner (name, email, phone) and the months of rent pending. The
// name leads to the detail. Nothing of the operation of a barbershop is here (PL-03).
defineProps<Props>()

const linkClasses =
  'inline-flex min-h-11 items-center rounded-field font-medium text-fg underline-offset-4 hover:underline'
</script>

<template>
  <div>
    <div class="hidden md:block" data-testid="shops-table">
      <table class="w-full border-collapse text-left text-sm">
        <caption class="sr-only">
          Barberías de la plataforma
        </caption>
        <thead>
          <tr class="border-b border-line text-fg-muted">
            <th scope="col" class="px-3 py-3 font-medium">Barbería</th>
            <th scope="col" class="px-3 py-3 font-medium">Enlace</th>
            <th scope="col" class="px-3 py-3 font-medium">Estado</th>
            <th scope="col" class="px-3 py-3 font-medium">Dueño</th>
            <th scope="col" class="px-3 py-3 text-right font-medium">Meses pendientes</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="shop in shops" :key="shop.id" class="border-b border-line align-top">
            <th scope="row" class="px-3 py-2 text-left font-normal">
              <RouterLink
                :to="{ name: 'platform-shop', params: { inquilino: shop.id } }"
                :class="linkClasses"
              >
                {{ shop.nombre }}
              </RouterLink>
              <p class="text-fg-muted">{{ shop.ciudad }}</p>
            </th>
            <td class="px-3 py-3 break-all text-fg-muted">/b/{{ shop.enlace }}</td>
            <td class="px-3 py-3"><StatusLabel :status="shopStatusKey(shop.estado)" /></td>
            <td class="px-3 py-3">
              <template v-if="shop.dueno">
                <p>{{ shop.dueno.nombre }}</p>
                <p class="break-all text-fg-muted">{{ shop.dueno.correo }}</p>
                <p v-if="shop.dueno.telefono" class="text-fg-muted tabular-nums">
                  {{ shop.dueno.telefono }}
                </p>
              </template>
              <p v-else class="text-fg-muted">Sin dueño</p>
            </td>
            <td class="px-3 py-3 text-right tabular-nums">{{ shop.meses_pendientes }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <ul class="flex flex-col gap-3 md:hidden" data-testid="shops-cards">
      <li
        v-for="shop in shops"
        :key="shop.id"
        class="flex flex-col gap-3 rounded-card border border-line p-4"
      >
        <div class="flex flex-wrap items-start justify-between gap-x-3">
          <div class="min-w-40 flex-1">
            <RouterLink
              :to="{ name: 'platform-shop', params: { inquilino: shop.id } }"
              :class="linkClasses"
            >
              {{ shop.nombre }}
            </RouterLink>
            <p class="text-sm break-words text-fg-muted">
              {{ shop.ciudad }} · /b/{{ shop.enlace }}
            </p>
          </div>
          <StatusLabel :status="shopStatusKey(shop.estado)" class="mt-3 flex-none" />
        </div>
        <div class="text-sm">
          <template v-if="shop.dueno">
            <p>{{ shop.dueno.nombre }}</p>
            <p class="break-all text-fg-muted">{{ shop.dueno.correo }}</p>
            <p v-if="shop.dueno.telefono" class="text-fg-muted tabular-nums">
              {{ shop.dueno.telefono }}
            </p>
          </template>
          <p v-else class="text-fg-muted">Sin dueño</p>
        </div>
        <p class="text-sm text-fg-muted">
          Meses pendientes: <span class="text-fg tabular-nums">{{ shop.meses_pendientes }}</span>
        </p>
      </li>
    </ul>
  </div>
</template>
