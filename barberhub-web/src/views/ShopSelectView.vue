<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter, type RouteLocationRaw } from 'vue-router'

import BaseButton from '@/components/BaseButton.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import EmptyState from '@/components/EmptyState.vue'
import ErrorState from '@/components/ErrorState.vue'
import OptionCard from '@/components/OptionCard.vue'
import OptionGroup from '@/components/OptionGroup.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import { ROLE_LABELS } from '@/composables/roleLabels'
import { useActiveShopStore } from '@/stores/activeShop'

const router = useRouter()
const store = useActiveShopStore()

// No shop is preselected (UP-08): the person has to choose.
const selected = ref<string | null>(null)

const showList = computed(() => store.status === 'ready' && store.shops.length > 1)
const isEmpty = computed(() => store.status === 'ready' && store.shops.length === 0)
const chosenName = computed(() => store.shops.find((shop) => shop.id === selected.value)?.name)
const announcement = computed(() =>
  chosenName.value === undefined ? '' : `Seleccionó ${chosenName.value}.`,
)

/** The agenda of a shop: where staff land once they have chosen one (#78). */
function agendaOf(shopId: string): RouteLocationRaw {
  return { name: 'staff-agenda', params: { barberia: shopId } }
}

/** One shop enters directly, none shows the empty state, several show the list. */
async function decide(): Promise<void> {
  if (store.status === 'ready' && store.shops.length === 1) {
    store.select(store.shops[0]!.id)
    await router.replace(agendaOf(store.shops[0]!.id))
  }
}

async function load(): Promise<void> {
  if (store.status !== 'ready') await store.loadStaffShops()
  await decide()
}

function submit(): void {
  if (selected.value === null) return
  store.select(selected.value)
  void router.push(agendaOf(selected.value))
}

onMounted(load)
</script>

<template>
  <div class="flex min-h-screen flex-col">
    <header class="flex h-16 flex-none items-center px-5 md:px-8">
      <BrandLogo />
    </header>
    <main
      class="px-5 pt-4 pb-10 md:px-8 md:pt-12"
      :aria-busy="store.status === 'ready' ? undefined : 'true'"
    >
      <div class="mx-auto w-full max-w-97.5 md:max-w-110">
        <h1 class="text-2xl">Elija una barbería</h1>

        <ErrorState
          v-if="store.status === 'error'"
          class="mt-6"
          message="No pudimos cargar sus barberías."
          description="Revise su conexión e intente de nuevo."
          @retry="load"
        />

        <div v-else-if="isEmpty" class="mt-6 border-y border-line">
          <EmptyState
            title="Aún no tiene barberías."
            description="Explore las barberías para reservar su primera cita."
          >
            <template #action>
              <RouterLink
                to="/barberias"
                class="inline-flex min-h-11 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
              >
                Ver barberías
              </RouterLink>
            </template>
          </EmptyState>
        </div>

        <form v-else-if="showList" novalidate class="mt-2" @submit.prevent="submit">
          <p class="text-fg-muted">
            Tiene acceso a más de una. Elija con cuál entrar; puede cambiar de barbería sin cerrar
            sesión.
          </p>
          <OptionGroup v-model="selected" class="mt-6" aria-label="Barbería">
            <OptionCard v-for="shop in store.shops" :key="shop.id" :value="shop.id" variant="row">
              {{ shop.name }}
              <template #description
                >{{ ROLE_LABELS[shop.role]
                }}<template v-if="shop.blocked"> · Bloqueada</template></template
              >
            </OptionCard>
          </OptionGroup>
          <p class="sr-only" aria-live="polite">{{ announcement }}</p>
          <BaseButton type="submit" size="large" class="mt-8 w-full" :disabled="selected === null">
            Continuar
          </BaseButton>
        </form>

        <!-- Loading, and also the instant before a single shop moves on to «/». -->
        <div v-else class="mt-6">
          <SkeletonBlock shape="row" :count="3" label="Cargando sus barberías" />
        </div>
      </div>
    </main>
  </div>
</template>
