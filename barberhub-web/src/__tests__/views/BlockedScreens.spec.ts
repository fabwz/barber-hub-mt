import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import PaymentReturnView from '@/views/PaymentReturnView.vue'
import ShopBlockedView from '@/views/ShopBlockedView.vue'
import StaffBlockedView from '@/views/StaffBlockedView.vue'
import MyBookingsView from '@/views/MyBookingsView.vue'
import BookingDetailView from '@/views/BookingDetailView.vue'
import WaitlistOfferCard from '@/components/WaitlistOfferCard.vue'
import { RENT_PAYMENT_STORAGE_KEY } from '@/composables/useRentPayment'
import { signIn } from '../helpers/account'
import {
  PAYMENT_ID,
  PURA,
  SHOP_A,
  SHOP_B,
  blockedMembership,
  blockedProblem,
} from '../helpers/blocked'
import { jsonResponse, mockFetch, pathOf, problem } from '../helpers/http'
import { mountView } from '../helpers/mountView'
import {
  DETAIL_ID,
  DETAIL_PAGE,
  LIST_PAGE,
  detailed,
  listed,
  mockBookingsFetch,
  page,
} from '../helpers/myBookings'
import { offer } from '../helpers/offers'
import { SHOP } from '../helpers/shop'

const mounted: VueWrapper[] = []
const LINK = '/b/pura-navaja/no-disponible'

/** The link of a blocked shop answers 409 with its name and city; the list of the person tells their role and activity. */
function linkFetch(memberships: unknown[], link: () => Response = () => blockedProblem(PURA)) {
  return mockFetch((request) => {
    const route = pathOf(request)
    if (route === 'GET /api/v1/enlaces/pura-navaja') return link()
    if (route === 'GET /api/v1/mis-barberias') return jsonResponse(200, { data: memberships })
    return problem(404)
  })
}

const customer = (activity: boolean | null) => [
  blockedMembership(SHOP.id, 'Pura Navaja', 'cliente', { tiene_actividad: activity }),
]

async function open(view: Parameters<typeof mountView>[0], path: string) {
  const result = await mountView(view, path)
  mounted.push(result.wrapper)
  await flushPromises()
  return result
}

beforeEach(() => {
  sessionStorage.clear()
  signIn()
})
afterEach(() => {
  for (const view of mounted.splice(0)) view.unmount()
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('ShopBlockedView, the customer before a blocked shop (lámina 50)', () => {
  it('says the shop is not available and, with reservations, bonos or lines, offers «Mis reservas»', async () => {
    linkFetch(customer(true))
    const { wrapper } = await open(ShopBlockedView, LINK)

    expect(wrapper.find('h1').text()).toBe('Esta barbería no está disponible en este momento')
    expect(wrapper.text()).toContain('Pura Navaja')
    expect(wrapper.text()).toContain('Ciudad Quesada')
    expect(wrapper.text()).toContain(
      'Para administrar tus reservas actuales con esta barbería ingresa a:',
    )
    const access = wrapper.findAll('a').find((link) => link.text() === 'Mis reservas')!
    expect(access.attributes('href')).toBe('/b/pura-navaja/mis-reservas')
  })

  it('without anything there it only says so: no access', async () => {
    linkFetch(customer(false))
    const { wrapper } = await open(ShopBlockedView, LINK)

    expect(wrapper.find('h1').text()).toBe('Esta barbería no está disponible en este momento')
    expect(wrapper.text()).not.toContain('Mis reservas')
    expect(wrapper.text()).not.toContain('Para administrar')
  })

  it('does the same for someone with no session and no role, and asks nothing of their shops', async () => {
    sessionStorage.clear()
    const mock = linkFetch([])
    const { wrapper } = await open(ShopBlockedView, LINK)

    expect(wrapper.find('h1').text()).toBe('Esta barbería no está disponible en este momento')
    expect(wrapper.text()).not.toContain('Mis reservas')
    expect(
      mock.mock.calls.some(([request]) => pathOf(request) === 'GET /api/v1/mis-barberias'),
    ).toBe(false)
  })

  it('has its loading state and its error with «Reintentar»', async () => {
    let fail = true
    linkFetch(customer(true), () => (fail ? problem(500) : blockedProblem(PURA)))
    const { wrapper } = await mountView(ShopBlockedView, LINK)
    mounted.push(wrapper)
    expect(wrapper.find('main').attributes('aria-busy')).toBe('true')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toContain('No pudimos cargar la barbería')
    expect(wrapper.text()).toContain('Revisa tu conexión e inténtalo de nuevo.')
    fail = false
    await wrapper
      .findAll('button')
      .find((item) => item.text() === 'Reintentar')!
      .trigger('click')
    await flushPromises()
    expect(wrapper.find('h1').text()).toBe('Esta barbería no está disponible en este momento')
  })

  it('returns to the shop when it works again, and sends the staff of the shop to their own screen', async () => {
    linkFetch(customer(true), () => jsonResponse(200, { data: SHOP }))
    const back = await open(ShopBlockedView, LINK)
    await vi.dynamicImportSettled()
    await flushPromises()
    expect(back.router.currentRoute.value.name).toBe('shop')

    linkFetch([blockedMembership(SHOP_A, 'Pura Navaja', 'dueno')])
    const owner = await open(ShopBlockedView, LINK)
    await vi.dynamicImportSettled()
    await flushPromises()
    expect(owner.router.currentRoute.value.name).toBe('staff-rent')
  })
})

describe('StaffBlockedView, the collaborator before a blocked shop (lámina 51)', () => {
  const fadeLab = blockedMembership(SHOP_B, 'Fade Lab', 'colaborador')

  it('says they reach nothing of the shop, with the stable error type', async () => {
    mockFetch(() => jsonResponse(200, { data: [fadeLab] }))
    const { wrapper } = await open(StaffBlockedView, `/barberias/${SHOP_B}/bloqueada`)

    expect(wrapper.find('h1').text()).toBe('Fade Lab está bloqueada')
    expect(wrapper.text()).toContain(
      'Por ahora no puede acceder a nada de esta barbería: ni a la agenda ni a sus datos.',
    )
    expect(wrapper.text()).toContain('Consulte con el dueño de la barbería.')
    expect(wrapper.text()).toContain('Tipo de error: barberia-bloqueada')
    expect(wrapper.text()).not.toContain('Cambiar barbería')
  })

  it('offers to change shop when the person has a role in another one', async () => {
    mockFetch(() =>
      jsonResponse(200, {
        data: [fadeLab, blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })],
      }),
    )
    const { wrapper } = await open(StaffBlockedView, `/barberias/${SHOP_B}/bloqueada`)

    expect(wrapper.text()).toContain('Puede entrar a otra barbería donde tenga un rol.')
    expect(
      wrapper
        .findAll('a')
        .find((link) => link.text() === 'Cambiar barbería')!
        .attributes('href'),
    ).toBe('/negocios')
  })
})

