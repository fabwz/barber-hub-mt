/**
 * Error tipado de la API. Todo fallo del cliente HTTP (respuesta con error,
 * cuerpo que no es problem+json o fallo de red) llega como un ApiError.
 */

export const NETWORK_ERROR_TYPE = 'red'
export const UNKNOWN_ERROR_TYPE = 'about:blank'

/** Mensajes de respaldo, solo cuando la API no trae `title` o `detail`. */
const FALLBACK = {
  title: 'Ocurrió un error inesperado',
  detail: 'No se pudo completar la operación. Intente de nuevo.',
  networkTitle: 'Sin conexión',
  networkDetail: 'No se pudo comunicar con el servidor. Revise su conexión e intente de nuevo.',
} as const

export interface ApiErrorInit {
  status: number
  type?: string
  title?: string
  detail?: string
  errors?: Record<string, string[]>
  alternatives?: unknown[]
  spaces?: unknown[]
  reservations?: unknown[]
  reservationsTotal?: number
  retryAfter?: number | null
  shop?: BlockedShop | null
  cause?: unknown
}

/** What the 409 `barberia-bloqueada` of the public link says of the barbershop: its name and its city, nothing else. */
export interface BlockedShop {
  name: string
  city: string
}

export class ApiError extends Error {
  /** Código HTTP; 0 cuando no hubo respuesta (fallo de red). */
  readonly status: number
  /** Tipo estable del error (`type` de problem+json), «red» o «about:blank». */
  readonly type: string
  readonly title: string
  readonly detail: string
  /** Mensajes por campo (`errores` de la API, 422). */
  readonly errors: Record<string, string[]>
  /** Espacios sugeridos del 409 `espacio-no-disponible`, tal cual los devuelve la API. */
  readonly alternatives: unknown[]
  /** Espacios libres que el 409 `conflicto` de anotarse en la fila trae (`espacios`), tal cual los devuelve la API. */
  readonly spaces: unknown[]
  /** Reservas que impiden la operación (409 `colaborador-con-reservas`, `reservas`), tal cual las devuelve la API. */
  readonly reservations: unknown[]
  /** Cuántas reservas hay en total (`total_reservas`); la lista puede ser más corta. */
  readonly reservationsTotal: number
  /** Segundos de espera del encabezado `Retry-After` (429); null si no vino. */
  readonly retryAfter: number | null
  /** Name and city of the barbershop, only in the 409 `barberia-bloqueada` of its public link (`nombre`, `ciudad`). */
  readonly shop: BlockedShop | null

  constructor(init: ApiErrorInit) {
    const title = init.title ?? FALLBACK.title
    const detail = init.detail ?? FALLBACK.detail
    super(detail, init.cause === undefined ? undefined : { cause: init.cause })
    this.name = 'ApiError'
    this.status = init.status
    this.type = init.type ?? UNKNOWN_ERROR_TYPE
    this.title = title
    this.detail = detail
    this.errors = init.errors ?? {}
    this.alternatives = init.alternatives ?? []
    this.spaces = init.spaces ?? []
    this.reservations = init.reservations ?? []
    this.reservationsTotal = init.reservationsTotal ?? 0
    this.retryAfter = init.retryAfter ?? null
    this.shop = init.shop ?? null
  }
}

export function isApiError(value: unknown): value is ApiError {
  return value instanceof ApiError
}

/** Tipo estable del 403 de una cuenta con contraseña temporal (UP-04): solo puede cambiarla. */
export const TEMPORARY_PASSWORD_TYPE = 'contrasena-temporal'

/** El 403 `contrasena-temporal`: la cuenta debe cambiar su contraseña antes de usar el resto. */
export function isTemporaryPasswordError(error: ApiError): boolean {
  return error.status === 403 && error.type.endsWith(TEMPORARY_PASSWORD_TYPE)
}

/** Tipo estable del 409 de una barbería bloqueada por falta de pago del alquiler (RF-59, PL-08). */
export const BARBERSHOP_BLOCKED_TYPE = 'barberia-bloqueada'

/** El 409 `barberia-bloqueada`: la barbería no está disponible y lo que sigue depende del rol de la persona. */
export function isBarbershopBlockedError(error: unknown): error is ApiError {
  return (
    error instanceof ApiError &&
    error.status === 409 &&
    error.type.endsWith(BARBERSHOP_BLOCKED_TYPE)
  )
}

/** Fallo de red: la petición no obtuvo respuesta. */
export function networkError(cause?: unknown): ApiError {
  return new ApiError({
    status: 0,
    type: NETWORK_ERROR_TYPE,
    title: FALLBACK.networkTitle,
    detail: FALLBACK.networkDetail,
    cause,
  })
}

function asNonEmptyString(value: unknown): string | undefined {
  return typeof value === 'string' && value !== '' ? value : undefined
}

/** El contrato declara `errores` como campo → lista de textos; se leen solo las entradas válidas. */
function readFieldErrors(value: unknown): Record<string, string[]> {
  const result: Record<string, string[]> = {}
  if (typeof value !== 'object' || value === null || Array.isArray(value)) return result
  for (const [field, messages] of Object.entries(value)) {
    if (Array.isArray(messages)) {
      result[field] = messages.filter((m): m is string => typeof m === 'string')
    } else if (typeof messages === 'string') {
      result[field] = [messages]
    }
  }
  return result
}

/** El nombre y la ciudad que el 409 del enlace público trae; sin los dos, ninguno. */
function readShop(body: Record<string, unknown>): BlockedShop | null {
  const name = asNonEmptyString(body.nombre)
  const city = asNonEmptyString(body.ciudad)
  return name !== undefined && city !== undefined ? { name, city } : null
}

/** `Retry-After` en segundos, o una fecha HTTP convertida a los segundos que faltan. */
function readRetryAfter(header: string | null): number | null {
  if (header === null || header.trim() === '') return null
  const text = header.trim()
  if (/^\d+$/.test(text)) return Number(text)
  const date = Date.parse(text)
  return Number.isNaN(date) ? null : Math.max(0, Math.ceil((date - Date.now()) / 1000))
}

async function readBody(response: Response): Promise<Record<string, unknown>> {
  const contentType = response.headers.get('Content-Type') ?? ''
  if (!contentType.includes('json')) return {}
  try {
    const body: unknown = await response.clone().json()
    return typeof body === 'object' && body !== null && !Array.isArray(body)
      ? (body as Record<string, unknown>)
      : {}
  } catch {
    return {}
  }
}

/**
 * Convierte una respuesta con error en un ApiError. Lee de forma defensiva el
 * cuerpo application/problem+json (el contrato no declara `alternativas` y no
 * declara los errores 409 ni 429); si no hay cuerpo válido usa mensajes genéricos.
 */
export async function readApiError(response: Response): Promise<ApiError> {
  const body = await readBody(response)
  return new ApiError({
    status: response.status,
    type: asNonEmptyString(body.type),
    title: asNonEmptyString(body.title),
    detail: asNonEmptyString(body.detail),
    errors: readFieldErrors(body.errores),
    alternatives: Array.isArray(body.alternativas) ? body.alternativas : [],
    spaces: Array.isArray(body.espacios) ? body.espacios : [],
    reservations: Array.isArray(body.reservas) ? body.reservas : [],
    reservationsTotal: typeof body.total_reservas === 'number' ? body.total_reservas : 0,
    retryAfter: readRetryAfter(response.headers.get('Retry-After')),
    shop: response.status === 409 ? readShop(body) : null,
  })
}
