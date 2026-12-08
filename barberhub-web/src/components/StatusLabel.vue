<script setup lang="ts">
import { computed } from 'vue'

type ReservationStatus =
  | 'temporary'
  | 'confirmed'
  | 'completed'
  | 'no_show'
  | 'cancelled_by_customer'
  | 'cancelled_by_barbershop'
  | 'expired'

type PaymentStatus = 'pending' | 'approved' | 'rejected' | 'failed' | 'refunded'

type VoucherStatus = 'voucher_active' | 'voucher_expired' | 'voucher_on_sale' | 'voucher_withdrawn'

type ServiceStatus = 'service_active' | 'service_inactive'

type WaitlistStatus = 'waitlist_waiting' | 'waitlist_offered'

type ShopStatus = 'shop_active' | 'shop_blocked'

type RentStatus = 'rent_pending' | 'rent_paid'

type AnyStatus =
  | ReservationStatus
  | PaymentStatus
  | VoucherStatus
  | ServiceStatus
  | WaitlistStatus
  | ShopStatus
  | RentStatus

interface Props {
  status: AnyStatus
}

// Texts from the three status tables in DESIGN.md. Always text only: the word says the state,
// so it never depends on a color or a dot. «Expirada» and «Reembolsado» are muted.
const STATUSES: Record<AnyStatus, { text: string; muted: boolean }> = {
  temporary: { text: 'Pendiente de pago', muted: false },
  confirmed: { text: 'Confirmada', muted: false },
  completed: { text: 'Atendida', muted: false },
  no_show: { text: 'Ausente', muted: false },
  cancelled_by_customer: { text: 'Cancelada', muted: false },
  cancelled_by_barbershop: { text: 'Cancelada', muted: false },
  expired: { text: 'Expirada', muted: true },
  pending: { text: 'Pago pendiente', muted: false },
  approved: { text: 'Pago aprobado', muted: false },
  rejected: { text: 'Pago rechazado', muted: false },
  failed: { text: 'Pago fallido', muted: false },
  refunded: { text: 'Reembolsado', muted: true },
  voucher_active: { text: 'Activo', muted: false },
  voucher_expired: { text: 'Vencido', muted: true },
  voucher_on_sale: { text: 'A la venta', muted: false },
  voucher_withdrawn: { text: 'Retirado', muted: true },
  service_active: { text: 'Activo', muted: false },
  service_inactive: { text: 'Inactivo', muted: true },
  waitlist_waiting: { text: 'En espera', muted: false },
  waitlist_offered: { text: 'Con oferta', muted: false },
  shop_active: { text: 'Activa', muted: false },
  shop_blocked: { text: 'Bloqueada', muted: false },
  rent_pending: { text: 'Pendiente', muted: false },
  rent_paid: { text: 'Pagada', muted: false },
}

const { status } = defineProps<Props>()

const current = computed(() => STATUSES[status])
</script>

<template>
  <span class="text-sm font-medium" :class="current.muted ? 'text-fg-muted' : 'text-fg'">
    {{ current.text }}
  </span>
</template>
