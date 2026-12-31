<script setup lang="ts">
/**
 * UX v4 — the plain-language glossary: every specialised word of the platform in one clear sentence and a real-life
 * example (glossary.terms.* in the locales, grouped by utils/glossary.ts), searchable and filterable by audience.
 * Each term has an anchor (#baseline …) so tooltips and help texts can link here. Header editable in admin → content.
 */
import { GLOSSARY_GROUPS, type GlossaryGroup, type GlossaryKey } from '~/utils/glossary'

definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const header = await usePageContent('glossary')
const siteUrl = useSiteUrl()

const groups = Object.keys(GLOSSARY_GROUPS) as GlossaryGroup[]
const all = groups.flatMap((g) => GLOSSARY_GROUPS[g].map((k) => ({ key: k as GlossaryKey, group: g })))
const entry = (k: GlossaryKey) => ({ term: t(`glossary.terms.${k}.term`), def: t(`glossary.terms.${k}.def`), example: t(`glossary.terms.${k}.example`) })

const q = ref('')
const group = ref<GlossaryGroup | 'all'>('all')
// Arabic search ignores diacritics and the hamza / taa-marbuta spelling variants people type interchangeably.
const fold = (s: string) => s.toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
const shown = computed(() => {
  const needle = fold(q.value.trim())
  return all.filter((x) => {
    if (group.value !== 'all' && x.group !== group.value) return false
    if (!needle) return true
    const e = entry(x.key)
    return fold(`${e.term} ${e.def} ${e.example}`).includes(needle)
  })
})
const shownGroups = computed(() => groups.map((key) => ({ key, items: shown.value.filter((x) => x.group === key) })).filter((g) => g.items.length))

useSeo(() => ({
  title: t('glossary.metaTitle'),
  description: header.text('lead', 'glossary.lead'),
  jsonLd: {
    '@type': 'DefinedTermSet',
    name: t('glossary.metaTitle'),
    url: `${siteUrl}/glossary`,
    hasDefinedTerm: all.map((x) => ({ '@type': 'DefinedTerm', name: entry(x.key).term, description: entry(x.key).def, url: `${siteUrl}/glossary#${x.key}` })),
  },
}))
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'glossary.title')" :lead="header.text('lead', 'glossary.lead')" :image="PAGE_PHOTOS['glossary']" :photo="header.photo.value">
      <template #bottom><span class="flex items-start gap-2.5"><HelpTip k="baseline" /><span>{{ $t('glossary.tipHint') }}</span></span></template>
    </PageHero>

    <section class="container-x section-y">
      <div class="glossary-bar">
        <label class="sr-only" for="glossary-q">{{ $t('glossary.search') }}</label>
        <div class="relative min-w-0 flex-1">
          <svg class="pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
          <input id="glossary-q" v-model="q" type="search" class="input ps-10" :placeholder="$t('glossary.searchPlaceholder')" autocomplete="off">
        </div>
        <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('glossary.kicker')">
          <button type="button" class="tab-pill" :class="group === 'all' && 'tab-pill-active'" :aria-pressed="group === 'all'" @click="group = 'all'">{{ $t('common.all') }}</button>
          <button v-for="g in groups" :key="g" type="button" class="tab-pill" :class="group === g && 'tab-pill-active'" :aria-pressed="group === g" @click="group = g">{{ $t(`glossary.groups.${g}`) }}</button>
        </div>
      </div>
      <p class="mt-4 text-sm text-muted num" aria-live="polite">{{ $t('glossary.count', { n: shown.length }) }}</p>

      <template v-if="shown.length">
        <section v-for="g in shownGroups" :key="g.key" class="mt-14" :aria-labelledby="`glossary-${g.key}`">
          <h2 :id="`glossary-${g.key}`" class="section-title">{{ $t(`glossary.groups.${g.key}`) }}</h2>
          <dl class="drows mt-6">
            <div v-for="x in g.items" :id="x.key" :key="x.key" class="glossary-row scroll-mt-44">
              <dt>{{ entry(x.key).term }}</dt>
              <dd><p class="!text-ink">{{ entry(x.key).def }}</p><p class="mt-2"><span class="font-semibold">{{ $t('glossary.example') }}:</span> {{ entry(x.key).example }}</p></dd>
            </div>
          </dl>
        </section>
      </template>
      <EmptyState v-else :title="$t('glossary.noResults')" class="mt-10 max-w-xl mx-auto" />

      <div v-if="$btn('glossary.contact')" class="mt-16 flex flex-wrap items-center justify-between gap-5 border-t border-ink/20 pt-8">
        <p class="font-display text-xl font-bold text-ink">{{ $t('glossary.needHelp') }}</p>
        <AppButton to="/contact" size="lg">{{ $t('glossary.contact') }}</AppButton>
      </div>
    </section>
  </div>
</template>

<style scoped>
.glossary-bar {
  position: sticky;
  /* below the sticky site header (80 px) */
  top: 92px;
  z-index: 5;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
  padding: 14px;
  border-radius: 18px;
  background: var(--bg1);
  border: 1px solid rgba(var(--fg-rgb), 0.1);
}
.glossary-row { transition: background-color 0.2s ease; }
.glossary-row:target { background: rgb(var(--c-teal-50)); box-shadow: 0 0 0 12px rgb(var(--c-teal-50)); border-color: transparent; }
</style>
