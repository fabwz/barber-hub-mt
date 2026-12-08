<script setup lang="ts">
import { RouterLink } from 'vue-router'

import EmptyState from '@/components/EmptyState.vue'

// What a person who is not a platform operator reads on a screen of the platform (the API answers 403 `prohibido`).
// It is the pattern of the other «forbidden» states: an empty state, with no link of the operator's frame.
</script>

<template>
  <div class="border-y border-line" data-testid="platform-denied">
    <EmptyState
      title="Esta sección es solo para el operador de plataforma"
      description="Su cuenta no tiene acceso a estas pantallas."
    >
      <template #action>
        <RouterLink
          to="/"
          class="inline-flex min-h-11 items-center justify-center rounded-pill border border-line-strong bg-elevated px-5 text-sm font-medium text-fg no-underline transition-colors duration-150 ease-out hover:bg-btn-hover"
        >
          Ir al inicio
        </RouterLink>
      </template>
    </EmptyState>
  </div>
</template>
