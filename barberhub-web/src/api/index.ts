export {
  api,
  createApiClient,
  API_BASE_URL,
  setTokenProvider,
  setUnauthorizedHandler,
  setTemporaryPasswordHandler,
  setBarbershopBlockedHandler,
} from './client'
export type { BarbershopBlockedHandler } from './client'
export {
  ApiError,
  isApiError,
  isTemporaryPasswordError,
  isBarbershopBlockedError,
  BARBERSHOP_BLOCKED_TYPE,
  readApiError,
  NETWORK_ERROR_TYPE,
} from './errors'
export type { ApiErrorInit, BlockedShop } from './errors'
export type { paths, components, operations } from './schema'
