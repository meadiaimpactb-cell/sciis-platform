<script setup lang="ts">
/**
 * «مشاريعنا» — every project the companies of the group have delivered, in the order the council set in admin → content →
 * «مشاريعنا»: a banner of the real logos, then one mosaic where projects with a photograph take a large tile and the
 * rest a plate led by the logo. Each opens its own website, so a visitor checks for themselves that it works. The
 * fields filter the list; the counts in the banner come from the projects themselves.
 */
definePageMeta({ layout: 'default' })
const { t } = useI18n()
// CMS — title and lead are editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('portfolio')
const { data: projects } = await usePortfolio()

const fields = computed(() => {
  const count = new Map<string, number>()
  for (const p of projects.value) if (p.sector) count.set(p.sector, (count.get(p.sector) ?? 0) + 1)
  return [...count].map(([name, n]) => ({ name, n }))
})
const field = ref('')
watch(fields, (f) => { if (field.value && !f.some((x) => x.name === field.value)) field.value = '' })
const shown = computed(() => (field.value ? projects.value.filter((p) => p.sector === field.value) : projects.value))
// the list answers a filter with a short arrival; the first view keeps the site's own entrance
const changed = ref(false)
const bar = ref<HTMLElement | null>(null)
const choose = (name: string, e: Event) => {
  if (field.value === name) return
  changed.value = true
  field.value = name
  const chip = e.currentTarget as HTMLElement
  const box = bar.value
  if (box && box.scrollWidth > box.clientWidth) {
    const a = chip.getBoundingClientRect(); const b = box.getBoundingClientRect()
    box.scrollBy({ left: a.left + a.width / 2 - (b.left + b.width / 2), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
  }
}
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
        <div v-if="fields.length > 1" ref="bar" role="group" :aria-label="$t('portfolio.fields')" class="pf__fields">
          <button type="button" class="pf__field kbd-focus" :aria-pressed="!field" @click="choose('', $event)">{{ $t('portfolio.all') }}<span class="num">{{ projects.length }}</span></button>
          <button v-for="f in fields" :key="f.name" type="button" class="pf__field kbd-focus" :aria-pressed="field === f.name" @click="choose(f.name, $event)">{{ f.name }}<span class="num">{{ f.n }}</span></button>
        </div>
        <p class="sr-only" role="status">{{ changed ? $t('portfolio.shown', shown.length) : '' }}</p>
        <div :key="field" class="pf__grid" :class="changed && 'pf__grid--again'">
          <PortfolioTile v-for="(p, i) in shown" :key="p.id" v-reveal :item="p" :style="{ '--i': Math.min(i, 9) }" />
        </div>
      </div>
    </section>
    <section v-else class="container-x section-y">
      <EmptyState :title="$t('portfolio.empty')" :text="$t('portfolio.emptyText')" class="mx-auto max-w-xl"><AppButton to="/" variant="outline">{{ $t('nav.home') }}</AppButton></EmptyState>
    </section>

    <SiteClosing button="portfolio.join" :title="$t('portfolio.closingTitle')" :text="$t('portfolio.closingText')" />
  </div>
</template>

<style scoped>
.pf-facts { font: 500 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.pf { padding-block: 44px 96px; }
.pf__fields { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 36px; }
.pf__field { display: inline-flex; flex: none; align-items: center; gap: 8px; min-height: 40px; padding-inline: 16px; border: 1px solid rgb(var(--c-border)); border-radius: 999px; background: var(--bg1); font: 500 14.5px/1.5 var(--fb); color: var(--t2); transition: background-color 200ms, color 200ms, border-color 200ms; }
.pf__field .num { font-size: 13px; color: var(--t3); }
.pf__field:hover { border-color: rgba(var(--fg-rgb), 0.4); color: var(--fg); }
.pf__field[aria-pressed='true'] { border-color: var(--fg); background: var(--fg); color: var(--bg1); }
.pf__field[aria-pressed='true'] .num { color: inherit; opacity: 0.8; }

/* one mosaic: a photograph takes four places, a plate one; a plate further down fills a gap left between photographs */
.pf__grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-auto-flow: row dense; gap: 20px; }
.pf__grid > :deep(.ptile--photo) { grid-column: span 2; grid-row: span 2; }
.pf__grid--again > * { animation: rise-in 520ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(var(--i, 0) * 35ms); }

@media (max-width: 1023px) {
  .pf { padding-block: 28px 72px; }
  .pf__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .pf__grid > :deep(.ptile--photo) { grid-row: auto; }
  .pf__fields { flex-wrap: nowrap; margin-inline: -32px; margin-bottom: 26px; padding: 4px 32px; overflow-x: auto; scrollbar-width: none; }
  .pf__fields::-webkit-scrollbar { display: none; }
  .pf__field { min-height: 44px; }
}
@media (max-width: 639px) {
  .pf { padding-block: 20px 56px; }
  .pf__grid { grid-template-columns: minmax(0, 1fr); gap: 14px; }
  .pf__grid > :deep(.ptile--photo) { grid-column: auto; }
  .pf__fields { margin-inline: -16px; padding-inline: 16px; }
}
@media (prefers-reduced-motion: reduce) { .pf__grid--again > * { animation: none; } }
</style>
