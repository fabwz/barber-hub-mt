import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import App from '@/App.vue'
import { jsonResponse } from '../helpers/http'
import { mountView } from '../helpers/mountView'
import { OPERATOR, platformApi } from '../helpers/platform'

beforeEach(() => sessionStorage.clear())
afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

async function signIn(account: Record<string, unknown>) {
  platformApi({
    override: (request) => {
      const path = new URL(request.url).pathname
      if (request.method === 'POST' && path === '/api/v1/tokens') {
        return jsonResponse(201, { data: { token: 'tok' } })
      }
      if (path === '/api/v1/cuenta') return jsonResponse(200, { data: account })
      return undefined
    },
  })
  const { wrapper, router } = await mountView(App, '/ingresar')
  await wrapper.get('input[type="email"]').setValue(OPERATOR.correo)
  await wrapper.get('input[type="password"]').setValue('Secreta1!')
  await wrapper.get('form').trigger('submit')
  await vi.waitFor(() => expect(router.currentRoute.value.name).not.toBe('login'))
  await flushPromises()
  return { wrapper, router }
}

describe('signing in as a platform operator (RF-55)', () => {
  it('goes to their own frame, with no selection of a barbershop', async () => {
    const { wrapper, router } = await signIn(OPERATOR)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('platform-shops'))
    expect(wrapper.find('[data-testid="platform-label"]').exists()).toBe(true)
    expect(wrapper.text()).not.toContain('Elija una barbería')
  })

  it('with a temporary password can only change it', async () => {
    const { router } = await signIn({ ...OPERATOR, contrasena_temporal: true })

    expect(router.currentRoute.value.name).toBe('password-change')
  })
})
