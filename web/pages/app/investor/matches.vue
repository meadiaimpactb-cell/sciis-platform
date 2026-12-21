<script setup lang="ts">
/** «مرشّح لك»: opportunities and startups ranked against the investment profile, each with its reasons; dismiss with a reason. */
import type { ListingCard } from '~/types/directory'
import { toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.matches.title') })
const api = useApi()
const auth = useAuthStore()
type Matches = { opportunities: ListingCard[], startups: ListingCard[], ready: boolean, dismissed?: number }
const { data, loading, refresh } = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: Matches }>('/investor/directory/matches').then((r) => r.data) : Promise.resolve(null)))
const tab = ref<'opportunities' | 'startups'>('opportunities')
const tabs = computed(() => [{ key: 'opportunities', label: t('iw.matches.opportunities'), count: data.value?.opportunities.length ?? 0 }, { key: 'startups', label: t('iw.matches.startups'), count: data.value?.startups.length ?? 0 }])
const shown = computed(() => data.value?.[tab.value] ?? [])
const target = ref<ListingCard | null>(null)
const reason = ref('sector')
const REASONS = ['sector', 'stage', 'ticket', 'region', 'other']
const busy = ref(false)
const dismiss = async () => {
  if (!target.value) return
  busy.value = true
  try {
    await api.post(`/directory/listings/${target.value.id}/dismiss`, { reason: reason.value })
    toastSuccess(t('iw.matches.dismissed'))
    target.value = null
    await refresh()
  } finally { busy.value = false }
}
const restore = async () => { await api.del('/investor/directory/dismissed'); await refresh() }
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.matches.title')" :sub="$t('iw.matches.sub')">
      <AppButton to="/app/investor/profile" variant="secondary">{{ $t('iw.matches.tune') }}</AppButton>
    </PageHeader>
    <MemberGate>
      <div v-if="loading && !data" class="grid gap-5 md:grid-cols-2 xl:grid-cols-3"><ListingCardSkeleton :count="3" /></div>
      <template v-else-if="data">
        <Tabs v-model="tab" :tabs="tabs" variant="pills" />
        <div v-if="shown.length" class="mt-6 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          <div v-for="c in shown" :key="c.id" class="flex flex-col gap-2">
            <ListingOpportunityCard v-if="c.type === 'opportunity'" :item="c" /><ListingStartupCard v-else :item="c" />
            <button type="button" class="self-start rounded-lg px-2 py-1 text-sm text-muted hover:text-ink kbd-focus" @click="target = c; reason = 'sector'">{{ $t('iw.matches.notForMe') }}</button>
          </div>
        </div>
        <EmptyState v-else class="mt-6" :title="$t('iw.matches.empty')" :text="$t('iw.matches.emptyText')" />
        <p v-if="data.dismissed" class="mt-6 text-sm text-muted">{{ $t('iw.matches.hiddenCount', { n: data.dismissed }, data.dismissed) }} <button type="button" class="link" @click="restore">{{ $t('iw.matches.restore') }}</button></p>
      </template>
    </MemberGate>
    <Modal :open="!!target" :title="$t('iw.matches.whyTitle')" @close="target = null">
      <p class="mb-4 text-t2">{{ $t('iw.matches.whyText', { name: target?.name ?? '' }) }}</p>
      <FormField v-model="reason" type="radio-cards" name="reason" :label="$t('iw.matches.reason')" :options="REASONS.map((r) => ({ value: r, label: $t(`iw.matches.reasons.${r}`) }))" />
      <template #footer><AppButton variant="ghost" @click="target = null">{{ $t('common.cancel') }}</AppButton><AppButton :loading="busy" @click="dismiss">{{ $t('iw.matches.hide') }}</AppButton></template>
    </Modal>
  </div>
</template>
