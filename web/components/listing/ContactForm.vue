<script setup lang="ts">
/** A message to the company that goes through the council: the company does not get the sender's details from it. */
import type { ListingProfile } from '~/types/directory'
import { z } from 'zod'
import { emailField, messageField, requiredString, RULES } from '~/utils/validation'
import { toastSuccess } from '~/utils/notify'

const props = defineProps<{ item: ListingProfile }>()
const api = useApi()
const auth = useAuthStore()
const { t } = useI18n()
const form = useZodForm(z.object({ name: requiredString('common.name', RULES.nameMin, RULES.staffNameMax), email: emailField, message: messageField, website: z.string().optional() }) as never, { name: auth.isMember ? auth.me!.name : '', email: auth.isMember ? auth.me!.email ?? '' : '', message: '', website: '' })
const reference = ref<string | null>(null)
const submit = () => form.submit(async (v) => {
  const res = await api.post<{ data: { reference_no: string } }>('/public/contact', { category: 'other', listing: props.item.id, ...v })
  reference.value = res.data.reference_no
  void toastSuccess(t('contact.successTitle'))
})
</script>

<template>
  <div class="rounded-3xl border border-border bg-surface p-6">
    <h3 class="card-title">{{ $t('directory.contact.formTitle') }}</h3>
    <p class="mt-1 text-sm text-muted">{{ $t('directory.contact.formLead') }}</p>
    <p v-if="reference" class="mt-5 flex items-center gap-2 font-medium text-ink"><UiIcon name="checkCircle" class="text-accent-text" />{{ $t('contact.successText', { ref: reference }) }}</p>
    <form v-else class="mt-5 space-y-4" novalidate @submit.prevent="submit">
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-model="form.values.name" name="name" :label="$t('common.name')" :error="form.errors.value.name" required autocomplete="name" />
        <FormField v-model="form.values.email" name="email" type="email" ltr :label="$t('common.email')" :error="form.errors.value.email" required autocomplete="email" />
      </div>
      <FormField v-model="form.values.message" name="message" type="textarea" :rows="4" :maxlength="1000" :label="$t('contact.message')" :error="form.errors.value.message" required />
      <div class="hidden" aria-hidden="true"><input v-model="form.values.website" type="text" tabindex="-1" autocomplete="off" aria-label="Website"></div>
      <FormAlert />
      <AppButton type="submit" :loading="form.submitting.value">{{ $t('contact.submit') }}</AppButton>
    </form>
  </div>
</template>
