<script setup lang="ts">
/** Directory of impact startups: search, counters, filters in the address, cards or a comparison table, two strips. */
import type { StartupSummary } from '~/types/directory'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
const api = useApi()
useSeo(() => ({ title: t('directory.startups.title'), description: t('directory.startups.meta'), jsonLd: { '@type': 'CollectionPage', name: t('directory.startups.title'), description: t('directory.startups.meta') } }))
const summaryReq = useAsyncData(`startups-summary-${locale.value}`, () => api.get<{ data: StartupSummary }>('/directory/startups/summary').then((r) => r.data).catch(() => null), { deep: true })
useMemberRefresh(summaryReq.refresh)
const [list] = await Promise.all([useListingList('startups'), summaryReq])
const summary = summaryReq.data
const strips = computed(() => !list.activeCount.value && (list.meta.value?.current_page ?? 1) === 1)
</script>

<template>
  <div>
    <ListingHubHeader :title="$t('directory.startups.title')" :lead="$t('directory.startups.lead')" :crumbs="[{ to: '/', label: $t('nav.home') }, { label: $t('directory.startups.short') }]">
      <template v-if="summary?.listed_count" #counters>
        <ListingCounter :label="$t('directory.startups.listed')" :value="summary?.listed_count" />
        <ListingCounter :label="$t('directory.startups.raising')" :value="summary?.raising_count" />
        <ListingCounter :label="$t('directory.startups.raised')" :value="summary?.total_raised" money />
      </template>
    </ListingHubHeader>
    <div class="container-x space-y-10 py-10">
      <ListingFinder :list="list" target="results" />
      <template v-if="strips && (list.meta.value?.total ?? 0) > 12">
        <ListingStrip :title="$t('directory.startups.funded')" :items="summary?.recently_funded" />
        <ListingStrip :title="$t('directory.startups.newest')" :items="summary?.new_listings" />
      </template>
      <section id="results" class="scroll-mt-28" :aria-label="$t('directory.startups.all')">
        <h2 class="mb-4 font-display text-2xl font-bold text-ink">{{ $t('directory.startups.all') }}</h2>
        <ListingFilterBar :list="list"><template #view><ListingViewToggle :list="list" other="table" /></template></ListingFilterBar>
        <ListingResults class="mt-6" :list="list" />
      </section>
      <section v-if="$btn('startups.register')" class="cta-band" data-theme="dark">
        <div><h2 class="font-display text-2xl font-bold text-ink">{{ $t('directory.startups.ctaTitle') }}</h2><p class="mt-2 max-w-xl text-text">{{ $t('directory.startups.ctaText') }}</p></div>
        <AppButton to="/for-startups" size="lg">{{ $t('directory.startups.cta') }}</AppButton>
      </section>
    </div>
  </div>
</template>
