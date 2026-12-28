<script setup lang="ts">
/** An impact opportunity on one page: overview, fact sheet, financials, impact, entity, evaluation, risks, documents. */
import type { DocumentRow, NewsTab, RequestType } from '~/types/directory'

definePageMeta({ layout: 'default' })
const { t } = useI18n()
const api = useApi()
const route = useRoute()
const auth = useAuthStore()
const localePath = useLocalePath()
const siteUrl = useSiteUrl()
const slug = String(route.params.slug)
const { profile, refresh, error } = await useListingProfile('opportunities', slug)
if (!profile.value && !(import.meta.client && auth.isAuthenticated)) throw createError(error.value ? { statusCode: 503, statusMessage: 'Service unavailable', fatal: true } : { statusCode: 404, statusMessage: 'Not found', fatal: true })
// An address with another category leads to the right one.
if (profile.value?.category && profile.value.category.slug !== route.params.category && profile.value.path) await navigateTo(localePath(profile.value.path), { redirectCode: 301, replace: true })

provide('lock-bare', true)
const name = computed(() => openValue(profile.value?.name) ?? t('directory.hiddenName'))
const docs = ref<DocumentRow[]>([])
const news = ref<NewsTab | null>(null)
const loadMore = async () => {
  const get = <T>(k: string) => api.get<{ data: T }>(`/directory/opportunities/${encodeURIComponent(slug)}/tabs/${k}`).then((r) => r.data).catch(() => null)
  const [d, n] = await Promise.all([get<{ items: DocumentRow[] }>('documents'), get<NewsTab>('news')])
  docs.value = d?.items ?? []
  news.value = n
}
onMounted(loadMore)
useContentRefresh(loadMore)
const reload = async () => { await refresh(); await loadMore() }
watch(() => profile.value?.viewer, (v, old) => { if (old && v !== old) void loadMore() })

const p = computed(() => profile.value!)
const financials = computed(() => openValue(p.value.financials?.data))
const entity = computed(() => openValue(p.value.entity?.data))
const funds = computed(() => openValue(p.value.ask.use_of_funds) ?? [])
const sections = computed(() => [
  { key: 'overview', show: true }, { key: 'facts', show: !!p.value.fact_sheet }, { key: 'financials', show: !!p.value.financials }, { key: 'impact', show: !!p.value.impact_section },
  { key: 'entity', show: !!p.value.entity }, { key: 'evaluation', show: !!p.value.evaluation_section?.badge }, { key: 'risks', show: isLocked(p.value.risks) || !!openValue(p.value.risks)?.length },
  { key: 'documents', show: docs.value.length > 0 }, { key: 'news', show: !!news.value?.items.length }, { key: 'location', show: !!p.value.location },
].filter((s) => s.show).map((s) => ({ key: s.key, label: t(`directory.sections.${s.key}`) })))

const hub = ref<{ ask: (t: RequestType) => void, show: (id: string) => void, view: (f: { share?: string | null, document?: string | null }) => void } | null>(null)
const askMemo = () => hub.value?.ask('deck')
const first = profile.value
if (first) {
  useSeo(() => {
    const o = profile.value ?? first
    return {
      title: name.value, description: o.tagline ?? undefined, image: o.cover_url ?? undefined,
      jsonLd: { '@type': 'BreadcrumbList', itemListElement: [{ '@type': 'ListItem', position: 1, name: t('nav.home'), item: `${siteUrl}${localePath('/')}` }, { '@type': 'ListItem', position: 2, name: t('directory.opportunities.short'), item: `${siteUrl}${localePath('/opportunities')}` }, ...(o.category ? [{ '@type': 'ListItem', position: 3, name: o.category.label, item: `${siteUrl}${localePath(`/opportunities/${o.category.slug}`)}` }] : []), { '@type': 'ListItem', position: o.category ? 4 : 3, name: name.value }] },
    }
  })
}
</script>

