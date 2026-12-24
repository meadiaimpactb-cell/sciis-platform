<script setup lang="ts">
/** One category of opportunities: its definition, its figures, filters, grid or rows, and a notice when it is empty. */
import type { OpportunitySummary } from '~/types/directory'

definePageMeta({ layout: 'default', validate: (r) => ['real-estate', 'waqf', 'heritage-tourism', 'professional'].includes(String(r.params.category)) })
const { t, locale } = useI18n()
const api = useApi()
const slug = String(useRoute().params.category)
const key = slug.replace('-', '_')
const title = t(`directory.category.${key}.title`)
useSeo({ title, description: t(`directory.category.${key}.text`), jsonLd: { '@type': 'CollectionPage', name: title, description: t(`directory.category.${key}.text`) } })
const req = useAsyncData(`opportunities-summary-${locale.value}`, () => api.get<{ data: OpportunitySummary }>('/directory/opportunities/summary').then((r) => r.data).catch(() => null), { deep: true })
useMemberRefresh(req.refresh)
const [list] = await Promise.all([useListingList('opportunities', { category: slug }), req])
const row = computed(() => req.data.value?.categories.find((c) => c.slug === slug) ?? null)
// with nothing listed in the category, it is not the filters that hide it
const filtered = computed(() => list.activeCount.value > 0 && list.facets.value?.total !== 0)
const subscribed = computed(() => (req.data.value?.subscribed ?? []).includes(key))
</script>

<template>
  <div>
    <section class="dir-head">
      <div class="container-x relative grid items-center gap-8 py-10 lg:grid-cols-[1.25fr_1fr] lg:py-14">
        <div>
          <nav class="crumbs mb-4 flex flex-wrap items-center gap-2 text-sm text-muted" :aria-label="$t('news.breadcrumb')"><NuxtLink :to="$localePath('/')" class="hover:text-ink">{{ $t('nav.home') }}</NuxtLink><span aria-hidden="true">/</span><NuxtLink :to="$localePath('/opportunities')" class="hover:text-ink">{{ $t('directory.opportunities.short') }}</NuxtLink><span aria-hidden="true">/</span><span aria-current="page">{{ title }}</span></nav>
          <h1>{{ title }}</h1>
          <p class="mt-3 max-w-xl text-lg text-text">{{ $t(`directory.category.${key}.text`) }}</p>
          <dl v-if="row?.open_count || row?.total_sought" class="mt-7 flex flex-wrap gap-x-10 gap-y-5">
            <ListingCounter :label="$t('directory.opportunities.open')" :value="row?.open_count" />
            <ListingCounter :label="$t('directory.opportunities.sought')" :value="row?.total_sought" money />
            <ListingCounter v-if="row?.lowest_ticket != null" :label="$t('directory.opportunities.lowest')" :value="row.lowest_ticket" money />
          </dl>
        </div>
        <div class="cat-photo hidden lg:block"><EmblemWindow><SitePhoto :name="CATEGORY_PHOTOS[key] ?? 'riyadh-dusk'" sizes="560px" priority /></EmblemWindow></div>
      </div>
    </section>
    <div class="container-x space-y-12 py-10">
      <ListingFinder :list="list" target="results" />
      <section id="results" class="scroll-mt-28" :aria-label="title">
        <ListingFilterBar :list="list"><template #view><ListingViewToggle :list="list" other="rows" /></template></ListingFilterBar>
        <ListingResults class="mt-6" :list="list">
          <template #empty>
            <EmptyState icon="search" :title="$t(filtered ? 'directory.empty.title' : 'directory.category.emptyTitle')" :text="$t(filtered ? 'directory.empty.text' : 'directory.category.emptyText')"><div class="flex flex-wrap justify-center gap-3"><AppButton v-if="list.activeCount.value" variant="secondary" @click="list.clear()">{{ $t('directory.filter.clear') }}</AppButton><ListingSubscribe type="opportunity" :category="key" :active="subscribed" variant="primary" /></div></EmptyState>
          </template>
        </ListingResults>
      </section>
      <section v-if="list.cards.value.length" class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-border bg-surface p-6"><div><h2 class="card-title">{{ $t('directory.subscribe.title') }}</h2><p class="text-muted">{{ $t('directory.subscribe.text') }}</p></div><ListingSubscribe type="opportunity" :category="key" :active="subscribed" /></section>
      <ListingHowItArrives />
    </div>
  </div>
</template>

<style scoped>
.cat-photo { --r: 150px; height: 320px; }
</style>
