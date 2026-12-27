<script setup lang="ts">
/**
 * Company profile: a fixed head, nine tabs kept in the address (`?tab=funding`), and the current ask always in view —
 * a sticky panel on wide screens, a bottom bar on phones. Public fields are prerendered; members' fields load after.
 */
import type { ContactTab, DocumentRow, FundingTab, ImpactSection, NewsTab, RequestType, ResultsTab, TeamTab } from '~/types/directory'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
const api = useApi()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const localePath = useLocalePath()
const siteUrl = useSiteUrl()
const { track } = useTrack()
const slug = String(route.params.slug)
const { profile, refresh, error } = await useListingProfile('startups', slug)
if (!profile.value && !(import.meta.client && auth.isAuthenticated)) throw createError(error.value ? { statusCode: 503, statusMessage: 'Service unavailable', fatal: true } : { statusCode: 404, statusMessage: 'Not found', fatal: true })

const name = computed(() => openValue(profile.value?.name) ?? '')
const TABS = ['overview', 'funding', 'results', 'ask', 'impact', 'team', 'news', 'documents', 'contact'] as const
type TabKey = (typeof TABS)[number]
const asTab = (v: unknown): TabKey => (TABS.includes(v as TabKey) ? (v as TabKey) : 'overview')
const tab = ref<TabKey>('overview')
const guest = computed(() => ['visitor', 'registered'].includes(profile.value?.viewer ?? 'visitor'))
const tabs = computed(() => TABS.map((key) => ({
  key, label: t(`directory.tabs.${key}`), locked: guest.value && ['funding', 'results', 'ask'].includes(key),
  count: key === 'news' ? profile.value?.tabs.news || undefined : key === 'documents' ? profile.value?.tabs.documents || undefined : undefined,
})))

interface TabData { funding: FundingTab, results: ResultsTab, impact: ImpactSection, team: TeamTab, news: NewsTab, documents: { items: DocumentRow[] }, contact: ContactTab }
const cache = reactive<{ [K in keyof TabData]?: TabData[K] }>({})
const failed = ref(false)
const load = async (key: TabKey, again = false) => {
  if (key === 'overview' || key === 'ask' || (cache[key as keyof TabData] && !again)) return
  failed.value = false
  try {
    const r = await api.get<{ data: never }>(`/directory/startups/${encodeURIComponent(slug)}/tabs/${key}`)
    cache[key as keyof TabData] = r.data
  } catch { failed.value = true }
}
const bar = ref<HTMLElement | null>(null)
const setTab = (key: string, scroll = false) => {
  void router.replace({ query: { ...route.query, tab: key === 'overview' ? undefined : key }, hash: '' })
  if (scroll) bar.value?.scrollIntoView({ block: 'start' })
}
const sync = () => {
  tab.value = asTab(route.query.tab)
  void load(tab.value)
}
onMounted(sync)
watch(() => route.query.tab, (v, old) => { if (v !== old) { sync(); track('profile_tab_viewed', { tab: tab.value }) } })

const reload = async () => {
  await refresh()
  for (const k of Object.keys(cache)) delete cache[k as keyof TabData]
  await load(tab.value)
}
watch(() => profile.value?.viewer, (v, old) => { if (old && v !== old) void reload() })
// saved in the panel meanwhile: the open tab is read again in place, the others when they are opened
useContentRefresh(() => {
  for (const k of Object.keys(cache)) if (k !== tab.value) delete cache[k as keyof TabData]
  return load(tab.value, true)
})

const hub = ref<{ ask: (t: RequestType) => void, show: (id: string) => void, view: (f: { share?: string | null, document?: string | null }) => void } | null>(null)
const askDeck = () => hub.value?.ask('deck')

