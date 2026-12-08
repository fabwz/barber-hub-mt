import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import App from '@/App.vue'
import { jsonResponse, mockFetch, problem } from '../helpers/http'
import { mountView } from '../helpers/mountView'
import { DEFAULT_SHOPS, DON_CANO, platformApi, signInOperator } from '../helpers/platform'

beforeEach(() => {
  sessionStorage.clear()
  signInOperator()
})
afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
  document.body.innerHTML = ''
})

async function open() {
  const mounted = await mountView(App, '/plataforma/barberias', [], { operator: true })
  await flushPromises()
  return mounted
}

const listCalls = (calls: string[]) =>
  calls.filter((call) => call.startsWith('GET /api/v1/plataforma/barberias'))

describe('PlatformShopsView (lámina 47)', () => {
  it('lists every barbershop in a table with name, city, link, status, owner and pending months', async () => {
    platformApi()
    const { wrapper } = await open()

    expect(wrapper.get('h1').text()).toBe('Barberías')
    const table = wrapper.get('[data-testid="shops-table"] table')
    expect(table.findAll('th[scope="col"]').map((cell) => cell.text())).toEqual([
      'Barbería',
      'Enlace',
      'Estado',
      'Dueño',
      'Meses pendientes',
    ])
    const rows = table.findAll('tbody tr')
    expect(rows).toHaveLength(3)
    const blocked = rows[2]!
    expect(blocked.text()).toContain('Barbería Don Cano')
    expect(blocked.text()).toContain('San Ramón')
    expect(blocked.text()).toContain('/b/don-cano')
    expect(blocked.text()).toContain('Bloqueada')
    expect(blocked.text()).toContain('Carlos Cano')
    expect(blocked.text()).toContain('carlos.cano@correo.cr')
    expect(blocked.text()).toContain('86307712')
    expect(blocked.findAll('td').at(-1)!.text()).toBe('3')
    expect(rows[0]!.text()).toContain('Activa')
    // The name leads to the detail of that barbershop.
    expect(blocked.get('a').attributes('href')).toBe(`/plataforma/barberias/${DON_CANO.id}`)
  })

  it('shows one card per barbershop for the phone, with the same data', async () => {
    platformApi()
    const { wrapper } = await open()

    const cards = wrapper.get('[data-testid="shops-cards"]').findAll('li')
    expect(cards).toHaveLength(3)
    expect(cards[2]!.text()).toContain('Barbería Don Cano')
    expect(cards[2]!.text()).toContain('San Ramón · /b/don-cano')
    expect(cards[2]!.text()).toContain('Bloqueada')
    expect(cards[2]!.text()).toContain('carlos.cano@correo.cr')
    expect(cards[2]!.text()).toContain('Meses pendientes: 3')
  })

  it('filters by status: the filter asks the API for `estado`', async () => {
    const api = platformApi()
    const { wrapper } = await open()

    const blockedOption = wrapper
      .findAll('[role="radio"]')
      .find((radio) => radio.text() === 'Bloqueadas')!
    await blockedOption.trigger('click')
    await flushPromises()

    expect(listCalls(api.calls).at(-1)).toBe('GET /api/v1/plataforma/barberias?estado=bloqueada')
    const names = wrapper
      .get('[data-testid="shops-table"]')
      .findAll('tbody tr')
      .map((row) => row.get('a').text())
    expect(names).toEqual(['Barbería Don Cano'])
  })

  it('searches by name after a pause in the typing, and the empty state is not an error', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const api = platformApi()
    const { wrapper } = await open()

    const field = wrapper.get('input[role="searchbox"]')
    expect(field.attributes('aria-label')).toBe('Buscar barbería por nombre')
    await field.setValue('fade')
    expect(listCalls(api.calls)).toHaveLength(1)
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()

    expect(listCalls(api.calls).at(-1)).toBe('GET /api/v1/plataforma/barberias?buscar=fade')
    expect(wrapper.get('[data-testid="shops-table"]').findAll('tbody tr')).toHaveLength(1)

    await field.setValue('navaja azul')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()

    // A search with no results is an empty state: no alert, and the controls stay to change the criteria.
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="shops-no-matches"]').text()).toContain(
      'Ninguna barbería coincide',
    )
    expect(wrapper.get('[data-testid="shops-no-matches"]').text()).toContain(
      'No hay barberías que coincidan con «navaja azul». Pruebe con otro nombre.',
    )
    expect(wrapper.find('input[role="searchbox"]').exists()).toBe(true)
  })

  it('an empty filter names the state and the search, and «Quitar filtros» brings everything back', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const api = platformApi()
    const { wrapper } = await open()

    await wrapper
      .findAll('[role="radio"]')
      .find((radio) => radio.text() === 'Bloqueadas')!
      .trigger('click')
    await flushPromises()
    await wrapper.get('input[role="searchbox"]').setValue('navaja azul')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()

    const empty = wrapper.get('[data-testid="shops-no-matches"]')
    expect(empty.text()).toContain(
      'No hay barberías bloqueadas que coincidan con «navaja azul». Pruebe con otro nombre o quite el filtro de estado.',
    )
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)

    await empty.get('button').trigger('click')
    await flushPromises()

    expect(listCalls(api.calls).at(-1)).toBe('GET /api/v1/plataforma/barberias')
    expect(wrapper.get('[data-testid="shops-table"]').findAll('tbody tr')).toHaveLength(3)
    expect((wrapper.get('input[role="searchbox"]').element as HTMLInputElement).value).toBe('')
  })

  it('announces the count to a screen reader when the list loads', async () => {
    platformApi()
    const { wrapper } = await open()

    expect(wrapper.get('main p[role="status"]').text()).toBe('3 barberías.')
  })

  it('with no barbershops registered, says so and offers to register the first', async () => {
    platformApi({ shops: [] })
    const { wrapper } = await open()

    expect(wrapper.text()).toContain('Aún no hay barberías registradas')
    expect(wrapper.text()).toContain(
      'Cuando registre la primera, aparecerá aquí con su dueño y su alquiler.',
    )
    expect(wrapper.find('input[role="searchbox"]').exists()).toBe(false)
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })

  it('shows a skeleton while it loads and keeps the controls', async () => {
    mockFetch((request) =>
      new URL(request.url).pathname.endsWith('/cuenta')
        ? jsonResponse(200, { data: { operador_de_plataforma: true, contrasena_temporal: false } })
        : new Promise<Response>(() => {}),
    )
    const { wrapper } = await mountView(App, '/plataforma/barberias', [], { operator: true })
    await flushPromises()

    expect(wrapper.find('[data-testid="shops-skeleton"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Cargando las barberías')
    expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="shops-table"]').exists()).toBe(false)
  })

  it('shows the shared error with a retry that loads the list again', async () => {
    let online = false
    platformApi({
      override: (request) =>
        !online && request.url.includes('/plataforma/barberias') ? problem(500) : undefined,
    })
    const { wrapper } = await open()

    const alert = wrapper.get('[role="alert"]')
    expect(alert.text()).toContain('No pudimos cargar las barberías')
    expect(alert.text()).toContain('Revise su conexión e inténtelo de nuevo.')
    // A failed load is not «no results».
    expect(wrapper.text()).not.toContain('Ninguna barbería coincide')

    online = true
    await alert.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="shops-table"]').findAll('tbody tr')).toHaveLength(
      DEFAULT_SHOPS.length,
    )
  })

  it('«Registrar barbería» leads to the form with a 44 px target', async () => {
    platformApi()
    const { wrapper } = await open()

    const link = wrapper.findAll('a').find((item) => item.text() === 'Registrar barbería')!
    expect(link.attributes('href')).toBe('/plataforma/barberias/nueva')
    expect(link.classes()).toContain('min-h-11')
  })

  it('a 403 `prohibido` shows «acceso denegado» and no list', async () => {
    platformApi({
      override: (request) =>
        request.url.endsWith('/plataforma/barberias')
          ? problem(403, { type: 'prohibido' })
          : undefined,
    })
    const { wrapper } = await open()

    expect(wrapper.find('[data-testid="platform-denied"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="shops-table"]').exists()).toBe(false)
    expect(wrapper.find('input[role="searchbox"]').exists()).toBe(false)
  })
})
