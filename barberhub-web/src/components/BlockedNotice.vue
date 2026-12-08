<script setup lang="ts">
import { Ban, Lock } from 'lucide-vue-next'

interface Props {
  /** The `h1` of the screen: what the person can no longer do. */
  title: string
  /** «Ban» for the customer, who only sees the shop is not there; «Lock» for the staff, who are shut out. */
  icon?: 'ban' | 'lock'
}

const { icon = 'ban' } = defineProps<Props>()
</script>

<template>
  <!-- Lock screen (lámina 50 and 51): a column of 640 px, the message to the left, with a circular icon of 56 px. -->
  <div class="mx-auto flex w-full max-w-160 flex-col items-start gap-5 md:gap-6">
    <slot name="identity" />
    <span
      class="grid size-14 flex-none place-items-center rounded-full border border-line-strong bg-surface text-fg-muted"
      aria-hidden="true"
    >
      <Lock v-if="icon === 'lock'" :size="24" :stroke-width="1.5" />
      <Ban v-else :size="24" :stroke-width="1.5" />
    </span>
    <h1 tabindex="-1" data-blocked-title class="text-2xl text-balance outline-offset-4">
      {{ title }}
    </h1>
    <slot />
  </div>
</template>