const abs = (u: string) => (u.startsWith('http') ? u : `${siteUrl}${u}`)
const first = profile.value
if (first) {
  useSeo(() => {
    const p = profile.value ?? first
    return {
      title: name.value,
      description: p.tagline ?? openValue(p.overview.about)?.slice(0, 160) ?? undefined,
      image: p.cover_url ?? undefined,
      jsonLd: [
        {
          '@type': 'Organization', name: name.value, alternateName: p.name_en ?? undefined, description: p.tagline ?? undefined, url: p.links.website ?? `${siteUrl}${localePath(p.path ?? '/startups')}`,
          logo: p.logo_url ? abs(p.logo_url) : undefined, foundingDate: p.founded_year ? String(p.founded_year) : undefined, numberOfEmployees: p.team_size ? { '@type': 'QuantitativeValue', value: p.team_size } : undefined,
          address: p.city ? { '@type': 'PostalAddress', addressLocality: p.city, addressCountry: 'SA' } : undefined, sameAs: Object.values(p.links).filter(Boolean),
        },
        { '@type': 'BreadcrumbList', itemListElement: [{ '@type': 'ListItem', position: 1, name: t('nav.home'), item: `${siteUrl}${localePath('/')}` }, { '@type': 'ListItem', position: 2, name: t('directory.startups.short'), item: `${siteUrl}${localePath('/startups')}` }, { '@type': 'ListItem', position: 3, name: name.value }] },
      ],
    }
  })
}
</script>

<template>
  <div v-if="profile" class="pb-28 lg:pb-16">
    <ListingProfileHead :item="profile" :crumbs="[{ to: '/', label: $t('nav.home') }, { to: '/startups', label: $t('directory.startups.short') }, { label: name }]" />
    <div ref="bar" class="sticky top-[var(--header-h,76px)] z-20 scroll-mt-20 border-b border-border bg-surface/95 backdrop-blur"><div class="container-x"><Tabs :tabs="tabs" :model-value="tab" class="!border-b-0" @update:model-value="(k) => setTab(k)" /></div></div>
    <div class="container-x grid gap-8 py-8 lg:grid-cols-[minmax(0,1fr)_372px] lg:items-start">
      <div class="min-w-0 space-y-12">
        <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`">
          <ListingTabOverview v-if="tab === 'overview'" :item="profile" @tab="(k) => setTab(k, true)" />
          <LazyListingTabAsk v-else-if="tab === 'ask'" :data="profile.ask" :item="profile" @request="askDeck" />
          <EmptyState v-else-if="failed" icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="load(tab)">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
          <LazyListingTabFunding v-else-if="tab === 'funding' && cache.funding" :data="cache.funding" @request="askDeck" />
          <LazyListingTabResults v-else-if="tab === 'results' && cache.results" :data="cache.results" @request="askDeck" />
          <LazyListingTabImpact v-else-if="tab === 'impact' && cache.impact" :data="cache.impact" @request="askDeck" @documents="setTab('documents', true)" />
          <LazyListingTabTeam v-else-if="tab === 'team' && cache.team" :data="cache.team" @request="askDeck" />
          <LazyListingTabNews v-else-if="tab === 'news' && cache.news" :data="cache.news" />
          <LazyListingTabDocuments v-else-if="tab === 'documents' && cache.documents" :items="cache.documents.items" :item="profile" @view="(f) => hub?.view(f)" @request="askDeck" />
          <LazyListingTabContact v-else-if="tab === 'contact' && cache.contact" :data="cache.contact" :item="profile" @request="askDeck" />
          <div v-else class="space-y-4" aria-busy="true"><span class="skeleton block h-8 w-56" /><div class="grid gap-4 sm:grid-cols-2"><span v-for="i in 4" :key="i" class="skeleton h-28 rounded-3xl" /></div></div>
        </div>
        <div v-if="profile.consents" class="grid gap-5 xl:grid-cols-2"><ListingMyRequests :items="profile.my_requests" @open="(id) => hub?.show(id)" /><ListingNotes :listing="profile.id" /></div>
      </div>
      <ListingActionPanel class="lg:sticky lg:top-[calc(var(--header-h,76px)+72px)]" :item="profile" @request="(x) => hub?.ask(x)" @open="(id) => hub?.show(id)" />
    </div>
    <section v-if="profile.similar.length" class="container-x pt-6"><h2 class="mb-5 font-display text-2xl font-bold text-ink">{{ $t('directory.startups.similar') }}</h2><div class="lgrid"><ListingCard v-for="i in profile.similar" :key="i.id" :item="i" /></div></section>
    <ListingActionBar :item="profile" @request="(x) => hub?.ask(x)" @open="(id) => hub?.show(id)" />
    <ListingRequestHub ref="hub" :item="profile" @changed="reload" />
  </div>
  <div v-else class="container-x section-y"><EmptyState icon="search" :title="$t('directory.missing.title')" :text="$t('directory.missing.text')"><AppButton to="/startups">{{ $t('directory.startups.all') }}</AppButton></EmptyState></div>
</template>