describe('«Mis reservas» of a blocked shop (PL-08, PL-09)', () => {
  function blockedBookings(handlers: Parameters<typeof mockBookingsFetch>[0] = {}) {
    const mock = mockBookingsFetch(handlers)
    const base = mock.fetchMock.getMockImplementation()!
    vi.stubGlobal(
      'fetch',
      vi.fn(async (request: Request) => {
        const route = pathOf(request)
        if (route === 'GET /api/v1/enlaces/pura-navaja') return blockedProblem(PURA)
        if (route === 'GET /api/v1/mis-barberias')
          return jsonResponse(200, { data: customer(true) })
        return base(request)
      }),
    )
  }

  it('shows the reservations without a generic error, and «Continuar al pago» disabled with its explanation', async () => {
    blockedBookings({
      list: () => jsonResponse(200, page([listed({ estado: 'temporal', monto_a_pagar: 5000 })])),
    })
    const { wrapper, router } = await open(MyBookingsView, LIST_PAGE)

    expect(router.currentRoute.value.name).toBe('my-bookings')
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Corte + barba')
    expect(wrapper.text()).toContain('Esta barbería no está disponible en este momento.')
    const pay = wrapper.findAll('button').find((item) => item.text() === 'Continuar al pago')!
    expect(pay.attributes('disabled')).toBeDefined()
    expect(wrapper.find(`#${pay.attributes('aria-describedby')}`).text()).toContain(
      'reservar, comprar o pagar no está disponible',
    )
    expect(wrapper.findAll('a').some((link) => link.text() === 'Continuar al pago')).toBe(false)
    expect(wrapper.findAll('a').map((link) => link.text())).toEqual(
      expect.arrayContaining(['Mis filas', 'Mis bonos']),
    )
  })

  it('lets the customer see and cancel a reservation, and shows «Reprogramar» disabled', async () => {
    blockedBookings({ detail: () => jsonResponse(200, { data: detailed() }) })
    const { wrapper } = await open(BookingDetailView, DETAIL_PAGE)

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(
      'Puede ver y cancelar su reserva; reprogramarla o pagarla no está disponible.',
    )
    const reschedule = wrapper.findAll('button').find((item) => item.text() === 'Reprogramar')!
    const cancel = wrapper.findAll('button').find((item) => item.text() === 'Cancelar')!
    expect(reschedule.attributes('disabled')).toBeDefined()
    expect(reschedule.attributes('aria-describedby')).toBe('blocked-explanation')
    expect(cancel.attributes('disabled')).toBeUndefined()
  })

  it('does not offer to accept an offer of a blocked shop, and still lets the customer reject it', () => {
    const card = mount(WaitlistOfferCard, {
      props: { offer: offer(), phase: 'open', acceptBlocked: true, serviceName: 'Corte clásico' },
    })

    const accept = card.findAll('button').find((item) => item.text() === 'Aceptar')!
    const reject = card.findAll('button').find((item) => item.text() === 'Rechazar')!
    expect(accept.attributes('disabled')).toBeDefined()
    expect(reject.attributes('disabled')).toBeUndefined()
    card.unmount()
  })
})

describe('the return from the gateway of the rent', () => {
  it('goes back to «Alquiler», which asks the API; the address says nothing of the payment', async () => {
    sessionStorage.setItem(
      RENT_PAYMENT_STORAGE_KEY,
      JSON.stringify({ barberia: SHOP_A, pago: PAYMENT_ID }),
    )
    mockFetch(() =>
      jsonResponse(200, {
        data: [blockedMembership(SHOP_A, 'Pura Navaja', 'dueno', { bloqueada: false })],
      }),
    )
    const { router } = await open(PaymentReturnView, '/pago/retorno?estado=aprobado')
    await vi.dynamicImportSettled()
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('staff-rent')
    expect(router.currentRoute.value.params.barberia).toBe(SHOP_A)
    expect(router.currentRoute.value.query.retorno).toBe('1')
    expect(DETAIL_ID).toBeTruthy()
  })
})
