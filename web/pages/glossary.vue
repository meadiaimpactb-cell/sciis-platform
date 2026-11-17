<script setup lang="ts">
/**
 * UX v4 — the plain-language glossary: every specialised word of the platform in one clear sentence and a real-life
 * example (glossary.terms.* in the locales, grouped by utils/glossary.ts), searchable and filterable by audience.
 * Each term has an anchor (#baseline …) so tooltips and help texts can link here. Header editable in admin → content.
 */
import { GLOSSARY_GROUPS, type GlossaryGroup, type GlossaryKey } from '~/utils/glossary'

definePageMeta({ layout: 'default' })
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

useSeo({
  title: t('glossary.metaTitle'),
  description: header.text('lead', 'glossary.lead'),
  jsonLd: {
    '@type': 'DefinedTermSet',
    name: t('glossary.metaTitle'),
    url: `${siteUrl}/glossary`,
    hasDefinedTerm: all.map((x) => ({ '@type': 'DefinedTerm', name: entry(x.key).term, description: entry(x.key).def, url: `${siteUrl}/glossary#${x.key}` })),
  },
})
</script>

<template>
  <div>
    <PageHero :kicker="header.text('kicker', 'glossary.kicker')" :title="header.text('title', 'glossary.title')" :lead="header.text('lead', 'glossary.lead')" :image="PAGE_PHOTOS['glossary']" :photo="header.photo.value">
      <template #chip>
        <span class="flex items-start gap-2.5"><HelpTip k="baseline" /><span>{{ $t('glossary.tipHint') }}</span></span>
      </template>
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

      <dl v-if="shown.length" class="mt-8 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="x in shown" :id="x.key" :key="x.key" class="glossary-card scroll-mt-28">
          <span class="glossary-card__group" :class="`glossary-card__group--${x.group}`">{{ $t(`glossary.groups.${x.group}`) }}</span>
          <dt class="card-title mt-3">{{ entry(x.key).term }}</dt>
          <dd class="mt-3 text-desc text-t2">{{ entry(x.key).def }}</dd>
          <dd class="glossary-card__example"><span class="font-semibold text-sand-text">{{ $t('glossary.example') }}:</span> {{ entry(x.key).example }}</dd>
        </div>
      </dl>
      <EmptyState v-else :title="$t('glossary.noResults')" class="mt-10 max-w-xl mx-auto" />

      <div class="mt-16 flex flex-col items-center gap-4 text-center">
        <p class="font-display text-xl font-bold text-ink">{{ $t('glossary.needHelp') }}</p>
        <AppButton to="/contact" variant="accent" size="lg">{{ $t('glossary.contact') }}</AppButton>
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
  background: rgba(var(--bg1-rgb), 0.92);
  border: 1px solid rgba(var(--fg-rgb), 0.1);
  box-shadow: var(--shadow-card);
  backdrop-filter: blur(12px);
}
.glossary-card {
  min-width: 0;
  display: flex;
  flex-direction: column;
  padding: 24px;
  border-radius: 22px;
  background: var(--bg1);
  border: 1px solid rgba(var(--fg-rgb), 0.1);
  box-shadow: var(--shadow-card);
}
.glossary-card:target { border-color: var(--accent-hi); box-shadow: 0 0 0 3px rgba(var(--accent-rgb), 0.25); }
.glossary-card__group {
  align-self: flex-start;
  padding: 3px 10px;
  border-radius: 999px;
  font: 500 12px/1.6 var(--fb);
  background: rgba(var(--accent-rgb), 0.12);
  color: var(--accent-text);
}
.glossary-card__group--investor { background: rgba(var(--fg-rgb), 0.08); color: var(--fg); }
.glossary-card__group--project { background: rgba(var(--sand-rgb), 0.16); color: var(--sand-text); }
.glossary-card__example {
  margin: 16px 0 0;
  padding: 12px 14px;
  border-radius: 12px;
  border-inline-start: 3px solid var(--sand);
  background: rgba(var(--sand-rgb), 0.08);
  font: 400 var(--fs-body)/1.8 var(--fb);
  color: var(--fg);
}
</style>
