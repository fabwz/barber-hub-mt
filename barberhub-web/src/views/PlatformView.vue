<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterView } from 'vue-router'

import ClientNavbar from '@/components/ClientNavbar.vue'
import ErrorState from '@/components/ErrorState.vue'
import PlatformDenied from '@/components/PlatformDenied.vue'
import PlatformNavbar from '@/components/PlatformNavbar.vue'
import StaffNavbar from '@/components/StaffNavbar.vue'
import { useAccountStore } from '@/stores/account'
import { useActiveShopStore } from '@/stores/activeShop'

// The frame of the platform operator (RF-55, lámina 46). The router reads the account before any screen, so the frame
// already knows whose it is: the operator gets their own bar; anyone else reads «acceso denegado» under the bar they
// would have anywhere else, never the operator's links. The API still answers 403 `prohibido` to whoever is not one.
const account = useAccountStore()
const shops = useActiveShopStore()

const isOperator = computed(() => account.platformOperator === true)
const denied = computed(() => account.status === 'ready' && !isOperator.value)

onMounted(() => {
  if (denied.value && shops.status === 'idle' && shops.activeId !== null)
    void shops.loadStaffShops()
})
</script>

<template>
  <div class="flex min-h-screen flex-col">
    <template v-if="isOperator">
      <PlatformNavbar />
      <main class="mx-auto w-full max-w-7xl flex-1 px-5 pt-6 pb-12 md:px-8 md:pt-8">
        <RouterView />
      </main>
    </template>
    <template v-else>
      <StaffNavbar v-if="shops.active" />
      <ClientNavbar v-else />
      <main class="mx-auto w-full max-w-7xl flex-1 px-5 pt-6 pb-12 md:px-8 md:pt-8">
        <h1 class="text-2xl">Acceso denegado</h1>
        <PlatformDenied v-if="denied" class="mt-6 max-w-160" />
        <ErrorState
          v-else-if="account.status === 'error'"
          class="mt-6 max-w-160"
          message="No pudimos cargar su cuenta."
          description="Revise su conexión e inténtelo de nuevo."
          @retry="account.load()"
        />
      </main>
    </template>
  </div>
</template>