<template>
  <div v-if="profile" class="pb-28 lg:pb-16">
    <ListingProfileHead :item="p" :crumbs="[{ to: '/', label: $t('nav.home') }, { to: '/opportunities', label: $t('directory.opportunities.short') }, ...(p.category ? [{ to: `/opportunities/${p.category.slug}`, label: p.category.label }] : []), { label: name }]" />
    <nav class="sticky top-[var(--header-h,76px)] z-20 border-b border-border bg-surface/95 backdrop-blur" :aria-label="$t('directory.sections.nav')"><ul class="container-x flex gap-1 overflow-x-auto scrollbar-thin"><li v-for="s in sections" :key="s.key"><a :href="`#${s.key}`" class="block whitespace-nowrap rounded-lg px-4 py-3.5 text-sm font-medium text-t2 hover:bg-ink/5 hover:text-ink kbd-focus">{{ s.label }}</a></li></ul></nav>
    <div class="container-x grid gap-8 py-8 lg:grid-cols-[minmax(0,1fr)_372px] lg:items-start">
      <div class="min-w-0 space-y-14">
        <div id="overview" class="scroll-mt-36 space-y-8">
          <ListingCover class="pframe !aspect-[2/1] rounded-[18px]" :item="p" eager note sizes="(min-width: 1024px) 800px, 100vw" />
          <ListingGated v-if="p.added_value && !isLocked(p.added_value)" :value="p.added_value" shape="none"><template #default="{ value }"><p class="text-xl font-medium leading-9 text-ink"><span class="mb-1 block text-sm font-normal text-muted">{{ $t('directory.addedValue') }}</span>{{ value }}</p></template></ListingGated>
          <ListingTabOverview :item="p" single />
          <ListingSection v-if="funds.length" :title="$t('directory.panel.funds')" :meta="p.ask.meta" note><ul class="space-y-4 rounded-3xl border border-border bg-surface p-6"><li v-for="f in funds" :key="f.item ?? ''"><span class="flex justify-between gap-3"><span class="text-text">{{ f.item }}</span><span class="num font-semibold text-ink">{{ f.percent }}%</span></span><span class="mt-1.5 block h-2 rounded-full bg-ink/10" aria-hidden="true"><span class="block h-full rounded-full bg-[var(--series-1)]" :style="{ width: `${f.percent}%` }" /></span></li></ul></ListingSection>
        </div>
        <ListingSection v-if="p.fact_sheet" id="facts" :title="$t('directory.facts.title', { v: p.category?.label ?? '' })" :meta="p.fact_sheet.meta"><ListingFacts :sheet="p.fact_sheet" @request="askMemo" /></ListingSection>
        <ListingSection v-if="p.financials" id="financials" :title="$t('directory.sections.financials')" :meta="p.financials.meta" note>
          <ListingLocked v-if="isLocked(p.financials.data)" :reason="p.financials.data.reason" shape="rows" @request="askMemo" />
          <div v-else-if="financials" class="grid gap-5 md:grid-cols-2">
            <div class="tcols md:col-span-2"><section v-for="k in (['structure', 'return_profile', 'cash_flow', 'exit'] as const).filter((x) => financials![x])" :key="k"><h3>{{ $t(`directory.financials.${k}`) }}</h3><p>{{ financials[k] }}</p></section></div>
            <section v-if="financials.assumptions.length" class="rounded-3xl border border-border bg-surface p-6 md:col-span-2"><h3 class="card-title">{{ $t('directory.financials.assumptions') }}</h3><dl class="mt-2 divide-y divide-border"><div v-for="(a, i) in financials.assumptions" :key="i" class="flex justify-between gap-6 py-3"><dt class="text-muted">{{ a.label }}</dt><dd class="font-semibold text-ink"><span class="num">{{ a.value }}</span></dd></div></dl></section>
          </div>
        </ListingSection>
        <div v-if="p.impact_section" id="impact" class="scroll-mt-36"><ListingTabImpact :data="p.impact_section" @request="askMemo" @documents="navigateTo('#documents')" /></div>
        <ListingSection v-if="p.entity" id="entity" :title="$t('directory.sections.entity')" :meta="p.entity.meta">
          <ListingLocked v-if="isLocked(p.entity.data)" :reason="p.entity.data.reason" shape="lines" @request="askMemo" />
          <div v-else-if="entity" class="rounded-3xl border border-border bg-surface p-6">
            <p class="text-lg font-semibold text-ink">{{ entity.name }} <span v-if="p.entity.type" class="text-base font-normal text-muted">({{ p.entity.type.label }})</span></p>
            <p v-if="entity.about" class="mt-2 text-text">{{ entity.about }}</p>
            <dl class="mt-5 grid gap-5 border-t border-border pt-5 sm:grid-cols-2 [&_dt]:text-sm [&_dt]:text-muted"><div v-if="entity.license_no"><dt>{{ $t('directory.entity.license') }}</dt><dd class="font-medium text-ink"><span class="num">{{ entity.license_no }}</span></dd></div><div v-if="entity.registration"><dt>{{ $t('directory.entity.registration') }}</dt><dd class="font-medium text-ink"><span class="num">{{ entity.registration }}</span></dd></div><div v-if="entity.governance" class="sm:col-span-2"><dt>{{ $t('directory.entity.governance') }}</dt><dd class="text-ink">{{ entity.governance }}</dd></div><div v-if="entity.past_projects.length" class="sm:col-span-2"><dt>{{ $t('directory.entity.past') }}</dt><dd><ul><li v-for="(x, i) in entity.past_projects" :key="i" class="text-ink">{{ x.title }} <span v-if="x.year" class="num text-muted">({{ x.year }})</span></li></ul></dd></div></dl>
          </div>
        </ListingSection>
        <ListingSection v-if="p.evaluation_section?.badge" id="evaluation" :title="$t('directory.sections.evaluation')"><ListingEvaluationCard :value="p.evaluation_section.badge" :summary="p.evaluation_section.summary" /></ListingSection>
        <ListingSection v-if="sections.some((s) => s.key === 'risks')" id="risks" :title="$t('directory.sections.risks')">
          <ListingGated :value="p.risks" shape="rows" @request="askMemo"><template #default="{ value }"><ul class="divide-y divide-border rounded-3xl border border-border bg-surface"><li v-for="(r, i) in value" :key="i" class="grid gap-2 p-5 md:grid-cols-2 md:gap-8"><p><span class="block text-sm text-muted">{{ $t('directory.risks.risk') }}</span><b class="font-semibold text-ink">{{ r.risk }}</b></p><p><span class="block text-sm text-muted">{{ $t('directory.risks.mitigation') }}</span><span class="text-text">{{ r.mitigation ?? '—' }}</span></p></li></ul></template></ListingGated>
        </ListingSection>
        <ListingSection v-if="docs.length" id="documents" :title="$t('directory.sections.documents')"><ListingTabDocuments :items="docs" :item="p" @view="(f) => hub?.view(f)" @request="askMemo" /></ListingSection>
        <ListingSection v-if="news?.items.length" id="news" :title="$t('directory.sections.news')"><ListingTabNews :data="news" /></ListingSection>
        <ListingSection v-if="p.location" id="location" :title="$t('directory.sections.location')"><ListingGated :value="p.location" @request="askMemo"><template #default="{ value }"><ListingMapBox :point="value" /></template></ListingGated></ListingSection>
        <div v-if="p.consents" class="grid gap-5 xl:grid-cols-2"><ListingMyRequests :items="p.my_requests" @open="(id) => hub?.show(id)" /><ListingNotes :listing="p.id" /></div>
      </div>
      <ListingActionPanel class="lg:sticky lg:top-[calc(var(--header-h,76px)+72px)]" :item="p" @request="(x) => hub?.ask(x)" @open="(id) => hub?.show(id)" />
    </div>
    <section v-if="p.similar.length" class="container-x pt-6"><h2 class="mb-5 font-display text-2xl font-bold text-ink">{{ $t('directory.opportunities.similar') }}</h2><div class="lgrid"><ListingCard v-for="i in p.similar" :key="i.id" :item="i" /></div></section>
    <ListingActionBar :item="p" @request="(x) => hub?.ask(x)" @open="(id) => hub?.show(id)" />
    <ListingRequestHub ref="hub" :item="p" @changed="reload" />
  </div>
  <div v-else class="container-x section-y"><EmptyState icon="search" :title="$t('directory.missing.title')" :text="$t('directory.missing.text')"><AppButton to="/opportunities">{{ $t('directory.opportunities.all') }}</AppButton></EmptyState></div>
</template>
