import { ref } from 'vue'

import { api, isApiError, NETWORK_ERROR_TYPE, type ApiError } from '@/api'
import { emailProblem, PHONE_DIGITS, phoneDigits } from '@/composables/fieldInput'
import { useFormErrors } from '@/composables/useFormErrors'

export type RegistrationField =
  'shopName' | 'city' | 'shopPhone' | 'ownerName' | 'ownerEmail' | 'ownerPhone'

/** The fields in the order of the form: the first one with an error takes the focus. */
export const REGISTRATION_ORDER: readonly RegistrationField[] = [
  'shopName',
  'city',
  'shopPhone',
  'ownerName',
  'ownerEmail',
  'ownerPhone',
]

/** Limits of the contract (`RegistroDeBarberia`): the name of the barbershop and of the owner, 120; the city, 80. */
export const MAX_SHOP_NAME = 120
export const MAX_CITY = 80

/**
 * What the operator reads once the barbershop exists. It lives only in the memory of the screen that made it
 * (never in a store, in the storage of the browser, in the address or in a log), and the screen drops it on leaving.
 */
export interface RegisteredShop {
  id: string
  name: string
  city: string
  link: string
  ownerName: string
  ownerEmail: string
  /** `true` when the email had no account and one was created with the temporary password. */
  accountCreated: boolean
  /** The temporary password of the new account, shown once; `null` when the account already existed. */
  temporaryPassword: string | null
}

// The messages of the form are the ones of the design (lámina 49).
const MESSAGES = {
  shopName: 'Escriba el nombre de la barbería.',
  city: 'Escriba la ciudad.',
  ownerName: 'Escriba el nombre del dueño.',
  phoneEmpty: 'Escriba los 8 dígitos del teléfono, por ejemplo 8812-3456.',
  phoneShort: 'El teléfono debe tener 8 dígitos, por ejemplo 8812-3456.',
  emailEmpty: 'Escriba el correo del dueño, por ejemplo nombre@correo.cr.',
  emailNoAt: 'Al correo le falta el @. Escribe, por ejemplo, nombre@correo.cr.',
} as const

/** The API attribute names (JSON in Spanish, nested for the owner) to the fields of the form. */
const FIELD_MAP: Record<string, RegistrationField> = {
  nombre: 'shopName',
  ciudad: 'city',
  telefono: 'shopPhone',
  'dueno.nombre': 'ownerName',
  'dueno.correo': 'ownerEmail',
  'dueno.telefono': 'ownerPhone',
}

function phoneProblem(value: string): string {
  const digits = phoneDigits(value).length
  if (digits === 0) return MESSAGES.phoneEmpty
  return digits < PHONE_DIGITS ? MESSAGES.phoneShort : ''
}

function ownerEmailProblem(value: string): string {
  const text = value.trim()
  if (text === '') return MESSAGES.emailEmpty
  if (!text.includes('@')) return MESSAGES.emailNoAt
  return emailProblem(text)
}

/**
 * The form to register a barbershop and its owner (RF-01, PL-02, lámina 49). The operator types the data of the
 * barbershop and of the owner; the API creates both and, when the owner's email has no account, answers once with its
 * temporary password. Nothing here is persisted: the result is local state.
 */
export function useShopRegistration() {
  const shopName = ref('')
  const city = ref('')
  const shopPhone = ref('')
  const ownerName = ref('')
  const ownerEmail = ref('')
  const ownerPhone = ref('')

  const errors = useFormErrors<RegistrationField>(FIELD_MAP)
  const submitting = ref(false)
  /** The request did not reach the API, or it failed in a way the fields cannot show. */
  const failure = ref<{ network: boolean; detail: string } | null>(null)
  /** The API answered 403 `prohibido`: the account is not an operator. */
  const forbidden = ref(false)
  const result = ref<RegisteredShop | null>(null)

  function validate(): boolean {
    errors.clear()
    if (shopName.value.trim() === '') errors.setField('shopName', MESSAGES.shopName)
    if (city.value.trim() === '') errors.setField('city', MESSAGES.city)
    const shopPhoneProblem = phoneProblem(shopPhone.value)
    if (shopPhoneProblem !== '') errors.setField('shopPhone', shopPhoneProblem)
    if (ownerName.value.trim() === '') errors.setField('ownerName', MESSAGES.ownerName)
    const emailError = ownerEmailProblem(ownerEmail.value)
    if (emailError !== '') errors.setField('ownerEmail', emailError)
    const ownerPhoneProblem = phoneProblem(ownerPhone.value)
    if (ownerPhoneProblem !== '') errors.setField('ownerPhone', ownerPhoneProblem)
    return errors.firstField(REGISTRATION_ORDER) === undefined
  }

  function fail(error: ApiError): void {
    if (error.status === 403) {
      forbidden.value = true
    } else if (error.status === 409) {
      // `conflicto`: the email belongs to an operator, who cannot own a barbershop (PL-01). It is a problem of that field.
      errors.clear()
      errors.setField('ownerEmail', error.detail)
    } else if (error.status === 422) {
      errors.setFromApiError(error)
      // A 422 whose attributes are not in the form still has to be said.
      if (errors.firstField(REGISTRATION_ORDER) === undefined) {
        failure.value = { network: false, detail: errors.generalError.value }
      }
    } else {
      failure.value = { network: error.type === NETWORK_ERROR_TYPE, detail: error.detail }
    }
  }

  /** Sends the form. Returns the field to focus when the data are not valid, so the screen can move the focus. */
  async function submit(): Promise<RegistrationField | undefined> {
    if (submitting.value) return undefined
    failure.value = null
    if (!validate()) return errors.firstField(REGISTRATION_ORDER)
    submitting.value = true
    try {
      const name = ownerName.value.trim()
      const email = ownerEmail.value.trim()
      const { data } = await api.POST('/plataforma/barberias', {
        body: {
          nombre: shopName.value.trim(),
          ciudad: city.value.trim(),
          telefono: phoneDigits(shopPhone.value),
          dueno: { nombre: name, correo: email, telefono: phoneDigits(ownerPhone.value) },
        },
      })
      const shop = data!.data
      result.value = {
        id: shop.id,
        name: shop.nombre,
        city: shop.ciudad,
        link: shop.enlace,
        ownerName: name,
        ownerEmail: shop.dueno.correo,
        accountCreated: shop.dueno.cuenta_creada,
        temporaryPassword: shop.dueno.cuenta_creada ? shop.dueno.contrasena_temporal : null,
      }
      return undefined
    } catch (error) {
      if (!isApiError(error)) throw error
      fail(error)
      return errors.firstField(REGISTRATION_ORDER)
    } finally {
      submitting.value = false
    }
  }

  /** Forgets the result, the temporary password included. */
  function discardResult(): void {
    result.value = null
  }

  /** «Registrar otra»: an empty form, and the previous result (with its password) gone. */
  function reset(): void {
    discardResult()
    shopName.value = city.value = shopPhone.value = ''
    ownerName.value = ownerEmail.value = ownerPhone.value = ''
    errors.clear()
    failure.value = null
  }

  return {
    shopName,
    city,
    shopPhone,
    ownerName,
    ownerEmail,
    ownerPhone,
    errors,
    submitting,
    failure,
    forbidden,
    result,
    submit,
    discardResult,
    reset,
  }
}
