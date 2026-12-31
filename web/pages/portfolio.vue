<script setup lang="ts">
/**
 * «مشاريعنا» — every project the companies of the group have delivered, in the order the council set in admin → content →
 * «مشاريعنا»: a banner of the real logos, then one mosaic where projects with a photograph take a large tile and the
 * rest a plate led by the logo. Each opens its own website, so a visitor checks for themselves that it works, and each
 * carries «اطلب لقاءً تعريفيًا»: a window that takes a mobile number and an e-mail for the council to call back
 * (components/portfolio/MeetingModal.vue). The counts in the banner come from the projects themselves.
 */
import type { PortfolioProject } from '~/types/api'

definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
// CMS — title and lead are editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('portfolio')
const { data: projects } = await usePortfolio()

const fields = computed(() => {
  const count = new Map<string, number>()
  for (const p of projects.value) if (p.sector) count.set(p.sector, (count.get(p.sector) ?? 0) + 1)
  return [...count].map(([name, n]) => ({ name, n }))
})
// the project a visitor asks to be introduced to; the window is loaded at the first request
const asked = ref<PortfolioProject | null>(null)
const meetMounted = ref(false)
const meet = (p: PortfolioProject) => { meetMounted.value = true; asked.value = p }
// a project the council hides while its window is open takes the window with it
watch(projects, (list) => { if (asked.value && !list.some((p) => p.id === asked.value?.id)) asked.value = null })
const live = computed(() => projects.value.filter((p) => p.url).length)
const facts = computed(() => [t('portfolio.countProjects', projects.value.length), fields.value.length > 1 && t('portfolio.countFields', fields.value.length), live.value > 0 && t('portfolio.countLive', live.value)])

const siteUrl = useSiteUrl()
useSeo(() => ({
  title: t('portfolio.metaTitle'),
  description: header.text('lead', 'portfolio.lead'),
  noindex: !projects.value.length,
  jsonLd: projects.value.length
    ? {
        '@type': 'ItemList',
        name: header.text('title', 'portfolio.title'),
        numberOfItems: projects.value.length,
        itemListElement: projects.value.map((p, i) => ({
          '@type': 'ListItem', position: i + 1,
          item: { '@type': 'Organization', name: p.name, ...(p.summary ? { description: p.summary } : {}), ...(p.url ? { url: p.url } : {}), ...(p.logo?.url ? { logo: new URL(p.logo.url, siteUrl).href } : {}) },
        })),
      }
    : undefined,
}))
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'portfolio.title')" :lead="header.text('lead', 'portfolio.lead')" :photo="null">
      <template v-if="projects.length" #media><PortfolioWall :items="projects" /></template>
      <template v-if="projects.length" #bottom><p class="pf-facts"><FactLine :items="facts" /></p></template>
    </PageHero>

    <section v-if="projects.length" class="pf" aria-labelledby="pf-title">
      <div class="container-x">
        <h2 id="pf-title" class="sr-only">{{ $t('portfolio.listTitle') }}</h2>
        <div class="pf__grid">
          <PortfolioTile v-for="p in projects" :key="p.id" v-reveal :item="p" @meet="meet" />
        </div>
      </div>
    </section>
    <section v-else class="container-x section-y">
      <EmptyState :title="$t('portfolio.empty')" :text="$t('portfolio.emptyText')" class="mx-auto max-w-xl"><AppButton to="/" variant="outline">{{ $t('nav.home') }}</AppButton></EmptyState>
    </section>

    <SiteClosing button="portfolio.join" :title="$t('portfolio.closingTitle')" :text="$t('portfolio.closingText')" />
    <LazyPortfolioMeetingModal v-if="meetMounted" :project="asked" @close="asked = null" />
  </div>
</template>

<style scoped>
.pf-facts { font: 500 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.pf { padding-block: 44px 96px; }

/* one mosaic: a photograph takes four places, a plate one; a plate further down fills a gap left between photographs */
.pf__grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-auto-flow: row dense; gap: 20px; }
.pf__grid > :deep(.ptile--photo) { grid-column: span 2; grid-row: span 2; }

@media (max-width: 1023px) {
  .pf { padding-block: 28px 72px; }
  .pf__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .pf__grid > :deep(.ptile--photo) { grid-row: auto; }
}
@media (max-width: 639px) {
  .pf { padding-block: 20px 56px; }
  .pf__grid { grid-template-columns: minmax(0, 1fr); gap: 14px; }
  .pf__grid > :deep(.ptile--photo) { grid-column: auto; }
}
</style>
