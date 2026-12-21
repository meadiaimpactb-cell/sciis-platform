<script setup lang="ts">
/**
 * Sends the membership file for review once the profile reaches the required share (80 % by default): the investor
 * accepts the terms in a dialog, the API records the version. Below the threshold the button stays off with the reason.
 */
import { z } from 'zod'
import { acceptField } from '~/utils/validation'
import { toastSuccess } from '~/utils/notify'

const props = withDefaults(defineProps<{ percent: number, required?: number, block?: boolean }>(), { required: 80, block: false })
const emit = defineEmits<{ done: [] }>()
const { t } = useI18n()
const api = useApi()
const auth = useAuthStore()
const tax = useTaxonomyStore()
const open = ref(false)
const form = useZodForm(z.object({ accept_terms: acceptField }), { accept_terms: false })
const version = computed(() => tax.settings?.legal_versions?.terms ?? '1.0')
const ready = computed(() => props.percent >= props.required)
const start = () => { form.reset(); open.value = true }
const send = () => form.submit(async () => {
  await api.post('/investor/membership/submit', { accept_terms: true, terms_version: version.value })
  open.value = false
  toastSuccess(t('notify.submitted', { item: t('notify.entities.membership') }))
  await auth.fetchMe(true)
  emit('done')
})
</script>

<template>
  <div>
    <AppButton :disabled="!ready" :block="block" size="lg" @click="start">{{ $t('iw.submit.cta') }}</AppButton>
    <p v-if="!ready" class="mt-2 text-sm text-muted num">{{ $t('iw.submit.needs', { n: required }) }}</p>
    <Modal :open="open" :title="$t('investor.dashboard.termsTitle')" @close="open = false">
      <form class="space-y-4 text-sm leading-7" novalidate @submit.prevent="send">
        <p>{{ $t('investor.dashboard.termsText', { version }) }}</p>
        <p><NuxtLink :to="$localePath('/legal/terms')" class="link" target="_blank">{{ $t('footer.terms') }}</NuxtLink></p>
        <FormField v-model="form.values.accept_terms" name="accept_terms" type="checkbox" :label="$t('investor.dashboard.acceptTerms')" :error="form.errors.value.accept_terms" required />
      </form>
      <template #footer><FormAlert :message="form.formError.value" class="basis-full" /><AppButton variant="ghost" @click="open = false">{{ $t('common.cancel') }}</AppButton><AppButton :loading="form.submitting.value" @click="send">{{ $t('common.submit') }}</AppButton></template>
    </Modal>
  </div>
</template>
