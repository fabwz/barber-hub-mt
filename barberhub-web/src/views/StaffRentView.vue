<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { CircleAlert, Clock, Check, TriangleAlert } from 'lucide-vue-next'

import BaseButton from '@/components/BaseButton.vue'
import EmptyState from '@/components/EmptyState.vue'
import ErrorState from '@/components/ErrorState.vue'
import InlineNotice from '@/components/InlineNotice.vue'
import RentInstallments from '@/components/RentInstallments.vue'
import RentPaymentStep, { type RentPayRequest } from '@/components/RentPaymentStep.vue'
import SinpeInstructions from '@/components/SinpeInstructions.vue'
import SkeletonBlock from '@/components/SkeletonBlock.vue'
import StaffNavbar from '@/components/StaffNavbar.vue'
import { timeOf } from '@/composables/format'
import { useOwnerRent } from '@/composables/useOwnerRent'
import { usePaymentPolling } from '@/composables/usePaymentPolling'
import { rentPaymentStateOf, useRentPayment } from '@/composables/useRentPayment'
import { useActiveShopStore } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'

type Phase = 'loading' | 'ready' | 'forbidden' | 'error'

/** Automatic status checks (3 s apart, so 3 minutes) before the payment is left without a confirmation yet. */
const MAX_AUTOMATIC_CHECKS = 60

const route = useRoute()
const shops = useActiveShopStore()
const session = useSessionStore()
const owner = useOwnerRent()
const payments = useRentPayment()

const shopId = computed(() => String(route.params.barberia))
const phase = ref<Phase>('loading')
const title = useTemplateRef<HTMLElement>('title')
/** The API confirmed the payment (`aprobado`) in this screen: how many months it settled. Never set by a redirect. */
const paidMonths = ref<number | null>(null)

const rent = owner.rent
const blocked = computed(
  () => shops.shops.find((item) => item.id === shopId.value)?.blocked === true,
)
const cancelled = computed(() => route.query.cancelado === '1')

const payment = payments.payment
const paymentState = computed(() => rentPaymentStateOf(payment.value))
/** A payment is open: from its creation, or restored after the page of the gateway, until the API says how it ended. */
const pending = computed(
  () =>
    paidMonths.value === null &&
    payments.paymentId.value !== null &&
    (payment.value === null || paymentState.value === 'pendiente'),
)
const busy = computed(() => payments.submitting.value || payments.redirecting.value)

const polling = usePaymentPolling({
  active: () => pending.value,
  check: () => payments.refresh(shopId.value),
  maxChecks: MAX_AUTOMATIC_CHECKS,
})
/** The wait ran out or the read failed: the payment is neither paid nor failed, only not confirmed yet. */
const unconfirmed = computed(() => polling.error.value !== null || polling.exhausted.value)

const instructions = computed(() => {
  const next = payment.value?.accion_siguiente
  return next?.tipo === 'instrucciones' && paymentState.value === 'pendiente' ? next : null
})

const failed = computed(
  () => paymentState.value === 'rechazado' || paymentState.value === 'fallido',
)
const expired = computed(() => paymentState.value === 'vencido')
const failureText = computed(
  () => payment.value?.motivo?.trim() || 'No se cobró nada. Puede intentarlo de nuevo.',
)

// «Si no completó el pago, podrá intentarlo de nuevo a las HH:MM»: from that moment the API creates another payment.
const now = ref(Date.now())
let timer: ReturnType<typeof setTimeout> | null = null
const retryAt = computed(() => payment.value?.vence_el ?? null)
const retryTime = computed(() => (retryAt.value === null ? '' : timeOf(retryAt.value)))
const canRetry = computed(() => retryAt.value !== null && now.value >= Date.parse(retryAt.value))
watch(
  retryAt,
  (moment) => {
    if (timer !== null) clearTimeout(timer)
    timer = null
    now.value = Date.now()
    if (moment === null) return
    const wait = Date.parse(moment) - Date.now()
    if (wait > 0) timer = setTimeout(() => (now.value = Date.now()), wait + 50)
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer)
})

const announcement = computed(() => {
  if (phase.value === 'loading') return 'Cargando el alquiler.'
  if (phase.value === 'error') return 'No pudimos cargar el alquiler.'
  return ''
})

