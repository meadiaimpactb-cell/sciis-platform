<script setup lang="ts">
/**
 * The short registration of the council's specification (step 1 of 3, then the code check, then the profile):
 * investors choose individual, family office or company; startups and opportunity owners add the commercial register
 * or licence number (owners also the category of their opportunity). Consents are logged by the API with time and
 * text version. Type → API: investor_partner | investor_affiliate | startup | opportunity_owner.
 */
import { z } from 'zod'
import { emailField, normalizePhone, passwordConfirmField, passwordField, phoneField, acceptField, optionalText, RULES, staffNameField, vmsg } from '~/utils/validation'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'

import type { AccountKind, RegisterKind } from '~/utils/registerKinds'

const props = defineProps<{ kind: RegisterKind, accountKind?: AccountKind }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const tax = useTaxonomyStore()
const localePath = useLocalePath()
const router = useRouter()
const { data: options } = await useDirectoryOptions()
const investor = computed(() => props.kind.startsWith('investor'))
const owner = computed(() => props.kind === 'opportunity_owner')
const accountKind = ref<AccountKind>(props.accountKind ?? 'individual')
const needsOrg = computed(() => !investor.value || accountKind.value !== 'individual')

const schema = z.object({
  name: staffNameField,
  email: emailField,
  phone: phoneField,
  password: passwordField,
  password_confirmation: passwordConfirmField,
  org_name: optionalText(RULES.titleMax),
  cr_number: optionalText(RULES.shortTextMax),
  category: z.string().nullish(),
  consent_privacy: acceptField,
  consent_terms: acceptField,
  consent_accuracy: acceptField,
}).superRefine((v, ctx) => {
  if (v.password && v.password_confirmation && v.password !== v.password_confirmation) ctx.addIssue({ code: 'custom', path: ['password_confirmation'], message: vmsg('passwordMatch') })
  if (needsOrg.value && !(v.org_name ?? '').trim()) ctx.addIssue({ code: 'custom', path: ['org_name'], message: vmsg('requiredNamed', { field: t(`auth.quick.org.${investor.value ? 'investor' : props.kind}`) }) })
  if (!investor.value && !(v.cr_number ?? '').trim()) ctx.addIssue({ code: 'custom', path: ['cr_number'], message: vmsg('requiredNamed', { field: t('auth.quick.cr') }) })
  if (owner.value && !v.category) ctx.addIssue({ code: 'custom', path: ['category'], message: vmsg('requiredNamed', { field: t('auth.quick.category') }) })
})
const form = useZodForm(schema, { name: '', email: '', phone: '', password: '', password_confirmation: '', org_name: '', cr_number: '', category: '', consent_privacy: false, consent_terms: false, consent_accuracy: false }, { aliases: { organization_name: 'org_name', 'organization.cr_number': 'cr_number' } })
const v = form.values
// what was already typed in «اطلب اتصالًا», or chosen in the quick search
onMounted(() => {
  const a = useApplicant().read()
  if (a && !investor.value) for (const key of ['name', 'org_name', 'phone', 'email'] as const) if (!v[key] && a[key]) v[key] = a[key]
  if (a && owner.value) useApplicant().clear()
})
const busy = ref(false)
const steps = computed(() => [{ key: 'account', label: t('auth.quick.steps.account') }, { key: 'verify', label: t('auth.quick.steps.verify') }, { key: 'profile', label: t(`auth.quick.steps.${investor.value ? 'profile' : 'listing'}`) }])
const kinds = computed(() => (options.value?.investor_kinds ?? [{ key: 'individual', label: t('auth.quick.kinds.individual') }, { key: 'family_office', label: t('auth.quick.kinds.family_office') }, { key: 'company', label: t('auth.quick.kinds.company') }]).map((o) => ({ value: o.key, label: o.label })))
const categories = computed(() => (options.value?.categories ?? []).map((c) => ({ value: c.key, label: c.label })))

const submit = async () => {
  if (busy.value || !(await form.validate())) return
  // opened by someone signed in (the council's team, or a member asking for another kind of account): a new account
  // cannot be made inside theirs, so they agree to leave it first
  if (auth.isAuthenticated && !(await confirmDialog(t('auth.signedIn.confirmTitle'), t('auth.signedIn.confirmText'), t('auth.signedIn.confirm'), 'warning'))) return
  busy.value = true
  try {
    if (auth.isAuthenticated && !(await auth.logout())) { toastError(t('notify.logoutFailed')); return }
    await auth.register({
      type: props.kind,
      name: v.name.trim(),
      email: v.email.trim().toLowerCase(),
      phone: normalizePhone(v.phone) || v.phone,
      password: v.password,
      password_confirmation: v.password_confirmation,
      locale: locale.value === 'en' ? 'en' : 'ar',
      consents: ['privacy_policy', 'terms', 'data_accuracy'],
      consents_version: tax.settings?.legal_versions?.terms,
      ...(investor.value ? { account_kind: accountKind.value } : { category: owner.value ? v.category ?? undefined : undefined }),
      organization_name: needsOrg.value ? (v.org_name ?? '').trim() : undefined,
      organization: !investor.value ? { cr_number: (v.cr_number ?? '').trim() } : undefined,
    })
    toastSuccess(t('notify.registered'))
    await router.push(localePath('/auth/verify'))
  } catch (e) {
    if (!form.applyApiError(e)) toastApiError(e)
  } finally { busy.value = false }
}
</script>

