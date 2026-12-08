<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue'
import { CreditCard, Lock, Smartphone, Wallet } from 'lucide-vue-next'

import BaseButton from '@/components/BaseButton.vue'
import CardForm from '@/components/CardForm.vue'
import NoticeBanner from '@/components/NoticeBanner.vue'
import OptionCard from '@/components/OptionCard.vue'
import OptionGroup from '@/components/OptionGroup.vue'
import SinpeForm from '@/components/SinpeForm.vue'
import { colones } from '@/composables/format'
import type { CardDetails, PaymentMethod, SinpeDetails } from '@/composables/usePayment'
import type { ApiError } from '@/api'

/** What the person typed and chose, handed out once to pay. The card is wiped by `onCardUsed` as soon as it is exchanged. */
export interface RentPayRequest {
  method: PaymentMethod
  gateway: 'onvo' | 'paypal'
  card?: CardDetails
  sinpe?: SinpeDetails
  onCardUsed: () => void
}

interface Props {
  /** Pending months and what one payment settles now: both come from the API. */
  months: number
  amount: number
  /** The gateway of the platform and its methods, from the API (`pasarela`, `metodos_de_pago`). */
  gateway: string
  methods: string[]
  /** A payment is being created or the person is being sent to the gateway. */
  busy?: boolean
  /** A payment is open and the API has not confirmed it: nothing more to pay until it does. */
  waiting?: boolean
  /** Text of the button when it can pay; «Intentar de nuevo» after a failure. */
  payLabel?: string
  /** What the API or the processor refused when paying. */
  error?: ApiError | null
}

const {
  months,
  amount,
  gateway,
  methods,
  busy = false,
  waiting = false,
  payLabel = 'Pagar',
  error = null,
} = defineProps<Props>()

const emit = defineEmits<{
  pay: [request: RentPayRequest]
}>()

const METHODS: Record<PaymentMethod, { label: string; icon: typeof CreditCard }> = {
  tarjeta: { label: 'Tarjeta', icon: CreditCard },
  sinpe_movil: { label: 'SINPE Móvil', icon: Smartphone },
}

const viaPayPal = computed(() => gateway === 'paypal')
const known = computed(() =>
  methods.filter((item): item is PaymentMethod => item === 'tarjeta' || item === 'sinpe_movil'),
)
const method = ref<string | null>(null)
const methodError = ref('')

watch(
  known,
  (list) => {
    // A single method is already chosen; with several, the person chooses.
    if (list.length === 1) method.value = list[0]!
    else if (method.value !== null && !list.includes(method.value as PaymentMethod)) {
      method.value = null
    }
  },
  { immediate: true },
)

function labelOf(item: PaymentMethod): string {
  return item === 'tarjeta' && viaPayPal.value ? 'PayPal' : METHODS[item].label
}
function iconOf(item: PaymentMethod) {
  return item === 'tarjeta' && viaPayPal.value ? Wallet : METHODS[item].icon
}

const note = computed(() => {
  if (method.value === 'sinpe_movil') {
    return 'Al pagar, ONVO Pay le indica cómo completar el SINPE Móvil desde la app de su banco.'
  }
  if (viaPayPal.value) return 'Al pagar, se abre PayPal para que confirme el pago.'
  return 'Tarjeta de crédito o débito, con ONVO Pay.'
})

const cardForm = useTemplateRef<InstanceType<typeof CardForm>>('cardForm')
const sinpeForm = useTemplateRef<InstanceType<typeof SinpeForm>>('sinpeForm')

const fieldErrors = computed(() => {
  const errors = error?.errors ?? {}
  const first = (name: string): string | undefined => errors[name]?.join(' ')
  return {
    phone: first('telefono'),
    idType: first('tipo_identificacion'),
    identification: first('identificacion'),
  }
})
const hasFieldErrors = computed(() => Object.values(fieldErrors.value).some(Boolean))
const cardError = computed(() => (error?.type === 'tarjeta-rechazada' ? error.detail : ''))
const generalError = computed(() => {
  if (error === null || error.type === 'tarjeta-rechazada' || hasFieldErrors.value) return ''
  return error.detail
})

