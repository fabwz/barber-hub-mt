import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import App from '@/App.vue'
import { problem } from '../helpers/http'
import { mountView } from '../helpers/mountView'
import { platformApi, signInOperator } from '../helpers/platform'

const PASSWORD = 'Tj7#kQ9m2Xv'

beforeEach(() => {
  sessionStorage.clear()
  localStorage.clear()
  signInOperator()
})
afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
  document.body.innerHTML = ''
})

async function open() {
  const mounted = await mountView(App, '/plataforma/barberias/nueva', [], { operator: true })
  await flushPromises()
  return mounted
}

type Wrapper = Awaited<ReturnType<typeof open>>['wrapper']

function field(wrapper: Wrapper, label: string, section: 'barbería' | 'dueño') {
  const legend = section === 'barbería' ? 'Datos de la barbería' : 'Datos del dueño'
  const fieldset = wrapper.findAll('fieldset').find((item) => item.get('legend').text() === legend)!
  const input = fieldset
    .findAll('label')
    .find((item) => item.text() === label)!
    .attributes('for')!
  return fieldset.get(`[id="${input}"]`)
}

async function fill(wrapper: Wrapper, email = 'rodrigo.chaves@correo.cr') {
  await field(wrapper, 'Nombre', 'barbería').setValue('Tijera Norte')
  await field(wrapper, 'Ciudad', 'barbería').setValue('San Carlos')
  await field(wrapper, 'Teléfono', 'barbería').setValue('88123456')
  await field(wrapper, 'Nombre completo', 'dueño').setValue('Rodrigo Chaves')
  await field(wrapper, 'Correo electrónico', 'dueño').setValue(email)
  await field(wrapper, 'Teléfono', 'dueño').setValue('87001122')
}

