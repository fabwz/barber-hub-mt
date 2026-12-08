<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { Check, Copy } from 'lucide-vue-next'

import BaseButton from '@/components/BaseButton.vue'
import InlineNotice from '@/components/InlineNotice.vue'
import type { RegisteredShop } from '@/composables/useShopRegistration'

interface Props {
  shop: RegisteredShop
}

const { shop } = defineProps<Props>()

const emit = defineEmits<{
  /** «Ver barbería». */
  view: []
  /** «Registrar otra»: the screen forgets this result, and with it the temporary password. */
  another: []
}>()

// The result of the registration (lámina 49g, 49i). When the owner's account was created, its temporary password (UP-04,
// SE-07) is on this screen once: the API does not give it again, and it is nowhere else: not in a store, not in the
// storage of the browser, not in the address, not in a log. It is dropped when the screen is left.
const heading = useTemplateRef<HTMLHeadingElement>('heading')
const copied = ref(false)
const copyFailed = ref(false)
// The text of the live region: it exists before it has text, so a screen reader announces it when it appears.
const copyStatus = ref('')

// The focus goes to the result, so the person who cannot see the screen hears that the barbershop was registered.
onMounted(() => heading.value?.focus())

async function copy(): Promise<void> {
  if (shop.temporaryPassword === null) return
  copied.value = false
  copyFailed.value = false
  copyStatus.value = ''
  try {
    await navigator.clipboard.writeText(shop.temporaryPassword)
    copied.value = true
    copyStatus.value = 'Contraseña copiada al portapapeles.'
  } catch {
    // No clipboard (blocked, or an insecure page): the password is on the screen to copy by hand.
    copyFailed.value = true
  }
}

onBeforeUnmount(() => {
  copied.value = false
  copyStatus.value = ''
})
</script>

<template>
  <section aria-labelledby="registered-title" class="flex max-w-160 flex-col gap-6">
    <div>
      <h2 id="registered-title" ref="heading" tabindex="-1" class="text-lg font-medium">
        Barbería registrada
      </h2>
      <p class="mt-1 text-sm text-fg-muted">Se creó la primera cuota de alquiler.</p>
    </div>

    <dl class="divide-y divide-line border-y border-line text-sm">
      <div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
        <dt class="text-fg-muted">Barbería</dt>
        <dd class="break-words sm:text-right">{{ shop.name }}</dd>
      </div>
      <div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
        <dt class="text-fg-muted">Ciudad</dt>
        <dd class="break-words sm:text-right">{{ shop.city }}</dd>
      </div>
      <div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
        <dt class="text-fg-muted">Enlace público</dt>
        <dd class="break-all sm:text-right">/b/{{ shop.link }}</dd>
      </div>
      <div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
        <dt class="text-fg-muted">Dueño</dt>
        <dd class="break-words sm:text-right">{{ shop.ownerName }}</dd>
      </div>
      <div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
        <dt class="text-fg-muted">Correo</dt>
        <dd class="break-all sm:text-right">{{ shop.ownerEmail }}</dd>
      </div>
    </dl>

    <div
      v-if="shop.accountCreated && shop.temporaryPassword !== null"
      class="rounded-card border border-line bg-surface p-5"
      data-testid="temporary-password-block"
    >
      <p class="text-sm font-medium text-fg-muted">Contraseña temporal del dueño</p>
      <p class="mt-2 text-2xl break-all text-fg select-all" data-testid="temporary-password">
        <span class="font-mono">{{ shop.temporaryPassword }}</span>
      </p>
      <div class="mt-4 flex flex-wrap items-center gap-3">
        <BaseButton variant="secondary" aria-label="Copiar contraseña temporal" @click="copy">
          <template #icon>
            <Check v-if="copied" :size="16" :stroke-width="1.5" aria-hidden="true" />
            <Copy v-else :size="16" :stroke-width="1.5" aria-hidden="true" />
          </template>
          {{ copied ? 'Copiada' : 'Copiar' }}
        </BaseButton>
        <p role="status" class="text-sm text-fg">{{ copyStatus }}</p>
        <p v-if="copyFailed" role="alert" class="text-sm text-danger">
          No pudimos copiarla. Selecciónela y cópiela a mano.
        </p>
      </div>
      <p class="mt-4 text-sm font-medium text-fg">Se muestra una sola vez</p>
      <p class="text-sm text-fg-muted">
        No se vuelve a ver al salir de esta pantalla. Entréguesela al dueño: debe cambiarla en su
        primer ingreso.
      </p>
    </div>

    <div v-else>
      <InlineNotice title="El correo ya tenía una cuenta:">
        se le asignó el rol de dueño de esta barbería y su contraseña no cambia.
      </InlineNotice>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <BaseButton size="large" @click="emit('view')">Ver barbería</BaseButton>
      <BaseButton size="large" variant="secondary" @click="emit('another')">
        Registrar otra
      </BaseButton>
    </div>
  </section>
</template>
