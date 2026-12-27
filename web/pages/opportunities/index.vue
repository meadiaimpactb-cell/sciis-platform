<script setup lang="ts">
/** Hub of impact opportunities: live counters, the four categories, what is new, every open opportunity with filters. */
import type { OpportunitySummary } from '~/types/directory'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
const api = useApi()
useSeo(() => ({ title: t('directory.opportunities.title'), description: t('directory.opportunities.meta'), jsonLd: { '@type': 'CollectionPage', name: t('directory.opportunities.title'), description: t('directory.opportunities.meta') } }))
const req = useAsyncData(`opportunities-summary-${locale.value}`, () => api.get<{ data: OpportunitySummary }>('/directory/opportunities/summary').then((r) => r.data).catch(() => null), { deep: true })
useMemberRefresh(req.refresh)
// The hub lists what can still be joined and what is announced; choosing a status shows the others too.
const [list] = await Promise.all([useListingList('opportunities', {}, 12, { status: 'open,closing_soon,coming_soon' }), req])
const summary = req.data
const { callRequest } = usePlatformContact()
</script>

<template>
  <div>
    <ListingHubHeader :title="$t('directory.opportunities.title')" :lead="$t('directory.opportunities.lead')" :crumbs="[{ to: '/', label: $t('nav.home') }, { label: $t('directory.opportunities.short') }]">
      <template v-if="summary?.entities_count" #counters>
        <ListingCounter :label="$t('directory.opportunities.open')" :value="summary?.open_count" />
        <ListingCounter :label="$t('directory.opportunities.sought')" :value="summary?.total_sought" money />
        <ListingCounter :label="$t('directory.opportunities.entities')" :value="summary?.entities_count" />
      </template>
    </ListingHubHeader>
    <div class="container-x space-y-12 py-10">
      <ListingFinder :list="list" target="results" />
      <section v-if="summary?.categories.length" :aria-label="$t('directory.opportunities.categories')"><h2 class="sr-only">{{ $t('directory.opportunities.categories') }}</h2><div class="ctiles"><ListingCategoryTile v-for="(c, i) in summary.categories" :key="c.key" :item="c" :eager="i < 2" /></div></section>
      <ListingStrip v-if="!list.activeCount.value && (list.meta.value?.total ?? 0) > 12" :title="$t('directory.opportunities.newThisMonth')" :items="summary?.new_this_month" />
      <section id="results" class="scroll-mt-28" :aria-label="$t('directory.opportunities.all')">
        <h2 class="mb-4 font-display text-2xl font-bold text-ink">{{ $t('directory.opportunities.all') }}</h2>
        <ListingFilterBar :list="list"><template #view><ListingViewToggle :list="list" other="rows" /></template></ListingFilterBar>
        <ListingResults class="mt-6" :list="list" />
      </section>
      <ListingHowItArrives />
      <section v-if="$btn('opportunities.owner') || (callRequest && $btn('opportunities.call'))" class="cta-band" data-theme="dark">
        <div><h2 class="font-display text-2xl font-bold text-ink">{{ $t('directory.opportunities.ctaTitle') }}</h2><p class="mt-2 max-w-xl text-text">{{ $t('directory.opportunities.ctaText') }}</p></div>
        <div class="flex flex-wrap gap-3"><AppButton v-if="$btn('opportunities.owner')" to="/for-opportunity-owners" size="lg">{{ $t('directory.opportunities.cta') }}</AppButton><AppButton v-if="callRequest && $btn('opportunities.call')" to="/request-call" size="lg" variant="secondary"><UiIcon name="phone" />{{ $t('nav.requestCall') }}</AppButton></div>
      </section>
    </div>
  </div>
</template>
