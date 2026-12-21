<script setup lang="ts">
/**
 * Investor settings: what a company sees before it accepts (and the three things that can be hidden), being listed in
 * the member network with a short bio, then the account places for notification channels, language and calendar,
 * team seats and security.
 */
import type { InvestorSummary } from '~/types/directory'
import { toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.settings.title') })
const api = useApi()
const auth = useAuthStore()
type Settings = { directory_opt_in: boolean, directory_bio: string | null, request_privacy: Record<'sectors' | 'ticket' | 'regions', boolean>, company_sees: InvestorSummary }
const { data, loading } = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: Settings }>('/investor/directory/settings').then((r) => r.data) : Promise.resolve(null)))
const busy = ref(false)
const save = async (patch: Partial<Settings>) => {
  busy.value = true
  try {
    data.value = (await api.put<{ data: Settings }>('/investor/directory/settings', patch)).data
    toastSuccess(t('notify.saved'))
  } finally { busy.value = false }
}
const bio = ref('')
watch(data, (d) => { if (d) bio.value = d.directory_bio ?? '' }, { immediate: true })
const PRIVACY = ['sectors', 'ticket', 'regions'] as const
const places = [
  { to: '/app/account', icon: 'bell', key: 'account' },
  { to: '/app/team', icon: 'users', key: 'team' },
  { to: '/app/security', icon: 'shield', key: 'security' },
]
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.settings.title')" :sub="$t('iw.settings.sub')" />
    <div class="grid gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
      <div class="space-y-6">
        <MemberGate>
          <div v-if="loading && !data" class="h-48 animate-pulse rounded-3xl bg-field" />
          <template v-else-if="data">
            <SectionCard :title="$t('iw.settings.privacyTitle')" :sub="$t('iw.settings.privacySub')">
              <ul class="space-y-3">
                <li v-for="k in PRIVACY" :key="k"><FormField :model-value="data.request_privacy[k]" type="checkbox" :name="`privacy-${k}`" :label="$t(`iw.settings.privacy.${k}`)" :disabled="busy" @update:model-value="(v: unknown) => save({ request_privacy: { ...data!.request_privacy, [k]: !!v } })" /></li>
              </ul>
              <h3 class="mt-6 text-sm font-semibold text-muted">{{ $t('iw.settings.companySees') }}</h3>
              <RequestSummary class="mt-3" :summary="data.company_sees" />
              <p class="mt-3 text-sm text-muted">{{ $t('iw.settings.nameHidden') }}</p>
            </SectionCard>
            <SectionCard :title="$t('iw.settings.networkTitle')" :sub="$t('iw.settings.networkSub')">
              <FormField :model-value="data.directory_opt_in" type="checkbox" name="opt_in" :label="$t('iw.settings.optIn')" :disabled="busy" @update:model-value="(v: unknown) => save({ directory_opt_in: !!v })" />
              <FormField v-model="bio" type="textarea" name="bio" class="mt-4" :label="$t('iw.settings.bio')" :help="$t('iw.settings.bioHelp')" :maxlength="500" :rows="3" />
              <AppButton class="mt-3" variant="secondary" :loading="busy" @click="save({ directory_bio: bio || null })">{{ $t('common.save') }}</AppButton>
            </SectionCard>
          </template>
        </MemberGate>
      </div>
      <SectionCard :title="$t('iw.settings.accountTitle')">
        <ul class="space-y-2">
          <li v-for="p in places" :key="p.key"><NuxtLink :to="$localePath(p.to)" class="flex items-center gap-3 rounded-2xl border border-border p-4 hover:border-accent kbd-focus"><span class="tile tile-teal tile-sm" aria-hidden="true"><UiIcon :name="p.icon" /></span><span><span class="block font-semibold text-ink">{{ $t(`iw.settings.places.${p.key}.title`) }}</span><span class="block text-sm text-t2">{{ $t(`iw.settings.places.${p.key}.text`) }}</span></span></NuxtLink></li>
        </ul>
        <div class="mt-5 space-y-3 border-t border-border pt-5"><p class="text-sm font-semibold text-muted">{{ $t('iw.settings.display') }}</p><div class="flex flex-wrap items-center gap-x-5 gap-y-3"><LangSwitch pill /><CalendarSwitch /></div></div>
      </SectionCard>
    </div>
  </div>
</template>
