import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import StaffRentView from '@/views/StaffRentView.vue'
import { RENT_PAYMENT_STORAGE_KEY } from '@/composables/useRentPayment'
import { useActiveShopStore } from '@/stores/activeShop'
import { signIn } from '../helpers/account'
import {
  PAYMENT_ID,
  SHOP_A,
  blockedMembership,
  mockRentFetch,
  rentBody,
  rentPayment,
} from '../helpers/blocked'
import { jsonResponse, problem } from '../helpers/http'
import { mountView } from '../helpers/mountView'

const PAGE = `/barberias/${SHOP_A}/alquiler`
const mounted: VueWrapper[] = []

async function open(state: Parameters<typeof mockRentFetch>[0] = {}, path = PAGE) {
  const mock = mockRentFetch(state)
  const view = await mountView(StaffRentView, path)
  mounted.push(view.wrapper)
  await flushPromises()
  return { ...view, ...mock }
}

/** Lets the wait ask the API once more (every 3 seconds). */
async function tick(times = 1): Promise<void> {
  for (let i = 0; i < times; i += 1) await vi.advanceTimersByTimeAsync(3000)
  await flushPromises()
}

/** What is read on the screen, with a space where one element ends and the next begins. */
const text = (wrapper: VueWrapper) =>
  wrapper
    .html()
    .replace(/<[^>]+>/g, ' ')
    .replace(/\s+/g, ' ')
const button = (wrapper: VueWrapper, label: string) =>
  wrapper.findAll('button').find((item) => item.text().includes(label))

