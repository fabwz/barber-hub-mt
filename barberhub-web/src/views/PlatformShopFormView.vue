<script setup lang="ts">
import { nextTick, onBeforeUnmount, useId, useTemplateRef, type ShallowRef } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import BackLink from '@/components/BackLink.vue'
import BaseButton from '@/components/BaseButton.vue'
import ErrorState from '@/components/ErrorState.vue'
import PlatformDenied from '@/components/PlatformDenied.vue'
import RegisteredShopResult from '@/components/RegisteredShopResult.vue'
import TextField from '@/components/TextField.vue'
import {
  cleanName,
  cleanPhone,
  MAX_EMAIL,
  MAX_NAME,
  MAX_PHONE_TEXT,
  restrict,
} from '@/composables/fieldInput'
import {
  MAX_CITY,
  MAX_SHOP_NAME,
  useShopRegistration,
  type RegistrationField,
} from '@/composables/useShopRegistration'

// «Registrar barbería» of the platform operator (RF-01, RF-55, PL-02, lámina 49): the data of the barbershop and of its
// owner. The API creates both; if the owner's email had no account, it answers once with a temporary password, which
// this screen shows once (RegisteredShopResult) and drops when it is left.
const router = useRouter()
const registration = useShopRegistration()
const {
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
} = registration

const emailHintId = useId()

type FieldRef = InstanceType<typeof TextField>

const fields: Record<RegistrationField, Readonly<ShallowRef<FieldRef | null>>> = {
  shopName: useTemplateRef<FieldRef>('shopNameField'),
  city: useTemplateRef<FieldRef>('cityField'),
  shopPhone: useTemplateRef<FieldRef>('shopPhoneField'),
  ownerName: useTemplateRef<FieldRef>('ownerNameField'),
  ownerEmail: useTemplateRef<FieldRef>('ownerEmailField'),
  ownerPhone: useTemplateRef<FieldRef>('ownerPhoneField'),
}

function onShopPhoneInput(event: Event): void {
  restrict(event, cleanPhone, shopPhone)
  errors.clearField('shopPhone')
}

function onOwnerPhoneInput(event: Event): void {
  restrict(event, cleanPhone, ownerPhone)
  errors.clearField('ownerPhone')
}

function onOwnerNameInput(event: Event): void {
  restrict(event, cleanName, ownerName)
  errors.clearField('ownerName')
}

async function submit(): Promise<void> {
  const invalid = await registration.submit()
  if (invalid === undefined) return
  await nextTick()
  fields[invalid].value?.focus()
}

function viewShop(): void {
  if (result.value === null) return
  const id = result.value.id
  // Leaving the screen drops the result, the temporary password with it.
  void router.push({ name: 'platform-shop', params: { inquilino: id } })
}

// Whatever way the operator leaves, the temporary password goes with the screen.
onBeforeUnmount(() => registration.discardResult())
</script>

<template>
  <div :aria-busy="submitting ? 'true' : undefined">
    <BackLink :to="{ name: 'platform-shops' }" class="-ml-2.5">Volver a Barberías</BackLink>
    <h1 class="mt-2 text-2xl">Registrar barbería</h1>
    <p class="mt-1 max-w-160 text-fg-muted">
      Registre la barbería y a su dueño. El enlace público se genera solo a partir del nombre.
    </p>

    <PlatformDenied v-if="forbidden" class="mt-6 max-w-160" />

    <div v-else-if="result" class="mt-6">
      <RegisteredShopResult :shop="result" @view="viewShop" @another="registration.reset()" />
    </div>

    <template v-else>
      <ErrorState
        v-if="failure"
        class="mt-6 max-w-160"
        message="No pudimos registrar la barbería"
        :description="
          failure.network
            ? 'Es posible que la barbería sí se haya creado: revise «Barberías» antes de volver a intentarlo.'
            : failure.detail
        "
        :retry-label="failure.network ? 'Volver a intentar' : 'Reintentar'"
        @retry="submit"
      >
        <RouterLink
          v-if="failure.network"
          :to="{ name: 'platform-shops' }"
          class="mt-2 inline-flex min-h-11 items-center font-medium text-fg underline"
        >
          Ir a Barberías
        </RouterLink>
      </ErrorState>

      <form novalidate class="mt-6 max-w-160" @submit.prevent="submit">
        <div class="flex flex-col gap-8" :class="submitting ? 'opacity-60' : ''">
          <fieldset class="flex flex-col gap-5" :disabled="submitting">
            <legend class="mb-4 text-lg font-medium">Datos de la barbería</legend>
            <TextField
              ref="shopNameField"
              v-model="shopName"
              label="Nombre"
              name="shop-name"
              autocomplete="off"
              :maxlength="MAX_SHOP_NAME"
              :error="errors.fieldErrors.value.shopName"
              @input="errors.clearField('shopName')"
            />
            <TextField
              ref="cityField"
              v-model="city"
              label="Ciudad"
              name="city"
              autocomplete="off"
              :maxlength="MAX_CITY"
              :error="errors.fieldErrors.value.city"
              @input="errors.clearField('city')"
            />
            <TextField
              ref="shopPhoneField"
              v-model="shopPhone"
              label="Teléfono"
              type="tel"
              name="shop-phone"
              autocomplete="off"
              inputmode="numeric"
              placeholder="8812-3456"
              :maxlength="MAX_PHONE_TEXT"
              :error="errors.fieldErrors.value.shopPhone"
              @input="onShopPhoneInput"
            />
          </fieldset>

          <fieldset class="flex flex-col gap-5" :disabled="submitting">
            <legend class="mb-4 text-lg font-medium">Datos del dueño</legend>
            <TextField
              ref="ownerNameField"
              v-model="ownerName"
              label="Nombre completo"
              name="owner-name"
              autocomplete="off"
              :maxlength="MAX_NAME"
              :error="errors.fieldErrors.value.ownerName"
              @input="onOwnerNameInput"
            />
            <div class="flex flex-col gap-2">
              <TextField
                ref="ownerEmailField"
                v-model="ownerEmail"
                label="Correo electrónico"
                type="email"
                name="owner-email"
                autocomplete="off"
                inputmode="email"
                placeholder="nombre@correo.cr"
                :maxlength="MAX_EMAIL"
                :aria-describedby="emailHintId"
                :error="errors.fieldErrors.value.ownerEmail"
                @input="errors.clearField('ownerEmail')"
              />
              <p :id="emailHintId" class="text-sm text-fg-muted">
                Si ese correo ya tiene cuenta, se le asigna el rol de dueño y su contraseña no
                cambia.
              </p>
            </div>
            <TextField
              ref="ownerPhoneField"
              v-model="ownerPhone"
              label="Teléfono"
              type="tel"
              name="owner-phone"
              autocomplete="off"
              inputmode="numeric"
              placeholder="8812-3456"
              :maxlength="MAX_PHONE_TEXT"
              :error="errors.fieldErrors.value.ownerPhone"
              @input="onOwnerPhoneInput"
            />
          </fieldset>
        </div>

        <BaseButton type="submit" size="large" class="mt-8 w-full md:w-auto" :loading="submitting">
          {{ submitting ? 'Registrando' : 'Registrar barbería' }}
        </BaseButton>
      </form>
    </template>
  </div>
</template>