<template>
  <div class="mx-auto w-full max-w-xl">
    <p class="text-sm font-semibold text-accent-text">{{ $t('auth.quick.stepOf', { n: 1, m: 3 }) }}</p>
    <h1 class="mt-2 font-display text-3xl font-bold text-ink">{{ $t(`auth.quick.title.${kind}`) }}</h1>
    <p class="mt-2 text-t2">{{ $t(`auth.quick.lead.${kind}`) }}</p>
    <Stepper class="mt-6" :steps="steps" :current="0" />
    <form class="mt-8 space-y-5" novalidate @submit.prevent="submit">
      <FormField v-if="investor" v-model="accountKind" type="radio-cards" name="account_kind" :label="$t('auth.quick.kind')" :options="kinds" required />
      <FormField v-if="needsOrg" v-model="v.org_name" name="org_name" :label="$t(`auth.quick.org.${investor ? 'investor' : kind}`)" :error="form.errors.value.org_name" required @blur="form.validateField('org_name')" />
      <div v-if="!investor" class="grid gap-5 sm:grid-cols-2">
        <FormField v-model="v.cr_number" name="cr_number" ltr :label="$t('auth.quick.cr')" :help="$t('auth.quick.crHelp')" :error="form.errors.value.cr_number" required @blur="form.validateField('cr_number')" />
        <FormField v-if="owner" v-model="v.category" type="select" name="category" :label="$t('auth.quick.category')" :options="categories" :error="form.errors.value.category" required />
      </div>
      <FormField v-model="v.name" name="name" autocomplete="name" :label="$t(investor ? 'auth.quick.name' : 'auth.quick.contactName')" :error="form.errors.value.name" required @blur="form.validateField('name')" />
      <FormField v-model="v.email" type="email" name="email" ltr autocomplete="email" :label="$t('common.email')" :error="form.errors.value.email" required @blur="form.validateField('email')" />
      <PhoneField v-model="v.phone" name="phone" :label="$t('common.phone')" :help="$t('auth.quick.phoneHelp')" :error="form.errors.value.phone" required @blur="form.validateField('phone')" />
      <div class="grid gap-5 sm:grid-cols-2">
        <FormField v-model="v.password" type="password" name="password" autocomplete="new-password" :label="$t('common.password')" :error="form.errors.value.password" required @blur="form.validateField('password')" />
        <FormField v-model="v.password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" :label="$t('common.passwordConfirm')" :error="form.errors.value.password_confirmation" required @blur="form.validateField('password_confirmation')" />
      </div>
      <fieldset class="space-y-3 rounded-2xl border border-border p-4">
        <legend class="px-1 text-sm font-semibold text-ink">{{ $t('request.dialog.consents') }}</legend>
        <FormField v-model="v.consent_privacy" type="checkbox" name="consent_privacy" required :error="form.errors.value.consent_privacy"><template #label>{{ $t('auth.quick.consentPrivacy') }} <NuxtLink :to="$localePath('/legal/privacy')" target="_blank" class="link">{{ $t('request.dialog.readText') }}</NuxtLink></template></FormField>
        <FormField v-model="v.consent_terms" type="checkbox" name="consent_terms" required :error="form.errors.value.consent_terms"><template #label>{{ $t('auth.quick.consentTerms') }} <NuxtLink :to="$localePath('/legal/terms')" target="_blank" class="link">{{ $t('request.dialog.readText') }}</NuxtLink></template></FormField>
        <FormField v-model="v.consent_accuracy" type="checkbox" name="consent_accuracy" :label="$t('auth.quick.consentAccuracy')" required :error="form.errors.value.consent_accuracy" />
      </fieldset>
      <AppButton type="submit" size="lg" block :loading="busy">{{ $t('auth.quick.submit') }}</AppButton>
      <p class="text-center text-sm text-muted">{{ $t('auth.register.hasAccount') }} <NuxtLink :to="$localePath('/auth/login')" class="link">{{ $t('nav.login') }}</NuxtLink></p>
      <p class="fin-note text-center">{{ $t('home.disclaimer') }}</p>
    </form>
  </div>
</template>
