<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { ArrowRight } from 'lucide-vue-next'

import { api, isApiError, isBarbershopBlockedError, type BlockedShop } from '@/api'
import BlockedNotice from '@/components/BlockedNotice.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import ClientNavbar from '@/components/ClientNavbar.vue'
import EmptyState from '@/components/EmptyState.vue'
import ErrorState from '@/components/ErrorState.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import { shopInitials } from '@/composables/initials'
import { blockedHomeOf } from '@/router/blocked'
import { useActiveShopStore } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'

type Phase = 'loading' | 'blocked' | 'not-found' | 'error'

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const shops = useActiveShopStore()

const enlace = computed(() => String(route.params.enlace))
const phase = ref<Phase>('loading')
const shop = ref<BlockedShop | null>(null)
/** The customer has reservations, vouchers or lines in the shop (PL-09): only then «Mis reservas» is offered. */
const hasActivity = ref(false)
const root = useTemplateRef<HTMLElement>('root')

const announcement = computed(() => {
  if (phase.value === 'loading') return 'Comprobando la barbería.'
  if (phase.value === 'error') return 'No pudimos cargar la barbería.'
  if (phase.value === 'blocked') return 'Esta barbería no está disponible en este momento.'
  return ''
})

/**
 * The public link says whether the shop is blocked: a 409 is the screen's own answer, with the name and the city of the
 * shop. The list of shops, read again, says who the person is there and whether they have something to look after.
 */
async function start(): Promise<void> {
  phase.value = 'loading'
  try {
    await api.GET('/enlaces/{enlace}', { params: { path: { enlace: enlace.value } } })
    // It works again (PL-11): the shop is where it was.
    await router.replace({ name: 'shop', params: { enlace: enlace.value } })
    return
  } catch (error) {
    if (isBarbershopBlockedError(error)) {
      shop.value = error.shop
    } else {
      phase.value = isApiError(error) && error.status === 404 ? 'not-found' : 'error'
      return
    }
  }
  hasActivity.value = false
  if (session.isAuthenticated) {
    await shops.loadStaffShops(true)
    const mine = shops.membershipOfLink(enlace.value)
    if (mine !== null && mine.role !== 'cliente') {
      // The staff of the shop have their own screen, not the customer's (PL-08).
      await router.replace(blockedHomeOf({ id: mine.id, role: mine.role }))
      return
    }
    hasActivity.value = mine?.hasActivity === true
    if (shop.value === null && mine !== null) shop.value = { name: mine.name, city: '' }
  }
  phase.value = 'blocked'
  await nextTick()
  root.value?.querySelector<HTMLElement>('[data-blocked-title]')?.focus()
}

onMounted(() => void start())
</script>

<template>
  <div class="mx-auto flex min-h-screen w-full max-w-7xl flex-col">
    <ClientNavbar v-if="session.isAuthenticated" />
    <header v-else class="flex h-16 flex-none items-center px-5 md:px-8">
      <BrandLogo :size="45" />
    </header>
    <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>

    <main
      ref="root"
      class="flex-1 px-5 pt-10 pb-12 md:px-8 md:pt-12"
      :aria-busy="phase === 'loading' ? 'true' : undefined"
    >
      <div v-if="phase === 'loading'" class="mx-auto flex w-full max-w-160 flex-col gap-4">
        <SkeletonBlock shape="row" label="Comprobando la barbería" />
        <SkeletonBlock shape="block" label="Comprobando la barbería" />
        <SkeletonBlock shape="text" label="Comprobando la barbería" />
      </div>

      <div v-else-if="phase === 'error'" class="mx-auto w-full max-w-160">
        <ErrorState
          message="No pudimos cargar la barbería"
          description="Revisa tu conexión e inténtalo de nuevo."
          @retry="start"
        />
      </div>

      <div v-else-if="phase === 'not-found'" class="mx-auto w-full max-w-160 border-y border-line">
        <EmptyState
          title="No encontramos esta barbería"
          description="Revisa el enlace o ve al inicio."
        >
          <template #action>
            <RouterLink
              to="/"
              class="inline-flex min-h-11 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
            >
              Ir al inicio
            </RouterLink>
          </template>
        </EmptyState>
      </div>

      <BlockedNotice v-else title="Esta barbería no está disponible en este momento">
        <template v-if="shop" #identity>
          <div class="flex items-center gap-3">
            <span
              class="grid size-10 flex-none place-items-center rounded-full border border-line-strong bg-elevated text-xs font-medium"
              aria-hidden="true"
              >{{ shopInitials(shop.name) }}</span
            >
            <div class="min-w-0">
              <p class="font-medium">{{ shop.name }}</p>
              <p v-if="shop.city" class="text-sm text-fg-muted">{{ shop.city }}</p>
            </div>
          </div>
        </template>

        <div v-if="hasActivity" class="flex w-full flex-col gap-3 border-t border-line pt-6">
          <p class="text-pretty">
            Para administrar tus reservas actuales con esta barbería ingresa a:
          </p>
          <div>
            <RouterLink
              :to="{ name: 'my-bookings', params: { enlace } }"
              class="inline-flex min-h-12 items-center justify-center gap-2 rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover active:bg-btn-active"
            >
              Mis reservas
              <ArrowRight :size="16" :stroke-width="1.5" aria-hidden="true" />
            </RouterLink>
          </div>
        </div>
      </BlockedNotice>
    </main>
  </div>
</template>
