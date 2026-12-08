import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import App from '@/App.vue'
import ClientNavbar from '@/components/ClientNavbar.vue'
import StaffNavbar from '@/components/StaffNavbar.vue'
import AccountView from '@/views/AccountView.vue'
import { SESSION_STORAGE_KEY } from '@/stores/session'
import { accountHandler, signIn } from '../helpers/account'
import { mountView } from '../helpers/mountView'
import { OPERATOR, platformApi, signInOperator } from '../helpers/platform'
import { mockFetch } from '../helpers/http'
import { OWNER_SHOP, SHOP_A, staffHandler } from '../helpers/staff'

beforeEach(() => sessionStorage.clear())
afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

function linkTargets(wrapper: {
  findAll: (selector: string) => Array<{ attributes: (n: string) => string | undefined }>
}) {
  return wrapper.findAll('a').map((link) => link.attributes('href') ?? '')
}

describe('the frame of the platform operator (lámina 46)', () => {
  it('shows the strip, the «Plataforma» label and only Barberías and Mi cuenta', async () => {
    signInOperator()
    platformApi()
    const { wrapper } = await mountView(App, '/plataforma/barberias', [], { operator: true })
    await flushPromises()

    expect(wrapper.find('[data-testid="platform-strip"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="platform-label"]').text()).toBe('Operador')
    const nav = wrapper.get('nav[aria-label="Principal"]')
    expect(nav.findAll('a').map((link) => link.text())).toEqual(['Barberías', 'Mi cuenta'])
    expect(nav.get('a[aria-current="page"]').text()).toBe('Barberías')
    // No shop selector, no staff or customer links.
    expect(wrapper.text()).not.toMatch(
      /Cambiar de barbería|Agenda|Servicios|Mis reservas|Mi perfil/,
    )
    expect(wrapper.findAll('main')).toHaveLength(1)
  })

  it('opens the menu of the account with «Mi cuenta» and «Cerrar sesión»', async () => {
    signInOperator()
    platformApi()
    const { wrapper } = await mountView(App, '/plataforma/barberias', [], { operator: true })
    await flushPromises()

    expect(wrapper.text()).toContain('Barberías')
    await wrapper.findAll('button[aria-expanded]')[0]!.trigger('click')

    expect(wrapper.text()).toContain('Sesión iniciada')
    expect(wrapper.text()).toContain('Cerrar sesión')
    expect(wrapper.findAll('a').some((link) => link.text() === 'Mi cuenta')).toBe(true)
  })

  it('«Cerrar sesión» revokes the token, clears the session and ends at the sign-in page', async () => {
    signInOperator()
    const { calls } = platformApi({
      override: (request) =>
        request.method === 'DELETE' ? new Response(null, { status: 204 }) : undefined,
    })
    const { wrapper, router } = await mountView(App, '/plataforma/barberias', [], {
      operator: true,
    })
    await flushPromises()
    await wrapper.findAll('button[aria-expanded]')[0]!.trigger('click')

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Cerrar sesión')!
      .trigger('click')
    await flushPromises()

    expect(calls).toContain('DELETE /api/v1/tokens/actual')
    expect(sessionStorage.getItem(SESSION_STORAGE_KEY)).toBeNull()
    await vi.waitFor(() => expect(router.currentRoute.value.path).toBe('/ingresar'))
  })

  it('a person who is not an operator reads «acceso denegado» and none of the operator links', async () => {
    signIn('laura.brenes@correo.cr')
    platformApi({ operator: false })
    const { wrapper } = await mountView(App, '/plataforma/barberias')
    await flushPromises()

    expect(wrapper.get('[data-testid="platform-denied"]').text()).toContain(
      'Esta sección es solo para el operador de plataforma',
    )
    expect(wrapper.find('[data-testid="platform-label"]').exists()).toBe(false)
    expect(linkTargets(wrapper).some((href) => href.startsWith('/plataforma'))).toBe(false)
  })

  it('«Mi cuenta» of the operator wears their bar and has no «Avisos» section', async () => {
    signInOperator()
    accountHandler({ account: OPERATOR })
    const { wrapper } = await mountView(AccountView, '/cuenta/datos', [], { operator: true })
    await flushPromises()

    expect(wrapper.find('[data-testid="platform-label"]').exists()).toBe(true)
    const sections = wrapper.get('nav[aria-label="Mi cuenta"]').findAll('a')
    expect(sections.map((link) => link.text())).toEqual(['Datos', 'Seguridad', 'Apariencia'])
  })
})

describe('no navigation of another role shows a link of the operator', () => {
  it('the customer bar', async () => {
    signIn('laura.brenes@correo.cr')
    accountHandler()
    const { wrapper } = await mountView(ClientNavbar, '/barberias')
    await wrapper.findAll('button[aria-expanded]')[0]!.trigger('click')

    expect(wrapper.text()).not.toContain('Operador')
    expect(linkTargets(wrapper).some((href) => href.includes('plataforma'))).toBe(false)
  })

  it('the bar of the owner', async () => {
    signIn('laura.brenes@correo.cr')
    mockFetch(staffHandler([OWNER_SHOP]))
    const { wrapper } = await mountView(StaffNavbar, `/barberias/${SHOP_A}/agenda`)
    await flushPromises()
    await wrapper.findAll('button[aria-expanded]')[0]!.trigger('click')

    expect(wrapper.text()).not.toContain('Operador')
    expect(linkTargets(wrapper).some((href) => href.includes('plataforma'))).toBe(false)
  })

  it('«Mi cuenta» of a customer and of an owner', async () => {
    signIn('laura.brenes@correo.cr')
    accountHandler()
    const { wrapper } = await mountView(AccountView, '/cuenta/datos')
    await flushPromises()

    expect(wrapper.find('[data-testid="platform-label"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Operador')
  })
})
