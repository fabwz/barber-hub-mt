import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import { setTemporaryPasswordHandler, setTokenProvider, setUnauthorizedHandler } from '@/api'
import { routes } from '@/router'
import { installGuards } from '@/router/guard'
import { connectSession } from '@/stores/session'
import { accountHandler, signIn } from '../helpers/account'
import { mockFetch } from '../helpers/http'
import { OPERATOR, platformApi, signInOperator } from '../helpers/platform'

function makeRouter() {
  const router = createRouter({ history: createMemoryHistory(), routes })
  installGuards(router)
  connectSession(router)
  return router
}

beforeEach(() => {
  sessionStorage.clear()
  setActivePinia(createPinia())
})
afterEach(() => {
  vi.unstubAllGlobals()
  setTokenProvider(() => null)
  setUnauthorizedHandler(() => {})
  setTemporaryPasswordHandler(() => {})
})

describe('route guards: the platform operator (RF-55)', () => {
  it('an operator who opens a screen of a barbershop is taken to their frame', async () => {
    signInOperator()
    platformApi()
    const router = makeRouter()

    for (const path of [
      '/',
      '/negocios',
      '/barberias',
      '/barberias/0190b1f0-0000-7000-8000-0000000000a1/agenda',
      '/barberias/0190b1f0-0000-7000-8000-0000000000a1/servicios',
      '/b/pura-navaja',
      '/b/pura-navaja/mis-reservas',
    ]) {
      await router.push(path)
      expect(router.currentRoute.value.name, path).toBe('platform-shops')
    }
  })

  it('an operator keeps their own screens, «Mi cuenta» and the public pages', async () => {
    signInOperator()
    platformApi()
    const router = makeRouter()

    await router.push('/plataforma/barberias/nueva')
    expect(router.currentRoute.value.name).toBe('platform-shop-new')
    await router.push('/plataforma/barberias/0190b1f0-0000-7000-8000-0000000000a1')
    expect(router.currentRoute.value.name).toBe('platform-shop')
    await router.push('/cuenta/seguridad')
    expect(router.currentRoute.value.name).toBe('account-security')
    await router.push('/terminos')
    expect(router.currentRoute.value.name).toBe('terms')
    await router.push('/plataforma')
    expect(router.currentRoute.value.name).toBe('platform-shops')
  })

  it('the operator has no reminders to choose: «Avisos» leads to «Datos»', async () => {
    signInOperator()
    platformApi()
    const router = makeRouter()

    await router.push('/cuenta/avisos')

    expect(router.currentRoute.value.name).toBe('account-data')
  })

  it('with a temporary password the operator can only change it', async () => {
    signIn(OPERATOR.correo)
    accountHandler({ account: { ...OPERATOR, contrasena_temporal: true } })
    const router = makeRouter()

    await router.push('/plataforma/barberias')
    expect(router.currentRoute.value.name).toBe('password-change')
    await router.push('/cuenta/datos')
    expect(router.currentRoute.value.name).toBe('password-change')
  })

  it('a person who is not an operator may open the address: the screen answers «acceso denegado»', async () => {
    signIn('laura.brenes@correo.cr')
    platformApi({ operator: false })
    const router = makeRouter()

    await router.push('/plataforma/barberias')

    // No redirect: the router does not decide permissions, the API does (403 `prohibido`).
    expect(router.currentRoute.value.name).toBe('platform-shops')
  })

  it('without a session the platform asks to sign in and keeps the destination', async () => {
    mockFetch(() => new Response(null, { status: 401 }))
    const router = makeRouter()

    await router.push('/plataforma/barberias')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/plataforma/barberias')
  })
})