async function load(): Promise<void> {
  phase.value = 'loading'
  const result = await owner.load(shopId.value)
  // A shop where the person has no role answers 404, as one that does not exist: nothing of it is theirs.
  phase.value = result === 'not-found' ? 'forbidden' : result
  if (phase.value === 'ready') await resume()
  await nextTick()
  title.value?.focus()
}

/** After the page of the gateway or a reload: what the API says of the payment saved, never what the browser says. */
async function resume(): Promise<void> {
  if (cancelled.value) {
    // The owner gave up on the page of the gateway: the open payment, if any, waits on the API until it expires.
    payments.reset()
    return
  }
  if (payments.restore(shopId.value) !== null) await polling.checkNow()
}

async function pay(request: RentPayRequest): Promise<void> {
  paidMonths.value = null
  await payments.submit({
    shopId: shopId.value,
    ...request,
    billingEmail: session.person?.email ?? null,
  })
  // «conflicto»: there is nothing pending any more (another payment settled it): read the rent again.
  if (payments.error.value?.status === 409) await owner.load(shopId.value)
}

function payAgain(): void {
  payments.reset()
}

/** Only the confirmation of the API settles anything: then the rent and the shops are read again, and the block falls with them (PL-11). */
watch(paymentState, async (state) => {
  if (state !== 'aprobado') return
  const months = payment.value?.meses ?? 0
  await Promise.all([owner.load(shopId.value), shops.loadStaffShops(true)])
  paidMonths.value = months
})

onMounted(() => void load())
</script>