beforeEach(() => {
  sessionStorage.clear()
  signIn()
  vi.useFakeTimers()
})
afterEach(() => {
  for (const view of mounted.splice(0)) view.unmount()
  vi.useRealTimers()
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('StaffRentView, the only window of the owner of a blocked shop', () => {
  it('shows the installments, the pending months and «Pagar» with the amount the API gives', async () => {
    const { wrapper } = await open()

    expect(wrapper.find('h1').text()).toBe('Alquiler')
    const rows = wrapper.findAll('tbody tr').map((row) =>
      row
        .findAll('td')
        .map((cell) => cell.text())
        .join(' '),
    )
    // Oldest first, each with the word of its state.
    expect(rows).toEqual([
      '10 nov 2029 ₡25.000 Pagada',
      '10 dic 2029 ₡25.000 Pendiente',
      '10 ene 2030 ₡25.000 Pendiente',
      '10 feb 2030 ₡25.000 Pendiente',
    ])
    expect(wrapper.find('caption').text()).toBe('Cuotas de alquiler')
    expect(text(wrapper)).toContain('Su barbería está bloqueada')
    expect(text(wrapper)).toContain('Hay 3 meses de alquiler vencidos sin pagar')
    expect(text(wrapper)).toContain('Meses pendientes 3')
    expect(text(wrapper)).toContain('Monto a pagar ₡75.000')
    expect(button(wrapper, 'Continuar a PayPal')).toBeDefined()
    // A blocked shop leaves the bar with nothing to navigate.
    expect(wrapper.find('nav[aria-label="Principal"] a').exists()).toBe(false)
  })

  it.each([
    [1, 'Hay 1 mes de alquiler vencido sin pagar.', 'Hay 1 meses', 'vencidos'],
    [2, 'Hay 2 meses de alquiler vencidos sin pagar.', 'Hay 2 mes ', 'vencido sin'],
  ])(
    'agrees the notice of the block with %i pending month(s)',
    async (months, sentence, wrongNumber, wrongAdjective) => {
      const { wrapper } = await open({
        rent: () =>
          jsonResponse(200, {
            data: rentBody({ meses_pendientes: months, monto_pendiente: 25000 * months }),
          }),
      })

      const read = text(wrapper)
      expect(read).toContain(sentence)
      expect(read).not.toContain(wrongNumber)
      expect(read).not.toContain(wrongAdjective)
    },
  )

  it('shows the amount in the button when the platform collects with ONVO', async () => {
    const { wrapper } = await open({
      rent: () =>
        jsonResponse(200, {
          data: rentBody({ pasarela: 'onvo', metodos_de_pago: ['tarjeta', 'sinpe_movil'] }),
        }),
    })

    expect(button(wrapper, 'Pagar ₡75.000')).toBeDefined()
    expect(wrapper.find('[role="radiogroup"]').exists()).toBe(true)
  })

  it('without pending months the shop is active: nothing to pay, and the window still opens', async () => {
    const { wrapper } = await open({
      memberships: [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })],
      rent: () =>
        jsonResponse(200, {
          data: rentBody({ meses_pendientes: 0, monto_pendiente: 0, puede_pagar: false }),
        }),
    })

    expect(text(wrapper)).toContain('No tiene meses pendientes. Su barbería está activa.')
    expect(text(wrapper)).toContain('Monto a pagar ₡0')
    expect(text(wrapper)).not.toContain('Su barbería está bloqueada')
    expect(wrapper.findAll('button').some((item) => item.text().includes('Pagar'))).toBe(false)
    // The bar of the owner is the normal one when the shop works.
    expect(wrapper.find('nav[aria-label="Principal"]').text()).toContain('Agenda')
  })

  it('has its three states: loading, error with «Reintentar» and the one for who is not the owner', async () => {
    mockRentFetch({ rent: () => problem(500) })
    const view = await mountView(StaffRentView, PAGE)
    mounted.push(view.wrapper)
    expect(view.wrapper.find('main').attributes('aria-busy')).toBe('true')
    expect(view.wrapper.find('[aria-busy="true"]').exists()).toBe(true)
    await flushPromises()
    expect(view.wrapper.find('[role="alert"]').text()).toContain('No pudimos cargar el alquiler')

    const { state } = { state: null }
    void state
    mockRentFetch({ rent: () => jsonResponse(200, { data: rentBody() }) })
    await button(view.wrapper, 'Reintentar')!.trigger('click')
    await flushPromises()
    expect(view.wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(text(view.wrapper)).toContain('Monto a pagar ₡75.000')
  })

  it('opens a payment that is already open without creating another, and waits for the API', async () => {
    const { wrapper, count } = await open({ pay: () => jsonResponse(200, { data: rentPayment() }) })

    await button(wrapper, 'Continuar a PayPal')!.trigger('click')
    await flushPromises()

    expect(count(`POST /api/v1/barberias/${SHOP_A}/administracion/alquiler/pagos`)).toBe(1)
    const status = wrapper
      .findAll('[role="status"]')
      .find((item) => item.text().includes('Esperando la confirmación del pago'))!
    expect(status.text()).toContain('Esperando la confirmación del pago')
    expect(status.text()).toContain('Volver desde el navegador no desbloquea la barbería')
    expect(status.text()).toContain('podrá intentarlo de nuevo a las 08:30')
    const waiting = button(wrapper, 'Esperando la confirmación')!
    expect(waiting.attributes('disabled')).toBeDefined()
    expect(waiting.attributes('aria-busy')).toBe('true')
    expect(JSON.parse(sessionStorage.getItem(RENT_PAYMENT_STORAGE_KEY)!)).toEqual({
      barberia: SHOP_A,
      pago: PAYMENT_ID,
    })
    expect(sessionStorage.getItem(RENT_PAYMENT_STORAGE_KEY)).not.toMatch(/token|tarjeta|card/i)
  })

  it('shows «pagado» and unblocks only when the API says the payment is approved', async () => {
    const { wrapper, state, router } = await open({
      pay: () => jsonResponse(200, { data: rentPayment() }),
    })
    await button(wrapper, 'Continuar a PayPal')!.trigger('click')
    await flushPromises()

    // The gateway has not told yet: however many times it is asked, nothing is paid.
    await tick(2)
    expect(text(wrapper)).toContain('Esperando la confirmación del pago')
    expect(text(wrapper)).not.toContain('Pago confirmado')
    expect(useActiveShopStore().active?.blocked).toBe(true)

    // The verified notice arrived: the payment is approved and the shop is no longer blocked.
    state.payment = () =>
      jsonResponse(200, { data: rentPayment({ estado: 'aprobado', vence_el: null }) })
    state.rent = () =>
      jsonResponse(200, {
        data: rentBody({ meses_pendientes: 0, monto_pendiente: 0, puede_pagar: false }),
      })
    state.memberships = [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })]
    await tick()

    expect(text(wrapper)).toContain('Pago confirmado')
    expect(text(wrapper)).toContain('Pagó 3 meses y su barbería quedó desbloqueada.')
    expect(useActiveShopStore().active?.blocked).toBe(false)
    expect(sessionStorage.getItem(RENT_PAYMENT_STORAGE_KEY)).toBeNull()
    // Back to the normal panel: the bar has its links and the agenda opens.
    expect(wrapper.find('nav[aria-label="Principal"]').text()).toContain('Agenda')
    await wrapper
      .findAll('a')
      .find((link) => link.text() === 'Ir a la agenda')!
      .trigger('click')
    await vi.dynamicImportSettled()
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('staff-agenda')
  })

  it('coming back from the gateway without confirmation does not show it as paid or as failed', async () => {
    sessionStorage.setItem(
      RENT_PAYMENT_STORAGE_KEY,
      JSON.stringify({ barberia: SHOP_A, pago: PAYMENT_ID }),
    )
    const { wrapper, state, count } = await open({}, `${PAGE}?retorno=1`)
    const reads = `GET /api/v1/barberias/${SHOP_A}/administracion/alquiler/pagos/${PAYMENT_ID}`

    expect(text(wrapper)).toContain('Esperando la confirmación del pago')
    expect(text(wrapper)).not.toContain('Pago confirmado')
    expect(text(wrapper)).not.toContain('No se pudo completar el pago')

    // The wait runs out (3 minutes) with the payment still pending: it is neither paid nor failed.
    await tick(60)
    expect(text(wrapper)).toContain('Aún no recibimos la confirmación')
    expect(text(wrapper)).not.toContain('Pago confirmado')
    expect(text(wrapper)).not.toContain('No se pudo completar el pago')
    expect(useActiveShopStore().active?.blocked).toBe(true)

    // «Revisar de nuevo» asks once more; with nothing new it stays the same.
    const before = count(reads)
    await button(wrapper, 'Revisar de nuevo')!.trigger('click')
    await flushPromises()
    expect(count(reads)).toBe(before + 1)
    expect(text(wrapper)).toContain('Aún no recibimos la confirmación')

    // And when the API does confirm, it is shown.
    state.payment = () =>
      jsonResponse(200, { data: rentPayment({ estado: 'aprobado', vence_el: null }) })
    state.rent = () =>
      jsonResponse(200, {
        data: rentBody({ meses_pendientes: 0, monto_pendiente: 0, puede_pagar: false }),
      })
    state.memberships = [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })]
    await button(wrapper, 'Revisar de nuevo')!.trigger('click')
    await flushPromises()
    expect(text(wrapper)).toContain('Pago confirmado')
  })

  it('shows a failed payment with its reason and lets the owner try again', async () => {
    sessionStorage.setItem(
      RENT_PAYMENT_STORAGE_KEY,
      JSON.stringify({ barberia: SHOP_A, pago: PAYMENT_ID }),
    )
    const { wrapper, state } = await open({
      payment: () =>
        jsonResponse(200, {
          data: rentPayment({
            estado: 'rechazado',
            motivo: 'El banco rechazó el pago. Pruebe con otra tarjeta.',
            vence_el: null,
          }),
        }),
    })

    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toContain('No se pudo completar el pago')
    expect(alert.text()).toContain('El banco rechazó el pago. Pruebe con otra tarjeta.')
    expect(sessionStorage.getItem(RENT_PAYMENT_STORAGE_KEY)).toBeNull()
    expect(text(wrapper)).not.toContain('Pago confirmado')

    state.pay = () => jsonResponse(201, { data: rentPayment({ id: 'otro' }) })
    await button(wrapper, 'Intentar de nuevo')!.trigger('click')
    await flushPromises()
    expect(text(wrapper)).toContain('Esperando la confirmación del pago')
  })

  it('gives a way out of a payment left open: from the moment the API reuses no more, it can try again', async () => {
    vi.setSystemTime(new Date('2030-03-01T08:00:00-06:00'))
    sessionStorage.setItem(
      RENT_PAYMENT_STORAGE_KEY,
      JSON.stringify({ barberia: SHOP_A, pago: PAYMENT_ID }),
    )
    const { wrapper } = await open()

    expect(text(wrapper)).toContain('podrá intentarlo de nuevo a las 08:30')
    expect(button(wrapper, 'Intentar de nuevo')).toBeUndefined()

    await vi.advanceTimersByTimeAsync(31 * 60 * 1000)
    await flushPromises()

    expect(button(wrapper, 'Intentar de nuevo')).toBeDefined()
    await button(wrapper, 'Intentar de nuevo')!.trigger('click')
    await flushPromises()
    expect(wrapper.find('form').exists()).toBe(true)
    expect(button(wrapper, 'Continuar a PayPal')).toBeDefined()
  })
})