const disabled = computed(() => busy || waiting)
const buttonLabel = computed(() => {
  if (busy) return 'Pagando'
  if (waiting) return 'Esperando la confirmación'
  if (viaPayPal.value && method.value === 'tarjeta' && payLabel === 'Pagar')
    return 'Continuar a PayPal'
  return payLabel === 'Pagar' ? `Pagar ${colones(amount)}` : payLabel
})

function submit(): void {
  if (disabled.value) return
  methodError.value = ''
  if (method.value === null) {
    methodError.value = 'Elija un método de pago.'
    return
  }
  const current = method.value as PaymentMethod
  const gate = viaPayPal.value ? 'paypal' : 'onvo'
  const card = current === 'tarjeta' && gate === 'onvo' ? cardForm.value?.collect() : undefined
  const sinpe = current === 'sinpe_movil' ? sinpeForm.value?.collect() : undefined
  if (
    (current === 'tarjeta' && gate === 'onvo' && !card) ||
    (current === 'sinpe_movil' && !sinpe)
  ) {
    return
  }
  emit('pay', {
    method: current,
    gateway: gate,
    card: card ?? undefined,
    sinpe: sinpe ?? undefined,
    onCardUsed: () => cardForm.value?.reset(),
  })
}
</script>

<template>
  <form
    class="flex flex-col gap-5 rounded-card border border-line bg-canvas p-5 md:p-6"
    novalidate
    aria-label="Pago del alquiler"
    @submit.prevent="submit"
  >
    <!-- Pending months and amount to pay: the figures of the API. -->
    <div class="flex flex-wrap items-baseline justify-between gap-4">
      <div>
        <p class="text-sm text-fg-muted">Meses pendientes</p>
        <p class="text-3xl leading-tight tabular-nums" :class="months > 0 ? 'text-danger' : ''">
          {{ months }}
        </p>
      </div>
      <div class="text-right">
        <p class="text-sm text-fg-muted">Monto a pagar</p>
        <p class="text-xl tabular-nums">{{ colones(amount) }}</p>
      </div>
    </div>

    <template v-if="months > 0 && !waiting">
      <section
        v-if="known.length > 0"
        aria-labelledby="rent-method-title"
        class="flex flex-col gap-3"
      >
        <h3 id="rent-method-title" class="text-base font-medium">Método de pago</h3>
        <OptionGroup
          v-if="known.length > 1"
          v-model="method"
          aria-label="Método de pago"
          class="grid! grid-cols-2 gap-2!"
        >
          <OptionCard
            v-for="item in known"
            :key="item"
            :value="item"
            variant="tile"
            :icon="iconOf(item)"
            :disabled="disabled"
          >
            {{ labelOf(item) }}
          </OptionCard>
        </OptionGroup>
        <p v-if="methodError" class="text-sm text-danger" role="alert">{{ methodError }}</p>
        <p v-else-if="method" class="text-sm text-fg-subtle">{{ note }}</p>
      </section>
      <NoticeBanner v-else variant="error">
        <p class="font-medium">No hay métodos de pago disponibles.</p>
        <p class="mt-1 text-fg-muted">Intente más tarde.</p>
      </NoticeBanner>

      <div :class="busy ? 'opacity-60' : ''">
        <CardForm
          v-if="method === 'tarjeta' && !viaPayPal"
          ref="cardForm"
          :disabled="busy"
          :error="cardError"
        />
        <SinpeForm
          v-else-if="method === 'sinpe_movil'"
          ref="sinpeForm"
          :disabled="busy"
          :errors="fieldErrors"
        />
      </div>

      <NoticeBanner v-if="generalError" variant="error">
        <p class="font-medium">No se pudo realizar el pago.</p>
        <p class="mt-1 text-fg-muted">{{ generalError }}</p>
      </NoticeBanner>
    </template>

    <BaseButton
      v-if="months > 0"
      type="submit"
      size="large"
      class="w-full tabular-nums"
      :loading="disabled"
      :disabled="known.length === 0"
    >
      {{ buttonLabel }}
    </BaseButton>
    <p v-if="months > 0 && !disabled" class="flex items-center gap-2 text-sm text-fg-subtle">
      <Lock :size="16" :stroke-width="1.5" class="flex-none" aria-hidden="true" />
      {{ viaPayPal ? 'Pago protegido por PayPal' : 'Pago seguro con ONVO Pay' }}
    </p>
  </form>
</template>
