import { useAccountStore } from '@/stores/account'
import { useActiveShopStore } from '@/stores/activeShop'
import { OPERATOR_HOME_PATH } from './guard'

/** The directory of barbershops: the first screen of a customer. */
export const CUSTOMER_HOME_PATH = '/barberias'

/**
 * The first screen of a person with a session, by role. A platform operator has no shops to choose from: they enter
 * their own frame (RF-55). Anyone with a role of owner or collaborator in some shop goes to the shop selector, which
 * enters directly when there is only one (UP-08); it wins over the customer role they may have in another (UP-07). The
 * rest, and whoever's shops cannot be loaded, go to the directory.
 */
export async function homeOfPerson(): Promise<string> {
  if (useAccountStore().platformOperator === true) return OPERATOR_HOME_PATH
  const shops = useActiveShopStore()
  await shops.loadStaffShops()
  return shops.status === 'ready' && shops.shops.length > 0 ? '/negocios' : CUSTOMER_HOME_PATH
}