async function submit(wrapper: Wrapper) {
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('PlatformShopFormView (lámina 49)', () => {
  it('shows the empty form with the data of the barbershop and of its owner', async () => {
    platformApi()
    const { wrapper } = await open()

    expect(wrapper.get('h1').text()).toBe('Registrar barbería')
    expect(wrapper.text()).toContain(
      'Registre la barbería y a su dueño. El enlace público se genera solo a partir del nombre.',
    )
    const legends = wrapper.findAll('legend').map((item) => item.text())
    expect(legends).toEqual(['Datos de la barbería', 'Datos del dueño'])
    expect(wrapper.text()).toContain(
      'Si ese correo ya tiene cuenta, se le asigna el rol de dueño y su contraseña no cambia.',
    )
    expect(wrapper.get('button[type="submit"]').text()).toBe('Registrar barbería')
    // The hint is tied to the field of the email.
    const email = field(wrapper, 'Correo electrónico', 'dueño')
    expect(wrapper.get(`[id="${email.attributes('aria-describedby')}"]`).text()).toContain(
      'ya tiene cuenta',
    )
  })

  it('names each field that is empty or wrong, tied to it, focuses the first and sends nothing', async () => {
    const api = platformApi()
    const { wrapper } = await open()

    await submit(wrapper)

    const messages = wrapper.findAll('p.text-danger').map((item) => item.text())
    expect(messages).toEqual([
      'Escriba el nombre de la barbería.',
      'Escriba la ciudad.',
      'Escriba los 8 dígitos del teléfono, por ejemplo 8812-3456.',
      'Escriba el nombre del dueño.',
      'Escriba el correo del dueño, por ejemplo nombre@correo.cr.',
      'Escriba los 8 dígitos del teléfono, por ejemplo 8812-3456.',
    ])
    const name = field(wrapper, 'Nombre', 'barbería')
    expect(name.attributes('aria-invalid')).toBe('true')
    expect(wrapper.get(`[id="${name.attributes('aria-describedby')}"]`).text()).toBe(
      'Escriba el nombre de la barbería.',
    )
    expect(document.activeElement).toBe(name.element)
    expect(api.bodies).toHaveLength(0)
  })

  it('says what a wrong phone and a wrong email lack', async () => {
    platformApi()
    const { wrapper } = await open()
    await fill(wrapper, 'rodrigo.chaves.correo.cr')
    await field(wrapper, 'Teléfono', 'barbería').setValue('8812')
    await field(wrapper, 'Teléfono', 'dueño').setValue('1234')

    await submit(wrapper)

    expect(wrapper.findAll('p.text-danger').map((item) => item.text())).toEqual([
      'El teléfono debe tener 8 dígitos, por ejemplo 8812-3456.',
      'Al correo le falta el @. Escribe, por ejemplo, nombre@correo.cr.',
      'El teléfono debe tener 8 dígitos, por ejemplo 8812-3456.',
    ])
  })

  it('formats the phone while it is typed and sends only its digits', async () => {
    const api = platformApi()
    const { wrapper } = await open()
    const phone = field(wrapper, 'Teléfono', 'barbería')

    await phone.setValue('88123456')
    expect((phone.element as HTMLInputElement).value).toBe('8812-3456')
    await fill(wrapper)
    await submit(wrapper)

    expect(api.bodies).toEqual([
      {
        nombre: 'Tijera Norte',
        ciudad: 'San Carlos',
        telefono: '88123456',
        dueno: {
          nombre: 'Rodrigo Chaves',
          correo: 'rodrigo.chaves@correo.cr',
          telefono: '87001122',
        },
      },
    ])
  })

  it('shows the field errors that the API answers, each next to its field', async () => {
    platformApi({
      override: async (request) =>
        request.method === 'POST'
          ? problem(422, {
              type: 'datos-invalidos',
              detail: 'Hay datos que corregir.',
              errores: {
                nombre: ['El nombre de la barbería es demasiado largo.'],
                'dueno.correo': ['El correo no es válido.'],
              },
            })
          : undefined,
    })
    const { wrapper } = await open()
    await fill(wrapper)

    await submit(wrapper)

    const name = field(wrapper, 'Nombre', 'barbería')
    expect(wrapper.get(`[id="${name.attributes('aria-describedby')}"]`).text()).toBe(
      'El nombre de la barbería es demasiado largo.',
    )
    const email = field(wrapper, 'Correo electrónico', 'dueño')
    expect(email.attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('El correo no es válido.')
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="temporary-password"]').exists()).toBe(false)
  })

  it('an email of an operator (409) is a problem of the email field', async () => {
    platformApi({
      override: (request) =>
        request.method === 'POST'
          ? problem(409, { type: 'conflicto', detail: 'Ese correo es de un operador.' })
          : undefined,
    })
    const { wrapper } = await open()
    await fill(wrapper)

    await submit(wrapper)

    const email = field(wrapper, 'Correo electrónico', 'dueño')
    expect(
      wrapper.get(`[id="${email.attributes('aria-describedby')!.split(' ').at(-1)}"]`).text(),
    ).toBe('Ese correo es de un operador.')
  })

  it('shows «Registrando» while it sends, with the fields blocked', async () => {
    let release: (response: Response) => void = () => {}
    platformApi({
      override: (request) =>
        request.method === 'POST'
          ? new Promise<Response>((resolve) => {
              release = resolve
            })
          : undefined,
    })
    const { wrapper } = await open()
    await fill(wrapper)

    await wrapper.get('form').trigger('submit')
    await flushPromises()

    const button = wrapper.get('button[type="submit"]')
    expect(button.text()).toBe('Registrando…')
    expect(button.attributes('disabled')).toBeDefined()
    expect(
      wrapper.findAll('fieldset').every((item) => item.attributes('disabled') !== undefined),
    ).toBe(true)
    release(new Response(null, { status: 500 }))
    await flushPromises()
  })

  describe('success with an account created', () => {
    async function register() {
      const api = platformApi()
      const mounted = await open()
      await fill(mounted.wrapper)
      await submit(mounted.wrapper)
      return { ...mounted, api }
    }

    it('shows the temporary password once, with the warnings, and the way on', async () => {
      const { wrapper } = await register()

      expect(wrapper.text()).toContain('Barbería registrada')
      expect(wrapper.text()).toContain('Se creó la primera cuota de alquiler.')
      expect(wrapper.get('[data-testid="temporary-password"]').text()).toBe(PASSWORD)
      expect(wrapper.text()).toContain('Contraseña temporal del dueño')
      expect(wrapper.text()).toContain('Se muestra una sola vez')
      expect(wrapper.text()).toContain(
        'No se vuelve a ver al salir de esta pantalla. Entréguesela al dueño: debe cambiarla en su primer ingreso.',
      )
      const summary = wrapper.get('dl').text()
      expect(summary).toContain('Tijera Norte')
      expect(summary).toContain('/b/tijera-norte')
      expect(summary).toContain('Rodrigo Chaves')
      expect(summary).toContain('rodrigo.chaves@correo.cr')
      // The form is gone and the focus is on the result, so it is announced.
      expect(wrapper.find('form').exists()).toBe(false)
      expect(document.activeElement?.id).toBe('registered-title')
      expect(wrapper.findAll('button').map((button) => button.text())).toEqual(
        expect.arrayContaining(['Copiar', 'Ver barbería', 'Registrar otra']),
      )
    })

    it('does not keep the password in the storage, the address or the console', async () => {
      const log = vi.spyOn(console, 'log')
      const warn = vi.spyOn(console, 'warn')
      const error = vi.spyOn(console, 'error')
      const info = vi.spyOn(console, 'info')
      const { wrapper, router } = await register()

      expect(wrapper.get('[data-testid="temporary-password"]').text()).toBe(PASSWORD)
      expect(JSON.stringify({ ...sessionStorage })).not.toContain(PASSWORD)
      expect(JSON.stringify({ ...localStorage })).not.toContain(PASSWORD)
      expect(router.currentRoute.value.fullPath).not.toContain(PASSWORD)
      expect(JSON.stringify(router.currentRoute.value.query)).not.toContain(PASSWORD)
      for (const spy of [log, warn, error, info]) {
        expect(JSON.stringify(spy.mock.calls)).not.toContain(PASSWORD)
      }
    })

    it('copies it, says so to a screen reader, and says it when it cannot', async () => {
      const writeText = vi.fn().mockResolvedValue(undefined)
      vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } })
      const { wrapper } = await register()

      const copy = wrapper.findAll('button').find((button) => button.text() === 'Copiar')!
      expect(copy.attributes('aria-label')).toBe('Copiar contraseña temporal')
      await copy.trigger('click')
      await flushPromises()

      expect(writeText).toHaveBeenCalledWith(PASSWORD)
      const status = wrapper.get('[data-testid="temporary-password-block"] p[role="status"]')
      expect(status.text()).toBe('Contraseña copiada al portapapeles.')
      expect(wrapper.findAll('button').some((button) => button.text() === 'Copiada')).toBe(true)

      writeText.mockRejectedValueOnce(new Error('denied'))
      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Copiada')!
        .trigger('click')
      await flushPromises()
      expect(wrapper.get('[role="alert"]').text()).toContain('No pudimos copiarla')
    })

    it('«Registrar otra» drops the password and gives an empty form', async () => {
      const { wrapper } = await register()

      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Registrar otra')!
        .trigger('click')

      expect(wrapper.html()).not.toContain(PASSWORD)
      expect(wrapper.find('[data-testid="temporary-password"]').exists()).toBe(false)
      expect((field(wrapper, 'Nombre', 'barbería').element as HTMLInputElement).value).toBe('')
      expect(wrapper.find('form').exists()).toBe(true)
    })

    it('leaving the screen drops the password: «Ver barbería» opens the detail and it is nowhere', async () => {
      const { wrapper, router } = await register()

      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Ver barbería')!
        .trigger('click')
      await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('platform-shop'))
      await flushPromises()

      expect(router.currentRoute.value.params.inquilino).toBe(
        '0190b1f0-0000-7000-8000-0000000000b1',
      )
      expect(document.body.innerHTML).not.toContain(PASSWORD)
      expect(router.currentRoute.value.fullPath).not.toContain(PASSWORD)

      // Going back to the form gives a new, empty one: the password is not there.
      await router.push('/plataforma/barberias/nueva')
      await flushPromises()
      expect(document.body.innerHTML).not.toContain(PASSWORD)
      expect(wrapper.find('form').exists()).toBe(true)
    })
  })

  describe('success with an account that already existed', () => {
    it('shows an informative notice, not an error, and no password', async () => {
      const api = platformApi()
      api.withExistingAccount()
      const { wrapper } = await open()
      await fill(wrapper)

      await submit(wrapper)

      expect(wrapper.text()).toContain('Barbería registrada')
      expect(wrapper.text().replace(/\s+/g, ' ')).toContain(
        'El correo ya tenía una cuenta: se le asignó el rol de dueño de esta barbería y su contraseña no cambia.',
      )
      expect(wrapper.get('[role="note"]').exists()).toBe(true)
      expect(wrapper.find('[role="alert"]').exists()).toBe(false)
      expect(wrapper.find('[data-testid="temporary-password"]').exists()).toBe(false)
      expect(wrapper.text()).not.toContain('Se muestra una sola vez')
      expect(wrapper.text()).not.toContain('Copiar')
    })
  })

  describe('failures', () => {
    it('with no answer from the server it warns that the barbershop may exist, links to the list and does not offer a blind retry', async () => {
      let online = false
      const api = platformApi({
        override: (request) => {
          if (request.method !== 'POST' || online) return undefined
          throw new TypeError('Failed to fetch')
        },
      })
      const { wrapper } = await open()
      await fill(wrapper)

      await submit(wrapper)

      const alert = wrapper.get('[role="alert"]')
      expect(alert.text()).toContain('No pudimos registrar la barbería')
      expect(alert.text()).toContain(
        'Es posible que la barbería sí se haya creado: revise «Barberías» antes de volver a intentarlo.',
      )
      expect(alert.text()).not.toContain('Reintentar')
      expect(alert.get('a').attributes('href')).toBe('/plataforma/barberias')
      expect(alert.get('button').text()).toBe('Volver a intentar')
      // What was typed is kept.
      expect((field(wrapper, 'Nombre', 'barbería').element as HTMLInputElement).value).toBe(
        'Tijera Norte',
      )

      online = true
      await alert.get('button').trigger('click')
      await flushPromises()

      expect(wrapper.find('[role="alert"]').exists()).toBe(false)
      expect(wrapper.get('[data-testid="temporary-password"]').text()).toBe(PASSWORD)
      expect(api.bodies).toHaveLength(1)
    })

    it('a failure with an answer of the API keeps the plain «Reintentar» and no warning of a possible duplicate', async () => {
      platformApi({
        override: (request) =>
          request.method === 'POST' ? problem(500, { detail: 'Algo salió mal.' }) : undefined,
      })
      const { wrapper } = await open()
      await fill(wrapper)

      await submit(wrapper)

      const alert = wrapper.get('[role="alert"]')
      expect(alert.text()).toContain('Algo salió mal.')
      expect(alert.text()).not.toContain('sí se haya creado')
      expect(alert.find('a').exists()).toBe(false)
      expect(alert.get('button').text()).toBe('Reintentar')
    })

    it('a 403 `prohibido` shows «acceso denegado»', async () => {
      platformApi({
        override: (request) =>
          request.method === 'POST' ? problem(403, { type: 'prohibido' }) : undefined,
      })
      const { wrapper } = await open()
      await fill(wrapper)

      await submit(wrapper)

      expect(wrapper.find('[data-testid="platform-denied"]').exists()).toBe(true)
      expect(wrapper.find('form').exists()).toBe(false)
    })
  })
})
