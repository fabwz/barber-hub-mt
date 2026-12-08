import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import App from '@/App.vue'
import { jsonResponse, mockFetch, problem } from '../helpers/http'
import { mountView } from '../helpers/mountView'
import { DON_CANO, platformApi, signInOperator } from '../helpers/platform'

beforeEach(() => {
  sessionStorage.clear()
  signInOperator()
})
afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

async function open(id: string = DON_CANO.id) {
  const mounted = await mountView(App, `/plataforma/barberias/${id}`, [], { operator: true })
  await flushPromises()
  return mounted
}

describe('PlatformShopDetailView (lámina 48)', () => {
  it('shows the data of the barbershop and of its owner', async () => {
    platformApi()
    const { wrapper } = await open()

    expect(wrapper.get('h1').text()).toBe('Barbería Don Cano')
    const barbershop = wrapper.get('section[aria-labelledby="shop-data"]')
    expect(barbershop.text()).toContain('Barbería Don Cano')
    expect(barbershop.text()).toContain('San Ramón')
    expect(barbershop.text()).toContain('/b/don-cano')
    expect(barbershop.text()).toContain('Bloqueada')
    const owner = wrapper.get('section[aria-labelledby="owner-data"]')
    expect(owner.text()).toContain('Carlos Cano')
    expect(owner.text()).toContain('carlos.cano@correo.cr')
    expect(owner.text()).toContain('86307712')
    // The barbershop has no phone here (PL-03), and nothing of its operation.
    expect(barbershop.text()).not.toContain('Teléfono')
    expect(wrapper.text()).toContain('no son visibles para el operador')
    const back = wrapper.findAll('a').find((link) => link.text().includes('Volver a Barberías'))
    expect(back?.attributes('href')).toBe('/plataforma/barberias')
  })

  it('shows the pending months and the installments with their due date, amount and status', async () => {
    platformApi()
    const { wrapper } = await open()

    expect(wrapper.get('[data-testid="pending-months"]').text()).toBe('3')
    const rows = wrapper.get('[data-testid="rent"] table').findAll('tbody tr')
    expect(rows.map((row) => row.findAll('td').map((cell) => cell.text()))).toEqual([
      ['10 nov 2026', '₡25.000', 'Pendiente'],
      ['10 oct 2026', '₡25.000', 'Pendiente'],
      ['10 sep 2026', '₡25.000', 'Pendiente'],
      ['10 ago 2026', '₡25.000', 'Pendiente'],
      ['10 jul 2026', '₡25.000', 'Pagada'],
    ])
    expect(wrapper.text()).toContain(
      'Solo las cuotas vencidas sin pagar cuentan como meses pendientes.',
    )
  })

  it('a pending installment that is not due yet reads «Pendiente» with its date and is not a pending month', async () => {
    platformApi({
      shops: [{ ...DON_CANO, meses_pendientes: 0 }],
      installments: [
        { vence: '2099-01-10', monto: 25000, estado: 'pendiente' },
        { vence: '2026-10-10', monto: 25000, estado: 'pagada' },
      ],
    })
    const { wrapper } = await open()

    expect(wrapper.get('[data-testid="pending-months"]').text()).toBe('0')
    const rows = wrapper.get('[data-testid="rent"] table').findAll('tbody tr')
    expect(rows[0]!.findAll('td').map((cell) => cell.text())).toEqual([
      '10 ene 2099',
      '₡25.000',
      'Pendiente',
    ])
    expect(rows[1]!.text()).toContain('Pagada')
  })

  it('drops an installment that does not have the shape of the contract instead of showing it', async () => {
    platformApi({
      installments: [
        { vence: '2026-11-10', monto: 25000, estado: 'pendiente' },
        { vence: 'mañana', monto: 25000, estado: 'pendiente' },
        { vence: '2026-10-10', monto: '25000', estado: 'pagada' },
        { vence: '2026-09-10', monto: 25000, estado: 'perdonada' },
        null,
      ],
    })
    const { wrapper } = await open()

    const rows = wrapper.get('[data-testid="rent"] table').findAll('tbody tr')
    expect(rows).toHaveLength(1)
    expect(rows[0]!.text()).toContain('10 nov 2026')
  })

  it('shows a skeleton while it loads', async () => {
    mockFetch((request) =>
      new URL(request.url).pathname.endsWith('/cuenta')
        ? jsonResponse(200, { data: { operador_de_plataforma: true, contrasena_temporal: false } })
        : new Promise<Response>(() => {}),
    )
    const { wrapper } = await mountView(App, `/plataforma/barberias/${DON_CANO.id}`, [], {
      operator: true,
    })
    await flushPromises()

    expect(wrapper.find('[data-testid="shop-skeleton"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Cargando la barbería')
    expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true)
  })

  it('shows the shared error with a retry', async () => {
    let online = false
    platformApi({
      override: (request) =>
        !online && request.url.includes(`/plataforma/barberias/${DON_CANO.id}`)
          ? problem(500)
          : undefined,
    })
    const { wrapper } = await open()

    const alert = wrapper.get('[role="alert"]')
    expect(alert.text()).toContain('No pudimos cargar la barbería')

    online = true
    await alert.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.get('h1').text()).toBe('Barbería Don Cano')
  })

  it('a barbershop that does not exist says so and leads back to the list', async () => {
    platformApi()
    const { wrapper } = await open('0190b1f0-0000-7000-8000-00000000ffff')

    expect(wrapper.text()).toContain('No encontramos esta barbería')
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(
      wrapper.findAll('a').some((link) => link.attributes('href') === '/plataforma/barberias'),
    ).toBe(true)
  })

  it('a 403 `prohibido` shows «acceso denegado»', async () => {
    platformApi({
      override: (request) =>
        request.url.includes(`/plataforma/barberias/${DON_CANO.id}`)
          ? problem(403, { type: 'prohibido' })
          : undefined,
    })
    const { wrapper } = await open()

    expect(wrapper.find('[data-testid="platform-denied"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="rent"]').exists()).toBe(false)
  })
})
