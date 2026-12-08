import { useRoute } from 'vue-router'

import { safeRedirect } from '@/router/guard'
import { homeOfPerson } from '@/router/home'

/**
 * Where a person goes once they are in (after signing in, or after the mandatory password change).
 * A valid `redirect` (checked in #75) is respected as is. Without one, the person goes to the first screen of their
 * role (`homeOfPerson`), the same one «/» leads to.
 */
export function useDestinationAfterLogin(): () => Promise<string> {
  const route = useRoute()

  return async () => {
    const redirect = safeRedirect(route.query.redirect)
    return redirect !== '/' ? redirect : homeOfPerson()
  }
}
