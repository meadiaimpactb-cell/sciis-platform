<script setup lang="ts">
definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const { moduleOpen } = usePlatformContact()
// CMS copy (`about` page → meta.sections) with the i18n texts as fallback.
const { text, list, items, photo } = await usePageContent('about')
const goals = computed(() => list('goals', 'about.goalsList'))
// Partner ecosystem (council specification: six stakeholders) — CMS `about` → ecosystem, hidden while empty.
const ecosystem = computed(() => items<{ title?: string; text?: string }>('ecosystem', 'about.ecosystem').filter((e) => e.title))
const siteUrl = useSiteUrl()
useSeo(() => ({
  title: t('about.metaTitle'),
  description: text('lead', 'about.lead'),
  jsonLd: { '@type': 'AboutPage', name: text('title', 'about.title'), description: text('lead', 'about.lead'), about: { '@id': `${siteUrl}/#organization` } },
}))
// the governance chart: each body stands on its level, 1 at the top
const chart = computed(() => {
  const bodies = items<{ name?: string; level?: string }>('governance_bodies', 'about.governanceChart').filter((b) => b.name)
  return [...new Set(bodies.map((b) => Number(b.level) || 1))].sort((a, b) => a - b).map((level) => bodies.filter((b) => (Number(b.level) || 1) === level).map((b) => b.name!))
})
const ECO_ICONS = ['trend', 'rocket', 'layers', 'flag', 'heart', 'search']
</script>

<template>
  <div>
    <PageHero :title="text('title', 'about.title')" :lead="text('lead', 'about.lead')" :image="PAGE_PHOTOS['about']" :photo="photo" />
    <section class="section-y">
      <div class="container-x">
        <div class="grid items-center gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-16">
          <div class="space-y-10">
            <div><h2 class="section-title">{{ $t('about.vision') }}</h2><p class="mt-3 leading-8 text-t2">{{ text('vision_text', 'about.visionText') }}</p></div>
            <div><h2 class="section-title">{{ $t('about.mission') }}</h2><p class="mt-3 leading-8 text-t2">{{ text('mission_text', 'about.missionText') }}</p></div>
          </div>
          <div class="about-photo photo-drift pframe"><SitePhoto name="heritage-fort" sizes="(min-width: 1024px) 680px, 100vw" /></div>
        </div>
        <div v-if="goals.length" class="mt-16 grid gap-6 border-t border-ink/20 pt-12 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-10">
          <h2 class="section-title">{{ $t('about.goals') }}</h2>
          <ul class="q-list sm:grid-cols-2 sm:gap-x-10" role="list"><li v-for="(g, i) in goals" :key="i">{{ g }}</li></ul>
        </div>
      </div>
    </section>
    <section v-if="ecosystem.length" class="surface-hero section-y" aria-labelledby="about-eco">
      <div class="container-x">
        <h2 id="about-eco" class="section-title">{{ text('ecosystem_title', 'about.ecosystemTitle') }}</h2>
        <p class="section-sub max-w-3xl">{{ text('ecosystem_lead', 'about.ecosystemLead') }}</p>
        <ul class="drows mt-10" role="list"><li v-for="(e, i) in ecosystem" :key="i"><h3><UiIcon :name="ECO_ICONS[i] ?? 'users'" />{{ e.title }}</h3><p>{{ e.text }}</p></li></ul>
      </div>
    </section>
    <section class="section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('about.governance') }}</h2>
        <p class="section-sub max-w-3xl">{{ text('governance_text', 'about.governanceText') }}</p>
        <div class="org" role="img" :aria-label="`${$t('about.governance')}: ${chart.flat().join($t('common.listSep'))}`">
          <div v-for="(tier, ti) in chart" :key="ti" class="org__tier"><span v-for="b in tier" :key="b" class="org__body" :class="ti === 0 && 'org__body--top'">{{ b }}</span></div>
        </div>
      </div>
    </section>
    <SiteClosing button="about.join" :more="$btn('about.membership') && moduleOpen('/membership') ? { label: $t('nav.membership'), to: '/membership', button: 'about.membership' } : null" />
  </div>
</template>

<style scoped>
.about-photo { overflow: hidden; aspect-ratio: 16 / 10; border-radius: 18px; }
/* governance chart: each level hangs from the one above it by a single line */
.org { margin-top: 48px; display: flex; flex-direction: column; align-items: center; }
.org__tier { position: relative; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
.org__tier + .org__tier { padding-top: 32px; }
.org__tier + .org__tier::before { content: ''; position: absolute; top: 0; inset-inline-start: 50%; width: 2px; height: 32px; margin-inline-start: -1px; background: rgba(var(--accent-rgb), 0.55); }
.org__body { padding: 12px 22px; border-radius: 14px; border: 1px solid rgba(var(--fg-rgb), 0.24); background: var(--bg1); font-weight: 500; line-height: 1.6; text-align: center; color: var(--fg); }
.org__body--top { background: var(--grad-teal); border-color: transparent; font-weight: 700; color: var(--scii-teal-ink); }
</style>
