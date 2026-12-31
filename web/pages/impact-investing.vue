<script setup lang="ts">
definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const { moduleOpen } = usePlatformContact()
// CMS copy (`impact-investing` page → meta.sections) with the i18n texts as fallback.
const { text, items, photo } = await usePageContent('impact-investing')
const lead = computed(() => text('lead', 'impactInvesting.lead'))
const siteUrl = useSiteUrl()
useSeo(() => ({ title: t('impactInvesting.metaTitle'), description: lead.value, jsonLd: { '@type': 'WebPage', name: text('title', 'impactInvesting.title'), description: lead.value, isPartOf: { '@id': `${siteUrl}/#website` } } }))
const chars = computed(() => items<{ title?: string; text?: string }>('characteristics', 'impactInvesting.chars'))
const networks = computed(() => items<{ name?: string; desc?: string }>('networks', 'impactInvesting.networksList'))
</script>

<template>
  <div>
    <PageHero :title="text('title', 'impactInvesting.title')" :lead="text('lead', 'impactInvesting.lead')" :image="PAGE_PHOTOS['impact-investing']" :photo="photo">
      <AppButton v-if="$btn('impact-investing.glossary')" to="/glossary" variant="outline" size="lg">{{ $t('glossary.kicker') }}</AppButton>
    </PageHero>
    <section class="section-y">
      <div class="container-x space-y-16 lg:space-y-24">
        <div class="grid items-center gap-8 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-16">
          <div><h2 class="section-title">{{ $t('impactInvesting.definition') }}</h2><p class="mt-4 text-lg leading-9 text-t2">{{ text('definition_text', 'impactInvesting.definitionText') }}</p></div>
          <div class="photo-drift pframe aspect-[3/2]"><SitePhoto name="impact-livelihood" sizes="(min-width: 1024px) 500px, 100vw" /></div>
        </div>
        <div class="grid items-center gap-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-16">
          <div class="photo-drift pframe aspect-[3/2] max-lg:order-2"><SitePhoto name="impact-education" sizes="(min-width: 1024px) 500px, 100vw" /></div>
          <div><h2 class="section-title">{{ $t('impactInvesting.impactDef') }}</h2><p class="mt-4 text-lg leading-9 text-t2">{{ text('impact_def_text', 'impactInvesting.impactDefText') }}</p></div>
        </div>
      </div>
    </section>
    <section class="surface-hero section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('impactInvesting.characteristics') }}</h2>
        <div class="tcols mt-10"><article v-for="(c, i) in chars" :key="i"><UiIcon :name="['target', 'file', 'chart', 'trend'][i] ?? 'check'" /><h3>{{ c.title }}</h3><p>{{ c.text }}</p></article></div>
      </div>
    </section>
    <section class="section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('impactInvesting.networks') }}</h2>
        <p class="section-sub">{{ text('networks_text', 'impactInvesting.networksText') }}</p>
        <ul class="drows mt-10" role="list"><li v-for="(n, i) in networks" :key="i"><h3>{{ n.name }}</h3><p>{{ n.desc }}</p></li></ul>
      </div>
    </section>
    <SiteClosing button="impact-investing.join" :more="$btn('impact-investing.opportunities') && moduleOpen('/opportunities') ? { label: $t('landing.hero.aCta'), to: '/opportunities', button: 'impact-investing.opportunities' } : null" />
  </div>
</template>