<template>
  <div class="mx-auto flex min-h-screen w-full max-w-7xl flex-col">
    <StaffNavbar />
    <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>

    <main
      class="flex flex-1 flex-col gap-6 px-5 pt-6 pb-12 md:p-8"
      :aria-busy="phase === 'loading' || busy ? 'true' : undefined"
    >
      <div>
        <h1 ref="title" tabindex="-1" class="w-fit text-2xl outline-offset-4">Alquiler</h1>
        <p class="mt-2 max-w-160 text-pretty text-fg-muted">
          Pagar el alquiler liquida todos los meses pendientes y desbloquea su barbería.
        </p>
      </div>

      <!-- Loading -->
      <div v-if="phase === 'loading'" class="flex flex-col gap-4 md:grid md:grid-cols-2 md:gap-6">
        <SkeletonBlock shape="block" :count="3" label="Cargando el alquiler" />
        <SkeletonBlock shape="block" :count="2" label="Cargando el alquiler" />
      </div>

      <!-- Error -->
      <ErrorState
        v-else-if="phase === 'error'"
        message="No pudimos cargar el alquiler"
        description="Revise su conexión e inténtelo de nuevo."
        @retry="load"
      />

      <!-- Not the owner of the shop -->
      <div v-else-if="phase === 'forbidden'" class="border-y border-line">
        <EmptyState
          title="Esta ventana es solo para el dueño"
          description="El alquiler de la barbería lo ve y lo paga su dueño."
        />
      </div>

      <div v-else-if="rent" class="flex flex-col gap-6 md:grid md:grid-cols-2 md:items-start">
        <RentInstallments :installments="rent.cuotas" class="order-2 md:order-1" />

        <div class="order-1 flex flex-col gap-6 md:order-2">
          <!-- Paid: only the API says so (the payment is `aprobado`), and the block is already lifted -->
          <div
            v-if="paidMonths !== null"
            role="status"
            class="flex items-start gap-3 rounded-field bg-surface p-4"
          >
            <Check
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-accent"
              aria-hidden="true"
            />
            <div>
              <p class="font-medium">Pago confirmado</p>
              <p class="mt-1 text-pretty">
                Pagó {{ paidMonths }} {{ paidMonths === 1 ? 'mes' : 'meses' }}
                <template v-if="!blocked">y su barbería quedó desbloqueada</template>.
              </p>
            </div>
          </div>

          <!-- Blocked, and nothing paid yet -->
          <div
            v-else-if="blocked && rent.meses_pendientes > 0 && !failed && !pending"
            role="status"
            class="flex items-start gap-3 rounded-field bg-warning-surface p-4"
          >
            <TriangleAlert
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-warning"
              aria-hidden="true"
            />
            <div>
              <p class="font-medium text-warning">Su barbería está bloqueada</p>
              <p class="mt-1 text-pretty">
                <template v-if="rent.meses_pendientes === 1">
                  Hay 1 mes de alquiler vencido sin pagar.
                </template>
                <template v-else>
                  Hay {{ rent.meses_pendientes }} meses de alquiler vencidos sin pagar.
                </template>
                Mientras tanto, solo puede usar esta ventana.
              </p>
            </div>
          </div>

          <!-- The payment failed or was refused -->
          <div
            v-if="failed"
            role="alert"
            class="flex items-start gap-3 rounded-field bg-danger-surface p-4"
          >
            <CircleAlert
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-danger"
              aria-hidden="true"
            />
            <div>
              <p class="font-medium text-danger">No se pudo completar el pago</p>
              <p class="mt-1 text-pretty">{{ failureText }}</p>
            </div>
          </div>
          <InlineNotice v-else-if="expired" title="El pago anterior venció.">
            Puede intentarlo de nuevo.
          </InlineNotice>

          <!-- Waiting for the confirmation of the gateway -->
          <div
            v-if="pending && !unconfirmed"
            role="status"
            aria-live="polite"
            class="flex items-start gap-3 rounded-field border border-line bg-surface p-4"
          >
            <Clock
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-fg-subtle"
              aria-hidden="true"
            />
            <div class="flex flex-col items-start gap-2">
              <p class="font-medium">Esperando la confirmación del pago</p>
              <p class="text-pretty text-fg-muted">
                Volver desde el navegador no desbloquea la barbería. Se desbloquea cuando la
                pasarela confirme el pago; esta pantalla se actualiza sola.
              </p>
              <p v-if="retryTime && !canRetry" class="text-pretty text-sm text-fg-muted">
                Si no completó el pago, podrá intentarlo de nuevo a las {{ retryTime }}.
              </p>
              <BaseButton v-if="canRetry" variant="secondary" @click="payAgain">
                Intentar de nuevo
              </BaseButton>
            </div>
          </div>

          <!-- No confirmation yet: neither paid nor failed -->
          <div
            v-else-if="pending && unconfirmed"
            role="status"
            class="flex items-start gap-3 rounded-field border border-line bg-surface p-4"
          >
            <Clock
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-fg-subtle"
              aria-hidden="true"
            />
            <div class="flex flex-col items-start gap-3">
              <div>
                <p class="font-medium">Aún no recibimos la confirmación</p>
                <p class="mt-1 text-pretty text-fg-muted">
                  Su pago no se da por hecho ni por fallido: la barbería se desbloquea cuando la
                  pasarela lo confirme.
                  <template v-if="retryTime && !canRetry">
                    Si no completó el pago, podrá intentarlo de nuevo a las {{ retryTime }}.
                  </template>
                </p>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <BaseButton
                  variant="secondary"
                  :loading="polling.checking.value"
                  @click="polling.checkNow()"
                >
                  Revisar de nuevo
                </BaseButton>
                <BaseButton v-if="canRetry" variant="secondary" @click="payAgain">
                  Intentar de nuevo
                </BaseButton>
              </div>
            </div>
          </div>

          <SinpeInstructions
            v-if="instructions"
            :destination="instructions.numero_destino"
            :amount="instructions.monto ?? payment?.monto ?? rent.monto_pendiente"
          />

          <div
            v-if="rent.meses_pendientes === 0 && paidMonths === null"
            class="flex items-start gap-3 rounded-field bg-surface p-4"
          >
            <Check
              :size="20"
              :stroke-width="1.5"
              class="mt-0.5 flex-none text-accent"
              aria-hidden="true"
            />
            <p>No tiene meses pendientes. Su barbería está activa.</p>
          </div>

          <RentPaymentStep
            :months="rent.meses_pendientes"
            :amount="rent.monto_pendiente"
            :gateway="rent.pasarela"
            :methods="rent.metodos_de_pago"
            :busy="busy"
            :waiting="pending"
            :pay-label="failed || expired ? 'Intentar de nuevo' : 'Pagar'"
            :error="payments.error.value"
            @pay="pay"
          />

          <RouterLink
            v-if="paidMonths !== null && !blocked"
            :to="{ name: 'staff-agenda', params: { barberia: shopId } }"
            class="inline-flex min-h-12 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
          >
            Ir a la agenda
          </RouterLink>
        </div>
      </div>
    </main>
  </div>
</template>
