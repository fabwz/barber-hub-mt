<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import BlockedNotice from '@/components/BlockedNotice.vue'
import ErrorState from '@/components/ErrorState.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import StaffNavbar from '@/components/StaffNavbar.vue'
import { BARBERSHOP_BLOCKED_TYPE } from '@/api'
import { useActiveShopStore } from '@/stores/activeShop'

type Phase = 'loading' | 'ready' | 'error'

const route = useRoute()
const router = useRouter()
const shops = useActiveShopStore()

const phase = ref<Phase>('loading')
const root = useTemplateRef<HTMLElement>('root')

const shop = computed(
  () => shops.shops.find((item) => item.id === String(route.params.barberia)) ?? null,
)
const others = computed(() => shops.shops.filter((item) => item.id !== shop.value?.id))

const announcement = computed(() => {
  if (phase.value === 'loading') return 'Comprobando el estado de la barbería.'
  if (phase.value === 'error') return 'No pudimos comprobar el estado de la barbería.'
  return shop.value === null ? '' : `${shop.value.name} está bloqueada.`
})

/** Reads the shops again: the block may have been lifted since the list was first read (PL-11). */
async function check(): Promise<void> {
  phase.value = 'loading'
  await shops.loadStaffShops(true)
  if (shops.status !== 'ready') {
    phase.value = 'error'
    return
  }
  const current = shop.value
  if (current !== null && !current.blocked) {
    await router.replace({ name: 'staff-agenda', params: { barberia: current.id } })
    return
  }
  phase.value = 'ready'
  await nextTick()
  root.value?.querySelector<HTMLElement>('[data-blocked-title]')?.focus()
}

onMounted(() => void check())
</script>

<template>
  <div class="mx-auto flex min-h-screen w-full max-w-7xl flex-col">
    <StaffNavbar />
    <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>
    <main
      ref="root"
      class="flex-1 px-5 pt-10 pb-12 md:px-8 md:pt-12"
      :aria-busy="phase === 'loading' ? 'true' : undefined"
    >
      <div v-if="phase === 'loading'" class="mx-auto flex w-full max-w-160 flex-col gap-4">
        <SkeletonBlock shape="block" label="Comprobando el estado de la barbería" />
        <SkeletonBlock shape="text" :count="2" label="Comprobando el estado de la barbería" />
      </div>

      <div v-else-if="phase === 'error'" class="mx-auto w-full max-w-160">
        <ErrorState
          message="No pudimos comprobar el estado de la barbería"
          description="Revise su conexión e inténtelo de nuevo."
          @retry="check"
        />
      </div>

      <BlockedNotice v-else-if="shop" icon="lock" :title="`${shop.name} está bloqueada`">
        <p class="max-w-130 text-pretty">
          Por ahora no puede acceder a nada de esta barbería: ni a la agenda ni a sus datos.
          Consulte con el dueño de la barbería.
        </p>
        <p class="text-xs text-fg-muted">Tipo de error: {{ BARBERSHOP_BLOCKED_TYPE }}</p>
        <div v-if="others.length > 0" class="w-full border-t border-line pt-4">
          <p class="mb-3 text-pretty text-fg-muted">
            Puede entrar a otra barbería donde tenga un rol.
          </p>
          <RouterLink
            to="/negocios"
            class="inline-flex min-h-12 items-center justify-center rounded-pill border border-line-strong px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:border-line-hover hover:bg-surface"
          >
            Cambiar barbería
          </RouterLink>
        </div>
      </BlockedNotice>
    </main>
  </div>
</template>
