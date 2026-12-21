<script setup lang="ts">
/** Saved opportunities and followed companies, with what changed since they were marked (new round, file, reading, update). */
import type { ListingCard } from '~/types/directory'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.saved.title') })
const api = useApi()
const auth = useAuthStore()
type Saved = { opportunities: ListingCard[], startups: ListingCard[] }
const { data, loading } = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: Saved }>('/investor/directory/saved').then((r) => r.data) : Promise.resolve(null)))
const tab = ref<'opportunities' | 'startups'>('opportunities')
const tabs = computed(() => [{ key: 'opportunities', label: t('iw.saved.opportunities'), count: data.value?.opportunities.length ?? 0 }, { key: 'startups', label: t('iw.saved.startups'), count: data.value?.startups.length ?? 0 }])
const shown = computed(() => data.value?.[tab.value] ?? [])
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.saved.title')" :sub="$t('iw.saved.sub')" />
    <MemberGate>
      <div v-if="loading && !data" class="grid gap-5 md:grid-cols-2 xl:grid-cols-3"><ListingCardSkeleton :count="3" /></div>
      <template v-else-if="data">
        <Tabs v-model="tab" :tabs="tabs" variant="pills" />
        <div v-if="shown.length" class="mt-6 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          <template v-for="c in shown" :key="c.id"><ListingOpportunityCard v-if="c.type === 'opportunity'" :item="c" /><ListingStartupCard v-else :item="c" /></template>
        </div>
        <EmptyState v-else class="mt-6" :title="$t('iw.saved.empty')" :text="$t('iw.saved.emptyText')" />
        <p class="mt-6 text-sm text-muted">{{ $t('iw.saved.alerts') }}</p>
      </template>
    </MemberGate>
  </div>
</template>
