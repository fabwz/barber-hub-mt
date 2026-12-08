<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import AccountMenu, { type AccountLink } from '@/components/AccountMenu.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import NavbarLink from '@/components/NavbarLink.vue'
import { useAccountStore } from '@/stores/account'
import { useSessionStore } from '@/stores/session'

// The frame of the platform operator (RF-55, lámina 46): the bar with the «Operador» label next to the logo and two links, «Barberías» and «Mi cuenta». It has no shop selector: the operator has no shop.
const router = useRouter()
const session = useSessionStore()
const account = useAccountStore()

const links: AccountLink[] = [
  {
    label: 'Barberías',
    to: { name: 'platform-shops' },
    match: ['platform-shops', 'platform-shop', 'platform-shop-new'],
  },
  {
    label: 'Mi cuenta',
    to: { name: 'account-data' },
    match: ['account-data', 'account-security', 'account-appearance'],
  },
]

/** The account name when it is known; the session only knows the email. */
const personName = computed(() => account.profile?.name ?? session.person?.email ?? '')

const signingOut = ref(false)

/** Revokes the token (the session store clears it whatever the API answers) and goes to the sign-in page. */
async function logout(): Promise<void> {
  if (signingOut.value) return
  signingOut.value = true
  try {
    // Signing out first: while the session lasts, the router would send «/» back to the operator's frame.
    await session.logout()
    await router.replace({ name: 'login' })
  } finally {
    signingOut.value = false
  }
}
</script>

<template>
  <div class="flex-none">
    <header
      class="relative flex min-h-16 items-center justify-between gap-3 border-b border-line px-5 py-2 md:px-8"
    >
      <div class="flex min-w-0 items-center gap-3 md:gap-10">
        <div class="flex min-w-0 items-center gap-3">
          <RouterLink
            :to="{ name: 'platform-shops' }"
            aria-label="BarberHub, ir a Barberías"
            class="block flex-none rounded-field"
          >
            <BrandLogo :size="45" />
          </RouterLink>
          <span
            class="rounded-pill border border-line-strong px-2.5 py-0.5 text-xs font-medium text-fg"
            data-testid="platform-label"
            >Operador</span
          >
        </div>
        <nav aria-label="Principal" class="hidden gap-1 md:flex">
          <NavbarLink v-for="link in links" :key="link.label" :to="link.to" :match="link.match">{{
            link.label
          }}</NavbarLink>
        </nav>
      </div>
      <AccountMenu
        :name="personName"
        :links="links"
        :signing-out="signingOut"
        :account-link="{ name: 'account-data' }"
        account-link-desktop-only
        @logout="logout"
      />
    </header>
  </div>
</template>
