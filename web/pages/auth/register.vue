<script setup lang="ts">
/**
 * /auth/register — step 1 of 3 of the council's sign-up (account → code check → investment profile or listing
 * application). `?type=` picks the form: investor_partner, investor_affiliate, startup or opportunity_owner. Older
 * links (investor_individual, investor_institutional, entrepreneur_*) land on the matching new type; without a type
 * the page asks which of the four applies.
 */
import type { RegisterKind } from '~/utils/registerKinds'
import { REGISTER_KINDS, kindFromQuery } from '~/utils/registerKinds'

definePageMeta({ layout: 'auth', middleware: 'guest' })
const { t } = useI18n()
useHead({ title: () => t('auth.register.metaTitle') })
const tax = useTaxonomyStore()
const auth = useAuthStore()
await tax.load().catch(() => {})
const route = useRoute()
const localePath = useLocalePath()
const { moduleOpen } = usePlatformContact()
const picked = computed(() => kindFromQuery(route.query.type))
const { $btn } = useNuxtApp()
const kinds = computed(() => REGISTER_KINDS.filter((k) => $btn(`register.${k.kind}`)))
const to = (k: RegisterKind) => localePath({ path: '/auth/register', query: { type: k } })
</script>

<template>
  <div class="card p-6 sm:p-8">
    <!-- the council's team, or a member asking for another kind of account: the form is theirs to fill, and it says what sending it does -->
    <InlineAlert v-if="auth.isAuthenticated" class="mx-auto mb-6 max-w-xl" :title="auth.isStaff ? $t('auth.signedIn.teamTitle') : $t('auth.signedIn.memberTitle', { name: auth.me?.name ?? '' })">
      {{ $t(auth.isStaff ? 'auth.signedIn.teamText' : 'auth.signedIn.memberText') }}
      <NuxtLink :to="localePath(auth.homePath)" class="link whitespace-nowrap">{{ $t(auth.isStaff ? 'auth.signedIn.toPanel' : 'auth.signedIn.toAccount') }}</NuxtLink>
    </InlineAlert>
    <RegisterQuick v-if="picked" :key="picked.kind" :kind="picked.kind" :account-kind="picked.accountKind" />
    <div v-else class="mx-auto w-full max-w-xl">
      <p class="text-sm font-semibold text-accent-text">{{ $t('auth.quick.stepOf', { n: 1, m: 3 }) }}</p>
      <h1 class="mt-2 font-display text-3xl font-bold text-ink">{{ $t('auth.register.title') }}</h1>
      <p class="mt-2 text-t2">{{ $t('auth.quick.choose') }}</p>
      <ul class="mt-8 grid gap-3" role="list">
        <li v-for="k in kinds" :key="k.kind">
          <NuxtLink :to="to(k.kind)" class="group flex items-center gap-4 rounded-2xl border border-border bg-surface p-4 transition hover:border-accent hover:shadow-card kbd-focus">
            <span class="tile tile-teal" aria-hidden="true"><UiIcon :name="k.icon" /></span>
            <span class="min-w-0 flex-1"><span class="block font-bold text-ink">{{ $t(`auth.quick.cards.${k.kind}.title`) }}</span><span class="block text-sm text-t2">{{ $t(`auth.quick.cards.${k.kind}.text`) }}</span></span>
            <UiIcon name="arrow" class="shrink-0 text-muted transition group-hover:text-accent-text rtl:-scale-x-100" />
          </NuxtLink>
        </li>
      </ul>
      <p v-if="$btn('register.compare') && moduleOpen('/membership')" class="mt-5 text-sm text-t2">{{ $t('auth.quick.compareHint') }} <NuxtLink :to="localePath('/membership')" class="link">{{ $t('auth.quick.compare') }}</NuxtLink></p>
      <p class="mt-6 border-t border-border pt-5 text-center text-sm text-muted">{{ $t('auth.register.hasAccount') }} <NuxtLink :to="localePath('/auth/login')" class="link">{{ $t('nav.login') }}</NuxtLink></p>
    </div>
  </div>
</template>
